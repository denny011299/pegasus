<?php

namespace App\Support\DevManualSync;

use App\Models\Product;
use App\Models\ProductStock;
use App\Models\ProductVariant;
use App\Synchronization\Pmo\PmoApi;
use App\Synchronization\Pmo\PmoException;
use App\Synchronization\Support\ReferenceMatcher;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Illuminate\Support\Facades\Session;
use RuntimeException;

/**
 * Mapping produk manual IPM → PMO.
 *
 * Link existing hanya menulis product_variants.ref_product_id. Nama, kategori,
 * satuan, SKU, harga, dan qty stok IPM tidak ditimpa. Produk PMO yang belum ada
 * di-insert beserta variannya; baris stok baru qty 0.
 */
class ProductManualService
{
    public function catalog(): array
    {
        $pmo = $this->pmoCatalog();
        $pmoById = [];
        foreach ($pmo['rows'] as $row) {
            $pmoById[$row['id']] = $row;
        }

        $variantsByProduct = $this->variantsByProduct();
        $skusByProduct = $this->skusFromVariants($variantsByProduct);
        $products = DB::table('products as p')
            ->leftJoin('categories as c', 'c.category_id', '=', 'p.category_id')
            ->leftJoin('units as u', 'u.unit_id', '=', 'p.unit_id')
            ->orderByDesc('p.status')
            ->orderBy('p.product_id')
            ->get([
                'p.product_id', 'p.product_name', 'p.unit_id',
                'p.status', 'c.category_name', 'u.unit_name',
            ]);

        $ipmByRef = [];
        $skuToPmo = $this->skuToPmo($pmo['rows']);
        $rows = [];
        foreach ($products as $product) {
            $id = (int) $product->product_id;
            $variants = $variantsByProduct[$id] ?? [];
            $skus = $skusByProduct[$id] ?? [];
            $sku = $skus[0] ?? '';
            if ((int) $product->status !== 1 && $sku === '') {
                continue;
            }

            foreach ($variants as $vi => $variant) {
                $ref = $variant['ref_product_id'] ?? null;
                $pmoRow = $ref && isset($pmoById[$ref]) ? $pmoById[$ref] : null;
                $suggest = null;
                if ($ref === null && ($variant['sku'] ?? '') !== '') {
                    $hits = $skuToPmo[ReferenceMatcher::normalise((string) $variant['sku'])] ?? [];
                    if (count($hits) === 1) {
                        $suggest = $hits[0];
                    }
                }
                $variants[$vi]['pmo_label'] = $pmoRow ? $this->pmoLabel($pmoRow) : null;
                $variants[$vi]['suggest_pmo_id'] = $suggest;
                $variants[$vi]['suggest_pmo_label'] = $suggest && isset($pmoById[$suggest]) ? $this->pmoLabel($pmoById[$suggest]) : null;
                if ($ref) {
                    $ipmByRef[$ref][] = [
                        'product_id' => $id,
                        'product_name' => (string) $product->product_name,
                        'variant_id' => (int) $variant['variant_id'],
                        'variant_name' => (string) ($variant['variant_name'] ?? ''),
                        'sku' => (string) ($variant['sku'] ?? ''),
                        'status' => (int) ($variant['status'] ?? 0),
                    ];
                }
            }

            $rows[] = [
                'product_id' => $id,
                'product_name' => (string) $product->product_name,
                'sku' => $sku,
                'skus' => $skus,
                'variants' => $variants,
                'category_name' => (string) ($product->category_name ?? ''),
                'unit_name' => (string) ($product->unit_name ?? ''),
                'status' => (int) $product->status,
            ];
        }

        $skuOwners = $this->skuOwners($rows);
        foreach ($pmo['rows'] as $i => $pmoRow) {
            $pmo['rows'][$i]['ipm_products'] = $ipmByRef[$pmoRow['id']] ?? [];
            $owners = [];
            foreach ($pmoRow['skus'] ?? [] as $sku) {
                foreach ($skuOwners[$this->compactSku((string) $sku)] ?? [] as $owner) {
                    $owners[$owner['product_id']] = $owner;
                }
            }
            $pmo['rows'][$i]['sku_owners'] = array_values($owners);
        }

        $matches = $this->skuMatches($rows, $pmo['rows']);

        return [
            'ipm_products' => $rows,
            'pmo_products' => $pmo['rows'],
            'sku_matches' => $matches,
            'unmatched_pmo' => $this->unmatchedPmo($rows, $pmo['rows'], $matches),
            'pmo_error' => $pmo['error'],
            'snapshot' => $this->snapshot(),
        ];
    }

    /**
     * @param  list<array{from_variant_id?: mixed, pmo_product_id?: mixed, unlink?: mixed}>  $mappings
     * @param  list<mixed>  $creates
     */
    public function preview(array $mappings, array $creates = []): array
    {
        return $this->plan($mappings, $creates);
    }

    /**
     * @param  list<array{from_variant_id?: mixed, pmo_product_id?: mixed, unlink?: mixed}>  $mappings
     * @param  list<mixed>  $creates
     */
    public function apply(array $mappings, array $creates = []): array
    {
        $plan = $this->plan($mappings, $creates);
        if (! $plan['ok']) {
            return $plan;
        }
        if ($plan['jobs'] === []) {
            return ['ok' => false, 'message' => 'Tidak ada mapping atau produk baru yang dipilih.', 'jobs' => []];
        }

        DB::transaction(function () use ($plan) {
            foreach ($plan['jobs'] as $job) {
                if ($job['action'] === 'unlink') {
                    $this->unlinkRef((int) $job['from_variant_id']);
                }
            }
            foreach ($plan['jobs'] as $job) {
                if ($job['action'] === 'link') {
                    $this->linkRef((int) $job['from_variant_id'], (string) $job['pmo_product_id']);
                }
                if ($job['action'] === 'create') {
                    $this->insertFromPmo($job);
                }
            }
        });

        return ['ok' => true, 'jobs' => $plan['jobs']];
    }

    /**
     * @param  list<array{from_variant_id?: mixed, pmo_product_id?: mixed, unlink?: mixed}>  $mappings
     * @param  list<mixed>  $creates
     * @return array{ok: bool, message?: string, jobs: list<array<string, mixed>>}
     */
    private function plan(array $mappings, array $creates = []): array
    {
        if (! Schema::hasColumn('product_variants', 'ref_product_id')) {
            return ['ok' => false, 'message' => 'Kolom product_variants.ref_product_id belum ada. Jalankan migrasinya dulu.', 'jobs' => []];
        }

        $pmo = $this->pmoCatalog();
        if ($pmo['error'] && ($mappings !== [] || $creates !== [])) {
            return ['ok' => false, 'message' => 'PMO: '.$pmo['error'], 'jobs' => []];
        }
        $pmoById = [];
        foreach ($pmo['rows'] as $row) {
            $pmoById[$row['id']] = $row;
        }

        $jobs = [];
        $seenVariant = [];
        $seenPmo = [];

        foreach ($mappings as $row) {
            $variantId = (int) ($row['from_variant_id'] ?? 0);
            if ($variantId <= 0) {
                return ['ok' => false, 'message' => 'product_variant_id tidak valid.', 'jobs' => []];
            }
            if (isset($seenVariant[$variantId])) {
                return ['ok' => false, 'message' => 'Varian IPM #'.$variantId.' dipilih lebih dari sekali.', 'jobs' => []];
            }
            $seenVariant[$variantId] = true;

            $variant = DB::table('product_variants as v')
                ->join('products as p', 'p.product_id', '=', 'v.product_id')
                ->where('v.product_variant_id', $variantId)
                ->first(['v.product_variant_id', 'v.product_id', 'v.product_variant_name', 'v.product_variant_sku', 'v.ref_product_id', 'p.product_name']);
            if (! $variant) {
                return ['ok' => false, 'message' => 'Varian IPM #'.$variantId.' tidak ditemukan.', 'jobs' => []];
            }

            $unlink = filter_var($row['unlink'] ?? false, FILTER_VALIDATE_BOOLEAN);
            $pmoId = trim((string) ($row['pmo_product_id'] ?? ''));
            $current = $variant->ref_product_id !== null && (string) $variant->ref_product_id !== '' && (string) $variant->ref_product_id !== '0'
                ? (string) $variant->ref_product_id
                : null;

            if ($unlink) {
                if ($current === null) {
                    continue;
                }
                $jobs[] = [
                    'action' => 'unlink',
                    'from_variant_id' => $variantId,
                    'from_product_id' => (int) $variant->product_id,
                    'from_name' => trim((string) $variant->product_name.' / '.(string) $variant->product_variant_name),
                    'from_ref' => $current,
                ];

                continue;
            }

            if ($pmoId === '' || $current === $pmoId) {
                continue;
            }
            if (! isset($pmoById[$pmoId])) {
                return ['ok' => false, 'message' => 'Produk PMO '.$pmoId.' tidak ada di daftar.', 'jobs' => []];
            }
            if (isset($seenPmo[$pmoId])) {
                return ['ok' => false, 'message' => 'Produk PMO '.$pmoId.' dipilih untuk lebih dari satu varian IPM.', 'jobs' => []];
            }
            $seenPmo[$pmoId] = true;

            $taken = DB::table('product_variants')
                ->where('ref_product_id', $pmoId)
                ->where('product_variant_id', '!=', $variantId)
                ->first();
            if ($taken && ! $this->willUnlink((int) $taken->product_variant_id, $mappings)) {
                return [
                    'ok' => false,
                    'message' => 'Produk PMO '.$pmoId.' sudah terhubung ke varian IPM #'.$taken->product_variant_id
                        .'. Lepas dulu hubungan itu.',
                    'jobs' => [],
                ];
            }

            $jobs[] = [
                'action' => 'link',
                'from_variant_id' => $variantId,
                'from_product_id' => (int) $variant->product_id,
                'from_name' => trim((string) $variant->product_name.' / '.(string) $variant->product_variant_name),
                'from_sku' => (string) $variant->product_variant_sku,
                'from_ref' => $current,
                'pmo_product_id' => $pmoId,
                'pmo_product_name' => $pmoById[$pmoId]['name'],
            ];
        }

        $unitByRef = DB::table('units')
            ->whereNotNull('ref_unit_id')
            ->pluck('unit_id', 'ref_unit_id')
            ->map(static fn ($id) => (int) $id)
            ->all();

        $seenCreate = [];
        foreach ($creates as $rawId) {
            $pmoId = trim((string) $rawId);
            if ($pmoId === '') {
                continue;
            }
            if (isset($seenCreate[$pmoId])) {
                return ['ok' => false, 'message' => 'Produk PMO '.$pmoId.' dipilih untuk dibuat lebih dari sekali.', 'jobs' => []];
            }
            $seenCreate[$pmoId] = true;
            if (! isset($pmoById[$pmoId])) {
                return ['ok' => false, 'message' => 'Produk PMO '.$pmoId.' tidak ada di daftar.', 'jobs' => []];
            }
            if (isset($seenPmo[$pmoId])) {
                return ['ok' => false, 'message' => 'Produk PMO '.$pmoId.' sudah dipilih di mapping IPM. Jangan buat baru sekaligus.', 'jobs' => []];
            }

            $taken = DB::table('product_variants')->where('ref_product_id', $pmoId)->first();
            if ($taken && ! $this->willUnlink((int) $taken->product_variant_id, $mappings)) {
                return ['ok' => false, 'message' => 'Produk PMO '.$pmoId.' sudah terhubung ke varian IPM #'.$taken->product_variant_id.'.', 'jobs' => []];
            }

            $pmoRow = $pmoById[$pmoId];
            $refUnit = (string) $pmoRow['default_unit_id'];
            if ($refUnit === '' || ! isset($unitByRef[$refUnit])) {
                return [
                    'ok' => false,
                    'message' => 'Produk PMO "'.$pmoRow['name'].'" memakai satuan default '.$refUnit
                        .' yang belum terhubung di IPM.',
                    'jobs' => [],
                ];
            }
            if ($pmoRow['category'] === '') {
                return ['ok' => false, 'message' => 'Produk PMO "'.$pmoRow['name'].'" tidak punya kategori.', 'jobs' => []];
            }

            foreach ($pmoRow['variants'] as $variant) {
                $sku = ReferenceMatcher::normalise((string) $variant['sku']);
                if ($sku === '') {
                    continue;
                }
                $skuTaken = DB::table('product_variants')
                    ->whereRaw('LOWER(TRIM(product_variant_sku)) = ?', [$sku])
                    ->first();
                if ($skuTaken) {
                    return [
                        'ok' => false,
                        'message' => 'SKU '.$variant['sku'].' sudah dipakai varian IPM #'.$skuTaken->product_variant_id
                            .'. Hubungkan varian itu, jangan buat baru.',
                        'jobs' => [],
                    ];
                }
            }

            $jobs[] = [
                'action' => 'create',
                'pmo_product_id' => $pmoId,
                'product_name' => $pmoRow['name'],
                'category_name' => $pmoRow['category'],
                'default_unit_id' => $unitByRef[$refUnit],
                'status' => $pmoRow['is_active'] ? 1 : 0,
                'variants' => $pmoRow['variants'],
            ];
        }

        return ['ok' => true, 'jobs' => $jobs];
    }

    /**
     * @param  list<array{from_variant_id?: mixed, unlink?: mixed}>  $mappings
     */
    private function willUnlink(int $variantId, array $mappings): bool
    {
        foreach ($mappings as $row) {
            if ((int) ($row['from_variant_id'] ?? 0) !== $variantId) {
                continue;
            }

            return filter_var($row['unlink'] ?? false, FILTER_VALIDATE_BOOLEAN);
        }

        return false;
    }

    private function linkRef(int $variantId, string $pmoId): void
    {
        $taken = DB::table('product_variants')
            ->where('ref_product_id', $pmoId)
            ->where('product_variant_id', '!=', $variantId)
            ->first();
        if ($taken) {
            throw new RuntimeException('ref_product_id '.$pmoId.' sudah dipakai varian #'.$taken->product_variant_id);
        }

        DB::table('product_variants')->where('product_variant_id', $variantId)->update([
            'ref_product_id' => $pmoId,
            'updated_at' => now(),
        ]);
    }

    private function unlinkRef(int $variantId): void
    {
        DB::table('product_variants')->where('product_variant_id', $variantId)->update([
            'ref_product_id' => null,
            'updated_at' => now(),
        ]);
    }

    /** @param  array<string, mixed>  $job */
    private function insertFromPmo(array $job): void
    {
        $pmoId = (string) $job['pmo_product_id'];
        $taken = DB::table('product_variants')->where('ref_product_id', $pmoId)->first();
        if ($taken) {
            throw new RuntimeException('ref_product_id '.$pmoId.' sudah dipakai varian #'.$taken->product_variant_id);
        }

        $user = Session::get('user');
        $now = now();
        $unitId = (int) $job['default_unit_id'];
        $insert = [
            'product_name' => mb_substr((string) $job['product_name'], 0, 250),
            'category_id' => $this->ensureCategory((string) $job['category_name']),
            'product_unit' => json_encode([(string) $unitId]),
            'product_alert' => 0,
            'unit_id' => $unitId,
            'status' => (int) $job['status'],
            'created_at' => $now,
            'updated_at' => $now,
            'created_by' => $user->staff_id ?? null,
        ];
        if (Product::hasKindColumn()) {
            $insert['product_kind'] = Product::KIND_PRODUCT;
        }

        $productId = (int) DB::table('products')->insertGetId($insert, 'product_id');
        $variants = $job['variants'] ?? [];
        if ($variants === []) {
            $variants = [['name' => $job['product_name'], 'sku' => '', 'barcode' => '']];
        }

        foreach ($variants as $variant) {
            $sku = trim((string) ($variant['sku'] ?? ''));
            $barcode = trim((string) ($variant['barcode'] ?? ''));
            DB::table('product_variants')->insert([
                'product_id' => $productId,
                'ref_product_id' => $pmoId,
                'product_variant_name' => mb_substr((string) ($variant['name'] ?: $job['product_name']), 0, 100),
                'product_variant_sku' => $sku !== '' ? mb_substr($sku, 0, 100) : null,
                'product_variant_barcode' => $barcode !== '' ? $barcode : (new ProductVariant())->generateBarcode(),
                'product_variant_price' => 0,
                'unit_id' => $unitId,
                'status' => (int) $job['status'] === 1 ? 1 : 0,
                'created_at' => $now,
                'updated_at' => $now,
                'created_by' => $user->staff_id ?? null,
            ]);
        }

        // Baris stok baru qty 0; produk existing tidak disentuh.
        (new ProductStock())->syncStock($productId);
    }

    private function ensureCategory(string $name): int
    {
        $key = ReferenceMatcher::normalise($name);
        $hits = [];
        foreach (DB::table('categories')->get(['category_id', 'category_name']) as $row) {
            if (ReferenceMatcher::normalise((string) $row->category_name) === $key) {
                $hits[] = (int) $row->category_id;
            }
        }
        if (count($hits) > 1) {
            throw new RuntimeException('Kategori "'.$name.'" ganda di IPM.');
        }
        if (count($hits) === 1) {
            return $hits[0];
        }

        $user = Session::get('user');

        return (int) DB::table('categories')->insertGetId([
            'category_name' => mb_substr($name, 0, 250),
            'status' => 1,
            'created_at' => now(),
            'updated_at' => now(),
            'created_by' => $user->staff_id ?? null,
        ], 'category_id');
    }

    /** @return array<int, list<array{variant_id: int, variant_name: string, sku: string, status: int, ref_product_id: ?string}>> */
    private function variantsByProduct(): array
    {
        $hasRef = Schema::hasColumn('product_variants', 'ref_product_id');
        $cols = ['product_variant_id', 'product_id', 'product_variant_name', 'product_variant_sku', 'status'];
        if ($hasRef) {
            $cols[] = 'ref_product_id';
        }

        $map = [];
        DB::table('product_variants')
            ->orderBy('product_variant_id')
            ->get($cols)
            ->each(function ($row) use (&$map, $hasRef) {
                $id = (int) $row->product_id;
                $ref = $hasRef && $row->ref_product_id !== null && (string) $row->ref_product_id !== '' && (string) $row->ref_product_id !== '0'
                    ? (string) $row->ref_product_id
                    : null;
                $map[$id][] = [
                    'variant_id' => (int) $row->product_variant_id,
                    'variant_name' => trim((string) $row->product_variant_name),
                    'sku' => trim((string) $row->product_variant_sku),
                    'status' => (int) $row->status,
                    'ref_product_id' => $ref,
                ];
            });

        return $map;
    }

    /**
     * @param  array<int, list<array{variant_id: int, variant_name: string, sku: string, status: int}>>  $variantsByProduct
     * @return array<int, list<string>>
     */
    private function skusFromVariants(array $variantsByProduct): array
    {
        $map = [];
        foreach ($variantsByProduct as $productId => $variants) {
            foreach ($variants as $variant) {
                $sku = $variant['sku'];
                if ($sku === '') {
                    continue;
                }
                $map[$productId] ??= [];
                if (! in_array($sku, $map[$productId], true)) {
                    $map[$productId][] = $sku;
                }
            }
        }

        return $map;
    }

    /**
     * @param  list<array<string, mixed>>  $ipmRows
     * @return array<string, list<array{product_id: int, product_name: string, variant_name: string, sku: string}>>
     */
    private function skuOwners(array $ipmRows): array
    {
        $owners = [];
        foreach ($ipmRows as $product) {
            foreach ($product['variants'] ?? [] as $variant) {
                $sku = (string) ($variant['sku'] ?? '');
                $key = $this->compactSku($sku);
                if ($key === '') {
                    continue;
                }
                $owners[$key][] = [
                    'product_id' => (int) $product['product_id'],
                    'product_name' => (string) $product['product_name'],
                    'variant_name' => (string) ($variant['variant_name'] ?? ''),
                    'sku' => $sku,
                ];
            }
        }

        return $owners;
    }

    /**
     * Kandidat mapping dari SKU yang sama/mirip. Tidak menulis DB.
     *
     * @param  list<array<string, mixed>>  $ipmRows
     * @param  list<array<string, mixed>>  $pmoRows
     * @return list<array<string, mixed>>
     */
    private function skuMatches(array $ipmRows, array $pmoRows): array
    {
        $ipmOpen = [];
        foreach ($ipmRows as $row) {
            if ((int) $row['status'] !== 1) {
                continue;
            }
            foreach ($row['variants'] ?? [] as $variant) {
                if (! empty($variant['ref_product_id'])) {
                    continue;
                }
                if (trim((string) ($variant['sku'] ?? '')) === '') {
                    continue;
                }
                $ipmOpen[] = [
                    'product_id' => (int) $row['product_id'],
                    'product_name' => (string) $row['product_name'],
                    'product_status' => (int) $row['status'],
                    'variant_id' => (int) ($variant['variant_id'] ?? 0),
                    'variant_name' => (string) ($variant['variant_name'] ?? ''),
                    'variant_status' => (int) ($variant['status'] ?? 0),
                    'sku' => (string) ($variant['sku'] ?? ''),
                ];
            }
        }

        $draft = [];
        foreach ($pmoRows as $pmo) {
            if (! empty($pmo['ipm_products'])) {
                continue;
            }
            $pmoVariants = $pmo['variants'] ?? [];
            $pmoSkus = $pmo['skus'] ?? [];
            if ($pmoSkus === []) {
                continue;
            }

            $candidates = [];
            foreach ($ipmOpen as $ipm) {
                $best = null;
                foreach ($pmoVariants as $pmoVariant) {
                    $pmoSku = (string) ($pmoVariant['sku'] ?? '');
                    if ($pmoSku === '') {
                        continue;
                    }
                    $kind = $this->skuMatchKind($pmoSku, $ipm['sku']);
                    if ($kind === null) {
                        continue;
                    }
                    $best = [
                        'product_id' => $ipm['product_id'],
                        'product_name' => $ipm['product_name'],
                        'product_status' => $ipm['product_status'],
                        'variant_id' => $ipm['variant_id'],
                        'variant_name' => $ipm['variant_name'],
                        'variant_status' => $ipm['variant_status'],
                        'sku' => $ipm['sku'],
                        'match' => $kind,
                        'pmo_sku' => $pmoSku,
                        'pmo_variant_name' => (string) ($pmoVariant['name'] ?? ''),
                    ];
                    if ($kind === 'exact') {
                        break;
                    }
                }
                if ($best !== null) {
                    $candidates[] = $best;
                }
            }

            if ($candidates === []) {
                continue;
            }

            $exact = array_values(array_filter($candidates, static fn ($c) => $c['match'] === 'exact'));
            if ($exact !== []) {
                $candidates = $exact;
            } else {
                usort($candidates, static fn ($a, $b) => strcasecmp($a['product_name'], $b['product_name']));
                $candidates = array_slice($candidates, 0, 6);
            }

            $pmoVariantName = (string) (($pmoVariants[0]['name'] ?? '') ?: '');
            if ($candidates !== [] && ($candidates[0]['pmo_variant_name'] ?? '') !== '') {
                $pmoVariantName = (string) $candidates[0]['pmo_variant_name'];
            }
            $draft[] = [
                'pmo_product_id' => (string) $pmo['id'],
                'pmo_name' => (string) $pmo['name'],
                'pmo_variant_name' => $pmoVariantName,
                'pmo_sku' => implode(', ', $pmoSkus),
                'match' => $exact !== [] ? 'exact' : 'similar',
                'candidates' => $candidates,
            ];
        }

        $variantExactCount = [];
        foreach ($draft as $row) {
            if ($row['match'] !== 'exact' || count($row['candidates']) !== 1) {
                continue;
            }
            $vid = $row['candidates'][0]['variant_id'];
            $variantExactCount[$vid] = ($variantExactCount[$vid] ?? 0) + 1;
        }

        foreach ($draft as $i => $row) {
            $shared = 0;
            if (count($row['candidates']) === 1) {
                $shared = $variantExactCount[$row['candidates'][0]['variant_id']] ?? 0;
            }
            $unique = $row['match'] === 'exact'
                && count($row['candidates']) === 1
                && $shared === 1;
            $draft[$i]['unique'] = $unique;
            $draft[$i]['shared_ipm'] = $shared > 1;
            $draft[$i]['suggested_product_id'] = count($row['candidates']) === 1
                ? $row['candidates'][0]['product_id']
                : null;
            $draft[$i]['suggested_variant_id'] = count($row['candidates']) === 1
                ? $row['candidates'][0]['variant_id']
                : null;
        }

        usort($draft, static function ($a, $b) {
            if ($a['match'] !== $b['match']) {
                return $a['match'] === 'exact' ? -1 : 1;
            }

            return strcasecmp($a['pmo_name'], $b['pmo_name']);
        });

        return $draft;
    }

    /**
     * PMO yang belum terhubung dan tidak masuk Match by SKU.
     *
     * @param  list<array<string, mixed>>  $ipmRows
     * @param  list<array<string, mixed>>  $pmoRows
     * @param  list<array<string, mixed>>  $matches
     * @return list<array<string, mixed>>
     */
    private function unmatchedPmo(array $ipmRows, array $pmoRows, array $matches): array
    {
        $matched = [];
        foreach ($matches as $match) {
            $matched[(string) $match['pmo_product_id']] = true;
        }

        $out = [];
        foreach ($pmoRows as $pmo) {
            if (! empty($pmo['ipm_products']) || isset($matched[(string) $pmo['id']])) {
                continue;
            }
            $note = $this->unmatchedNote($ipmRows, $pmo);
            $out[] = [
                'id' => (string) $pmo['id'],
                'name' => (string) $pmo['name'],
                'sku' => (string) (($pmo['sku'] ?? '') !== '' ? $pmo['sku'] : implode(', ', $pmo['skus'] ?? [])),
                'category' => (string) ($pmo['category'] ?? ''),
                'unit' => (string) ($pmo['default_unit_name'] ?? ''),
                'is_active' => (int) ($pmo['is_active'] ?? 0),
                'note' => $note,
            ];
        }

        usort($out, static fn ($a, $b) => strcasecmp($a['name'], $b['name']));

        return $out;
    }

    /**
     * @param  list<array<string, mixed>>  $ipmRows
     * @param  array<string, mixed>  $pmo
     */
    private function unmatchedNote(array $ipmRows, array $pmo): string
    {
        $pmoSkus = $pmo['skus'] ?? [];
        if ($pmoSkus === []) {
            return 'PMO tanpa SKU.';
        }

        foreach ($ipmRows as $product) {
            foreach ($product['variants'] ?? [] as $variant) {
                $ipmSku = (string) ($variant['sku'] ?? '');
                $kind = null;
                foreach ($pmoSkus as $pmoSku) {
                    $kind = $this->skuMatchKind((string) $pmoSku, $ipmSku);
                    if ($kind !== null) {
                        break;
                    }
                }
                if ($kind === null) {
                    continue;
                }
                $label = trim((string) $product['product_name'].' / '.(string) ($variant['variant_name'] ?? '').' / '.$ipmSku.' #'.(int) ($variant['variant_id'] ?? 0));
                if (! empty($variant['ref_product_id'])) {
                    return 'SKU '.$kind.' dengan varian IPM yang sudah terhubung: '.$label.'.';
                }
                if ((int) $product['status'] !== 1) {
                    return 'SKU '.$kind.' dengan produk IPM nonaktif: '.$label.'.';
                }
            }
        }

        return '';
    }

    private function skuMatchKind(string $left, string $right): ?string
    {
        $na = ReferenceMatcher::normalise($left);
        $nb = ReferenceMatcher::normalise($right);
        if ($na === '' || $nb === '') {
            return null;
        }
        if ($na === $nb) {
            return 'exact';
        }

        $ca = $this->compactSku($left);
        $cb = $this->compactSku($right);
        if ($ca === '' || $cb === '') {
            return null;
        }
        if ($ca === $cb) {
            return 'exact';
        }

        $da = preg_replace('/\D+/', '', $ca) ?? '';
        $db = preg_replace('/\D+/', '', $cb) ?? '';
        if ($da !== '' && $db !== '' && $da !== $db) {
            return null;
        }

        $min = min(strlen($ca), strlen($cb));
        $max = max(strlen($ca), strlen($cb));
        $prefix = 0;
        while ($prefix < $min && $ca[$prefix] === $cb[$prefix]) {
            $prefix++;
        }
        // Awalan huruf harus mirip; AAP vs AZP sama-sama 1000ml bukan pasangan.
        if ($prefix < 3) {
            return null;
        }
        if ($min >= 6 && (str_contains($ca, $cb) || str_contains($cb, $ca))) {
            return 'similar';
        }
        if ($max >= 8 && levenshtein($ca, $cb) <= 1) {
            return 'similar';
        }
        similar_text($ca, $cb, $pct);
        if ($min >= 7 && $pct >= 90) {
            return 'similar';
        }

        return null;
    }

    private function compactSku(string $sku): string
    {
        return preg_replace('/[^a-z0-9]+/u', '', ReferenceMatcher::normalise($sku)) ?? '';
    }

    /**
     * @param  list<array<string, mixed>>  $pmoRows
     * @return array<string, list<string>>
     */
    private function skuToPmo(array $pmoRows): array
    {
        $map = [];
        foreach ($pmoRows as $row) {
            foreach ($row['variants'] as $variant) {
                $sku = ReferenceMatcher::normalise((string) ($variant['sku'] ?? ''));
                if ($sku === '') {
                    continue;
                }
                $map[$sku][] = $row['id'];
            }
        }
        foreach ($map as $sku => $ids) {
            $map[$sku] = array_values(array_unique($ids));
        }

        return $map;
    }

    private function snapshot(): array
    {
        $active = (int) DB::table('products')->where('status', 1)->count();
        $hasRef = Schema::hasColumn('product_variants', 'ref_product_id');
        $linked = 0;
        $noRef = 0;
        if ($hasRef) {
            $linked = (int) DB::table('product_variants')
                ->whereNotNull('ref_product_id')
                ->where('ref_product_id', '!=', 0)
                ->count();
            $noRef = (int) DB::table('product_variants as v')
                ->join('products as p', 'p.product_id', '=', 'v.product_id')
                ->where('p.status', 1)
                ->where('v.status', 1)
                ->where(function ($q) {
                    $q->whereNull('v.ref_product_id')->orWhere('v.ref_product_id', 0);
                })
                ->count();
        }

        return [
            'products_active' => $active,
            'products_active_no_ref' => $noRef,
            'products_linked' => $linked,
        ];
    }

    /**
     * @return array{rows: list<array<string, mixed>>, error: ?string}
     */
    private function pmoCatalog(): array
    {
        try {
            $rows = PmoApi::getProducts()->rows;
        } catch (PmoException $e) {
            return ['rows' => [], 'error' => $e->getMessage()];
        } catch (\Throwable $e) {
            return ['rows' => [], 'error' => $e->getMessage()];
        }

        $unitName = [];
        try {
            foreach (PmoApi::getUnits()->rows ?? [] as $unit) {
                $id = trim((string) ($unit['unit_id'] ?? ''));
                if ($id !== '') {
                    $unitName[$id] = trim((string) ($unit['unit_name'] ?? ''));
                }
            }
        } catch (\Throwable $e) {
            // Nama satuan hanya untuk label; mapping satuan default tetap lewat ref_unit_id.
        }

        $out = [];
        foreach ($rows as $row) {
            $id = trim((string) ($row['ref_product_id'] ?? $row['product_id'] ?? $row['id'] ?? ''));
            $name = trim((string) ($row['product_name'] ?? $row['name'] ?? ''));
            if ($id === '' || $name === '') {
                continue;
            }
            $defaultUnit = trim((string) ($row['default_unit_id'] ?? $row['unit_id'] ?? ''));
            $variants = [];
            foreach (($row['variant'] ?? $row['variants'] ?? []) as $variant) {
                if (! is_array($variant)) {
                    continue;
                }
                $variants[] = [
                    'name' => trim((string) ($variant['variant_name'] ?? $variant['name'] ?? $name)),
                    'sku' => trim((string) ($variant['variant_sku'] ?? $variant['sku'] ?? '')),
                    'barcode' => trim((string) ($variant['variant_barcode'] ?? $variant['barcode'] ?? '')),
                ];
            }
            $skus = [];
            foreach ($variants as $variant) {
                if ($variant['sku'] !== '' && ! in_array($variant['sku'], $skus, true)) {
                    $skus[] = $variant['sku'];
                }
            }
            $out[] = [
                'id' => $id,
                'name' => $name,
                'category' => trim((string) ($row['category_name'] ?? $row['category'] ?? '')),
                'default_unit_id' => $defaultUnit,
                'default_unit_name' => $unitName[$defaultUnit] ?? $defaultUnit,
                'sku' => $skus[0] ?? '',
                'skus' => $skus,
                'is_active' => ! empty($row['is_active']) ? 1 : 0,
                'variants' => $variants,
            ];
        }

        if ($out === []) {
            return ['rows' => [], 'error' => 'PMO tidak mengirim daftar produk.'];
        }

        return ['rows' => $out, 'error' => null];
    }

    /** @param  array<string, mixed>  $row */
    private function pmoLabel(array $row): string
    {
        $variant = trim((string) (($row['variants'][0]['name'] ?? '') ?: ''));
        $parts = array_filter([
            $row['name'],
            $variant !== '' && $variant !== $row['name'] ? $variant : null,
            $row['sku'] !== '' ? $row['sku'] : null,
        ]);

        return implode(' · ', $parts) ?: $row['id'];
    }
}

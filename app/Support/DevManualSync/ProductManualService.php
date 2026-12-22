<?php

namespace App\Support\DevManualSync;

use App\Models\Product;
use App\Models\ProductStock;
use App\Models\ProductVariant;
use App\Models\Warehouse;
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
 * Link existing menulis product_variants.ref_product_id dan mengganti SKU varian
 * dengan SKU PMO. Nama, kategori, satuan, harga, dan qty stok IPM tidak ditimpa.
 * Pencocokan memakai nama produk IPM + nama varian, bukan SKU. Produk PMO yang
 * benar-benar belum ada di-insert beserta variannya; baris stok baru qty 0.
 * Nama sama dan perlu dicek juga menampilkan varian yang sudah punya ref bila
 * hasil cocok menunjuk id PMO yang berbeda, supaya ref bisa dipetakan ulang.
 */
class ProductManualService
{
    public function __construct(private readonly ?array $localRows = null) {}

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
                $variants[$vi]['pmo_label'] = $pmoRow ? $this->pmoLabel($pmoRow) : null;
                $variants[$vi]['suggest_pmo_id'] = null;
                $variants[$vi]['suggest_pmo_label'] = null;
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

        $flow = $this->classifyByName($this->ipmRowsForMatch(), $pmo['rows']);
        foreach ($rows as $ri => $row) {
            foreach ($row['variants'] as $vi => $variant) {
                $suggest = $flow['suggest'][(int) ($variant['variant_id'] ?? 0)] ?? null;
                $rows[$ri]['variants'][$vi]['suggest_pmo_id'] = $suggest;
                $rows[$ri]['variants'][$vi]['suggest_pmo_label'] = $suggest && isset($pmoById[$suggest])
                    ? $this->pmoLabel($pmoById[$suggest])
                    : null;
            }
        }
        foreach ($pmo['rows'] as $i => $pmoRow) {
            $pmo['rows'][$i]['bucket'] = $flow['bucket'][$pmoRow['id']] ?? 'create';
        }

        return [
            'ipm_products' => $rows,
            'pmo_products' => $pmo['rows'],
            'name_matches' => $flow['exact'],
            'sku_matches' => $flow['exact'],
            'review_pmo' => $flow['review'],
            'unmatched_pmo' => $flow['create'],
            'unmatched_groups' => $flow['groups'],
            'flow_counts' => $flow['counts'],
            'pmo_error' => $pmo['error'],
            'snapshot' => $this->snapshot(),
        ];
    }

    /**
     * @param  list<array{from_variant_id?: mixed, pmo_product_id?: mixed, unlink?: mixed}>  $mappings
     * @param  list<mixed>  $creates
     */
    public function preview(array $mappings, array $creates = [], array $attaches = [], array $groups = [], array $confirmedAbsent = [], ?array $categoryIds = null): array
    {
        return $this->plan($mappings, $creates, $attaches, $groups, $confirmedAbsent, $categoryIds);
    }

    /**
     * @param  list<array{from_variant_id?: mixed, pmo_product_id?: mixed, unlink?: mixed}>  $mappings
     * @param  list<mixed>  $creates
     */
    public function apply(array $mappings, array $creates = [], array $attaches = [], array $groups = [], array $confirmedAbsent = [], ?array $categoryIds = null): array
    {
        $plan = $this->plan($mappings, $creates, $attaches, $groups, $confirmedAbsent, $categoryIds);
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
            // Lepas ref lama dulu supaya tukar pasangan tidak bentrok unique.
            foreach ($plan['jobs'] as $job) {
                if ($job['action'] !== 'link') {
                    continue;
                }
                if (! empty($job['from_ref']) && (string) $job['from_ref'] !== (string) $job['pmo_product_id']) {
                    $this->unlinkRef((int) $job['from_variant_id']);
                }
                if (! empty($job['update_product_ref'])) {
                    DB::table('products')->where('product_id', (int) $job['from_product_id'])->update([
                        'ref_product_id' => null,
                        'updated_at' => now(),
                    ]);
                }
            }
            foreach ($plan['jobs'] as $job) {
                if ($job['action'] === 'link') {
                    $this->freeSkuReleasedByUnlink($job, $plan['jobs']);
                    $this->linkRef(
                        (int) $job['from_variant_id'],
                        (string) $job['pmo_product_id'],
                        (string) ($job['pmo_sku'] ?? ''),
                        $job['inactive_duplicate_ids'] ?? []
                    );
                    if (! empty($job['update_product_ref'])) {
                        $this->linkProductRef((int) $job['from_product_id'], (string) $job['pmo_product_id']);
                    }
                }
                if ($job['action'] === 'attach') {
                    $this->attachVariant($job);
                }
                if ($job['action'] === 'create') {
                    $this->insertFromPmo($job);
                }
                if ($job['action'] === 'create_group') {
                    $this->insertGroup($job);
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
    private function plan(array $mappings, array $creates = [], array $attaches = [], array $groups = [], array $confirmedAbsent = [], ?array $categoryIds = null): array
    {
        if (! Schema::hasColumn('product_variants', 'ref_product_id')) {
            return ['ok' => false, 'message' => 'Kolom product_variants.ref_product_id belum ada. Jalankan migrasinya dulu.', 'jobs' => []];
        }

        $pmo = $this->pmoCatalog();
        if ($pmo['error'] && ($mappings !== [] || $creates !== [] || $attaches !== [] || $groups !== [])) {
            return ['ok' => false, 'message' => 'PMO: '.$pmo['error'], 'jobs' => []];
        }
        $hasProductRef = Schema::hasColumn('products', 'ref_product_id');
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

            $pmoSku = $pmoId !== '' && isset($pmoById[$pmoId])
                ? $this->skuFromPmo($pmoById[$pmoId], (string) $variant->product_variant_name)
                : '';
            $skuSame = $pmoSku === '' || (string) $variant->product_variant_sku === $pmoSku;
            if ($pmoId === '' || ($current === $pmoId && $skuSame)) {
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
            if ($taken && ! $this->willReleaseVariant((int) $taken->product_variant_id, $pmoId, $mappings)) {
                return [
                    'ok' => false,
                    'message' => 'Produk PMO '.$pmoId.' sudah terhubung ke varian IPM #'.$taken->product_variant_id
                        .'. Lepas dulu hubungan itu.',
                    'jobs' => [],
                ];
            }

            $productRef = $hasProductRef
                ? $this->normalRef(DB::table('products')->where('product_id', $variant->product_id)->value('ref_product_id'))
                : null;
            $variantCount = (int) DB::table('product_variants')->where('product_id', $variant->product_id)->count();
            $updateProductRef = $productRef !== null && $productRef !== $pmoId && $variantCount === 1;
            if ($updateProductRef) {
                $takenProduct = DB::table('products')
                    ->where('ref_product_id', $pmoId)
                    ->where('product_id', '!=', $variant->product_id)
                    ->first(['product_id']);
                if ($takenProduct && ! $this->productRefMovesAway((int) $takenProduct->product_id, $pmoId, $mappings)) {
                    return [
                        'ok' => false,
                        'message' => 'Produk PMO '.$pmoId.' sudah dipakai produk IPM #'.$takenProduct->product_id.'.',
                        'jobs' => [],
                    ];
                }
            }

            $jobs[] = [
                'action' => 'link',
                'from_variant_id' => $variantId,
                'from_product_id' => (int) $variant->product_id,
                'from_name' => trim((string) $variant->product_name.' / '.(string) $variant->product_variant_name),
                'from_sku' => (string) $variant->product_variant_sku,
                'from_ref' => $current,
                'from_product_ref' => $productRef,
                'update_product_ref' => $updateProductRef,
                'pmo_product_id' => $pmoId,
                'pmo_product_name' => $pmoById[$pmoId]['name'],
                'pmo_sku' => $pmoSku,
            ];
        }

        $ipmRows = $this->ipmRowsForMatch();
        if ($this->localRows !== null && $jobs !== []) {
            $jobs = $this->markExistingInactiveDuplicates($jobs, $ipmRows);
        }
        $skuConflict = $this->linkSkuConflict($jobs);
        if ($skuConflict !== null) {
            return $skuConflict;
        }

        $flow = $this->classifyByName($ipmRows, $pmo['rows']);
        $confirmed = [];
        foreach ($confirmedAbsent as $rawId) {
            $id = trim((string) $rawId);
            if ($id !== '') {
                $confirmed[$id] = true;
            }
        }

        $unitByRef = DB::table('units')
            ->whereNotNull('ref_unit_id')
            ->pluck('unit_id', 'ref_unit_id')
            ->map(static fn ($id) => (int) $id)
            ->all();

        $seenSku = [];
        $claim = function (string $pmoId) use (&$seenPmo, $pmoById, $mappings): ?array {
            if ($pmoId === '') {
                return ['ok' => false, 'message' => 'Produk PMO kosong.', 'jobs' => []];
            }
            if (! isset($pmoById[$pmoId])) {
                return ['ok' => false, 'message' => 'Produk PMO '.$pmoId.' tidak ada di daftar.', 'jobs' => []];
            }
            if (isset($seenPmo[$pmoId])) {
                return ['ok' => false, 'message' => 'Produk PMO '.$pmoId.' dipilih lebih dari sekali. Pakai satu aksi saja.', 'jobs' => []];
            }
            $taken = DB::table('product_variants')->where('ref_product_id', $pmoId)->first();
            if ($taken && ! $this->willUnlink((int) $taken->product_variant_id, $mappings)) {
                return ['ok' => false, 'message' => 'Produk PMO '.$pmoId.' sudah terhubung ke varian IPM #'.$taken->product_variant_id.'.', 'jobs' => []];
            }
            $seenPmo[$pmoId] = true;

            return null;
        };

        $skuFree = function (array $pmoRow) use (&$seenSku): ?array {
            foreach ($pmoRow['variants'] as $variant) {
                $sku = ReferenceMatcher::normalise((string) ($variant['sku'] ?? ''));
                if ($sku === '') {
                    continue;
                }
                if (isset($seenSku[$sku])) {
                    return [
                        'ok' => false,
                        'message' => 'SKU '.$variant['sku'].' dipilih lebih dari sekali dalam simpan ini.',
                        'jobs' => [],
                    ];
                }
                $skuTaken = DB::table('product_variants')
                    ->whereRaw('LOWER(TRIM(product_variant_sku)) = ?', [$sku])
                    ->when($this->localRows !== null, fn ($query) => $query->where('status', '<>', 0))
                    ->first();
                if ($skuTaken) {
                    return [
                        'ok' => false,
                        'message' => 'SKU '.$variant['sku'].' sudah dipakai varian IPM #'.$skuTaken->product_variant_id
                            .'. Hubungkan varian itu, jangan buat baru.',
                        'jobs' => [],
                    ];
                }
                $seenSku[$sku] = true;
            }

            return null;
        };

        foreach ($creates as $rawId) {
            $pmoId = trim((string) $rawId);
            if ($pmoId === '') {
                continue;
            }
            if ($err = $claim($pmoId)) {
                return $err;
            }

            $pmoRow = $pmoById[$pmoId];
            $unitId = $this->mappedUnitId($pmoRow, $unitByRef);
            if (is_array($unitId)) {
                return $unitId;
            }
            $categoryId = null;
            if ($categoryIds !== null) {
                $categoryId = filter_var($categoryIds[$pmoId] ?? null, FILTER_VALIDATE_INT);
                if (!$categoryId || !DB::table('categories')->where('category_id', $categoryId)->where('status', 1)->exists()) {
                    return ['ok' => false, 'message' => 'Pilih kategori IPM yang aktif untuk produk "'.$pmoRow['name'].'".', 'jobs' => []];
                }
            } elseif ($pmoRow['category'] === '') {
                return ['ok' => false, 'message' => 'Produk PMO "'.$pmoRow['name'].'" tidak punya kategori.', 'jobs' => []];
            }
            if ($err = $this->createBlockedByName($pmoId, $pmoRow['name'], $flow, $confirmed)) {
                return $err;
            }
            if ($err = $skuFree($pmoRow)) {
                return $err;
            }

            $jobs[] = [
                'action' => 'create',
                'pmo_product_id' => $pmoId,
                'product_name' => $pmoRow['name'],
                'category_name' => $pmoRow['category'],
                'category_id' => $categoryId,
                'default_unit_id' => $unitId,
                'status' => $pmoRow['is_active'] ? 1 : 0,
                'variants' => $pmoRow['variants'],
            ];
        }

        foreach ($attaches as $row) {
            if (! is_array($row)) {
                return ['ok' => false, 'message' => 'Data varian baru tidak valid.', 'jobs' => []];
            }
            $pmoId = trim((string) ($row['pmo_product_id'] ?? ''));
            $productId = (int) ($row['product_id'] ?? 0);
            if ($pmoId === '' && $productId <= 0) {
                continue;
            }
            if ($productId <= 0) {
                return ['ok' => false, 'message' => 'Pilih produk IPM untuk varian baru '.$pmoId.'.', 'jobs' => []];
            }
            if ($err = $claim($pmoId)) {
                return $err;
            }

            $product = DB::table('products')->where('product_id', $productId)->first(['product_id', 'product_name', 'unit_id', 'status']);
            if (! $product || (int) $product->status !== 1) {
                return ['ok' => false, 'message' => 'Produk IPM #'.$productId.' tidak aktif.', 'jobs' => []];
            }

            $pmoRow = $pmoById[$pmoId];
            $bucket = $flow['bucket'][$pmoId] ?? 'create';
            if ($bucket === 'linked' || $bucket === 'exact') {
                return ['ok' => false, 'message' => 'Produk PMO "'.$pmoRow['name'].'" sudah punya pasangan nama di IPM. Hubungkan varian itu, jangan tambah varian baru.', 'jobs' => []];
            }
            if ($bucket === 'review') {
                $locked = false;
                foreach ($flow['review'] as $reviewRow) {
                    if ((string) ($reviewRow['id'] ?? '') === $pmoId && ! empty($reviewRow['create_locked'])) {
                        $locked = true;
                    }
                }
                if ($locked || empty($confirmed[$pmoId])) {
                    return ['ok' => false, 'message' => 'Produk PMO "'.$pmoRow['name'].'" masih perlu dicek. Jangan tambah varian baru sebelum dipastikan tidak ada.', 'jobs' => []];
                }
            }
            if ($err = $skuFree($pmoRow)) {
                return $err;
            }

            $jobs[] = [
                'action' => 'attach',
                'pmo_product_id' => $pmoId,
                'product_id' => $productId,
                'product_name' => (string) $product->product_name,
                'unit_id' => (int) $product->unit_id,
                'pmo_product_name' => $pmoRow['name'],
                'status' => $pmoRow['is_active'] ? 1 : 0,
                'variants' => $pmoRow['variants'],
            ];
        }

        foreach ($groups as $group) {
            if (! is_array($group)) {
                return ['ok' => false, 'message' => 'Data kelompok tidak valid.', 'jobs' => []];
            }
            $ids = [];
            foreach ((array) ($group['pmo_product_ids'] ?? []) as $rawId) {
                $id = trim((string) $rawId);
                if ($id !== '' && ! in_array($id, $ids, true)) {
                    $ids[] = $id;
                }
            }
            if ($ids === []) {
                continue;
            }
            if (count($ids) < 2) {
                return ['ok' => false, 'message' => 'Kelompok minimal 2 produk PMO. Kalau cuma satu, buat sendiri.', 'jobs' => []];
            }

            $name = trim((string) ($group['name'] ?? ''));
            if ($name === '') {
                return ['ok' => false, 'message' => 'Nama produk kelompok wajib diisi.', 'jobs' => []];
            }

            $category = '';
            $unitId = null;
            $members = [];
            $anyActive = false;
            foreach ($ids as $pmoId) {
                if ($err = $claim($pmoId)) {
                    return $err;
                }
                $pmoRow = $pmoById[$pmoId];
                $mapped = $this->mappedUnitId($pmoRow, $unitByRef);
                if (is_array($mapped)) {
                    return $mapped;
                }
                if ($unitId !== null && $unitId !== $mapped) {
                    return ['ok' => false, 'message' => 'Satuan anggota kelompok berbeda. Batalkan pilihan kelompok dan buat produk secara terpisah.', 'jobs' => []];
                }
                $unitId = $mapped;
                if ($pmoRow['category'] === '') {
                    return ['ok' => false, 'message' => 'Produk PMO "'.$pmoRow['name'].'" tidak punya kategori.', 'jobs' => []];
                }
                if ($category === '') {
                    $category = $pmoRow['category'];
                }
                if ($err = $this->createBlockedByName($pmoId, $pmoRow['name'], $flow, $confirmed)) {
                    return $err;
                }
                if ($err = $skuFree($pmoRow)) {
                    return $err;
                }
                $anyActive = $anyActive || ! empty($pmoRow['is_active']);
                $members[] = [
                    'pmo_product_id' => $pmoId,
                    'product_name' => $pmoRow['name'],
                    'status' => $pmoRow['is_active'] ? 1 : 0,
                    'variants' => $pmoRow['variants'],
                ];
            }

            $jobs[] = [
                'action' => 'create_group',
                'product_name' => $name,
                'category_name' => $category,
                'default_unit_id' => $unitId,
                'status' => $anyActive ? 1 : 0,
                'members' => $members,
            ];
        }

        $writeConflict = $this->plannedWriteConflict($jobs);
        if ($writeConflict !== null) {
            return $writeConflict;
        }

        return ['ok' => true, 'jobs' => $jobs];
    }

    /**
     * @param  array<string, int>  $unitByRef
     * @return int|array{ok: false, message: string, jobs: array}
     */
    private function mappedUnitId(array $pmoRow, array $unitByRef): int|array
    {
        $refUnit = (string) ($pmoRow['default_unit_id'] ?? '');
        if ($refUnit === '' || ! isset($unitByRef[$refUnit])) {
            return [
                'ok' => false,
                'message' => 'Produk PMO "'.$pmoRow['name'].'" memakai satuan default '.$refUnit
                    .' yang belum terhubung di IPM.',
                'jobs' => [],
            ];
        }

        return $unitByRef[$refUnit];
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

    /** Varian lama boleh dilepas kalau ia sendiri sedang dipindah ke ref lain di simpan yang sama. */
    private function willReleaseVariant(int $variantId, string $pmoId, array $mappings): bool
    {
        if ($this->willUnlink($variantId, $mappings)) {
            return true;
        }
        foreach ($mappings as $row) {
            if ((int) ($row['from_variant_id'] ?? 0) !== $variantId) {
                continue;
            }
            $next = trim((string) ($row['pmo_product_id'] ?? ''));

            return $next !== '' && $next !== $pmoId;
        }

        return false;
    }

    /** @param  list<array{from_variant_id?: mixed, pmo_product_id?: mixed}>  $mappings */
    private function productRefMovesAway(int $productId, string $pmoId, array $mappings): bool
    {
        $variantIds = DB::table('product_variants')
            ->where('product_id', $productId)
            ->pluck('product_variant_id')
            ->map(static fn ($id) => (int) $id)
            ->all();
        foreach ($mappings as $row) {
            if (! in_array((int) ($row['from_variant_id'] ?? 0), $variantIds, true)) {
                continue;
            }
            if (filter_var($row['unlink'] ?? false, FILTER_VALIDATE_BOOLEAN)) {
                return true;
            }
            $next = trim((string) ($row['pmo_product_id'] ?? ''));
            if ($next !== '' && $next !== $pmoId) {
                return true;
            }
        }

        return false;
    }

    private function linkRef(int $variantId, string $pmoId, string $sku = '', array $inactiveDuplicateIds = []): void
    {
        $taken = DB::table('product_variants')
            ->where('ref_product_id', $pmoId)
            ->where('product_variant_id', '!=', $variantId)
            ->first();
        if ($taken) {
            throw new RuntimeException('ref_product_id '.$pmoId.' sudah dipakai varian #'.$taken->product_variant_id);
        }

        $update = [
            'ref_product_id' => $pmoId,
            'updated_at' => now(),
        ];
        // SKU PMO kosong: ref tetap ditulis, SKU IPM tidak dikosongkan.
        if ($sku !== '') {
            $skuTaken = DB::table('product_variants')
                ->whereRaw('LOWER(TRIM(product_variant_sku)) = ?', [ReferenceMatcher::normalise($sku)])
                ->where('product_variant_id', '!=', $variantId)
                ->whereNotIn('product_variant_id', $inactiveDuplicateIds)
                ->first(['product_variant_id']);
            if ($skuTaken) {
                throw new RuntimeException('SKU '.$sku.' sudah dipakai varian IPM #'.$skuTaken->product_variant_id.'.');
            }
            $update['product_variant_sku'] = mb_substr($sku, 0, 100);
        }

        DB::table('product_variants')->where('product_variant_id', $variantId)->update($update);
    }

    private function linkProductRef(int $productId, string $pmoId): void
    {
        $taken = DB::table('products')
            ->where('ref_product_id', $pmoId)
            ->where('product_id', '!=', $productId)
            ->first(['product_id']);
        if ($taken) {
            throw new RuntimeException('ref_product_id '.$pmoId.' sudah dipakai produk #'.$taken->product_id);
        }

        DB::table('products')->where('product_id', $productId)->update([
            'ref_product_id' => $pmoId,
            'updated_at' => now(),
        ]);
    }

    private function normalRef(mixed $ref): ?string
    {
        $value = trim((string) ($ref ?? ''));

        return $value !== '' && $value !== '0' ? $value : null;
    }

    /** @param  array<string, mixed>  $pmoRow */
    private function skuFromPmo(array $pmoRow, string $variantName): string
    {
        $want = $this->compactName($variantName);
        foreach ($pmoRow['variants'] ?? [] as $variant) {
            $sku = trim((string) ($variant['sku'] ?? ''));
            if ($sku !== '' && $this->compactName((string) ($variant['name'] ?? '')) === $want) {
                return $sku;
            }
        }
        $skus = $pmoRow['skus'] ?? [];

        return count($skus) === 1 ? trim((string) $skus[0]) : '';
    }

    /**
     * @param  list<array<string, mixed>>  $jobs
     * @return array{ok: false, message: string, jobs: array}|null
     */
    private function linkSkuConflict(array $jobs): ?array
    {
        $targetByVariant = [];
        foreach ($jobs as $job) {
            if (($job['action'] ?? '') !== 'link') {
                continue;
            }
            $sku = ReferenceMatcher::normalise((string) ($job['pmo_sku'] ?? ''));
            if ($sku === '') {
                continue;
            }
            $variantId = (int) $job['from_variant_id'];
            if (isset($targetByVariant[$sku]) && $targetByVariant[$sku] !== $variantId) {
                return [
                    'ok' => false,
                    'message' => 'SKU '.$job['pmo_sku'].' dipakai lebih dari satu pasangan dalam simpan ini.',
                    'jobs' => [],
                ];
            }
            $targetByVariant[$sku] = $variantId;
        }

        foreach ($jobs as $job) {
            if (($job['action'] ?? '') !== 'link') {
                continue;
            }
            $sku = ReferenceMatcher::normalise((string) ($job['pmo_sku'] ?? ''));
            if ($sku === '') {
                continue;
            }
            $variantId = (int) $job['from_variant_id'];
            $owner = DB::table('product_variants')
                ->whereRaw('LOWER(TRIM(product_variant_sku)) = ?', [$sku])
                ->where('product_variant_id', '!=', $variantId)
                ->whereNotIn('product_variant_id', $job['inactive_duplicate_ids'] ?? [])
                ->first(['product_variant_id', 'product_variant_sku']);
            if (! $owner) {
                continue;
            }
            $ownerId = (int) $owner->product_variant_id;
            $ownerNext = null;
            $ownerReleased = false;
            foreach ($jobs as $other) {
                if ((int) ($other['from_variant_id'] ?? 0) !== $ownerId) {
                    continue;
                }
                if (($other['action'] ?? '') === 'unlink') {
                    $ownerReleased = true;
                }
                if (($other['action'] ?? '') === 'link') {
                    $ownerNext = ReferenceMatcher::normalise((string) ($other['pmo_sku'] ?? ''));
                }
            }
            // Pemilik lama hanya boleh melepas SKU kalau variannya dilepas, atau dipindah ke SKU lain yang tidak kosong.
            $ownerMovesAway = $ownerReleased || ($ownerNext !== null && $ownerNext !== '' && $ownerNext !== $sku);
            if (! $ownerMovesAway) {
                return [
                    'ok' => false,
                    'message' => 'SKU '.$job['pmo_sku'].' sudah dipakai varian IPM #'.$ownerId.'. Simpan dibatalkan, tidak ada yang ditimpa.',
                    'jobs' => [],
                ];
            }
        }

        return null;
    }

    // Hanya pemilik aktif tunggal yang boleh mempertahankan SKU lama.
    // Duplikat nonaktif harus tetap di luar seluruh perubahan batch ini.
    private function markExistingInactiveDuplicates(array $jobs, array $ipmRows): array
    {
        $owners = [];
        foreach ($ipmRows as $product) {
            foreach ($product['variants'] as $variant) {
                $key = mb_strtolower(trim($variant['sku']));
                if ($key !== '') {
                    $owners[$key][$variant['variant_id']] = [
                        'active' => $product['status'] === 1 && $variant['status'] === 1,
                        'inactive' => $product['status'] === 0 || $variant['status'] === 0,
                    ];
                }
            }
        }
        $touched = array_flip(array_column($jobs, 'from_variant_id'));
        foreach ($jobs as $index => $job) {
            if ($job['action'] !== 'link') {
                continue;
            }
            $id = $job['from_variant_id'];
            $same = $owners[mb_strtolower(trim($job['pmo_sku']))] ?? [];
            if (empty($same[$id]['active']) || count($same) < 2) {
                continue;
            }
            unset($same[$id]);
            if (!in_array(false, array_column($same, 'inactive'), true) && !array_intersect_key($same, $touched)) {
                $jobs[$index]['inactive_duplicate_ids'] = array_keys($same);
            }
        }

        return $jobs;
    }

    private function unlinkRef(int $variantId): void
    {
        $variant = DB::table('product_variants')
            ->where('product_variant_id', $variantId)
            ->first(['product_id', 'ref_product_id']);
        DB::table('product_variants')->where('product_variant_id', $variantId)->update([
            'ref_product_id' => null,
            'updated_at' => now(),
        ]);
        if (! $variant || ! Schema::hasColumn('products', 'ref_product_id')) {
            return;
        }
        $oldRef = $this->normalRef($variant->ref_product_id ?? null);
        if ($oldRef === null) {
            return;
        }
        $stillHeld = DB::table('product_variants')
            ->where('product_id', $variant->product_id)
            ->where('ref_product_id', $oldRef)
            ->exists();
        if ($stillHeld) {
            return;
        }
        DB::table('products')
            ->where('product_id', $variant->product_id)
            ->where('ref_product_id', $oldRef)
            ->update([
                'ref_product_id' => null,
                'updated_at' => now(),
            ]);
    }

    /** SKU PMO yang masih nempel di varian yang baru dilepas dipindah ke varian tujuan. */
    private function freeSkuReleasedByUnlink(array $job, array $jobs): void
    {
        $sku = ReferenceMatcher::normalise((string) ($job['pmo_sku'] ?? ''));
        if ($sku === '') {
            return;
        }
        $owner = DB::table('product_variants')
            ->whereRaw('LOWER(TRIM(product_variant_sku)) = ?', [$sku])
            ->where('product_variant_id', '!=', (int) $job['from_variant_id'])
            ->first(['product_variant_id', 'product_variant_sku']);
        if (! $owner) {
            return;
        }
        $replacement = '';
        $released = false;
        foreach ($jobs as $other) {
            if ((int) ($other['from_variant_id'] ?? 0) !== (int) $owner->product_variant_id) {
                continue;
            }
            if (($other['action'] ?? '') === 'unlink') {
                $released = true;
                $replacement = trim((string) ($job['from_sku'] ?? ''));
                break;
            }
            $nextSku = trim((string) ($other['pmo_sku'] ?? ''));
            if (($other['action'] ?? '') === 'link' && $nextSku !== '' && ReferenceMatcher::normalise($nextSku) !== $sku) {
                $released = true;
                $replacement = $nextSku;
                break;
            }
        }
        if (! $released) {
            return;
        }
        DB::table('product_variants')->where('product_variant_id', $owner->product_variant_id)->update([
            'product_variant_sku' => $replacement !== '' ? mb_substr($replacement, 0, 100) : $owner->product_variant_sku,
            'updated_at' => now(),
        ]);
    }

    /**
     * Cek hasil akhir sebelum tulis: satu varian, satu ref PMO, dan satu SKU tidak boleh dobel.
     *
     * @param  list<array<string, mixed>>  $jobs
     * @return array{ok: false, message: string, jobs: array, pmo_ids: list<string>, variant_ids: list<int>, sku: ?string}|null
     */
    private function plannedWriteConflict(array $jobs): ?array
    {
        $variants = DB::table('product_variants')->get(['product_variant_id', 'product_variant_sku', 'ref_product_id', 'status']);
        $deletedVariants = [];
        $skuByVariant = [];
        $refByVariant = [];
        foreach ($variants as $variant) {
            $id = (int) $variant->product_variant_id;
            if ($this->localRows !== null && (int) $variant->status === 0) {
                $deletedVariants[$id] = true;
            }
            $skuByVariant[$id] = ReferenceMatcher::normalise((string) ($variant->product_variant_sku ?? ''));
            $refByVariant[$id] = $this->normalRef($variant->ref_product_id ?? null);
        }

        foreach ($jobs as $job) {
            if (($job['action'] ?? '') === 'unlink') {
                $refByVariant[(int) $job['from_variant_id']] = null;
            }
        }

        $originalSkus = $skuByVariant;
        $newSkus = [];
        $linkByVariant = [];
        foreach ($jobs as $job) {
            if (($job['action'] ?? '') === 'link') {
                $linkByVariant[(int) $job['from_variant_id']] = $job;
            }
        }

        foreach ($jobs as $job) {
            $action = (string) ($job['action'] ?? '');
            if ($action === 'link') {
                $variantId = (int) $job['from_variant_id'];
                $pmoId = (string) $job['pmo_product_id'];
                foreach ($refByVariant as $otherId => $held) {
                    if ($held !== $pmoId || (int) $otherId === $variantId) {
                        continue;
                    }
                    $otherLink = $linkByVariant[(int) $otherId] ?? null;
                    $otherMoves = $otherLink !== null && (string) ($otherLink['pmo_product_id'] ?? '') !== $pmoId;
                    if (! $otherMoves) {
                        return $this->writeConflict(
                            'Produk PMO '.$pmoId.' masih terhubung ke varian IPM #'.$otherId.'. Simpan dibatalkan.',
                            [$pmoId, (string) ($refByVariant[$otherId] ?? '')],
                            [$variantId, (int) $otherId]
                        );
                    }
                }
                $refByVariant[$variantId] = $pmoId;
                $sku = ReferenceMatcher::normalise((string) ($job['pmo_sku'] ?? ''));
                if ($sku === '') {
                    continue;
                }
                foreach ($skuByVariant as $otherId => $heldSku) {
                    if ((int) $otherId === $variantId || $heldSku !== $sku
                        || in_array($otherId, $job['inactive_duplicate_ids'] ?? [], true)) {
                        continue;
                    }
                    $otherLink = $linkByVariant[(int) $otherId] ?? null;
                    $next = $otherLink ? ReferenceMatcher::normalise((string) ($otherLink['pmo_sku'] ?? '')) : '';
                    $ownerUnlinked = ($refByVariant[$otherId] ?? null) === null;
                    $ownerMovesSku = $next !== '' && $next !== $sku;
                    if (! $ownerUnlinked && ! $ownerMovesSku) {
                        return $this->writeConflict(
                            'SKU '.$job['pmo_sku'].' sudah dipakai varian IPM #'.$otherId.'. Simpan dibatalkan, tidak ada yang ditimpa.',
                            [$pmoId, (string) ($refByVariant[$otherId] ?? '')],
                            [$variantId, (int) $otherId],
                            (string) $job['pmo_sku']
                        );
                    }
                    $skuByVariant[$otherId] = $ownerMovesSku ? $next : ReferenceMatcher::normalise((string) ($job['from_sku'] ?? ''));
                }
                $skuByVariant[$variantId] = $sku;
                continue;
            }

            $incoming = [];
            if ($action === 'create' || $action === 'attach') {
                $incoming[] = ['ref' => (string) ($job['pmo_product_id'] ?? ''), 'variants' => $job['variants'] ?? []];
            }
            if ($action === 'create_group') {
                foreach ($job['members'] ?? [] as $member) {
                    $incoming[] = ['ref' => (string) ($member['pmo_product_id'] ?? ''), 'variants' => $member['variants'] ?? []];
                }
            }
            foreach ($incoming as $item) {
                foreach ($refByVariant as $otherId => $held) {
                    if ($item['ref'] !== '' && $held === $item['ref']) {
                        return $this->writeConflict(
                            'Produk PMO '.$item['ref'].' sudah terhubung ke varian IPM #'.$otherId.'. Simpan dibatalkan.',
                            [$item['ref'], (string) ($held ?? '')],
                            [(int) $otherId]
                        );
                    }
                }
                foreach ($item['variants'] as $variant) {
                    $sku = ReferenceMatcher::normalise((string) ($variant['sku'] ?? ''));
                    if ($sku === '') {
                        continue;
                    }
                    $owners = array_keys($skuByVariant, $sku, true);
                    if ($action === 'create') {
                        $owners = array_filter($owners, static fn ($id) => !isset($deletedVariants[$id]) || isset($linkByVariant[$id]));
                    }
                    if (isset($newSkus[$sku]) || $owners !== []) {
                        return $this->writeConflict(
                            'SKU '.($variant['sku'] ?? $sku).' akan dobel kalau disimpan. Simpan dibatalkan.',
                            [$item['ref']],
                            [],
                            (string) ($variant['sku'] ?? $sku)
                        );
                    }
                    $newSkus[$sku] = true;
                }
            }
        }

        $seenSku = [];
        foreach ($skuByVariant as $variantId => $sku) {
            if ($sku === '') {
                continue;
            }
            if (isset($seenSku[$sku])) {
                $firstId = (int) $seenSku[$sku];
                // Duplikat lama di luar mapping ini tidak menghalangi penyimpanan.
                if ($originalSkus[$firstId] === $sku && $originalSkus[$variantId] === $sku
                    && ((! isset($linkByVariant[$firstId]) && ! isset($linkByVariant[$variantId]))
                        || in_array($firstId, $linkByVariant[$variantId]['inactive_duplicate_ids'] ?? [], true)
                        || in_array($variantId, $linkByVariant[$firstId]['inactive_duplicate_ids'] ?? [], true))) {
                    continue;
                }

                return $this->writeConflict(
                    'SKU '.$sku.' akan dipakai varian IPM #'.$firstId.' dan #'.$variantId.'. Simpan dibatalkan.',
                    [
                        (string) ($refByVariant[$firstId] ?? ''),
                        (string) ($refByVariant[$variantId] ?? ''),
                    ],
                    [$firstId, $variantId],
                    $sku
                );
            }
            $seenSku[$sku] = $variantId;
        }

        return null;
    }

    /**
     * @param  list<string>  $pmoIds
     * @param  list<int>  $variantIds
     * @return array{ok: false, message: string, jobs: array, pmo_ids: list<string>, variant_ids: list<int>, sku: ?string}
     */
    private function writeConflict(string $message, array $pmoIds, array $variantIds, ?string $sku = null): array
    {
        $pmoIds = array_values(array_unique(array_filter(array_map('strval', $pmoIds), static fn ($id) => $id !== '')));
        $variantIds = array_values(array_unique(array_filter(array_map('intval', $variantIds))));

        return [
            'ok' => false,
            'message' => $message,
            'jobs' => [],
            'pmo_ids' => $pmoIds,
            'variant_ids' => $variantIds,
            'sku' => $sku,
        ];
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
            'category_id' => $job['category_id'] ?? $this->ensureCategory((string) $job['category_name']),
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

    /** @param  array<string, mixed>  $job */
    private function attachVariant(array $job): void
    {
        $pmoId = (string) $job['pmo_product_id'];
        $taken = DB::table('product_variants')->where('ref_product_id', $pmoId)->first();
        if ($taken) {
            throw new RuntimeException('ref_product_id '.$pmoId.' sudah dipakai varian #'.$taken->product_variant_id);
        }

        $productId = (int) $job['product_id'];
        $product = DB::table('products')->where('product_id', $productId)->where('status', 1)->first();
        if (! $product) {
            throw new RuntimeException('Produk IPM #'.$productId.' tidak aktif.');
        }

        $user = Session::get('user');
        $now = now();
        $unitId = (int) ($product->unit_id ?: $job['unit_id']);
        $retail = null;
        if (Schema::hasColumn('product_variants', 'retail_unit')) {
            $retail = DB::table('product_variants')
                ->where('product_id', $productId)
                ->where('status', 1)
                ->whereNotNull('retail_unit')
                ->where('retail_unit', '>', 0)
                ->value('retail_unit');
        }

        $variants = $job['variants'] ?? [];
        if ($variants === []) {
            $variants = [['name' => $job['pmo_product_name'], 'sku' => '', 'barcode' => '']];
        }

        foreach ($variants as $variant) {
            $sku = trim((string) ($variant['sku'] ?? ''));
            $barcode = trim((string) ($variant['barcode'] ?? ''));
            $insert = [
                'product_id' => $productId,
                'ref_product_id' => $pmoId,
                'product_variant_name' => mb_substr((string) (($variant['name'] ?? '') ?: $job['pmo_product_name']), 0, 100),
                'product_variant_sku' => $sku !== '' ? mb_substr($sku, 0, 100) : null,
                'product_variant_barcode' => $barcode !== '' ? $barcode : (new ProductVariant())->generateBarcode(),
                'product_variant_price' => 0,
                'unit_id' => $unitId,
                'status' => (int) $job['status'] === 1 ? 1 : 0,
                'created_at' => $now,
                'updated_at' => $now,
                'created_by' => $user->staff_id ?? null,
            ];
            if ($retail) {
                $insert['retail_unit'] = (int) $retail;
            }
            $variantId = (int) DB::table('product_variants')->insertGetId($insert, 'product_variant_id');
            // Stok varian baru qty 0. Qty varian lama tidak diubah; roll-up tidak jalan karena qty 0.
            if ((int) $insert['status'] === 1) {
                $units = json_decode($product->product_unit ?? '[]', true) ?: [$unitId];
                $this->provisionVariantStock($productId, $variantId, $units, (int) $retail);
            }
        }
    }

    /** @param  array<string, mixed>  $job */
    private function insertGroup(array $job): void
    {
        $members = $job['members'] ?? [];
        if (count($members) < 2) {
            throw new RuntimeException('Kelompok minimal 2 produk PMO.');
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
        foreach ($members as $member) {
            $pmoId = (string) $member['pmo_product_id'];
            $taken = DB::table('product_variants')->where('ref_product_id', $pmoId)->first();
            if ($taken) {
                throw new RuntimeException('ref_product_id '.$pmoId.' sudah dipakai varian #'.$taken->product_variant_id);
            }
            $variants = $member['variants'] ?? [];
            if ($variants === []) {
                $variants = [['name' => $member['product_name'], 'sku' => '', 'barcode' => '']];
            }
            foreach ($variants as $variant) {
                $sku = trim((string) ($variant['sku'] ?? ''));
                $barcode = trim((string) ($variant['barcode'] ?? ''));
                $variantName = trim((string) ($member['product_name'] ?: ($variant['name'] ?? '')));
                DB::table('product_variants')->insert([
                    'product_id' => $productId,
                    'ref_product_id' => $pmoId,
                    'product_variant_name' => mb_substr($variantName !== '' ? $variantName : (string) $job['product_name'], 0, 100),
                    'product_variant_sku' => $sku !== '' ? mb_substr($sku, 0, 100) : null,
                    'product_variant_barcode' => $barcode !== '' ? $barcode : (new ProductVariant())->generateBarcode(),
                    'product_variant_price' => 0,
                    'unit_id' => $unitId,
                    'status' => (int) ($member['status'] ?? 0) === 1 ? 1 : 0,
                    'created_at' => $now,
                    'updated_at' => $now,
                    'created_by' => $user->staff_id ?? null,
                ]);
            }
        }

        (new ProductStock())->syncStock($productId);
    }

    private function provisionVariantStock(int $productId, int $variantId, array $mainUnits, int $retailUnit): void
    {
        $warehouses = Warehouse::query()->where('status', 1)
            ->with('type:id,is_main_warehouse')->get(['id', 'warehouse_type_id']);
        foreach ($warehouses as $warehouse) {
            $warehouseId = (int) $warehouse->id;
            $units = $warehouse->type?->is_main_warehouse ? $mainUnits : [$retailUnit];
            foreach ($units as $unitId) {
                $unitId = (int) $unitId;
                if ($unitId <= 0) {
                    continue;
                }
                $exists = DB::table('product_stocks')
                    ->where('warehouse_id', $warehouseId)
                    ->where('product_variant_id', $variantId)
                    ->where('unit_id', $unitId)
                    ->exists();
                if ($exists) {
                    continue;
                }
                (new ProductStock())->insertProductStock([
                    'product_id' => $productId,
                    'product_variant_id' => $variantId,
                    'unit_id' => $unitId,
                    'warehouse_id' => $warehouseId,
                    'ps_stock' => 0,
                    'ps_safety_stock' => 0,
                ]);
            }
        }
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
     * @return list<array<string, mixed>>
     */
    private function ipmRowsForMatch(): array
    {
        $variantsByProduct = $this->variantsByProduct();
        $hasProductRef = Schema::hasColumn('products', 'ref_product_id');
        $productCols = ['p.product_id', 'p.product_name', 'p.status'];
        if ($hasProductRef) {
            $productCols[] = 'p.ref_product_id';
        }
        $products = DB::table('products as p')
            ->orderBy('p.product_id')
            ->get($productCols);
        $rows = [];
        foreach ($products as $product) {
            $id = (int) $product->product_id;
            $productRef = $hasProductRef ? $this->normalRef($product->ref_product_id ?? null) : null;
            $variants = $variantsByProduct[$id] ?? [];
            foreach ($variants as $vi => $variant) {
                $variants[$vi]['product_ref'] = $productRef;
            }
            $rows[] = [
                'product_id' => $id,
                'product_name' => (string) $product->product_name,
                'status' => (int) $product->status,
                'product_ref' => $productRef,
                'variants' => $variants,
            ];
        }

        return $rows;
    }

    /**
     * Satu produk PMO masuk tepat satu ember: terhubung, nama sama, perlu dicek, atau buat baru.
     *
     * @param  list<array<string, mixed>>  $ipmRows
     * @param  list<array<string, mixed>>  $pmoRows
     * @return array{exact: list<array<string, mixed>>, review: list<array<string, mixed>>, create: list<array<string, mixed>>, groups: list<array<string, mixed>>, bucket: array<string, string>, suggest: array<int, string>, counts: array<string, int>}
     */
    private function classifyByName(array $ipmRows, array $pmoRows): array
    {
        $items = [];
        foreach ($ipmRows as $row) {
            $productRef = $this->normalRef($row['product_ref'] ?? null);
            foreach ($row['variants'] ?? [] as $variant) {
                $variantRef = $this->normalRef($variant['ref_product_id'] ?? null);
                $storedRef = $variantRef ?? $productRef ?? $this->normalRef($variant['product_ref'] ?? null);
                $items[] = [
                    'product_id' => (int) $row['product_id'],
                    'product_name' => (string) $row['product_name'],
                    'product_status' => (int) $row['status'],
                    'variant_id' => (int) ($variant['variant_id'] ?? 0),
                    'variant_name' => (string) ($variant['variant_name'] ?? ''),
                    'variant_status' => (int) ($variant['status'] ?? 0),
                    'sku' => (string) ($variant['sku'] ?? ''),
                    'stored_ref' => $storedRef,
                    'variant_ref' => $variantRef,
                    'keys' => $this->ipmNameKeys((string) $row['product_name'], (string) ($variant['variant_name'] ?? '')),
                ];
            }
        }

        $linkedRefs = [];
        foreach ($ipmRows as $row) {
            foreach ($row['variants'] ?? [] as $variant) {
                $ref = trim((string) ($variant['ref_product_id'] ?? ''));
                if ($ref !== '' && $ref !== '0') {
                    $linkedRefs[$ref] = true;
                }
            }
        }

        $exactHits = [];
        $reviewHits = [];
        $remapHits = [];
        $holders = [];
        foreach ($pmoRows as $pmo) {
            $pmoId = (string) $pmo['id'];
            $pmoKeys = $this->pmoNameKeys($pmo);
            $linkedPmo = ! empty($pmo['ipm_products']) || isset($linkedRefs[$pmoId]);
            foreach ($items as $ipm) {
                $stored = (string) ($ipm['stored_ref'] ?? '');
                $variantRef = (string) ($ipm['variant_ref'] ?? '');
                if ($stored !== '' && $stored === $pmoId) {
                    $holders[$pmoId][] = $ipm;
                    // Ref varian yang sudah id ini tidak dicek ulang. Ref produk saja tetap pasangan nama biasa.
                    if ($variantRef === $pmoId || $linkedPmo || ! $this->keysOverlap($pmoKeys, $ipm['keys'])) {
                        continue;
                    }
                    $exactHits[$pmoId][] = $ipm;
                    continue;
                }
                if ($this->keysOverlap($pmoKeys, $ipm['keys'])) {
                    if ($stored !== '') {
                        $ipm['remap'] = true;
                        $remapHits[$pmoId][] = $ipm;
                    } else {
                        $exactHits[$pmoId][] = $ipm;
                    }
                    continue;
                }
                // Nama mirip tetap masuk meski ref sudah terisi, supaya ref hasil sync otomatis bisa dicek.
                if ($this->namesNeedReview($pmo, $ipm)) {
                    if ($stored !== '') {
                        $ipm['remap'] = true;
                    }
                    $reviewHits[$pmoId][] = $ipm;
                }
            }
        }

        $exactVariantUse = [];
        foreach ([$exactHits, $remapHits] as $hitGroups) {
            foreach ($hitGroups as $hits) {
                if (count($hits) !== 1) {
                    continue;
                }
                $vid = $hits[0]['variant_id'];
                $exactVariantUse[$vid] = ($exactVariantUse[$vid] ?? 0) + 1;
            }
        }

        $skuOwners = [];
        foreach ($ipmRows as $row) {
            foreach ($row['variants'] ?? [] as $variant) {
                $key = $this->compactSku((string) ($variant['sku'] ?? ''));
                if ($key === '') {
                    continue;
                }
                $variantRef = $this->normalRef($variant['ref_product_id'] ?? null);
                $productRef = $this->normalRef($row['product_ref'] ?? null) ?? $this->normalRef($variant['product_ref'] ?? null);
                $skuOwners[$key][] = [
                    'product_id' => (int) $row['product_id'],
                    'product_name' => (string) $row['product_name'],
                    'product_status' => (int) $row['status'],
                    'variant_id' => (int) ($variant['variant_id'] ?? 0),
                    'variant_name' => (string) ($variant['variant_name'] ?? ''),
                    'variant_status' => (int) ($variant['status'] ?? 0),
                    'sku' => (string) ($variant['sku'] ?? ''),
                    'stored_ref' => $variantRef ?? $productRef,
                ];
            }
        }

        $exact = [];
        $review = [];
        $create = [];
        $bucket = [];
        $suggest = [];
        $linked = 0;

        foreach ($pmoRows as $pmo) {
            $pmoId = (string) $pmo['id'];
            $remap = $remapHits[$pmoId] ?? [];
            if (! empty($pmo['ipm_products']) || isset($linkedRefs[$pmoId])) {
                $bucket[$pmoId] = 'linked';
                $linked++;
                $currentVariants = array_values(array_filter($holders[$pmoId] ?? [], static fn ($holder) =>
                    (string) ($holder['variant_ref'] ?? '') === $pmoId));
                if ($this->localRows !== null) {
                    if (count($currentVariants) === 1 && ($pmo['decision'] ?? '') === 'synced'
                        && $currentVariants[0]['variant_id'] === $pmo['verified_variant_id']) {
                        continue;
                    }
                    $alternatives = array_merge($exactHits[$pmoId] ?? [], $remap, $reviewHits[$pmoId] ?? []);
                    $this->appendLinkedAudit($pmo, $alternatives,
                        $this->skuReviewHits($pmo, $skuOwners, $pmoId, $items), $currentVariants, $review);
                    $bucket[$pmoId] = 'review';
                    $linked--;
                    continue;
                }
                if (count($currentVariants) === 1) {
                    $current = $currentVariants[0];
                    $targetSku = $this->skuFromPmo($pmo, $current['variant_name']);
                    if ($targetSku !== '' && $current['sku'] === $targetSku
                        && (int) $current['product_status'] === 1 && (int) $current['variant_status'] === 1) {
                        continue;
                    }
                }
                $linkedExact = array_merge($exactHits[$pmoId] ?? [], $remap);
                $skuCands = $this->skuReviewHits($pmo, $skuOwners, $pmoId, $items);
                $this->appendRemapRows($pmo, $linkedExact, $exactVariantUse, $exact, $review, $skuCands);
                if (! $this->pmoInRows($exact, $pmoId, 'pmo_product_id')) {
                    $this->appendLinkedAudit(
                        $pmo,
                        $reviewHits[$pmoId] ?? [],
                        $skuCands,
                        $holders[$pmoId] ?? [],
                        $review
                    );
                }
                continue;
            }

            if ($this->localRows === null && $remap !== [] && ($exactHits[$pmoId] ?? []) === [] && ($reviewHits[$pmoId] ?? []) === []) {
                $skuCands = $this->skuReviewHits($pmo, $skuOwners, $pmoId, $items);
                $this->appendRemapRows($pmo, $remap, $exactVariantUse, $exact, $review, $skuCands);
                $bucket[$pmoId] = $this->pmoInRows($exact, $pmoId, 'pmo_product_id') ? 'exact' : 'review';
                continue;
            }
            if ($remap !== []) {
                $hits = array_merge($exactHits[$pmoId] ?? [], $remap);
                $exactHits[$pmoId] = $hits;
            }

            $hits = $exactHits[$pmoId] ?? [];
            $exactIds = [];
            foreach ($hits as $hit) {
                $exactIds[$hit['variant_id']] = true;
            }
            $similar = [];
            foreach ($reviewHits[$pmoId] ?? [] as $hit) {
                if (! isset($exactIds[$hit['variant_id']])) {
                    $similar[] = $hit;
                }
            }
            $activeExact = array_values(array_filter($hits, static fn ($h) => (int) $h['product_status'] === 1 && (int) $h['variant_status'] === 1));
            $remapInHits = false;
            foreach ($hits as $hit) {
                if (! empty($hit['remap'])) {
                    $remapInHits = true;
                    break;
                }
            }
            $skuCands = $this->skuReviewHits($pmo, $skuOwners, $pmoId, $items);
            $hitVariantId = (int) ($hits[0]['variant_id'] ?? 0);
            $skuElsewhere = false;
            foreach ($skuCands as $skuCand) {
                if ($skuCand['match'] === 'sku' && (int) $skuCand['variant_id'] !== $hitVariantId) {
                    $skuElsewhere = true;
                    break;
                }
            }
            $unique = ! $remapInHits
                && count($hits) === 1
                && count($activeExact) === 1
                && $hitVariantId > 0
                && ($exactVariantUse[$hitVariantId] ?? 0) === 1
                && ! $skuElsewhere;
            if ($unique) {
                $cand = $this->publicCandidate($hits[0], 'exact');
                $exact[] = $this->matchRow($pmo, [$cand], 'exact', true);
                $bucket[$pmoId] = 'exact';
                $suggest[$cand['variant_id']] = $pmoId;
                continue;
            }
            if ($hits !== [] || $similar !== []) {
                usort($hits, static fn ($a, $b) => strcasecmp($a['product_name'].$a['variant_name'], $b['product_name'].$b['variant_name']));
                usort($similar, static fn ($a, $b) => strcasecmp($a['product_name'].$a['variant_name'], $b['product_name'].$b['variant_name']));
                $cands = [];
                foreach ($hits as $hit) {
                    $cands[] = $this->publicCandidate($hit, 'exact');
                }
                foreach ($similar as $hit) {
                    $cands[] = $this->publicCandidate($hit, 'similar');
                }
                $beforeSku = count($cands);
                $cands = $this->mergeReviewCandidates($cands, $skuCands);
                $addedSku = count($cands) > $beforeSku;
                $similarRemap = false;
                foreach ($similar as $hit) {
                    if (! empty($hit['remap'])) {
                        $similarRemap = true;
                        break;
                    }
                }
                $locked = $hits !== [] || in_array('sku', array_column($skuCands, 'match'), true);
                if ($remapInHits || $similarRemap) {
                    $note = 'Nama mirip atau sama, tapi ref PMO yang sudah ada beda. Pastikan dulu sebelum dipetakan ulang.';
                } elseif ($hits !== [] && $similar !== []) {
                    $note = 'Ada nama yang sama dan nama yang mirip. Pilih yang benar. Jangan buat baru.';
                } elseif (count($hits) > 1) {
                    $note = 'Nama sama di lebih dari satu varian IPM. Pilih yang benar. Jangan buat baru.';
                } elseif ($hits !== []) {
                    $note = 'Nama sama, tapi belum bisa dihubungkan otomatis. Pilih varian yang benar. Jangan buat baru.';
                } else {
                    $note = 'Nama mirip, belum sama. Cek dulu sebelum dihubungkan atau dibuat baru.';
                }
                if ($addedSku) {
                    $note .= ' Ada juga kandidat dari SKU.';
                }
                $review[] = $this->reviewRow($pmo, $cands, $note, $locked);
                $bucket[$pmoId] = 'review';
                continue;
            }

            if ($skuCands !== []) {
                $skuRemap = false;
                $skuExact = false;
                foreach ($skuCands as $cand) {
                    if (! empty($cand['remap'])) {
                        $skuRemap = true;
                    }
                    if (($cand['match'] ?? '') === 'sku') {
                        $skuExact = true;
                    }
                }
                $note = $skuRemap
                    ? 'SKU sama atau mirip, tapi ref PMO yang sudah ada beda. Pastikan dulu sebelum dipetakan ulang.'
                    : ($skuExact
                        ? 'Nama tidak sama, tapi SKU sudah dipakai di IPM. Cek dulu. Jangan buat baru.'
                        : 'SKU mirip. Jika produknya berbeda, tandai Tidak ada.');
                $review[] = $this->reviewRow($pmo, $skuCands, $note, $skuExact);
                $bucket[$pmoId] = 'review';
                continue;
            }

            $create[] = [
                'id' => $pmoId,
                'name' => (string) $pmo['name'],
                'sku' => (string) (($pmo['sku'] ?? '') !== '' ? $pmo['sku'] : implode(', ', $pmo['skus'] ?? [])),
                'skus' => $pmo['skus'] ?? [],
                'category' => (string) ($pmo['category'] ?? ''),
                'unit' => (string) ($pmo['default_unit_name'] ?? ''),
                'is_active' => (int) ($pmo['is_active'] ?? 0),
                'note' => '',
                'stem' => $this->familyStem((string) $pmo['name']),
                'attach_candidates' => [],
                'group_key' => null,
            ];
            $bucket[$pmoId] = 'create';
        }

        $groups = $this->clusterUnmatched($create);
        $byKey = [];
        foreach ($groups as $group) {
            foreach ($group['member_ids'] as $id) {
                $byKey[$id] = $group['key'];
            }
        }
        foreach ($create as $i => $row) {
            $create[$i]['group_key'] = $byKey[$row['id']] ?? null;
        }

        usort($exact, static fn ($a, $b) => strcasecmp($a['pmo_name'], $b['pmo_name']));
        usort($review, static fn ($a, $b) => strcasecmp($a['name'], $b['name']));
        usort($create, static fn ($a, $b) => strcasecmp($a['name'], $b['name']));

        return [
            'exact' => $exact,
            'review' => $review,
            'create' => $create,
            'groups' => $groups,
            'bucket' => $bucket,
            'suggest' => $suggest,
            'counts' => [
                'linked' => $linked,
                'exact' => count($exact),
                'review' => count($review),
                'create' => count($create),
                'pmo' => count($pmoRows),
            ],
        ];
    }

    /** @param  array<string, mixed>  $flow  @param  array<string, true>  $confirmed */
    private function createBlockedByName(string $pmoId, string $pmoName, array $flow, array $confirmed): ?array
    {
        $bucket = $flow['bucket'][$pmoId] ?? 'create';
        if ($bucket === 'linked') {
            return ['ok' => false, 'message' => 'Produk PMO "'.$pmoName.'" sudah terhubung.', 'jobs' => []];
        }
        if ($bucket === 'exact') {
            return ['ok' => false, 'message' => 'Produk PMO "'.$pmoName.'" namanya sama dengan varian IPM. Hubungkan dulu, jangan buat baru.', 'jobs' => []];
        }
        if ($bucket === 'review') {
            foreach ($flow['review'] as $row) {
                if ((string) ($row['id'] ?? '') !== $pmoId) {
                    continue;
                }
                if (! empty($row['create_locked'])) {
                    return ['ok' => false, 'message' => 'Produk PMO "'.$pmoName.'" masih punya kandidat IPM yang sama. Hubungkan yang benar, jangan buat baru.', 'jobs' => []];
                }
            }
            if (empty($confirmed[$pmoId])) {
                return ['ok' => false, 'message' => 'Produk PMO "'.$pmoName.'" namanya mirip produk IPM. Cek dulu. Buat baru hanya setelah ditandai tidak ada.', 'jobs' => []];
            }
        }

        return null;
    }

    /**
     * @param  array<string, mixed>  $pmo
     * @param  list<array<string, mixed>>  $remap
     * @param  array<int, int>  $exactVariantUse
     * @param  list<array<string, mixed>>  $exact
     * @param  list<array<string, mixed>>  $review
     */
    private function appendRemapRows(array $pmo, array $remap, array $exactVariantUse, array &$exact, array &$review, array $skuCands = []): void
    {
        if ($remap === []) {
            return;
        }

        usort($remap, static fn ($a, $b) => strcasecmp($a['product_name'].$a['variant_name'], $b['product_name'].$b['variant_name']));
        $cands = [];
        $anyRemap = false;
        foreach ($remap as $hit) {
            $cands[] = $this->publicCandidate($hit, 'exact');
            $anyRemap = $anyRemap || ! empty($hit['remap']);
        }
        $beforeSku = count($cands);
        $cands = $this->mergeReviewCandidates($cands, $skuCands);
        $addedSku = count($cands) > $beforeSku;
        $note = $anyRemap
            ? 'Nama sama, tapi ref PMO yang sudah ada beda. Pastikan dulu sebelum dipetakan ulang.'
            : 'Nama sama, tapi produk PMO sudah terhubung ke varian lain. Pastikan dulu sebelum dipetakan ulang.';
        if ($addedSku) {
            $note .= ' Ada juga kandidat dari SKU.';
        }

        $single = count($remap) === 1
            && (int) $remap[0]['product_status'] === 1
            && (int) $remap[0]['variant_status'] === 1
            && ($exactVariantUse[$remap[0]['variant_id']] ?? 0) === 1
            && ! in_array('sku', array_column($cands, 'match'), true);
        if ($single) {
            $exact[] = $this->matchRow($pmo, [$cands[0]], 'exact', false);

            return;
        }

        $review[] = $this->reviewRow($pmo, $cands, $note, true);
    }

    /**
     * PMO yang sudah terhubung tetap dicek kalau ada kandidat mirip/SKU dengan ref lain.
     *
     * @param  array<string, mixed>  $pmo
     * @param  list<array<string, mixed>>  $similar
     * @param  list<array<string, mixed>>  $skuCands
     * @param  list<array<string, mixed>>  $holders
     * @param  list<array<string, mixed>>  $review
     */
    private function appendLinkedAudit(array $pmo, array $similar, array $skuCands, array $holders, array &$review): void
    {
        $pmoId = (string) $pmo['id'];
        $cands = [];
        $seen = [];
        foreach ($review as $i => $row) {
            if ((string) ($row['id'] ?? '') !== $pmoId) {
                continue;
            }
            foreach ($row['candidates'] ?? [] as $cand) {
                $seen[(int) $cand['variant_id']] = true;
                $cands[] = $cand;
            }
            $review[$i] = null;
        }
        $review = array_values(array_filter($review));

        foreach ($holders as $holder) {
            $vid = (int) $holder['variant_id'];
            if (isset($seen[$vid])) {
                continue;
            }
            $seen[$vid] = true;
            $cands[] = $this->publicCandidate($holder, 'current');
        }
        foreach (array_merge($similar, $skuCands) as $hit) {
            $vid = (int) ($hit['variant_id'] ?? 0);
            if ($vid < 1 || isset($seen[$vid])) {
                continue;
            }
            $seen[$vid] = true;
            $cands[] = isset($hit['match'])
                ? $hit
                : $this->publicCandidate($hit, 'similar');
        }

        $audit = $this->localRows !== null;
        foreach ($cands as $cand) {
            $targetSku = $this->skuFromPmo($pmo, (string) ($cand['variant_name'] ?? ''));
            if (($cand['match'] ?? '') !== 'current'
                || ($targetSku !== '' && $targetSku !== (string) ($cand['sku'] ?? ''))) {
                $audit = true;
                break;
            }
        }
        if (! $audit) {
            return;
        }

        usort($cands, static fn ($a, $b) => strcasecmp(($a['product_name'] ?? '').($a['variant_name'] ?? ''), ($b['product_name'] ?? '').($b['variant_name'] ?? '')));
        $row = $this->reviewRow(
            $pmo,
            $cands,
            'Sudah terhubung. Cek apakah ref-nya sudah benar sebelum dipetakan ulang.',
            true
        );
        $row['suggested_variant_id'] = null;
        $row['remap'] = true;
        $review[] = $row;
    }

    /**
     * @param  array<string, mixed>  $pmo
     * @param  array<string, list<array<string, mixed>>>  $skuOwners
     * @return list<array<string, mixed>>
     */
    private function skuReviewHits(array $pmo, array $skuOwners, string $pmoId, array $items = []): array
    {
        $cands = [];
        $seen = [];
        $pmoSkus = $pmo['skus'] ?? [];
        if ($pmoSkus === [] && trim((string) ($pmo['sku'] ?? '')) !== '') {
            $pmoSkus = [(string) $pmo['sku']];
        }
        $pool = $items;
        if ($pool === []) {
            foreach ($pmoSkus as $sku) {
                foreach ($skuOwners[$this->compactSku((string) $sku)] ?? [] as $owner) {
                    $pool[] = $owner;
                }
            }
        }
        foreach ($pool as $owner) {
            $vid = (int) ($owner['variant_id'] ?? 0);
            if ($vid < 1 || isset($seen[$vid])) {
                continue;
            }
            $kind = null;
            foreach ($pmoSkus as $sku) {
                $match = $this->skuMatchKind((string) $sku, (string) ($owner['sku'] ?? ''));
                if ($match === 'exact') {
                    $kind = 'exact';
                    break;
                }
                if ($match === 'similar') {
                    $kind = 'similar';
                }
            }
            if ($kind === null) {
                continue;
            }
            $stored = (string) ($owner['stored_ref'] ?? '');
            if ($stored === $pmoId) {
                continue;
            }
            $seen[$vid] = true;
            if ($stored !== '') {
                $owner['remap'] = true;
            }
            $cands[] = $this->publicCandidate($owner, $kind === 'exact' ? 'sku' : 'sku-similar');
        }

        return $cands;
    }

    /**
     * @param  list<array<string, mixed>>  $cands
     * @param  list<array<string, mixed>>  $extra
     * @return list<array<string, mixed>>
     */
    private function mergeReviewCandidates(array $cands, array $extra): array
    {
        $seen = [];
        foreach ($cands as $cand) {
            $seen[(int) ($cand['variant_id'] ?? 0)] = true;
        }
        foreach ($extra as $cand) {
            $vid = (int) ($cand['variant_id'] ?? 0);
            if ($vid < 1 || isset($seen[$vid])) {
                continue;
            }
            $seen[$vid] = true;
            $cands[] = $cand;
        }

        return $cands;
    }

    /** @param  list<array<string, mixed>>  $rows */
    private function pmoInRows(array $rows, string $pmoId, string $key): bool
    {
        foreach ($rows as $row) {
            if ((string) ($row[$key] ?? '') === $pmoId) {
                return true;
            }
        }

        return false;
    }

    /** @param  array<string, mixed>  $pmo  @param  list<array<string, mixed>>  $candidates */
    private function matchRow(array $pmo, array $candidates, string $kind, bool $unique): array
    {
        $pmoVariants = $pmo['variants'] ?? [];
        $remap = false;
        $currentRef = null;
        foreach ($candidates as $candidate) {
            if (! empty($candidate['remap'])) {
                $remap = true;
                $currentRef = $candidate['current_ref'] ?? $currentRef;
            }
        }

        return [
            'pmo_product_id' => (string) $pmo['id'],
            'pmo_name' => (string) $pmo['name'],
            'pmo_variant_name' => (string) (($pmoVariants[0]['name'] ?? '') ?: ''),
            'pmo_sku' => implode(', ', $pmo['skus'] ?? []),
            'match' => $kind,
            'unique' => $unique && ! $remap,
            'remap' => $remap,
            'current_ref' => $currentRef,
            'shared_ipm' => false,
            'suggested_product_id' => count($candidates) === 1 ? $candidates[0]['product_id'] : null,
            'suggested_variant_id' => count($candidates) === 1 ? $candidates[0]['variant_id'] : null,
            'candidates' => $candidates,
        ];
    }

    /** @param  array<string, mixed>  $pmo  @param  list<array<string, mixed>>  $candidates */
    private function reviewRow(array $pmo, array $candidates, string $note, bool $createLocked = false): array
    {
        foreach ($candidates as &$candidate) {
            $candidate['target_sku'] = $this->skuFromPmo($pmo, (string) ($candidate['variant_name'] ?? ''));
            $candidate['sku_match'] = $this->skuMatchKind(
                $candidate['target_sku'], (string) ($candidate['sku'] ?? '')
            );
        }
        unset($candidate);
        $remap = false;
        $allInactive = $candidates !== [];
        $onlyUnavailable = $this->localRows !== null && $candidates !== [];
        $reserved = false;
        $deletedSku = false;
        $skus = array_map([ReferenceMatcher::class, 'normalise'], $pmo['skus'] ?? []);
        foreach ($candidates as $candidate) {
            $ref = $this->normalRef($candidate['current_ref'] ?? null);
            if ($ref === (string) $pmo['id']) {
                $onlyUnavailable = false;
            }
            if ((int) $candidate['product_status'] === 1 && (int) $candidate['variant_status'] === 1) {
                $allInactive = false;
                if ($ref === null) {
                    $onlyUnavailable = false;
                }
            }
            $sku = ReferenceMatcher::normalise((string) ($candidate['sku'] ?? ''));
            if ($sku !== '' && in_array($sku, $skus, true)) {
                if ($this->localRows !== null && (int) $candidate['variant_status'] === 0) {
                    $deletedSku = true;
                } else {
                    $reserved = true;
                }
            }
            if ($ref === (string) $pmo['id']) {
                $reserved = true;
            }
            if (! empty($candidate['remap']) || ($candidate['match'] ?? '') === 'current') {
                $remap = true;
            }
        }
        $allowAbsent = $allInactive || $onlyUnavailable;
        if ($allowAbsent) {
            $note = $allInactive
                ? 'Semua kandidat IPM nonaktif. Pilih Tidak ada untuk meneruskan ke tahap 3.'
                : 'Semua kandidat aktif sudah terhubung ke ref PMO lain. Pilih Tidak ada jika tidak ada yang cocok.';
            if ($reserved) {
                $note .= ' SKU atau ref masih dipakai. Selesaikan benturan sebelum membuat produk baru.';
            }
        }

        return [
            'id' => (string) $pmo['id'],
            'name' => (string) $pmo['name'],
            'sku' => (string) (($pmo['sku'] ?? '') !== '' ? $pmo['sku'] : implode(', ', $pmo['skus'] ?? [])),
            'category' => (string) ($pmo['category'] ?? ''),
            'unit' => (string) ($pmo['default_unit_name'] ?? ''),
            'is_active' => (int) ($pmo['is_active'] ?? 0),
            'note' => $note,
            'create_locked' => $createLocked && ! $allowAbsent,
            'inactive_candidates_only' => $allInactive,
            'inactive_conflict' => $allowAbsent && $reserved,
            'reusable_sku' => $deletedSku && !$reserved,
            'remap' => $remap,
            'suggested_variant_id' => $remap || $allInactive ? null : $this->suggestReviewVariant($pmo, $candidates),
            'candidates' => $candidates,
        ];
    }

    /** @param  array<string, mixed>  $pmo  @param  list<array<string, mixed>>  $candidates */
    private function suggestReviewVariant(array $pmo, array $candidates): ?int
    {
        $pmoSkus = $pmo['skus'] ?? [];
        if ($pmoSkus === [] && trim((string) ($pmo['sku'] ?? '')) !== '') {
            $pmoSkus = [(string) $pmo['sku']];
        }
        $exact = [];
        $similar = [];
        foreach ($candidates as $candidate) {
            $kind = null;
            foreach ($pmoSkus as $sku) {
                $match = $this->skuMatchKind((string) $sku, (string) ($candidate['sku'] ?? ''));
                if ($match === 'exact') {
                    $kind = 'exact';
                    break;
                }
                if ($match === 'similar') {
                    $kind = 'similar';
                }
            }
            $variantId = (int) ($candidate['variant_id'] ?? 0);
            if ($variantId < 1 || $kind === null) {
                continue;
            }
            if ($kind === 'exact') {
                $exact[$variantId] = true;
            } else {
                $similar[$variantId] = true;
            }
        }
        if (count($exact) === 1) {
            return (int) array_key_first($exact);
        }
        if ($exact !== []) {
            return null;
        }

        return count($similar) === 1 ? (int) array_key_first($similar) : null;
    }

    /** @param  array<string, mixed>  $ipm */
    private function publicCandidate(array $ipm, string $kind): array
    {
        return [
            'product_id' => $ipm['product_id'],
            'product_name' => $ipm['product_name'],
            'product_status' => $ipm['product_status'],
            'variant_id' => $ipm['variant_id'],
            'variant_name' => $ipm['variant_name'],
            'variant_status' => $ipm['variant_status'],
            'sku' => $ipm['sku'],
            'match' => $kind,
            'current_ref' => $ipm['stored_ref'] ?? null,
            'variant_ref' => $ipm['variant_ref'] ?? null,
            'remap' => ! empty($ipm['remap']),
        ];
    }

    /** @return list<string> */
    private function ipmNameKeys(string $productName, string $variantName): array
    {
        $product = $this->compactName($productName);
        $variant = $this->compactName($variantName);
        $keys = [];
        if ($product !== '' && ($variant === '' || $variant === $product)) {
            $keys[] = $product;
        } elseif ($product !== '' && $variant !== '') {
            $keys[] = $this->compactName($productName.' '.$variantName);
            if (str_starts_with($variant, $product)) {
                $keys[] = $variant;
            }
        } elseif ($variant !== '') {
            $keys[] = $variant;
        }

        return array_values(array_unique(array_filter($keys)));
    }

    /** @param  array<string, mixed>  $pmo  @return list<string> */
    private function pmoNameKeys(array $pmo): array
    {
        $name = (string) ($pmo['name'] ?? '');
        $keys = [$this->compactName($name)];
        foreach ($pmo['variants'] ?? [] as $variant) {
            $variantName = trim((string) ($variant['name'] ?? ''));
            if ($variantName === '' || $this->compactName($variantName) === $this->compactName($name)) {
                continue;
            }
            $keys[] = $this->compactName($name.' '.$variantName);
            if (str_starts_with($this->compactName($variantName), $this->compactName($name))) {
                $keys[] = $this->compactName($variantName);
            }
        }

        return array_values(array_unique(array_filter($keys)));
    }

    /** @param  list<string>  $left  @param  list<string>  $right */
    private function keysOverlap(array $left, array $right): bool
    {
        return array_intersect($left, $right) !== [];
    }

    /** @param  array<string, mixed>  $pmo  @param  array<string, mixed>  $ipm */
    private function namesNeedReview(array $pmo, array $ipm): bool
    {
        $pmoName = (string) $pmo['name'];
        $combined = trim($ipm['product_name'].' '.$ipm['variant_name']);
        if ($this->sizesDisagree($pmoName, $combined) || $this->sizesDisagree($pmoName, (string) $ipm['product_name'])) {
            return false;
        }
        $pmoKey = $this->compactName($pmoName);
        foreach ($ipm['keys'] as $key) {
            if ($key === '' || $pmoKey === '') {
                continue;
            }
            $short = min(strlen($key), strlen($pmoKey));
            $long = max(strlen($key), strlen($pmoKey));
            if ($short >= 10 && $long - $short <= 8 && (str_contains($pmoKey, $key) || str_contains($key, $pmoKey))) {
                return true;
            }
            if ($short >= 12 && levenshtein(substr($pmoKey, 0, 255), substr($key, 0, 255)) <= 2) {
                return true;
            }
        }

        $pmoStem = $this->familyStem($pmoName);
        $ipmStem = $this->familyStem($combined !== '' ? $combined : (string) $ipm['product_name']);
        if ($pmoStem === '' || $ipmStem === '' || $pmoStem !== $ipmStem) {
            return false;
        }
        if (str_starts_with($pmoStem, 'bonus ') !== str_starts_with($ipmStem, 'bonus ')) {
            return false;
        }

        return count($this->stemTokens($pmoStem)) >= 2;
    }

    /** Ukuran beda berarti produk beda, termasuk 4x5 lawan 20 liter. */
    private function sizesDisagree(string $left, string $right): bool
    {
        if ($this->sizeConflict($left, $right)) {
            return true;
        }
        $a = $this->sizeKeys($left);
        $b = $this->sizeKeys($right);

        return $a !== [] && $b !== [] && array_intersect($a, $b) === [];
    }

    private function compactName(string $name): string
    {
        $s = mb_strtolower(trim($name));
        $s = strtr($s, ['×' => 'x', '*' => 'x', ',' => '.']);
        $s = preg_replace('/\s+/u', ' ', $s) ?? $s;
        $s = preg_replace('/\s*x\s*/u', 'x', $s) ?? $s;
        $s = preg_replace('/(\d)\s*(ml|liter|ltr|kg)\b/u', '$1$2', $s) ?? $s;
        $s = preg_replace('/\b(liter|ltr)\b/u', 'l', $s) ?? $s;

        return preg_replace('/\s+/u', '', $s) ?? $s;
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
            $attach = $this->attachCandidates($ipmRows, $pmo);
            $note = $this->unmatchedNote($ipmRows, $pmo);
            if ($note === '' && $attach !== []) {
                $note = 'Nama atau SKU mirip produk IPM. Bisa ditambah sebagai varian.';
            }
            $stem = $this->familyStem((string) $pmo['name']);
            $out[] = [
                'id' => (string) $pmo['id'],
                'name' => (string) $pmo['name'],
                'sku' => (string) (($pmo['sku'] ?? '') !== '' ? $pmo['sku'] : implode(', ', $pmo['skus'] ?? [])),
                'skus' => $pmo['skus'] ?? [],
                'category' => (string) ($pmo['category'] ?? ''),
                'unit' => (string) ($pmo['default_unit_name'] ?? ''),
                'is_active' => (int) ($pmo['is_active'] ?? 0),
                'note' => $note,
                'stem' => $stem,
                'attach_candidates' => $attach,
                'group_key' => null,
            ];
        }

        $groups = $this->clusterUnmatched($out);
        $byKey = [];
        foreach ($groups as $group) {
            foreach ($group['member_ids'] as $id) {
                $byKey[$id] = $group['key'];
            }
        }
        foreach ($out as $i => $row) {
            $out[$i]['group_key'] = $byKey[$row['id']] ?? null;
        }

        usort($out, static fn ($a, $b) => strcasecmp($a['name'], $b['name']));

        return ['rows' => $out, 'groups' => $groups];
    }

    /**
     * Produk IPM aktif yang namanya atau keluarga SKU-nya mirip. Tidak menulis DB.
     *
     * @param  list<array<string, mixed>>  $ipmRows
     * @param  array<string, mixed>  $pmo
     * @return list<array{product_id: int, product_name: string, score: int, reason: string}>
     */
    private function attachCandidates(array $ipmRows, array $pmo): array
    {
        $pmoName = (string) $pmo['name'];
        $pmoStem = $this->familyStem($pmoName);
        $pmoTokens = $this->stemTokens($pmoStem);
        $pmoFamilies = [];
        foreach ($pmo['skus'] ?? [] as $sku) {
            $family = $this->skuFamily((string) $sku);
            if ($family !== '') {
                $pmoFamilies[$family] = true;
            }
        }

        $hits = [];
        foreach ($ipmRows as $product) {
            if ((int) $product['status'] !== 1) {
                continue;
            }
            $ipmName = (string) $product['product_name'];
            $ipmStem = $this->familyStem($ipmName);
            if ($this->sizeConflict($pmoName, $ipmName)) {
                continue;
            }
            // Barang bonus jangan nempel ke produk jual yang namanya mirip.
            if (str_starts_with($pmoStem, 'bonus ') !== str_starts_with($ipmStem, 'bonus ')) {
                continue;
            }
            $ipmTokens = $this->stemTokens($ipmStem);
            $score = 0;
            $reason = '';
            if ($pmoStem !== '' && $ipmStem !== '' && $pmoStem === $ipmStem && count($ipmTokens) >= 2) {
                $score = 100;
                $reason = 'nama sama';
            } elseif (count($ipmTokens) >= 2 && strlen($ipmStem) >= 8 && $this->tokensSubset($ipmTokens, $pmoTokens)) {
                $score = 92;
                $reason = 'nama mirip';
            } else {
                $skuHit = false;
                foreach ($product['variants'] ?? [] as $variant) {
                    $family = $this->skuFamily((string) ($variant['sku'] ?? ''));
                    if ($family !== '' && isset($pmoFamilies[$family])) {
                        $skuHit = true;
                        break;
                    }
                }
                $shared = array_intersect($ipmTokens, $pmoTokens);
                if ($skuHit && ($shared !== [] || strlen((string) array_key_first($pmoFamilies)) >= 4)) {
                    $score = 88;
                    $reason = 'SKU mirip';
                }
            }
            if ($score < 70) {
                continue;
            }
            $hits[] = [
                'product_id' => (int) $product['product_id'],
                'product_name' => $ipmName,
                'score' => $score,
                'reason' => $reason,
                'tokens' => count($ipmTokens),
            ];
        }

        $named = array_values(array_filter($hits, static fn ($h) => $h['score'] >= 92));
        if ($named !== []) {
            $hits = $named;
        }
        $bestTokens = 0;
        foreach ($hits as $hit) {
            $bestTokens = max($bestTokens, (int) $hit['tokens']);
        }
        $hits = array_values(array_filter($hits, static fn ($h) => (int) $h['tokens'] === $bestTokens));
        foreach ($hits as $i => $hit) {
            unset($hits[$i]['tokens']);
        }
        $hits = array_values($hits);

        usort($hits, static function ($a, $b) {
            if ($a['score'] !== $b['score']) {
                return $b['score'] <=> $a['score'];
            }

            return strcasecmp($a['product_name'], $b['product_name']);
        });

        return array_slice($hits, 0, 6);
    }

    /**
     * Kelompok PMO tanpa induk IPM yang batangnya sama.
     *
     * @param  list<array<string, mixed>>  $rows
     * @return list<array{key: string, label: string, member_ids: list<string>, names: list<string>}>
     */
    private function clusterUnmatched(array $rows): array
    {
        $buckets = [];
        foreach ($rows as $row) {
            if (! empty($row['attach_candidates'])) {
                continue;
            }
            $stem = (string) ($row['stem'] ?? '');
            if ($this->stemTokenCount($stem) < 2 || strlen($stem) < 8) {
                continue;
            }
            $buckets[$stem][] = $row;
        }

        $groups = [];
        foreach ($buckets as $stem => $members) {
            if (count($members) < 2) {
                continue;
            }
            usort($members, static fn ($a, $b) => strcasecmp($a['name'], $b['name']));
            $groups[] = [
                'key' => $stem,
                'label' => $this->suggestedGroupName($members),
                'member_ids' => array_map(static fn ($m) => (string) $m['id'], $members),
                'names' => array_map(static fn ($m) => (string) $m['name'], $members),
            ];
        }
        usort($groups, static fn ($a, $b) => strcasecmp($a['label'], $b['label']));

        return $groups;
    }

    /** @param  list<array<string, mixed>>  $members */
    private function suggestedGroupName(array $members): string
    {
        $best = (string) ($members[0]['name'] ?? '');
        foreach ($members as $member) {
            $name = (string) $member['name'];
            if (mb_strlen($name) < mb_strlen($best)) {
                $best = $name;
            }
        }
        $stripped = $this->stripSizeTokens($best);

        return $stripped !== '' ? $stripped : $best;
    }

    private function familyStem(string $name): string
    {
        $s = mb_strtolower($this->stripSizeTokens($name));
        $s = preg_replace('/[^a-z0-9]+/u', ' ', $s) ?? $s;

        return trim(preg_replace('/\s+/', ' ', $s) ?? $s);
    }

    private function stripSizeTokens(string $name): string
    {
        $s = trim($name);
        $s = str_replace(['×', '✕', 'X'], ['x', 'x', 'x'], $s);
        // Angka model (SAE 40, bearing 6201) tetap identitas. Yang dibuang hanya ukuran kemasan.
        $s = preg_replace('/\d+(?:[.,]\d+)?\s*x\s*\d+(?:[.,]\d+)?(?:\s*(?:ml|ltr|lt|liter|l|kg|gr|g|cc|yard))?/iu', ' ', $s) ?? $s;
        $s = preg_replace('/\d+(?:[.,]\d+)?\s*(?:ml|ltr|lt|liter|l|kg|gr|gram|g|cc)\b/iu', ' ', $s) ?? $s;

        return trim(preg_replace('/\s+/', ' ', $s) ?? $s);
    }

    private function stemTokenCount(string $stem): int
    {
        return count($this->stemTokens($stem));
    }

    /** @return list<string> */
    private function stemTokens(string $stem): array
    {
        if ($stem === '') {
            return [];
        }

        return array_values(array_filter(preg_split('/\s+/', $stem) ?: []));
    }

    /** @param  list<string>  $need @param  list<string>  $have */
    private function tokensSubset(array $need, array $have): bool
    {
        foreach ($need as $token) {
            if (! in_array($token, $have, true)) {
                return false;
            }
        }

        return $need !== [];
    }

    private function sizeConflict(string $left, string $right): bool
    {
        $a = $this->sizeKeys($left);
        $b = $this->sizeKeys($right);
        $packA = array_values(array_filter($a, static fn ($k) => str_contains($k, 'x')));
        $packB = array_values(array_filter($b, static fn ($k) => str_contains($k, 'x')));
        // 30x300 dan 6x300 sama-sama 300ml; yang membedakan adalah isi kemasan.
        if ($packA !== [] && $packB !== []) {
            return array_intersect($packA, $packB) === [];
        }
        $unitA = array_values(array_diff($a, $packA));
        $unitB = array_values(array_diff($b, $packB));
        if ($unitA === [] || $unitB === []) {
            return false;
        }

        return array_intersect($unitA, $unitB) === [];
    }

    /** @return list<string> */
    private function sizeKeys(string $name): array
    {
        $s = mb_strtolower(str_replace(['×', '✕', 'X'], 'x', $name));
        $keys = [];
        if (preg_match_all('/(\d+(?:[.,]\d+)?)\s*x\s*(\d+(?:[.,]\d+)?)/u', $s, $packs, PREG_SET_ORDER)) {
            foreach ($packs as $hit) {
                $keys[] = str_replace(',', '.', $hit[1]).'x'.str_replace(',', '.', $hit[2]);
            }
        }
        if (preg_match_all('/(\d+(?:[.,]\d+)?)\s*(ml|ltr|lt|liter|l|kg|gr|gram|g)\b/u', $s, $units, PREG_SET_ORDER)) {
            foreach ($units as $hit) {
                $unit = $hit[2];
                if (in_array($unit, ['ltr', 'lt', 'liter'], true)) {
                    $unit = 'l';
                }
                if ($unit === 'gram' || $unit === 'gr') {
                    $unit = 'g';
                }
                $keys[] = str_replace(',', '.', $hit[1]).$unit;
            }
        }
        $keys = array_values(array_unique($keys));
        sort($keys);

        return $keys;
    }

    private function skuFamily(string $sku): string
    {
        $c = $this->compactSku($sku);
        if ($c === '') {
            return '';
        }
        $c = preg_replace('/(ml|ltr|liter|lt|kg|gr|gram|g|l)$/u', '', $c) ?? $c;
        $c = preg_replace('/\d+$/u', '', $c) ?? $c;
        $c = preg_replace('/(ml|ltr|liter|lt|kg|gr|gram|g)$/u', '', $c) ?? $c;

        return strlen($c) >= 3 ? $c : '';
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
            return 'similar';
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
        return $this->localRows === null ? $this->fetchCatalog() : ['rows' => $this->localRows, 'error' => null];
    }

    public function fetchCatalog(bool $all = false): array
    {
        try {
            $rows = PmoApi::getProducts($all ? ['status' => 'all'] : [])->rows;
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
                if ($all) {
                    return ['rows' => [], 'error' => 'Data PMO tidak lengkap. Periksa ID dan nama produk.'];
                }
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
            if ($variants === [] && !empty($row['sku'])) {
                $variants[] = ['name' => $name, 'sku' => trim((string) $row['sku']), 'barcode' => ''];
            }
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

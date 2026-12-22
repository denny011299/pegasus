<?php

namespace App\Support\DevManualSync;

use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;
use App\Synchronization\Support\ReferenceMatcher;
use RuntimeException;

class ManualProductCatalog
{
    private const TABLE = 'manual_pmo_products';

    public function refresh(ProductManualService $service): array
    {
        return Cache::lock('manual-pmo-product-refresh', 180)->block(10, function () use ($service) {
            $result = $service->fetchCatalog(true);
            if ($result['error'] || !$result['rows']) {
                throw new RuntimeException($result['error'] ?: 'Katalog PMO kosong.');
            }

            return $this->store($result['rows']);
        });
    }

    public function store(array $rows): array
    {
        if (!$rows || count(array_unique(array_column($rows, 'id'))) !== count($rows)) {
            throw new RuntimeException('Katalog PMO kosong atau ID produk ganda.');
        }

        return DB::transaction(function () use ($rows) {
            $old = DB::table(self::TABLE)->lockForUpdate()->get()->keyBy('pmo_id');
            $new = $changed = $inactive = 0;
            $newNames = [];
            $variants = $this->variants(false);
            $holders = $variants->groupBy('ref');
            $skuCounts = $variants->countBy(fn ($v) => mb_strtolower(trim((string) $v->sku)));
            $now = now();
            $batch = [];
            foreach ($rows as $row) {
                $previous = $old->get($row['id']);
                $same = $previous && $previous->present &&
                    $this->identity(json_decode($previous->payload, true)) == $this->identity($row);
                if (!$previous && $row['is_active']) {
                    $new++;
                    $newNames[] = $row['name'];
                } elseif ($previous && !$same && $row['is_active']) {
                    $changed++;
                }
                if (!$row['is_active']) {
                    $inactive++;
                }
                $entry = [
                    'pmo_id' => $row['id'], 'payload' => json_encode($row, JSON_THROW_ON_ERROR),
                    'present' => true, 'fetched_at' => $now,
                    'decision' => $same ? $previous->decision : 'pending',
                    'variant_id' => $same ? $previous->variant_id : null,
                    'variant_signature' => $same ? $previous->variant_signature : null,
                    'confirmed_by' => $same ? $previous->confirmed_by : null,
                    'confirmed_at' => $same ? $previous->confirmed_at : null,
                ];
                // Adopsi hubungan lama hanya jika ref, nama lengkap dan SKU konsisten.
                $owners = $holders->get($row['id'], collect());
                if ($row['is_active'] && $entry['decision'] === 'pending' && $owners->count() === 1) {
                    $owner = $owners->first();
                    if ($owner->status == 1 && $owner->product_status == 1 && $row['sku'] !== ''
                        && $owner->sku === $row['sku'] && $skuCounts[mb_strtolower(trim($row['sku']))] === 1
                        && $this->sameIdentity($row['name'], $owner)) {
                        $entry['decision'] = 'synced';
                        $entry['variant_id'] = $owner->id;
                        $entry['variant_signature'] = hash('sha256', json_encode($owner));
                    }
                }
                $batch[] = $entry;
            }
            DB::table(self::TABLE)->where('present', true)->update(['present' => false]);
            foreach (array_chunk($batch, 200) as $chunk) {
                DB::table(self::TABLE)->upsert($chunk, ['pmo_id']);
            }

            return compact('new', 'changed', 'inactive', 'newNames') + ['total' => count($rows)];
        });
    }

    private function sameIdentity(string $name, object $variant): bool
    {
        $normalize = static function (string $text): string {
            $text = strtr(mb_strtolower($text), ['×' => 'x', '*' => 'x', ',' => '.']);
            return preg_replace('/\s+/u', '', $text);
        };
        $product = $normalize($variant->product_name);
        $label = $normalize((string) $variant->product_variant_name);
        $target = $normalize($name);
        if (str_starts_with($label, $product)) {
            return $target === $label;
        }
        // Warna kadang berada setelah ukuran di PMO.
        return $target === $product.$label ||
            (preg_match('/^(.*)\s+(yellow|merah|putih|biru|hitam|hijau|kuning)$/iu', $variant->product_name, $parts)
                && $target === $normalize($parts[1]).$label.$normalize($parts[2]));
    }

    private function identity(array $row): array
    {
        unset($row['default_unit_name']);
        return $row;
    }

    private function variants(bool $lock)
    {
        $query = DB::table('product_variants as v')->join('products as p', 'p.product_id', '=', 'v.product_id')
            ->orderBy('v.product_variant_id')
            ->select('v.product_variant_id as id', 'v.product_variant_name', 'v.product_variant_sku as sku',
                'v.ref_product_id as ref', 'v.status', 'p.product_id', 'p.product_name', 'p.status as product_status', 'p.ref_product_id');
        return ($lock ? $query->lockForUpdate() : $query)->get();
    }

    private function snapshot(bool $lock = false): array
    {
        $query = DB::table(self::TABLE)->where('present', true)->orderBy('pmo_id');
        $records = ($lock ? $query->lockForUpdate() : $query)->get();
        if ($records->isEmpty()) {
            throw new RuntimeException('Ambil produk PMO terlebih dahulu.');
        }
        $variants = $this->variants($lock);
        $holders = $variants->groupBy('ref');
        $rows = [];
        $absent = [];
        foreach ($records as $record) {
            $row = json_decode($record->payload, true, 512, JSON_THROW_ON_ERROR);
            if (!$row['is_active']) {
                continue;
            }
            $owners = $holders->get($record->pmo_id, collect());
            $variant = $owners->count() === 1 ? $owners->first() : null;
            $verified = $variant && $record->decision === 'synced'
                && (int) $record->variant_id === (int) $variant->id
                && $record->variant_signature === hash('sha256', json_encode($variant));
            if ($record->decision === 'absent') {
                $absent[$record->pmo_id] = true;
            }
            $row['decision'] = $verified ? 'synced' : 'pending';
            $row['verified_variant_id'] = $verified ? (int) $variant->id : null;
            $rows[] = $row;
        }
        $version = hash('sha256', json_encode([$rows, $absent, $variants], JSON_THROW_ON_ERROR));
        return compact('rows', 'absent', 'version') + ['fetched_at' => $records->first()->fetched_at];
    }

    public function catalog(): array
    {
        $snapshot = $this->snapshot();
        $data = (new ProductManualService($snapshot['rows']))->catalog();
        $data['unmatched_groups'] = [];
        foreach ($data['unmatched_pmo'] as &$row) {
            $row['attach_candidates'] = [];
            $row['group_key'] = null;
        }
        unset($row);
        $data['confirmed_absent'] = $snapshot['absent'];
        $data['catalog_version'] = $snapshot['version'];
        $data['fetched_at'] = $snapshot['fetched_at'];
        $categories = DB::table('categories')->where('status', 1)->orderBy('category_name')
            ->get(['category_id', 'category_name']);
        $data['ipm_categories'] = $categories;
        $data['suggested_categories'] = [];
        foreach ($snapshot['rows'] as $row) {
            $data['suggested_categories'][$row['id']] = $this->suggestCategory((string) $row['category'], $categories);
        }
        return $data;
    }

    private function suggestCategory(string $name, iterable $categories): ?int
    {
        $name = ReferenceMatcher::normalise($name);
        if ($name === '') {
            return null;
        }
        $scores = [];
        $exact = [];
        $prefixes = [];
        foreach ($categories as $category) {
            $candidate = ReferenceMatcher::normalise($category->category_name);
            if ($candidate === $name) {
                $exact[] = (int) $category->category_id;
            }
            if (strlen($candidate) >= 4 && str_starts_with($name, $candidate.' ')) {
                $prefixes[$category->category_id] = strlen($candidate);
            }
            similar_text($name, $candidate, $score);
            $scores[$category->category_id] = $score;
        }
        if ($exact !== []) {
            return count($exact) === 1 ? $exact[0] : null;
        }
        if ($prefixes !== []) {
            arsort($prefixes);
            $values = array_values($prefixes);
            return $values[0] > ($values[1] ?? 0) ? (int) array_key_first($prefixes) : null;
        }
        arsort($scores);
        $best = array_key_first($scores);
        $values = array_values($scores);
        if ($best === null || $values[0] < 85 || $values[0] - ($values[1] ?? 0) < 5) {
            return null;
        }

        return (int) $best;
    }

    public function preview(array $input): array
    {
        if (!empty($input['attaches']) || !empty($input['groups'])) {
            return ['ok' => false, 'message' => 'Buat setiap produk PMO secara terpisah.', 'jobs' => []];
        }
        $snapshot = $this->snapshot();
        return (new ProductManualService($snapshot['rows']))->preview(
            (array) ($input['mappings'] ?? []), (array) ($input['creates'] ?? []),
            (array) ($input['attaches'] ?? []), (array) ($input['groups'] ?? []),
            array_keys($snapshot['absent']), (array) ($input['category_ids'] ?? [])
        );
    }

    public function save(array $input): array
    {
        if (!empty($input['attaches']) || !empty($input['groups'])) {
            throw new RuntimeException('Buat setiap produk PMO secara terpisah. Muat ulang halaman.');
        }
        return DB::transaction(function () use ($input) {
            $snapshot = $this->snapshot(true);
            if ($snapshot['version'] !== ($input['catalog_version'] ?? null)) {
                throw new RuntimeException('Data PMO atau IPM berubah. Muat ulang sebelum menyimpan.');
            }
            $service = new ProductManualService($snapshot['rows']);
            $active = array_column($snapshot['rows'], null, 'id');
            $absent = (array) ($input['mark_absent'] ?? []);
            $keep = (array) ($input['keep'] ?? []);
            $reopen = (array) ($input['reopen'] ?? []);
            $mappings = (array) ($input['mappings'] ?? []);
            $selected = array_column($mappings, 'pmo_product_id');
            foreach ($mappings as $mapping) {
                if (empty($mapping['unlink'])) {
                    continue;
                }
                $heldRef = DB::table('product_variants')->where('product_variant_id', $mapping['from_variant_id'])->value('ref_product_id');
                if (!$heldRef || !in_array((string) $heldRef, $selected, true)) {
                    throw new RuntimeException('Pelepasan ref harus disertai pasangan pengganti.');
                }
            }
            if ($absent || $keep || $reopen) {
                $review = array_column($service->catalog()['review_pmo'], null, 'id');
                foreach ($absent as $id) {
                    if (!isset($review[$id]) || $review[$id]['create_locked'] || in_array($id, $selected)
                        || isset($keep[$id])) {
                        throw new RuntimeException('Pilihan Tidak ada sudah tidak valid.');
                    }
                    $this->decide($id, 'absent');
                }
                foreach ($reopen as $id) {
                    if (isset($active[$id])) {
                        $this->decide($id, 'pending');
                    }
                }
                foreach ($keep as $id => $variantId) {
                    if (in_array((string) $id, $selected, true)) {
                        continue;
                    }
                    if (!isset($review[$id]) || !DB::table('product_variants')->where('product_variant_id', $variantId)
                        ->where('ref_product_id', $id)->exists()) {
                        throw new RuntimeException('Ref yang dipertahankan berubah. Muat ulang.');
                    }
                    $selected[] = (string) $id;
                }
            }
            $result = ['ok' => true, 'jobs' => []];
            if ($mappings || !empty($input['creates']) || !empty($input['attaches']) || !empty($input['groups'])) {
                $result = $service->apply($mappings, (array) ($input['creates'] ?? []),
                    (array) ($input['attaches'] ?? []), (array) ($input['groups'] ?? []), array_keys($snapshot['absent']),
                    (array) ($input['category_ids'] ?? []));
                if (!$result['ok']) {
                    throw new RuntimeException($result['message']);
                }
                foreach ($result['jobs'] as $job) {
                    foreach ($job['members'] ?? [$job] as $item) {
                        if (isset($item['pmo_product_id'])) {
                            $selected[] = $item['pmo_product_id'];
                        }
                    }
                }
            }
            $holders = $this->variants(false)->groupBy('ref');
            foreach (array_unique($selected) as $id) {
                $owners = $holders->get($id, collect());
                if (!isset($active[$id]) || $owners->count() !== 1) {
                    throw new RuntimeException('Ref PMO '.$id.' harus terhubung ke tepat satu varian.');
                }
                $variant = $owners->first();
                if (isset($keep[$id]) && (int) $keep[$id] !== (int) $variant->id) {
                    throw new RuntimeException('Varian yang dipertahankan ikut dipindahkan.');
                }
                if (count($active[$id]['skus']) === 1 && $active[$id]['skus'][0] !== $variant->sku) {
                    throw new RuntimeException('SKU IPM belum sesuai untuk ref PMO '.$id.'.');
                }
                $this->decide($id, 'synced', $variant);
            }

            return $result;
        });
    }

    private function decide(string $id, string $decision, ?object $variant = null): void
    {
        DB::table(self::TABLE)->where('pmo_id', $id)->update([
            'decision' => $decision, 'variant_id' => $variant?->id,
            'variant_signature' => $variant ? hash('sha256', json_encode($variant)) : null,
            'confirmed_by' => session('user')?->staff_id, 'confirmed_at' => now(),
        ]);
    }
}

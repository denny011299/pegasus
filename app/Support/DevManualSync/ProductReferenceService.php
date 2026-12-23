<?php

namespace App\Support\DevManualSync;

use Illuminate\Support\Facades\DB;
use RuntimeException;

class ProductReferenceService
{
    private function variants()
    {
        return DB::table('product_variants as v')
            ->join('products as p', 'p.product_id', '=', 'v.product_id')
            ->select('v.product_variant_id as id', 'v.product_id', 'v.product_variant_name as name',
                'v.product_variant_sku as sku', 'v.status', 'v.ref_product_id as ref',
                'p.product_name', 'p.status as product_status', 'p.ref_product_id as product_ref')
            ->orderBy('v.product_variant_id');
    }

    public function catalog(): array
    {
        $records = DB::table('manual_pmo_products')->orderBy('pmo_id')->get();
        $variants = $this->variants()->get();
        $products = DB::table('products')->whereNotNull('ref_product_id')->where('ref_product_id', '!=', 0)
            ->get(['product_id', 'product_name', 'status', 'ref_product_id']);
        $rows = [];
        foreach ($records as $record) {
            $row = json_decode($record->payload, true, 512, JSON_THROW_ON_ERROR);
            $rows[(string) $record->pmo_id] = [
                'id' => (string) $record->pmo_id, 'name' => $row['name'], 'skus' => $row['skus'] ?? [],
                'active' => (bool) $row['is_active'], 'present' => (bool) $record->present,
            ];
        }
        foreach ($variants as $variant) {
            $variant->ref = $this->ref($variant->ref);
            $variant->product_ref = $this->ref($variant->product_ref);
        }
        $holders = $variants->whereNotNull('ref')->groupBy('ref');
        $legacy = $products->filter(fn ($p) => !$holders->get((string) $p->ref_product_id, collect())
            ->contains('product_id', $p->product_id))->groupBy(fn ($p) => (string) $p->ref_product_id);
        foreach ($holders->keys()->merge($legacy->keys()) as $id) {
            $rows[$id] ??= ['id' => (string) $id, 'name' => 'Produk PMO tidak ada di katalog', 'skus' => [], 'active' => false, 'present' => false];
        }
        foreach ($rows as $id => &$row) {
            $row['owners'] = $holders->get($id, collect())->values();
            $row['legacy_owners'] = $legacy->get($id, collect())->values();
        }
        unset($row);
        return ['rows' => array_values($rows), 'variants' => $variants, 'fetched_at' => $records->max('fetched_at')];
    }

    public function change(string $action, string $pmoId, int $id): void
    {
        if (!preg_match('/^[1-9][0-9]{0,19}$/D', $pmoId) || $id < 1 || !in_array($action, ['link', 'unlink', 'unlink_product'], true)) {
            throw new RuntimeException('Permintaan relasi tidak valid.');
        }
        DB::transaction(function () use ($action, $pmoId, $id) {
            // Kunci katalog lebih dulu, sama seperti penyimpanan sinkronisasi manual.
            $record = DB::table('manual_pmo_products')->where('pmo_id', $pmoId)->lockForUpdate()->first();
            $variants = $this->variants()->lockForUpdate()->get();
            $products = DB::table('products')->orderBy('product_id')->lockForUpdate()->get(['product_id', 'ref_product_id']);
            $owners = $variants->filter(fn ($v) => $this->ref($v->ref) === $pmoId);
            $productOwners = $products->filter(fn ($p) => $this->ref($p->ref_product_id) === $pmoId);

            if ($action === 'unlink_product') {
                if (!$productOwners->contains('product_id', $id) || $owners->contains('product_id', $id)) {
                    throw new RuntimeException('Relasi sudah berubah. Muat ulang daftar.');
                }
                DB::table('products')->where('product_id', $id)->where('ref_product_id', $pmoId)
                    ->update(['ref_product_id' => null, 'updated_at' => now()]);
            } else {
                $variant = $variants->firstWhere('id', $id);
                if (!$variant) {
                    throw new RuntimeException('Varian IPM tidak ditemukan.');
                }
                if ($action === 'unlink') {
                    if ($this->ref($variant->ref) !== $pmoId) {
                        throw new RuntimeException('Relasi sudah berubah. Muat ulang daftar.');
                    }
                    DB::table('product_variants')->where('product_variant_id', $id)->where('ref_product_id', $pmoId)
                        ->update(['ref_product_id' => null, 'updated_at' => now()]);
                    if (!$owners->where('id', '!=', $id)->contains('product_id', $variant->product_id)) {
                        DB::table('products')->where('product_id', $variant->product_id)->where('ref_product_id', $pmoId)
                            ->update(['ref_product_id' => null, 'updated_at' => now()]);
                    }
                } else {
                    if (!$record || !$record->present) {
                        throw new RuntimeException('Produk PMO tidak ada pada katalog terbaru. Ambil ulang katalog.');
                    }
                    if ($owners->isNotEmpty() || $productOwners->isNotEmpty()) {
                        throw new RuntimeException('Produk PMO sudah terhubung. Lepaskan relasi yang ada terlebih dahulu.');
                    }
                    if ($this->ref($variant->ref) !== null || $this->ref($variant->product_ref) !== null) {
                        throw new RuntimeException('Target IPM sudah mempunyai ref PMO. Lepaskan relasinya terlebih dahulu.');
                    }
                    DB::table('product_variants')->where('product_variant_id', $id)
                        ->where(fn ($q) => $q->whereNull('ref_product_id')->orWhere('ref_product_id', 0))
                        ->update(['ref_product_id' => $pmoId, 'updated_at' => now()]);
                }
            }
            DB::table('manual_pmo_products')->where('pmo_id', $pmoId)->update([
                'decision' => 'pending', 'variant_id' => null, 'variant_signature' => null,
                'confirmed_by' => null, 'confirmed_at' => null,
            ]);
        }, 3);
    }

    private function ref(mixed $value): ?string
    {
        $value = trim((string) $value);
        return $value === '' || $value === '0' ? null : $value;
    }
}

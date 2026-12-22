<?php

namespace App\ExternalApi\Support;

use App\Models\Product;
use App\Models\ProductStock;
use App\Models\ProductVariant;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * Pengiriman/pengembalian tidak berhenti hanya karena master produk belum ada.
 * Produk aktif dicari dulu. Kalau hanya yang nonaktif yang cocok, referensi itu
 * dipakai dan status nonaktifnya tidak diubah. Produk baru hanya dibuat kalau
 * ref_product_id dan SKU sama-sama tidak terdaftar.
 */
class MissingProductProvisioner
{
    public const MARK = '[BELUM ADA DI MASTER]';

    public const INACTIVE_MARK = '[PRODUK NONAKTIF DI IPM]';

    public const CATEGORY = 'BELUM ADA DI MASTER PMO';

    public static function isMarked(?string $name): bool
    {
        return str_starts_with(trim((string) $name), self::MARK);
    }

    public static function markText(?string $notes, array $skus): string
    {
        return self::appendMark($notes, self::MARK, 'Produk dibuat otomatis dan perlu diperbaiki', $skus);
    }

    public static function inactiveMarkText(?string $notes, array $skus): string
    {
        return self::appendMark($notes, self::INACTIVE_MARK, 'Produk nonaktif di IPM', $skus);
    }

    public static function notesHaveMark(?string $notes): bool
    {
        $notes = (string) $notes;

        return str_contains($notes, self::MARK) || str_contains($notes, self::INACTIVE_MARK);
    }

    /** @param  list<string>  $skus */
    private static function appendMark(?string $notes, string $mark, string $label, array $skus): string
    {
        $skus = array_values(array_unique(array_filter(array_map('trim', $skus))));
        if ($skus === []) {
            return trim((string) $notes);
        }
        $line = $mark.' '.$label.': '.implode(', ', $skus).'.';
        $notes = trim((string) $notes);
        if ($notes === '') {
            return $line;
        }
        if (str_contains($notes, $mark)) {
            return $notes;
        }

        return mb_substr($notes.' · '.$line, 0, 2000);
    }

    public static function markedName(string $name, int $max = 250): string
    {
        return self::prefixName($name, self::MARK, $max);
    }

    public static function inactiveMarkedName(string $name, int $max = 250): string
    {
        return self::prefixName($name, self::INACTIVE_MARK, $max);
    }

    public static function isInactiveMarked(?string $name): bool
    {
        return str_contains((string) $name, self::INACTIVE_MARK);
    }

    private static function prefixName(string $name, string $mark, int $max): string
    {
        $name = trim($name);
        if ($name === '') {
            $name = 'Produk sementara';
        }
        if (str_contains($name, $mark)) {
            return mb_substr($name, 0, $max);
        }

        return mb_substr($mark.' '.$name, 0, $max);
    }

    /**
     * Id produk PMO dulu (varian, lalu produk), baru SKU.
     * Produk dengan lebih dari satu varian tidak ditebak kalau SKU tidak cocok.
     */
    public function locate(string $ref, string $sku, bool $activeOnly = true): ?ProductVariant
    {
        $ref = trim($ref);
        $sku = trim($sku);
        $hasVariantRef = Schema::hasColumn('product_variants', 'ref_product_id');
        $hasProductRef = Schema::hasColumn('products', 'ref_product_id');

        if ($ref !== '' && $hasVariantRef) {
            $byRef = $this->variantQuery($activeOnly)->where('ref_product_id', $ref)->orderByDesc('product_variant_id')->first();
            if ($byRef !== null) {
                return $byRef;
            }
        }

        if ($ref !== '' && $hasProductRef) {
            $product = Product::where('ref_product_id', $ref)->first();
            if ($product !== null) {
                $variants = $this->variantQuery($activeOnly)
                    ->where('product_id', $product->product_id)
                    ->orderByDesc('product_variant_id')
                    ->get();
                if ($sku !== '') {
                    $matched = $variants->first(fn ($variant) => mb_strtoupper(trim((string) $variant->product_variant_sku)) === mb_strtoupper($sku));
                    if ($matched !== null) {
                        return $matched;
                    }
                }
                if ($variants->count() === 1) {
                    return $variants->first();
                }
            }
        }

        if ($sku !== '') {
            return $this->variantQuery($activeOnly)->where('product_variant_sku', $sku)->orderByDesc('product_variant_id')->first();
        }

        return null;
    }

    /** Varian aktif dulu. Kalau tidak ada, baru varian nonaktif yang sudah terdaftar. */
    public function locateExisting(string $ref, string $sku): ?ProductVariant
    {
        return $this->locate($ref, $sku, true) ?? $this->locate($ref, $sku, false);
    }

    /**
     * @return array{variant: ProductVariant, provisional: bool, inactive: bool}
     */
    public function ensure(string $sku, string $ref, string $name, int $unitId): array
    {
        $sku = trim($sku);
        $ref = trim($ref);
        $hasVariantRef = Schema::hasColumn('product_variants', 'ref_product_id');
        $hasProductRef = Schema::hasColumn('products', 'ref_product_id');

        $existing = $this->locateExisting($ref, $sku);
        if ($existing !== null) {
            // Produk yang sudah ada dipakai apa adanya. Status nonaktif tidak diaktifkan lagi.
            if ($ref !== '' && $hasVariantRef && empty($existing->ref_product_id) && ! $this->variantRefTaken($ref)) {
                $existing->ref_product_id = $ref;
                $existing->save();
            }

            return [
                'variant' => $existing->fresh(),
                'provisional' => $this->variantNeedsMark($existing),
                'inactive' => $this->variantIsInactive($existing),
            ];
        }

        $product = null;
        $productCreated = false;
        if ($ref !== '' && $hasProductRef) {
            $product = Product::where('ref_product_id', $ref)->first();
        }
        if ($product === null) {
            $productCreated = true;
            $product = new Product();
            $product->product_name = mb_substr($name !== '' ? $name : $sku, 0, 250);
            if (Product::hasKindColumn()) {
                $product->product_kind = Product::KIND_PRODUCT;
            }
            $product->category_id = (new CategoryAutoSync())->resolve(self::CATEGORY);
            $product->unit_id = $unitId;
            $product->product_unit = json_encode([(string) $unitId]);
            $product->status = 1;
            $product->created_by = null;
            if ($ref !== '' && $hasProductRef) {
                $product->ref_product_id = $ref;
            }
            $product->save();
        } else {
            $this->ensureProductUnit($product, $unitId);
        }

        $variant = new ProductVariant();
        $variant->product_id = $product->product_id;
        $variant->product_variant_name = mb_substr($name !== '' ? $name : $sku, 0, 100);
        $variant->product_variant_sku = mb_substr($sku, 0, 100);
        $variant->product_variant_barcode = (new ProductVariant())->generateBarcode();
        $variant->product_variant_price = 0;
        $variant->product_variant_stock = 0;
        $variant->product_variant_alert = 0;
        $variant->unit_id = $unitId;
        $variant->status = 1;
        $variant->created_by = null;
        if ($ref !== '' && $hasVariantRef && ! $this->variantRefTaken($ref)) {
            $variant->ref_product_id = $ref;
        }
        $variant->save();

        // Produk yang sudah ada tidak di-sync ulang: syncStock menyentuh baris stok varian lain.
        if ($productCreated) {
            (new ProductStock())->syncStock($product->product_id);
        } else {
            $this->ensureVariantStock($product, $variant);
        }

        return ['variant' => $variant->fresh(), 'provisional' => true, 'inactive' => false];
    }

    public function variantIsInactive(ProductVariant $variant): bool
    {
        if ((int) $variant->status !== 1) {
            return true;
        }
        $productStatus = Product::where('product_id', $variant->product_id)->value('status');
        if ($productStatus !== null && (int) $productStatus !== 1) {
            return true;
        }

        $stocks = ProductStock::withoutGlobalScope('active_warehouse')
            ->where('product_variant_id', $variant->product_variant_id)
            ->get(['status']);
        if ($stocks->isEmpty()) {
            return false;
        }

        return $stocks->every(static fn ($row) => (int) $row->status !== 1);
    }

    public function variantNeedsMark(ProductVariant $variant): bool
    {
        if (self::isMarked($variant->product_variant_name)) {
            return true;
        }
        $product = Product::find($variant->product_id);
        if ($product === null) {
            return false;
        }
        if (self::isMarked($product->product_name)) {
            return true;
        }
        $category = DB::table('categories')->where('category_id', $product->category_id)->value('category_name');

        return strcasecmp(trim((string) $category), self::CATEGORY) === 0;
    }

    private function variantQuery(bool $activeOnly)
    {
        $query = ProductVariant::query();
        if ($activeOnly) {
            $query->where('status', 1);
        }

        return $query;
    }

    /** Baris stok qty 0 hanya untuk varian ini, tanpa mengubah stok varian lain. */
    private function ensureVariantStock(Product $product, ProductVariant $variant): void
    {
        $units = json_decode($product->product_unit ?? '[]', true) ?: [];
        $units = array_values(array_unique(array_filter(array_map('intval', $units))));
        if ($units === [] && (int) $product->unit_id > 0) {
            $units = [(int) $product->unit_id];
        }
        $warehouseId = ProductStock::resolveWarehouseId(null);
        if ($warehouseId === null || $units === []) {
            return;
        }
        foreach ($units as $unitId) {
            $exists = ProductStock::withoutGlobalScope('active_warehouse')
                ->where('warehouse_id', $warehouseId)
                ->where('product_variant_id', $variant->product_variant_id)
                ->where('unit_id', $unitId)
                ->exists();
            if ($exists) {
                continue;
            }
            (new ProductStock())->insertProductStock([
                'product_id' => $product->product_id,
                'product_variant_id' => $variant->product_variant_id,
                'unit_id' => $unitId,
                'warehouse_id' => $warehouseId,
                'ps_stock' => 0,
            ]);
        }
    }

    private function ensureProductUnit(Product $product, int $unitId): void
    {
        $units = json_decode($product->product_unit ?? '[]', true) ?: [];
        $units = array_map('strval', $units);
        if (! in_array((string) $unitId, $units, true)) {
            $units[] = (string) $unitId;
            $product->product_unit = json_encode(array_values($units));
        }
        if ((int) $product->unit_id <= 0) {
            $product->unit_id = $unitId;
        }
        $product->save();
    }

    private function variantRefTaken(string $ref): bool
    {
        return ProductVariant::where('ref_product_id', $ref)->exists();
    }
}

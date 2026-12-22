<?php

namespace App\ExternalApi\Support;

use App\Models\Product;
use App\Models\ProductStock;
use App\Models\ProductVariant;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * Pengiriman/pengembalian tidak berhenti hanya karena master produk belum ada.
 * Kalau ref_product_id dan SKU sama-sama tidak ketemu sebagai varian aktif,
 * produk, varian, dan baris stok (qty 0) dibuat di sini. Nama diberi tanda
 * supaya staf tahu datanya masih harus diperbaiki.
 */
class MissingProductProvisioner
{
    public const MARK = '[BELUM ADA DI MASTER]';

    public const CATEGORY = 'BELUM ADA DI MASTER PMO';

    public static function isMarked(?string $name): bool
    {
        return str_starts_with(trim((string) $name), self::MARK);
    }

    public static function markText(?string $notes, array $skus): string
    {
        $skus = array_values(array_unique(array_filter(array_map('trim', $skus))));
        if ($skus === []) {
            return trim((string) $notes);
        }
        $line = self::MARK.' Produk dibuat otomatis dan perlu diperbaiki: '.implode(', ', $skus).'.';
        $notes = trim((string) $notes);
        if ($notes === '') {
            return $line;
        }
        if (str_contains($notes, self::MARK)) {
            return $notes;
        }

        return mb_substr($notes.' · '.$line, 0, 2000);
    }

    public static function markedName(string $name, int $max = 250): string
    {
        $name = trim($name);
        if ($name === '') {
            $name = 'Produk sementara';
        }
        if (self::isMarked($name)) {
            return mb_substr($name, 0, $max);
        }

        return mb_substr(self::MARK.' '.$name, 0, $max);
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

    /**
     * @return array{variant: ProductVariant, provisional: bool}
     */
    public function ensure(string $sku, string $ref, string $name, int $unitId): array
    {
        $sku = trim($sku);
        $ref = trim($ref);
        $hasVariantRef = Schema::hasColumn('product_variants', 'ref_product_id');
        $hasProductRef = Schema::hasColumn('products', 'ref_product_id');

        $existing = $this->locate($ref, $sku, false);
        if ($existing !== null) {
            if ($ref !== '' && $hasVariantRef && empty($existing->ref_product_id) && ! $this->variantRefTaken($ref)) {
                $existing->ref_product_id = $ref;
                $existing->save();
            }

            return ['variant' => $this->activate($existing, $unitId), 'provisional' => $this->variantNeedsMark($existing)];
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

        return ['variant' => $variant->fresh(), 'provisional' => true];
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

    private function activate(ProductVariant $variant, int $unitId): ProductVariant
    {
        $variant->status = 1;
        $variant->save();

        $product = Product::find($variant->product_id);
        if ($product !== null) {
            $this->ensureProductUnit($product, $unitId);
            $this->ensureVariantStock($product->fresh(), $variant);
        }

        return $variant->fresh();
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
        $product->status = 1;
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

<?php

namespace Tests\Regression;

use App\Models\Category;
use App\Models\Product;
use App\Models\ProductVariant;
use Tests\Support\ActingAsStaff;
use Tests\TestCase;

/**
 * Daftar Produk: satu baris per varian, urutan Nama / Variasi / SKU,
 * dan pencarian nama varian hanya mengembalikan baris varian itu.
 */
class ProductListVariantRowsTest extends TestCase
{
    use ActingAsStaff;

    public function test_search_by_variant_name_returns_only_that_variant_row(): void
    {
        $this->actingAsSuperAdminStaff();

        $suffix = uniqid();
        $category = new Category();
        $category->category_name = 'Var Row Cat '.$suffix;
        $category->status = 1;
        $category->save();

        $product = new Product();
        $product->product_name = 'Var Row Prod '.$suffix;
        $product->category_id = $category->category_id;
        $product->product_unit = json_encode([9]);
        $product->unit_id = 9;
        $product->status = 1;
        if (\Illuminate\Support\Facades\Schema::hasColumn('products', 'product_kind')) {
            $product->product_kind = Product::KIND_PRODUCT;
        }
        $product->save();

        $keep = new ProductVariant();
        $keep->product_id = $product->product_id;
        $keep->product_variant_name = 'KEEPVAR '.$suffix;
        $keep->product_variant_sku = 'KEEP-'.$suffix;
        $keep->product_variant_price = 0;
        $keep->status = 1;
        $keep->save();

        $other = new ProductVariant();
        $other->product_id = $product->product_id;
        $other->product_variant_name = 'OTHERVAR '.$suffix;
        $other->product_variant_sku = 'OTHER-'.$suffix;
        $other->product_variant_price = 0;
        $other->status = 1;
        $other->save();

        $response = $this->getJson('/getProduct?'.http_build_query([
            'draw' => 1,
            'start' => 0,
            'length' => 10,
            'search' => ['value' => 'KEEPVAR '.$suffix],
        ]));

        $response->assertOk();
        $rows = collect($response->json('data'));
        $this->assertCount(1, $rows);
        $this->assertSame($product->product_name, $rows[0]['product_name']);
        $this->assertStringContainsString('KEEPVAR '.$suffix, $rows[0]['variant_values']);
        $this->assertSame('KEEP-'.$suffix, $rows[0]['sku']);
        $this->assertFalse($rows->contains(fn ($row) => ($row['sku'] ?? '') === 'OTHER-'.$suffix));
    }
}

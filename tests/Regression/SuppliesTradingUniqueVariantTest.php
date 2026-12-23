<?php

namespace Tests\Regression;

use App\Models\Category;
use App\Models\Product;
use App\Models\ProductVariant;
use App\Models\Supplies;
use App\Models\Unit;
use Illuminate\Support\Facades\Schema;
use Tests\Support\ActingAsStaff;
use Tests\TestCase;

/**
 * Satu varian produk hanya boleh direlasikan ke satu bahan Trading aktif.
 */
class SuppliesTradingUniqueVariantTest extends TestCase
{
    use ActingAsStaff;

    private int $unitId;

    protected function setUp(): void
    {
        parent::setUp();
        if (! Supplies::hasKindColumn() || ! Schema::hasColumn('supplies', 'trading_product_variant_id')) {
            $this->markTestSkipped('Kolom trading belum ada di DB testing.');
        }
        config(['features.supplies_trading' => true]);
        $this->unitId = (int) (Unit::where('status', 1)->value('unit_id') ?: 0);
        $this->assertGreaterThan(0, $this->unitId);
    }

    private function variant(): ProductVariant
    {
        $category = new Category();
        $category->category_name = 'Trading Uniq Cat '.uniqid();
        $category->status = 1;
        $category->save();

        $product = new Product();
        $product->product_name = 'Trading Uniq Prod '.uniqid();
        $product->category_id = $category->category_id;
        $product->product_unit = json_encode([$this->unitId]);
        $product->unit_id = $this->unitId;
        $product->status = 1;
        if (Schema::hasColumn('products', 'product_kind')) {
            $product->product_kind = Product::KIND_PRODUCT;
        }
        $product->save();

        $variant = new ProductVariant();
        $variant->product_id = $product->product_id;
        $variant->product_variant_name = 'Var '.uniqid();
        $variant->product_variant_sku = 'TRD-UNIQ-'.uniqid();
        $variant->product_variant_price = 0;
        $variant->unit_id = $this->unitId;
        $variant->status = 1;
        $variant->save();

        return $variant;
    }

    private function tradingSupply(ProductVariant $variant, int $status = 1): Supplies
    {
        $supply = new Supplies();
        $supply->supplies_name = 'Trading Uniq Bahan '.uniqid();
        $supply->supplies_kind = Supplies::KIND_TRADING;
        $supply->trading_product_variant_id = $variant->product_variant_id;
        $supply->supplies_unit = json_encode([$this->unitId]);
        $supply->supplies_default_unit = $this->unitId;
        $supply->supplies_alert = 0;
        $supply->status = $status;
        $supply->save();

        return $supply;
    }

    public function test_insert_second_trading_supply_on_same_variant_is_rejected(): void
    {
        $variant = $this->variant();
        $first = $this->tradingSupply($variant);
        $this->actingAsSuperAdminStaff();
        $before = Supplies::count();

        $res = $this->postJson('/insertSupplies', [
            'supplies_name' => 'Trading Uniq Dobel '.uniqid(),
            'supplies_kind' => Supplies::KIND_TRADING,
            'trading_product_variant_id' => $variant->product_variant_id,
            'supplies_unit' => json_encode([$this->unitId]),
            'supplies_default_unit' => $this->unitId,
            'supplies_alert' => 0,
            'supplies_variant' => '[]',
            'supplies_relasi' => '[]',
        ]);

        $res->assertOk();
        $message = (string) $res->json('message');
        $this->assertStringContainsString('Varian produk '.$variant->product_variant_sku, $message);
        $this->assertStringContainsString($first->supplies_name, $message);
        $this->assertSame($before, Supplies::count());
    }

    public function test_editing_the_linked_supply_itself_is_not_a_conflict(): void
    {
        $variant = $this->variant();
        $supply = $this->tradingSupply($variant);

        $this->assertNull(Supplies::tradingLinkHolder($variant->product_variant_id, $supply->supplies_id));
        $this->assertSame(
            $supply->supplies_id,
            Supplies::tradingLinkHolder($variant->product_variant_id)?->supplies_id
        );
    }

    public function test_inactive_trading_supply_is_not_counted(): void
    {
        $variant = $this->variant();
        $this->tradingSupply($variant, 0);

        $this->assertNull(Supplies::tradingLinkHolder($variant->product_variant_id));
    }
}

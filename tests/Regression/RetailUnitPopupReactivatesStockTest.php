<?php

namespace Tests\Regression;

use App\Models\Category;
use App\Models\Product;
use App\Models\ProductStock;
use App\Models\ProductVariant;
use App\Models\Unit;
use Tests\Support\ActingAsStaff;
use Tests\TestCase;

/**
 * Popup satuan eceran harus menyalakan lagi baris stok yang dimatikan saat satuan eceran dikosongkan.
 * Tanpa itu, Terima transfer insert baris baru dan bentrok unique (warehouse, variant, unit).
 */
class RetailUnitPopupReactivatesStockTest extends TestCase
{
    use ActingAsStaff;

    public function test_saving_retail_unit_reactivates_inactive_retail_piece_row(): void
    {
        $this->actingAsStaffWithOnlyPermission('Stock Transfer', ['create']);
        // User isi satuan eceran biasanya sedang di gudang asal, bukan gudang eceran.
        $this->withActiveWarehouse(1);

        $pack = $this->createUnit('REG Retail Pack');
        $piece = $this->createUnit('REG Retail Piece');

        $category = new Category();
        $category->category_name = 'REG Retail Popup ' . uniqid();
        $category->status = 1;
        $category->save();

        $product = new Product();
        $product->product_name = 'REG Retail Popup Product ' . uniqid();
        $product->category_id = $category->category_id;
        $product->product_unit = json_encode([(int) $pack->unit_id, (int) $piece->unit_id]);
        $product->unit_id = (int) $pack->unit_id;
        $product->status = 1;
        $product->save();

        $variant = new ProductVariant();
        $variant->product_id = $product->product_id;
        $variant->product_variant_name = 'REG Retail Popup Variant';
        $variant->product_variant_sku = 'REG-RTL-' . uniqid();
        $variant->product_variant_price = 0;
        $variant->retail_unit = null;
        $variant->status = 1;
        $variant->save();

        $mainPack = $this->createStock($variant, 1, (int) $pack->unit_id, 4, 1);
        $mainPiece = $this->createStock($variant, 1, (int) $piece->unit_id, 10, 1);
        $otherMainInactive = $this->createStock($variant, 13, (int) $piece->unit_id, 8, 0);
        $inactivePiece = $this->createStock($variant, 11, (int) $piece->unit_id, 6, 0);
        $inactivePack = $this->createStock($variant, 11, (int) $pack->unit_id, 0, 0);
        $otherRetailInactive = $this->createStock($variant, 14, (int) $piece->unit_id, 2, 0);

        $sibling = new ProductVariant();
        $sibling->product_id = $product->product_id;
        $sibling->product_variant_name = 'REG Retail Popup Sibling';
        $sibling->product_variant_sku = 'REG-RTL-SIB-' . uniqid();
        $sibling->product_variant_price = 0;
        $sibling->retail_unit = (int) $piece->unit_id;
        $sibling->status = 1;
        $sibling->save();
        $siblingRetail = $this->createStock($sibling, 11, (int) $piece->unit_id, 3, 1);

        $response = $this->postJson('/saveTransferRetailUnit', [
            'product_variant_id' => $variant->product_variant_id,
            'unit_id' => (int) $piece->unit_id,
            'from_warehouse_id' => 1,
            'to_warehouse_id' => 11,
        ]);

        $response->assertOk()->assertJson(['status' => 1, 'retail_unit_id' => (int) $piece->unit_id]);

        $variant->refresh();
        $this->assertSame((int) $piece->unit_id, (int) $variant->retail_unit);

        $pieceRow = ProductStock::withoutGlobalScope('active_warehouse')->find($inactivePiece->ps_id);
        $packRow = ProductStock::withoutGlobalScope('active_warehouse')->find($inactivePack->ps_id);

        $this->assertSame(1, (int) $pieceRow->status);
        $this->assertSame(6.0, (float) $pieceRow->ps_stock);
        $this->assertSame(0, (int) $packRow->status);

        $mainPack = ProductStock::withoutGlobalScope('active_warehouse')->find($mainPack->ps_id);
        $mainPiece = ProductStock::withoutGlobalScope('active_warehouse')->find($mainPiece->ps_id);
        $otherMainInactive = ProductStock::withoutGlobalScope('active_warehouse')->find($otherMainInactive->ps_id);
        $otherRetailInactive = ProductStock::withoutGlobalScope('active_warehouse')->find($otherRetailInactive->ps_id);
        $siblingRetail = ProductStock::withoutGlobalScope('active_warehouse')->find($siblingRetail->ps_id);
        $this->assertSame(1, (int) $mainPack->status);
        $this->assertSame(4.0, (float) $mainPack->ps_stock);
        $this->assertSame(1, (int) $mainPiece->status);
        $this->assertSame(10.0, (float) $mainPiece->ps_stock);
        $this->assertSame(0, (int) $otherMainInactive->status);
        $this->assertSame(8.0, (float) $otherMainInactive->ps_stock);
        $this->assertSame(1, (int) $otherRetailInactive->status);
        $this->assertSame(2.0, (float) $otherRetailInactive->ps_stock);
        $this->assertSame(1, (int) $siblingRetail->status);
        $this->assertSame(3.0, (float) $siblingRetail->ps_stock);
        $this->assertSame((int) $piece->unit_id, (int) $sibling->fresh()->retail_unit);
        $this->assertSame(
            1,
            ProductStock::withoutGlobalScope('active_warehouse')
                ->where('warehouse_id', 11)
                ->where('product_variant_id', $variant->product_variant_id)
                ->where('unit_id', (int) $piece->unit_id)
                ->count()
        );
    }

    private function createUnit(string $name): Unit
    {
        $unit = new Unit();
        $unit->unit_name = $name . ' ' . uniqid();
        $unit->unit_short_name = 'u';
        $unit->status = 1;
        $unit->save();

        return $unit;
    }

    private function createStock(ProductVariant $variant, int $warehouseId, int $unitId, float $qty, int $status): ProductStock
    {
        $stock = new ProductStock();
        $stock->product_id = $variant->product_id;
        $stock->product_variant_id = $variant->product_variant_id;
        $stock->warehouse_id = $warehouseId;
        $stock->unit_id = $unitId;
        $stock->ps_stock = $qty;
        $stock->status = $status;
        $stock->save();

        return $stock;
    }
}

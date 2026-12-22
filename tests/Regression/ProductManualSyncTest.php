<?php

namespace Tests\Regression;

use App\Support\DevManualSync\ProductManualService;
use Illuminate\Support\Facades\DB;
use ReflectionMethod;
use Tests\TestCase;

class ProductManualSyncTest extends TestCase
{
    public function test_old_duplicate_does_not_block_unrelated_jobs_but_new_conflicts_are_rejected(): void
    {
        $ids = DB::table('product_variants')->limit(3)->pluck('product_variant_id');
        $sku = 'DUP-'.uniqid();
        DB::table('product_variants')->whereIn('product_variant_id', $ids->take(2))
            ->update(['product_variant_sku' => $sku, 'ref_product_id' => null]);
        $service = new ProductManualService();
        $check = new ReflectionMethod($service, 'plannedWriteConflict');
        $link = ['action' => 'link', 'from_variant_id' => $ids[2],
            'pmo_product_id' => '901234567890123', 'pmo_sku' => 'FREE-'.uniqid()];
        $create = ['action' => 'create', 'pmo_product_id' => '901234567890124',
            'variants' => [['sku' => 'NEW-'.uniqid()]]];
        $this->assertNull($check->invoke($service, []));
        $this->assertNull($check->invoke($service, [$link, $create]));
        $create['variants'][0]['sku'] = strtolower($sku);
        $this->assertFalse($check->invoke($service, [$create])['ok']);
        $link['pmo_sku'] = $sku;
        $this->assertFalse((new ReflectionMethod($service, 'linkSkuConflict'))->invoke($service, [$link])['ok']);
    }

    public function test_attached_variant_only_gets_retail_stock_for_its_retail_unit(): void
    {
        $variant = DB::table('product_variants')->first();
        $units = DB::table('units')->limit(2)->pluck('unit_id')->all();
        $stock = DB::table('product_stocks')->where('product_variant_id', $variant->product_variant_id);
        $stock->delete();
        $service = new ProductManualService();
        $method = new ReflectionMethod($service, 'provisionVariantStock');
        $method->invoke($service, $variant->product_id, $variant->product_variant_id, $units, 0);
        $this->assertEqualsCanonicalizing($units, (clone $stock)->where('warehouse_id', 1)->pluck('unit_id')->all());
        $this->assertFalse((clone $stock)->where('warehouse_id', 11)->exists());
        $method->invoke($service, $variant->product_id, $variant->product_variant_id, $units, $units[1]);
        $this->assertSame([$units[1]], (clone $stock)->where('warehouse_id', 11)->pluck('unit_id')->all());
        $this->assertEquals(0, $stock->sum('ps_stock'));
    }
}

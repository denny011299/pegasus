<?php

namespace Tests\Regression;

use App\Support\DevManualSync\ManualProductCatalog;
use App\Support\DevManualSync\ProductReferenceService;
use Illuminate\Support\Facades\DB;
use RuntimeException;
use Tests\TestCase;

class ProductReferenceServiceTest extends TestCase
{
    public function test_reference_changes_require_explicit_release_and_preserve_variant_data(): void
    {
        $variants = DB::table('product_variants')->orderBy('product_variant_id')->limit(2)->get();
        [$first, $second] = $variants->all();
        $row = fn ($v) => DB::table('product_variants')->where('product_variant_id', $v->product_variant_id);
        $pmo = '9812345678901234';
        $other = '9812345678901235';
        DB::table('products')->whereIn('product_id', $variants->pluck('product_id'))->update(['ref_product_id' => null]);
        $row($first)->update(['ref_product_id' => $pmo]);
        $row($second)->update(['ref_product_id' => $other, 'status' => 0]);
        $snapshot = fn ($id, $active) => [
            'id' => $id, 'name' => 'Test '.$id, 'sku' => 'PMO-'.$id, 'skus' => ['PMO-'.$id],
            'is_active' => $active, 'category' => '', 'default_unit_id' => '', 'default_unit_name' => '', 'variants' => [],
        ];
        (new ManualProductCatalog())->store([$snapshot($pmo, 1), $snapshot($other, 0)]);
        $service = new ProductReferenceService();
        $before = $row($second)->first();
        $reject = function ($action, $ref, $id) use ($service) {
            try {
                $service->change($action, $ref, $id);
                $this->fail('Expected conflict');
            } catch (RuntimeException $e) {
                $this->assertNotEmpty($e->getMessage());
            }
        };
        $reject('link', $pmo, $second->product_variant_id);
        $service->change('unlink', $pmo, $first->product_variant_id);
        $reject('link', $pmo, $second->product_variant_id);
        $reject('unlink', $pmo, $second->product_variant_id);
        $this->assertSame($other, (string) $row($second)->value('ref_product_id'));
        $service->change('unlink', $other, $second->product_variant_id);
        $service->change('link', $pmo, $second->product_variant_id);
        $after = $row($second)->first();
        $this->assertSame($pmo, (string) $after->ref_product_id);
        unset($before->ref_product_id, $after->ref_product_id, $before->updated_at, $after->updated_at);
        $this->assertEquals($before, $after);
        $list = collect($service->catalog()['rows'])->keyBy('id');
        $this->assertCount(1, $list[$pmo]['owners']);
        $this->assertFalse($list[$other]['active']);
        $this->assertCount(0, $list[$other]['owners']);
    }
}

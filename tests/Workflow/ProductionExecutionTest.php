<?php

namespace Tests\Workflow;

use App\Models\{
    Product,
    ProductVariant,
    ProductRelation,
    ProductStock,
    Staff,
    ProductionPlanning,
    ProductionPlanningItem,
    ProductionWorkOrder,
    ProductionOutputReport,
    ProductionExecutionDocument,
};
use App\Support\{ProductionExecution as Execution, ProductUnitStock};
use Tests\Support\ActingAsStaff;
use Tests\TestCase;

/** Alur WO: hasil → Form Gudang → QC → Ops → stok + Tally. */
class ProductionExecutionTest extends TestCase
{
    use ActingAsStaff;

    private function fixture(float $targetQty = 24): array
    {
        $actor = $this->actingAsSuperAdminStaff();
        $this->withActiveWarehouse(1);
        Staff::whereKey($actor->staff_id)->update([
            'signature_data_uri' => 'data:image/png;base64,iVBORw0KGgoAAAANSUhEUgAAAAEAAAABCAQAAAC1HAwCAAAAC0lEQVR42mP8/x8AAwMCAO+aWQAAAABJRU5ErkJggg==',
        ]);
        $product = (new Product())->forceFill([
            'product_name' => 'WO test',
            'category_id' => \App\Models\Category::where('status', 1)->value('category_id'),
            'unit_id' => 7,
            'product_unit' => json_encode([7, 9]),
            'status' => 1,
        ]);
        $product->save();
        $variant = (new ProductVariant())->forceFill([
            'product_id' => $product->product_id,
            'product_variant_name' => 'WO test',
            'product_variant_sku' => uniqid('WO'),
            'product_variant_price' => 0,
            'retail_unit' => 9,
            'qty_per_pallet' => 10,
            'status' => 1,
        ]);
        $variant->save();
        (new ProductRelation())->forceFill([
            'product_variant_id' => $variant->product_variant_id,
            'pr_unit_id_1' => 7,
            'pr_unit_value_1' => 1,
            'pr_unit_id_2' => 9,
            'pr_unit_value_2' => 12,
            'pr_default' => 0,
            'status' => 1,
        ])->save();
        $pp = (new ProductionPlanning())->forceFill([
            'pp_number' => uniqid('PP'),
            'pp_date' => now()->toDateString(),
            'warehouse_id' => 1,
            'pp_status' => 'inprod',
            'status' => 1,
        ]);
        $pp->save();
        $wo = (new ProductionWorkOrder())->forceFill([
            'production_planning_id' => $pp->production_planning_id,
            'warehouse_id' => 1,
            'pic_staff_id' => $actor->staff_id,
            'wo_number' => uniqid('WO'),
            'wo_date' => now()->toDateString(),
            'status' => 1,
            'execution_status' => 'inprod',
        ]);
        $wo->save();
        $item = (new ProductionPlanningItem())->forceFill([
            'production_planning_id' => $pp->production_planning_id,
            'production_work_order_id' => $wo->production_work_order_id,
            'product_variant_id' => $variant->product_variant_id,
            'product_name' => 'WO test',
            'qty' => $targetQty,
            'unit_id' => 9,
            'unit_label' => 'PCS',
            'status' => 1,
        ]);
        $item->save();
        ProductUnitStock::clearCache();

        return [$wo, $item, $variant, $pp];
    }

    private function report($wo, $item, $qty, $unit, $key = 'report-key-01'): array
    {
        return Execution::report($wo->production_work_order_id, [
            'request_id' => $key,
            'items' => [['ppi_id' => $item->ppi_id, 'qty' => $qty, 'unit_id' => $unit]],
        ]);
    }

    private function stockPcs($v): float
    {
        return (float) ProductStock::withoutGlobalScopes()
            ->where('warehouse_id', 1)
            ->where('product_variant_id', $v->product_variant_id)
            ->where('status', 1)
            ->get()
            ->sum(fn ($s) => ProductUnitStock::convertQty($s->ps_stock, $s->unit_id, 9, $v->product_variant_id));
    }

    private function fg(int $woId): ?ProductionExecutionDocument
    {
        return ProductionExecutionDocument::where('production_work_order_id', $woId)
            ->where('type', 'warehouse')
            ->first();
    }

    public function test_partial_keeps_inprod_no_fg_no_stock(): void
    {
        [$wo, $item, $v] = $this->fixture(24);
        $before = ProductionPlanning::liveSummary();
        $r1 = $this->report($wo, $item, 12, 9, 'partial-rep-a');
        $after = ProductionPlanning::liveSummary();
        $this->assertSame($before['tabs'], $after['tabs']);
        $this->assertNotSame($before['stamp'], $after['stamp']);
        $this->assertFalse($r1['production_complete']);
        $this->assertEquals(12, (float) $item->fresh()->actual_qty);
        $this->assertEquals(0, $this->stockPcs($v));
        $this->assertNull($wo->fresh()->production_completed_at);
        $this->assertSame('inprod', $wo->fresh()->execution_status);
        $this->assertNull($this->fg($wo->production_work_order_id));
    }

    public function test_complete_issues_fg_without_stock_then_ops_qc_credits(): void
    {
        [$wo, $item, $v, $pp] = $this->fixture(24);
        $r1 = $this->report($wo, $item, 12, 9, 'partial-rep-a');
        $this->assertFalse($r1['production_complete']);

        $r2 = $this->report($wo, $item, 12, 9, 'partial-rep-b');
        $this->assertTrue($r2['production_complete']);
        $this->assertTrue($r2['wo_done']);
        // Produksi selesai → Form Gudang; WO/PP belum Completed sampai ACC QC → Ops.
        $this->assertSame('inprod', $wo->fresh()->execution_status);
        $this->assertNotNull($wo->fresh()->production_completed_at);
        $this->assertNull($wo->fresh()->closed_at);
        $this->assertEquals(0, $this->stockPcs($v));
        $this->assertSame('inprod', $pp->fresh()->pp_status);

        $fg = $this->fg($wo->production_work_order_id);
        $this->assertNotNull($fg);
        $this->assertSame('awaiting_qc', $fg->document_status);
        $this->assertNull($fg->warehouse_at);
        $this->assertNull($fg->tally_number);

        // Ops sebelum QC ditolak
        try {
            Execution::approve($fg->id, 'ops', []);
            $this->fail('Ops before QC accepted');
        } catch (\RuntimeException $e) {
            $this->assertStringContainsString('berurutan', $e->getMessage());
        }

        $qc = Execution::approve($fg->id, 'qc', []);
        $this->assertSame(1, $qc['status']);
        $fg = $fg->fresh();
        $this->assertSame('awaiting_ops', $fg->document_status);
        $this->assertNotNull($fg->qc_approved_at);
        $this->assertNull($fg->warehouse_at);
        $this->assertEquals(0, $this->stockPcs($v));
        $this->assertSame('inprod', $wo->fresh()->execution_status);
        $this->assertNull($wo->fresh()->closed_at);

        $ops = Execution::approve($fg->id, 'ops', []);
        $this->assertSame(1, $ops['status']);
        $this->assertNotEmpty($ops['tally_number']);
        $fg = $fg->fresh();
        $this->assertSame('approved', $fg->document_status);
        $this->assertNotNull($fg->warehouse_at);
        $this->assertNotNull($fg->tally_number);
        $this->assertEquals(24, $this->stockPcs($v));
        $this->assertNotNull($wo->fresh()->closed_at);
        $this->assertSame('done', $wo->fresh()->execution_status);
        $this->assertSame('done', $pp->fresh()->pp_status);
    }

    public function test_planning_unit_issues_fg_then_ops_credits_stock(): void
    {
        [$wo, $item, $v, $pp] = $this->fixture(120);
        $r = $this->report($wo, $item, 120, 9, 'plan-unit-done1');
        $this->assertTrue($r['wo_done']);
        $this->assertSame('inprod', $wo->fresh()->execution_status);
        $this->assertEquals(0, $this->stockPcs($v));
        $fg = $this->fg($wo->production_work_order_id);
        $this->assertNotNull($fg);
        Execution::approve($fg->id, 'qc', []);
        Execution::approve($fg->id, 'ops', []);
        $this->assertEquals(120, $this->stockPcs($v));
        $this->assertSame('done', $wo->fresh()->execution_status);
        $this->assertSame('done', $pp->fresh()->pp_status);
        $this->assertSame(1, ProductionOutputReport::where('production_work_order_id', $wo->production_work_order_id)->count());
    }

    public function test_invalid_unit_and_missing_signature_do_not_create_output(): void
    {
        [$wo, $item] = $this->fixture();
        try {
            $this->report($wo, $item, 1, 999999, 'bad-unit-key1');
            $this->fail('Unknown unit accepted');
        } catch (\RuntimeException $e) {
            $this->assertStringContainsString('Satuan', $e->getMessage());
        }
        try {
            $this->report($wo, $item, 1, 'pallet', 'pallet-reject1');
            $this->fail('Pallet unit accepted');
        } catch (\RuntimeException $e) {
            $this->assertStringContainsString('Satuan', $e->getMessage());
        }
        Staff::whereKey(session('user')->staff_id)->update(['signature_data_uri' => null]);
        try {
            $this->report($wo, $item, 1, 9, 'no-sign-key01');
            $this->fail('Missing signature accepted');
        } catch (\RuntimeException $e) {
            $this->assertStringContainsString('tanda tangan', $e->getMessage());
        }
        $this->assertSame(0, ProductionOutputReport::where('production_work_order_id', $wo->production_work_order_id)->count());
    }

    public function test_planning_orders_filtered_rows_before_pagination(): void
    {
        config(['features.production_planning' => true]);
        \App\Models\Warehouse::whereKey(1)->update(['sidebar_menus' => '["Production Planning"]']);
        [, $item] = $this->fixture();
        $prefix = uniqid('S');
        $staff = Staff::orderBy('staff_id')->limit(2)->pluck('staff_id');
        Staff::whereKey($staff[0])->update(['staff_name' => 'Zaki']);
        Staff::whereKey($staff[1])->update(['staff_name' => 'Aini']);
        foreach ([
            ['B', '2026-12-31', 10, 0],
            ['A', '2027-01-01', 2, 1],
            ['C', '2026-12-31', 5, 1],
            ['D', '2027-01-02', 1, 0],
        ] as [$suffix, $date, $qty, $creator]) {
            $pp = new ProductionPlanning();
            $pp->forceFill([
                'pp_number' => $prefix.$suffix, 'pp_date' => $date, 'warehouse_id' => 1,
                'created_by' => $staff[$creator], 'pp_status' => 'draft', 'status' => 1,
            ])->save();
            $item->replicate()->forceFill([
                'production_planning_id' => $pp->getKey(), 'production_work_order_id' => null, 'qty' => $qty,
            ])->save();
        }
        $codes = function ($column, $dir, $start = 0, $length = 5) use ($prefix) {
            $response = $this->getJson('/getProductionPlanning?'.http_build_query([
                'stage' => 'planning', 'search' => ['value' => $prefix], 'date_to' => '2027-01-01',
                'start' => $start, 'length' => $length, 'order' => [compact('column', 'dir')],
            ]))->assertOk()->assertJsonPath('recordsFiltered', 3);

            return implode('', array_map(fn ($row) => substr($row['code'], -1), $response->json('data')));
        };
        $this->assertSame('CB', $codes(0, 'asc', 0, 2));
        $this->assertSame('A', $codes(0, 'asc', 2, 2));
        $this->assertSame('ACB', $codes(0, 'desc'));
        $this->assertSame('ABC', $codes(1, 'asc'));
        $this->assertSame('CBA', $codes(1, 'desc'));
        $this->assertSame('ACB', $codes(3, 'asc'));
        $this->assertSame('BCA', $codes(3, 'desc'));
        $this->assertSame('CAB', $codes(7, 'asc'));
        $this->assertSame('BCA', $codes(7, 'desc'));
        $this->assertSame('ACB', $codes(99, 'asc'));
    }

    public function test_planning_tab_sorting_is_isolated_from_standalone_wo(): void
    {
        config(['features.production_planning' => true]);
        \App\Models\Warehouse::whereKey(1)->update(['sidebar_menus' => '["Production Planning"]']);
        $prefix = uniqid('T');
        $staff = Staff::orderBy('staff_id')->limit(2)->pluck('staff_id');
        foreach (['A', 'B'] as $index => $suffix) {
            [$wo, $item, , $pp] = $this->fixture($index ? 2 : 10);
            $date = $index ? '2026-12-31' : '2027-01-01';
            $pp->forceFill(['pp_number' => $prefix.$suffix, 'pp_status' => 'done',
                'pp_date' => '2026-11-01'])->save();
            $wo->forceFill(['wo_number' => $prefix.$suffix, 'wo_date' => $date,
                'production_completed_at' => $date.' 10:00:00'])->save();
            Staff::whereKey($staff[$index])->update(['staff_name' => $index ? 'Zaki' : 'Aini']);
            $item->forceFill(['pic_staff_id' => $staff[$index]])->save();
            ProductionExecutionDocument::create([
                'production_work_order_id' => $wo->getKey(), 'warehouse_id' => 1,
                'number' => $prefix.($index ? '1' : '2'), 'request_id' => uniqid(),
                'type' => 'material_issue', 'document_status' => 'awaiting_qc',
                'items' => [], 'signatures' => [], 'created_by' => $staff[$index], 'confirmed_at' => now(),
            ]);
        }
        $first = function ($table, $column, $dir = 'asc') use ($prefix) {
            $endpoint = match ($table) {
                'histori' => 'getProductionPlanning',
                'bahan' => 'getProductionPendingMaterials',
                default => 'getProductionWorkOrders',
            };
            return $this->getJson('/'.$endpoint.'?'.http_build_query([
                'pp_table' => $table, 'stage' => $table === 'histori' ? 'histori' : null,
                'search' => ['value' => $prefix], 'length' => 1, 'order' => [compact('column', 'dir')],
            ]))->assertOk()->assertJsonPath('recordsFiltered', 2)->json('data.0');
        };
        $this->assertSame($prefix.'B', $first('job', 0)['code']);
        $this->assertSame($prefix.'A', $first('job', 0, 'desc')['code']);
        $this->assertSame($prefix.'A', $first('job', 1)['code']);
        $this->assertSame($prefix.'A', $first(null, 0)['code']);
        $this->assertSame($prefix.'B', $first(null, 1)['code']);
        $this->assertSame($prefix.'1', $first('bahan', 0)['number']);
        $this->assertSame($prefix.'2', $first('bahan', 1)['number']);
        $this->assertSame('31 Dec 2026', $first('histori', 0)['date']);
        $this->assertSame($prefix.'A', $first('histori', 0, 'desc')['code']);
        $this->assertSame($prefix.'A', $first('histori', 1)['code']);
        $this->assertSame($prefix.'B', $first('histori', 3)['code']);
        $this->assertSame('Aini', $first('histori', 4)['pic_name']);
    }

    public function test_work_order_modal_payloads_match_full_detail(): void
    {
        config(['features.production_planning' => true]);
        \App\Models\Warehouse::whereKey(1)->update(['sidebar_menus' => '["Production Planning"]']);
        [$wo, $item, $variant, $pp] = $this->fixture();
        $url = '/productionWorkOrders/'.$wo->production_work_order_id;
        $full = $this->getJson($url)->assertOk()->assertJsonStructure(['history', 'material_balance'])->json();
        $this->assertSame($pp->pp_number, $full['pp']);
        $this->getJson($url.'?view=execution')->assertOk()
            ->assertJsonPath('items', $full['items'])
            ->assertJsonPath('materials_ready', $full['materials_ready'])
            ->assertJsonMissingPath('material_balance')->assertJsonMissingPath('history');
        $this->getJson($url.'?view=return')->assertOk()
            ->assertJsonPath('material_balance', $full['material_balance'])
            ->assertJsonPath('can_return_materials', $full['can_return_materials'])
            ->assertJsonMissingPath('items');
        $this->getJson($url.'?view=approval')->assertOk()
            ->assertJsonPath('can_ops', $full['can_ops'])->assertJsonPath('can_qc', $full['can_qc'])
            ->assertJsonPath('documents', []);
        $this->getJson($url.'/materialRecipe')->assertOk()
            ->assertJsonPath('pic', $full['pic'])->assertJsonPath('pp', $full['pp']);
        $this->withActiveWarehouse(2);
        foreach (['execution', 'return', 'approval'] as $view) {
            $this->getJson($url.'?view='.$view)->assertForbidden();
        }
    }

    public function test_listing_and_monitor_routes(): void
    {
        config(['features.production_planning' => true]);
        \App\Models\Warehouse::whereKey(1)->update(['sidebar_menus' => '["Production Planning"]']);
        [$wo] = $this->fixture();
        $this->withActiveWarehouse(2);
        $this->get('/productionWorkOrders/'.$wo->production_work_order_id)->assertForbidden();
        $this->withActiveWarehouse(1);
        $this->get('/productionPlanning')->assertOk();
        $summary = $this->getJson('/getProductionPlanningLive')->assertOk()->json();
        $this->getJson('/getProductionPlanning?stage=planning&date_to=1900-01-01')
            ->assertOk()->assertJsonPath('recordsFiltered', 0)
            ->assertJsonPath('tabs.bahan', 0)->assertJsonPath('tabs.histori', 0)
            ->assertJsonPath('stamp', $summary['stamp']);
        $this->get('/getProductionWorkOrders?draw=1&start=0&length=10')->assertOk()->assertJsonStructure(['data', 'recordsTotal', 'recordsFiltered']);
        $this->get('/productionWorkOrders')->assertRedirect(route('productionPlanning', ['tab' => 'job']));
        $this->get('/productionWorkOrders?monitor=1')->assertOk();
    }
}

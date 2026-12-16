<?php

namespace Tests\Workflow;

use App\Models\ProductStock;
use App\Models\StockOpname;
use Illuminate\Support\Facades\DB;
use Tests\Support\ActingAsStaff;
use Tests\TestCase;

class StockOpnameListFilterTest extends TestCase
{
    use ActingAsStaff;

    public function test_list_filters_by_staff_date_and_status(): void
    {
        $this->actingAsSuperAdminStaff();

        $stock = ProductStock::withoutGlobalScope('active_warehouse')
            ->where('status', 1)
            ->where('warehouse_id', 1)
            ->where('ps_stock', '>', 10)
            ->firstOrFail();

        $staffId = (int) DB::table('staffs')->where('status', 1)->value('staff_id');
        $otherStaffId = (int) DB::table('staffs')->where('status', 1)->where('staff_id', '!=', $staffId)->value('staff_id');

        $id = $this->insertOpname($stock, $staffId, false);
        StockOpname::whereKey($id)->update(['sto_date' => '2026-09-10']);

        $otherId = $this->insertOpname($stock, $otherStaffId ?: $staffId, true);

        $byStaff = $this->get('/getStockOpname?staff_id='.$staffId.'&date_from=2026-09-10&date_to=2026-09-10&status=1');
        $byStaff->assertStatus(200);
        $ids = collect($byStaff->json())->pluck('sto_id')->map(fn ($v) => (int) $v);
        $this->assertTrue($ids->contains($id));
        $this->assertFalse($ids->contains($otherId));

        $drafts = collect($this->get('/getStockOpname?status=draft')->json())->pluck('sto_id')->map(fn ($v) => (int) $v);
        $this->assertTrue($drafts->contains($otherId));
        $this->assertFalse($drafts->contains($id));
    }

    private function insertOpname(ProductStock $stock, int $staffId, bool $draft): int
    {
        $response = $this->post('/insertStockOpname', [
            'sto_date' => now()->toDateString(),
            'staff_id' => $staffId,
            'category_id' => (int) DB::table('categories')->where('status', 1)->value('category_id'),
            'sto_notes' => 'Filter test',
            'is_draft' => $draft ? 1 : 0,
            'rollup_decision' => 'skip',
            'item' => json_encode([[
                'product_id' => $stock->product_id,
                'product_variant_id' => $stock->product_variant_id,
                'units' => [[
                    'unit_id' => $stock->unit_id,
                    'system_qty' => $stock->ps_stock,
                    'real_qty' => $stock->ps_stock,
                ]],
                'stod_system' => $stock->ps_stock.' pcs',
                'stod_real' => $stock->ps_stock.' pcs',
                'stod_selisih' => '0 pcs',
                'stod_notes' => null,
            ]]),
        ]);
        $response->assertStatus(200);
        $response->assertJson(['status' => 1]);

        return (int) $response->json('sto_id');
    }
}

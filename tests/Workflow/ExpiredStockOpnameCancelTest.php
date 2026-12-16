<?php

namespace Tests\Workflow;

use App\Models\ProductStock;
use App\Models\StockOpname;
use App\Models\StockOpnameBahan;
use App\Models\SuppliesStock;
use App\Support\StockOpname\ExpiredOpnameCanceller;
use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\DB;
use Tests\Support\ActingAsStaff;
use Tests\TestCase;

class ExpiredStockOpnameCancelTest extends TestCase
{
    use ActingAsStaff;

    public function test_yesterday_pending_and_draft_are_rejected_without_changing_stock(): void
    {
        $this->actingAsSuperAdminStaff();

        $product = $this->pickProductStock();
        $supplies = $this->pickSuppliesStock();
        $productBefore = (int) $product->ps_stock;
        $suppliesBefore = (int) $supplies->ss_stock;

        $pendingId = $this->insertProduct($product, false);
        $draftId = $this->insertProduct($product, true);
        $todayId = $this->insertProduct($product, false);
        $bahanPendingId = $this->insertBahan($supplies, false);
        $bahanDraftId = $this->insertBahan($supplies, true);

        $yesterday = now()->subDay()->toDateString();
        StockOpname::whereIn('sto_id', [$pendingId, $draftId])->update(['sto_date' => $yesterday]);
        StockOpnameBahan::whereIn('stob_id', [$bahanPendingId, $bahanDraftId])->update(['stob_date' => $yesterday]);

        $summary = (new ExpiredOpnameCanceller())->cancelExpired();

        $this->assertGreaterThanOrEqual(2, $summary['product']);
        $this->assertGreaterThanOrEqual(2, $summary['supplies']);

        foreach ([$pendingId, $draftId] as $id) {
            $sto = StockOpname::find($id);
            $this->assertSame(3, (int) $sto->status);
            $this->assertFalse((bool) $sto->is_draft);
            $this->assertStringContainsString(ExpiredOpnameCanceller::NOTE, (string) $sto->sto_notes);
        }

        $today = StockOpname::find($todayId);
        $this->assertSame(1, (int) $today->status);
        $this->assertFalse((bool) $today->is_draft);

        foreach ([$bahanPendingId, $bahanDraftId] as $id) {
            $stob = StockOpnameBahan::find($id);
            $this->assertSame(3, (int) $stob->status);
            $this->assertFalse((bool) $stob->is_draft);
            $this->assertStringContainsString(ExpiredOpnameCanceller::NOTE, (string) $stob->stob_notes);
        }

        $product->refresh();
        $supplies->refresh();
        $this->assertSame($productBefore, (int) $product->ps_stock);
        $this->assertSame($suppliesBefore, (int) $supplies->ss_stock);
    }

    public function test_dry_run_and_command_leave_today_open(): void
    {
        $this->actingAsSuperAdminStaff();

        $product = $this->pickProductStock();
        $id = $this->insertProduct($product, false);
        StockOpname::whereKey($id)->update(['sto_date' => now()->subDay()->toDateString()]);

        Artisan::call('stock-opname:cancel-expired', ['--dry-run' => true]);
        $this->assertSame(1, (int) StockOpname::find($id)->status);

        Artisan::call('stock-opname:cancel-expired');
        $this->assertSame(3, (int) StockOpname::find($id)->status);
    }

    private function pickProductStock(): ProductStock
    {
        return ProductStock::withoutGlobalScope('active_warehouse')
            ->where('status', 1)
            ->where('warehouse_id', 1)
            ->where('ps_stock', '>', 10)
            ->firstOrFail();
    }

    private function pickSuppliesStock(): SuppliesStock
    {
        return SuppliesStock::where('status', 1)
            ->where('ss_stock', '>', 10)
            ->firstOrFail();
    }

    private function insertProduct(ProductStock $stock, bool $isDraft): int
    {
        $response = $this->post('/insertStockOpname', [
            'sto_date' => now()->toDateString(),
            'staff_id' => (int) DB::table('staffs')->where('status', 1)->value('staff_id'),
            'category_id' => (int) DB::table('categories')->where('status', 1)->value('category_id'),
            'sto_notes' => 'Expired cancel test',
            'is_draft' => $isDraft ? 1 : 0,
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

    private function insertBahan(SuppliesStock $stock, bool $isDraft): int
    {
        $response = $this->post('/insertStockOpnameBahan', [
            'stob_date' => now()->toDateString(),
            'staff_id' => (int) DB::table('staffs')->where('status', 1)->value('staff_id'),
            'stob_notes' => 'Expired cancel test bahan',
            'is_draft' => $isDraft ? 1 : 0,
            'item' => json_encode([[
                'supplies_id' => $stock->supplies_id,
                'sp_units' => [[
                    'unit_id' => $stock->unit_id,
                    'system_qty' => $stock->ss_stock,
                    'real_qty' => $stock->ss_stock,
                ]],
                'stobd_notes' => null,
            ]]),
        ]);
        $response->assertStatus(200);
        $response->assertJson(['status' => 1]);

        return (int) $response->json('stob_id');
    }
}

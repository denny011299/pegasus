<?php

namespace Tests\Workflow;

use App\Models\Customer;
use App\Models\CustomerSupplyReturn;
use App\Models\CustomerSupplyReturnDetail;
use App\Models\Supplies;
use App\Models\SuppliesStock;
use App\Models\Unit;
use App\Models\Warehouse;
use App\Support\RoleIds;
use Illuminate\Support\Facades\DB;
use Tests\Support\ActingAsStaff;
use Tests\TestCase;

/**
 * Pengembalian Pending: ACC QC tidak menambah stok; ACC Kepala Ops baru mengkredit.
 * Tolak wajib alasan. Setelah QC, dokumen tidak bisa diedit.
 */
class CustomerReturnTwoStageApprovalTest extends TestCase
{
    use ActingAsStaff;

    private function mainWarehouseId(): int
    {
        return (int) Warehouse::query()
            ->where('warehouses.status', 1)
            ->whereHas('type', fn ($q) => $q->where('status', 1)->where('is_main_warehouse', 1))
            ->orderBy('warehouses.id')
            ->value('id');
    }

    private function makePendingReturn(int $warehouseId, int $qty = 3): array
    {
        $unit = Unit::where('status', 1)->firstOrFail();
        $supplies = new Supplies();
        $supplies->supplies_name = 'Two Stage Return '.uniqid();
        $supplies->supplies_unit = json_encode([$unit->unit_id]);
        $supplies->supplies_default_unit = $unit->unit_id;
        $supplies->status = 1;
        $supplies->save();

        $customer = new Customer();
        $customer->customer_name = 'Two Stage Armada';
        $customer->customer_code = 'TSR'.random_int(1000, 9999);
        $customer->status = 1;
        $customer->save();

        $record = new CustomerSupplyReturn();
        $record->return_number = 'PBM-TSR-'.uniqid();
        $record->customer_id = $customer->customer_id;
        $record->return_date = now()->toDateString();
        $record->status = 1;
        $record->created_by = (int) DB::table('staffs')->where('status', 1)->value('staff_id');
        $record->save();

        $detail = new CustomerSupplyReturnDetail();
        $detail->return_id = $record->return_id;
        $detail->supplies_id = $supplies->supplies_id;
        $detail->unit_id = $unit->unit_id;
        $detail->warehouse_id = $warehouseId;
        $detail->qty = $qty;
        $detail->status = 1;
        $detail->save();

        return compact('record', 'supplies', 'unit');
    }

    private function stockOf(int $suppliesId, int $unitId, int $warehouseId): float
    {
        return (float) SuppliesStock::withoutGlobalScope('active_warehouse')
            ->where('supplies_id', $suppliesId)
            ->where('unit_id', $unitId)
            ->where('warehouse_id', $warehouseId)
            ->value('ss_stock');
    }

    public function test_qc_accept_does_not_credit_stock_until_ops_accepts(): void
    {
        $warehouseId = $this->mainWarehouseId();
        $this->actingAsSuperAdminStaff();
        Warehouse::whereKey($warehouseId)->update(['sidebar_menus' => null]);
        $this->withActiveWarehouse($warehouseId);
        $fx = $this->makePendingReturn($warehouseId, 3);
        $before = $this->stockOf($fx['supplies']->supplies_id, $fx['unit']->unit_id, $warehouseId);

        $this->postJson('/customerReturns/S:'.$fx['record']->return_id.'/accept', ['type' => 'qc'])->assertOk();

        $fresh = CustomerSupplyReturn::find($fx['record']->return_id);
        $this->assertSame(1, (int) $fresh->status);
        $this->assertGreaterThan(0, (int) $fresh->qc_approved_by);
        $this->assertSame($before, $this->stockOf($fx['supplies']->supplies_id, $fx['unit']->unit_id, $warehouseId));

        $this->postJson('/customerReturns/S:'.$fx['record']->return_id.'/accept', ['type' => 'ops'])->assertOk();

        $fresh = CustomerSupplyReturn::find($fx['record']->return_id);
        $this->assertSame(2, (int) $fresh->status);
        $this->assertGreaterThan(0, (int) $fresh->ops_approved_by);
        $this->assertSame($before + 3, $this->stockOf($fx['supplies']->supplies_id, $fx['unit']->unit_id, $warehouseId));
    }

    public function test_pmo_payment_return_allows_approval_only_on_both_routes(): void
    {
        $warehouseId = $this->mainWarehouseId();
        $this->actingAsSuperAdminStaff();
        Warehouse::whereKey($warehouseId)->update(['sidebar_menus' => null]);
        $this->withActiveWarehouse($warehouseId);
        $record = $this->makePendingReturn($warehouseId)['record'];
        $record->idempotency_key = hash('sha256', uniqid());
        $record->save();
        $url = '/customerReturns/S:'.$record->return_id;
        $this->getJson($url)->assertOk()->assertJson(['from_pmo' => true]);
        foreach (['qc', 'ops'] as $stage) {
            foreach ([$url, '/customerSupplyReturns/'.$record->return_id] as $path) {
                $this->postJson($path.'/decline', ['type' => $stage, 'reason' => 'Test'])
                    ->assertStatus(422)->assertJsonValidationErrors('status');
                $this->assertSame(1, (int) $record->refresh()->status);
            }
            $this->postJson($url.'/accept', ['type' => $stage])->assertOk();
        }
        $this->assertSame(2, (int) $record->refresh()->status);
    }

    public function test_ops_cannot_skip_qc_and_decline_requires_reason(): void
    {
        $warehouseId = $this->mainWarehouseId();
        $this->actingAsSuperAdminStaff();
        Warehouse::whereKey($warehouseId)->update(['sidebar_menus' => null]);
        $this->withActiveWarehouse($warehouseId);
        $fx = $this->makePendingReturn($warehouseId);

        $this->postJson('/customerReturns/S:'.$fx['record']->return_id.'/accept', ['type' => 'ops'])
            ->assertStatus(422);
        $this->assertSame(1, (int) CustomerSupplyReturn::find($fx['record']->return_id)->status);

        $this->postJson('/customerReturns/S:'.$fx['record']->return_id.'/decline', ['type' => 'qc'])
            ->assertStatus(422);

        $this->postJson('/customerReturns/S:'.$fx['record']->return_id.'/decline', [
            'type' => 'qc',
            'reason' => 'Barang tidak sesuai',
        ])->assertOk();

        $fresh = CustomerSupplyReturn::find($fx['record']->return_id);
        $this->assertSame(3, (int) $fresh->status);
        $this->assertSame('Barang tidak sesuai', $fresh->reject_reason);
        $this->assertSame(0.0, $this->stockOf($fx['supplies']->supplies_id, $fx['unit']->unit_id, $warehouseId));
    }

    public function test_edit_is_blocked_after_qc_approval(): void
    {
        $warehouseId = $this->mainWarehouseId();
        $this->actingAsSuperAdminStaff();
        Warehouse::whereKey($warehouseId)->update(['sidebar_menus' => null]);
        $this->withActiveWarehouse($warehouseId);
        $fx = $this->makePendingReturn($warehouseId);

        $this->postJson('/customerReturns/S:'.$fx['record']->return_id.'/accept', ['type' => 'qc'])->assertOk();

        $this->getJson('/customerReturns/S:'.$fx['record']->return_id.'?intent=edit')->assertForbidden();
    }

    public function test_kepala_cannot_approve_before_qc(): void
    {
        $warehouseId = $this->mainWarehouseId();
        $fx = $this->makePendingReturn($warehouseId);

        $this->actingAsStaffWithOnlyPermission('Pengembalian', ['view', 'view_detail', 'others'], [
            'role_id' => 6,
        ]);
        Warehouse::whereKey($warehouseId)->update(['sidebar_menus' => null]);
        $this->withActiveWarehouse($warehouseId);
        $this->assignWarehousesToActingStaff($warehouseId);
        DB::table('staff_warehouses')
            ->where('staff_id', (int) session('user')->staff_id)
            ->where('warehouse_id', $warehouseId)
            ->update(['is_kepala_cabang' => 1]);

        $this->postJson('/customerReturns/S:'.$fx['record']->return_id.'/accept', ['type' => 'ops'])
            ->assertForbidden();
        $this->assertSame(1, (int) CustomerSupplyReturn::find($fx['record']->return_id)->status);
        $this->assertSame(0, (int) (CustomerSupplyReturn::find($fx['record']->return_id)->qc_approved_by ?? 0));
    }

    public function test_qc_assigned_to_main_can_approve_qc_stage(): void
    {
        $warehouseId = $this->mainWarehouseId();
        $fx = $this->makePendingReturn($warehouseId);

        $staff = $this->actingAsStaffWithOnlyPermission('Pengembalian', ['view', 'view_detail', 'others'], [
            'role_id' => RoleIds::QC_GUDANG,
        ]);
        Warehouse::whereKey($warehouseId)->update(['sidebar_menus' => null]);
        $this->withActiveWarehouse($warehouseId);
        $this->assignWarehousesToActingStaff($warehouseId);

        $this->postJson('/customerReturns/S:'.$fx['record']->return_id.'/accept', ['type' => 'qc'])->assertOk();
        $fresh = CustomerSupplyReturn::find($fx['record']->return_id);
        $this->assertSame((int) $staff->staff_id, (int) $fresh->qc_approved_by);
        $this->assertSame(1, (int) $fresh->status);
    }
}

<?php

namespace Tests\Regression;

use App\Support\CashOperasionalPresenter;
use Illuminate\Support\Facades\DB;
use Tests\Support\ActingAsStaff;
use Tests\TestCase;

/** Pembayaran kas dari API tidak bisa ditolak di Pegasus: tombol Tolak disembunyikan, server menolak. */
class ApiCashPaymentCannotDeclineTest extends TestCase
{
    use ActingAsStaff;

    private function user(): object
    {
        return (object) ['role_id' => -1];
    }

    public function test_api_armada_row_hides_tolak_but_keeps_acc(): void
    {
        $row = (object) [
            'cr_id' => 1, 'cr_date' => '2026-12-22', 'cr_type' => 1, 'cr_aksi' => 2, 'cr_nominal' => 500000,
            'cash_id' => 0, 'status' => 1, 'ref_payment_id' => 'ZZAPI1', 'ref_direction' => 1,
        ];
        $action = CashOperasionalPresenter::armadaRow($row, $this->user())['action'];

        $this->assertStringContainsString('btn_acc', $action);
        $this->assertStringNotContainsString('btn_decline', $action);
    }

    public function test_api_sales_row_hides_tolak_but_keeps_acc(): void
    {
        $row = (object) [
            'cs_id' => 1, 'cs_date' => '2026-12-22', 'cs_type' => 2, 'cs_aksi' => 2, 'cs_transaction' => 1,
            'cs_nominal' => 500000, 'cash_id' => 0, 'status' => 1, 'ref_payment_id' => 'ZZAPI2', 'ref_direction' => 1,
        ];
        $action = CashOperasionalPresenter::salesRow($row, $this->user())['action'];

        $this->assertStringContainsString('btn_acc', $action);
        $this->assertStringNotContainsString('btn_decline', $action);
    }

    public function test_manual_armada_row_still_shows_tolak(): void
    {
        $row = (object) [
            'cr_id' => 1, 'cr_date' => '2026-12-22', 'cr_type' => 2, 'cr_aksi' => 2, 'cr_nominal' => 50000,
            'cash_id' => 0, 'status' => 1, 'ref_payment_id' => null,
        ];
        $action = CashOperasionalPresenter::armadaRow($row, $this->user())['action'];

        $this->assertStringContainsString('btn_decline', $action);
    }

    public function test_decline_api_armada_is_rejected_and_status_unchanged(): void
    {
        $this->actingAsSuperAdminStaff();
        $id = DB::table('cash_armadas')->insertGetId([
            'ref_payment_id' => 'ZZAPI-DECLINE-ARMADA', 'ref_direction' => 1,
            'customer_id' => DB::table('customers')->value('customer_id'), 'cash_id' => 0, 'bank_id' => 0,
            'cr_date' => '2026-12-22', 'cr_nominal' => 500000, 'cr_type' => 1, 'cr_aksi' => 2,
            'cr_notes' => 'uji api', 'status' => 1,
        ]);

        $this->post('/declineCashArmada', ['cr_id' => $id])->assertJson(['status' => -2]);

        $this->assertSame(1, (int) DB::table('cash_armadas')->where('cr_id', $id)->value('status'));
    }

    public function test_decline_api_sales_is_rejected_and_status_unchanged(): void
    {
        $this->actingAsSuperAdminStaff();
        $id = DB::table('cash_sales')->insertGetId([
            'ref_payment_id' => 'ZZAPI-DECLINE-SALES', 'ref_direction' => 1,
            'staff_id' => DB::table('staffs')->value('staff_id'), 'cash_id' => 0, 'bank_id' => 0,
            'cs_date' => '2026-12-22', 'cs_nominal' => 500000, 'cs_type' => 2, 'cs_aksi' => 2, 'cs_transaction' => 1,
            'cs_notes' => 'uji api', 'status' => 1,
        ]);

        $this->post('/declineCashSales', ['cs_id' => $id])->assertJson(['status' => -2]);

        $this->assertSame(1, (int) DB::table('cash_sales')->where('cs_id', $id)->value('status'));
    }

    public function test_decline_manual_armada_still_works(): void
    {
        $this->actingAsSuperAdminStaff();
        $id = DB::table('cash_armadas')->insertGetId([
            'customer_id' => DB::table('customers')->value('customer_id'), 'cash_id' => 0, 'bank_id' => 0,
            'cr_date' => '2026-12-22', 'cr_nominal' => 50000, 'cr_type' => 2, 'cr_aksi' => 2,
            'cr_notes' => 'uji manual', 'status' => 1,
        ]);

        $this->post('/declineCashArmada', ['cr_id' => $id]);

        $this->assertSame(3, (int) DB::table('cash_armadas')->where('cr_id', $id)->value('status'));
    }
}

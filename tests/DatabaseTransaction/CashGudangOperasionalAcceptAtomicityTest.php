<?php

namespace Tests\DatabaseTransaction;

use App\Models\CashArmada;
use App\Models\CashGudang;
use App\Models\CashGudangDetail;
use App\Models\Customer;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Tests\Support\ActingAsStaff;
use Tests\TestCase;

/**
 * `CashGudang`'s "operasional" branch deliberately deviates from its structural twin `CashAdmin`
 * (see cdocs/docs/flows/kas-operasional/FLOW.md) — `acceptCashGudang()` mutates
 * `customers.customer_saldo` and auto-creates a pre-approved `CashArmada` row per detail line
 * ("Penyerahan kas dari gudang" — cash handed from the warehouse to an armada/courier on a
 * customer's behalf). Kept as explicit product-owner-confirmed behavior (2026-08-05, pending final
 * confirmation with whoever owns Kas Operasional/Cash Armada) — this test only hardens the
 * mechanics: both the customer_saldo mutation loop (`ReportController::acceptCashGudang()`) and the
 * CashArmada-creation loop (`CashGudang::acceptCashGudang()`) now run inside one
 * `DB::transaction()`, with a precheck (no mutation) that every detail row's `customer_id` resolves
 * to a real Customer before anything is touched.
 */
class CashGudangOperasionalAcceptAtomicityTest extends TestCase
{
    use ActingAsStaff;

    private function staffId(): int
    {
        return (int) DB::table('staffs')->where('status', 1)->value('staff_id');
    }

    private function insertOperasionalCashGudang(array $items): int
    {
        $response = $this->post('/insertCashGudang', [
            'staff_id' => $this->staffId(),
            'jenis_input' => 'operasional',
            'photo' => '',
            'items' => json_encode($items),
        ]);
        $response->assertStatus(200);

        return (int) CashGudang::orderByDesc('cg_id')->firstOrFail()->cg_id;
    }

    public function test_each_transfer_to_the_same_armada_keeps_its_own_balance(): void
    {
        $this->actingAsSuperAdminStaff();
        $customer = Customer::where('status', 1)->firstOrFail();
        $start = (int) $customer->customer_saldo;
        $lastId = CashArmada::max('cr_id') ?? 0;
        $id = $this->insertOperasionalCashGudang([
            ['customer_id' => $customer->customer_id, 'cgd_nominal' => 50000, 'cgd_notes' => 'A'],
            ['customer_id' => $customer->customer_id, 'cgd_nominal' => 75000, 'cgd_notes' => 'B'],
        ]);
        $this->post('/acceptCashGudang', ['cg_id' => $id])->assertOk();
        $values = CashArmada::where('customer_id', $customer->customer_id)
            ->where('cr_id', '>', $lastId)->orderBy('cr_id')->pluck('cash_saldo')->all();
        $this->assertSame([$start + 50000, $start + 125000], array_map('intval', $values));
    }

    public function test_approving_a_valid_operasional_entry_mutates_saldo_and_creates_armada_rows_atomically(): void
    {
        $this->actingAsSuperAdminStaff();

        $customerA = Customer::where('status', 1)->orderBy('customer_id')->first();
        $customerB = Customer::where('status', 1)->orderBy('customer_id')->skip(1)->first();
        $startingA = $customerA->customer_saldo;
        $startingB = $customerB->customer_saldo;

        $armadaCountBefore = CashArmada::count();

        $cgId = $this->insertOperasionalCashGudang([
            ['customer_id' => $customerA->customer_id, 'cgd_nominal' => 50000, 'cgd_notes' => 'Test A'],
            ['customer_id' => $customerB->customer_id, 'cgd_nominal' => 75000, 'cgd_notes' => 'Test B'],
        ]);

        $response = $this->post('/acceptCashGudang', ['cg_id' => $cgId]);
        $response->assertOk();

        $cg = CashGudang::findOrFail($cgId);
        $this->assertSame(2, (int) $cg->status, 'a valid approval must still flip status to approved');

        $customerA->refresh();
        $customerB->refresh();
        $this->assertSame($startingA + 50000, (int) $customerA->customer_saldo);
        $this->assertSame($startingB + 75000, (int) $customerB->customer_saldo);

        $this->assertSame(
            $armadaCountBefore + 2,
            CashArmada::count(),
            'one pre-approved CashArmada row must be created per detail line'
        );
        $this->assertDatabaseHas('cash_armadas', [
            'customer_id' => $customerA->customer_id,
            'cr_nominal' => 50000,
            'cr_type' => 1,
            'status' => 2,
        ]);
    }

    public function test_approving_an_operasional_entry_with_an_invalid_customer_is_rejected_with_zero_mutation(): void
    {
        $this->actingAsSuperAdminStaff();

        $customerA = Customer::where('status', 1)->orderBy('customer_id')->first();
        $startingA = $customerA->customer_saldo;
        $bogusCustomerId = 999999;

        $armadaCountBefore = CashArmada::count();

        $cgId = $this->insertOperasionalCashGudang([
            ['customer_id' => $customerA->customer_id, 'cgd_nominal' => 50000, 'cgd_notes' => 'Test A'],
            ['customer_id' => $bogusCustomerId, 'cgd_nominal' => 20000, 'cgd_notes' => 'Test bogus'],
        ]);

        $response = $this->post('/acceptCashGudang', ['cg_id' => $cgId]);
        $response->assertOk();
        $response->assertJson(['status' => 0, 'header' => 'Gagal ACC']);

        $cg = CashGudang::findOrFail($cgId);
        $this->assertSame(1, (int) $cg->status, 'a rejected approval must leave the document pending');

        $customerA->refresh();
        $this->assertSame($startingA, (int) $customerA->customer_saldo, 'a rejected approval must not touch any customer_saldo, not even the valid row');

        $this->assertSame(
            $armadaCountBefore,
            CashArmada::count(),
            'a rejected approval must not create any CashArmada rows at all'
        );
    }

    public function test_accepting_an_already_accepted_entry_is_refused_and_does_not_double_mutate(): void
    {
        $this->actingAsSuperAdminStaff();

        $customerA = Customer::where('status', 1)->orderBy('customer_id')->first();
        $startingA = $customerA->customer_saldo;

        $cgId = $this->insertOperasionalCashGudang([
            ['customer_id' => $customerA->customer_id, 'cgd_nominal' => 50000, 'cgd_notes' => 'Test A'],
        ]);

        $first = $this->post('/acceptCashGudang', ['cg_id' => $cgId]);
        $first->assertOk();

        $armadaCountAfterFirstAccept = CashArmada::count();
        $customerA->refresh();
        $this->assertSame($startingA + 50000, (int) $customerA->customer_saldo);

        // Race-condition guard (2026-08-05): a second accept on the same cg_id — modeling a
        // double-click or a retried request arriving after the first already committed — must be
        // refused cleanly, not double-credit customer_saldo or insert a second CashArmada row.
        $second = $this->post('/acceptCashGudang', ['cg_id' => $cgId]);
        $second->assertOk();
        $second->assertJson(['status' => -2, 'header' => 'Gagal ACC']);

        $customerA->refresh();
        $this->assertSame(
            $startingA + 50000,
            (int) $customerA->customer_saldo,
            'a second accept on an already-accepted entry must not double-credit customer_saldo'
        );
        $this->assertSame(
            $armadaCountAfterFirstAccept,
            CashArmada::count(),
            'a second accept on an already-accepted entry must not create a duplicate CashArmada row'
        );
    }

    public function test_the_created_armada_row_is_tagged_with_its_source_cash_gudang_detail_for_audit(): void
    {
        if (!Schema::hasColumn('cash_armadas', 'source_cgd_id')) {
            $this->markTestSkipped('source_cgd_id column not present on this schema.');
        }

        $this->actingAsSuperAdminStaff();

        $customerA = Customer::where('status', 1)->orderBy('customer_id')->first();

        $cgId = $this->insertOperasionalCashGudang([
            ['customer_id' => $customerA->customer_id, 'cgd_nominal' => 50000, 'cgd_notes' => 'Test A'],
        ]);
        $cgdId = (int) CashGudangDetail::where('cg_id', $cgId)->firstOrFail()->cgd_id;

        $response = $this->post('/acceptCashGudang', ['cg_id' => $cgId]);
        $response->assertOk();

        $this->assertDatabaseHas('cash_armadas', [
            'customer_id' => $customerA->customer_id,
            'cr_nominal' => 50000,
            'source_cgd_id' => $cgdId,
        ]);
    }

    public function test_updating_an_already_accepted_entry_is_refused_and_leaves_nominal_unchanged(): void
    {
        $this->actingAsSuperAdminStaff();

        $customerA = Customer::where('status', 1)->orderBy('customer_id')->first();

        $cgId = $this->insertOperasionalCashGudang([
            ['customer_id' => $customerA->customer_id, 'cgd_nominal' => 50000, 'cgd_notes' => 'Test A'],
        ]);
        $this->post('/acceptCashGudang', ['cg_id' => $cgId])->assertOk();

        $cgdId = (int) CashGudangDetail::where('cg_id', $cgId)->firstOrFail()->cgd_id;

        // PM confirmed 2026-08-05: once approved/rejected, nothing may change the document again —
        // updateCashGudang() must refuse, not silently apply the edit on top of an already-mutated
        // customer_saldo/CashArmada pair.
        $response = $this->post('/updateCashGudang', [
            'cg_id' => $cgId,
            'staff_id' => $this->staffId(),
            'jenis_input' => 'operasional',
            'photo' => '',
            'items' => json_encode([
                ['cgd_id' => $cgdId, 'customer_id' => $customerA->customer_id, 'cgd_nominal' => 999999, 'cgd_notes' => 'Edited after accept'],
            ]),
        ]);
        $response->assertOk();
        $response->assertJson(['status' => -2, 'header' => 'Gagal Update']);

        $cgd = CashGudangDetail::findOrFail($cgdId);
        $this->assertSame(50000, (int) $cgd->cgd_nominal, 'an already-accepted detail row must not be editable');
    }

    public function test_deleting_an_already_accepted_entry_is_refused(): void
    {
        $this->actingAsSuperAdminStaff();

        $customerA = Customer::where('status', 1)->orderBy('customer_id')->first();

        $cgId = $this->insertOperasionalCashGudang([
            ['customer_id' => $customerA->customer_id, 'cgd_nominal' => 50000, 'cgd_notes' => 'Test A'],
        ]);
        $this->post('/acceptCashGudang', ['cg_id' => $cgId])->assertOk();

        $response = $this->post('/deleteCashGudang', ['cg_id' => $cgId]);
        $response->assertOk();
        $response->assertJson(['status' => -2, 'header' => 'Gagal Hapus']);

        $cg = CashGudang::findOrFail($cgId);
        $this->assertSame(2, (int) $cg->status, 'an already-accepted document must not be soft-deleted');
    }

    public function test_updating_a_still_pending_entry_is_allowed(): void
    {
        $this->actingAsSuperAdminStaff();

        $customerA = Customer::where('status', 1)->orderBy('customer_id')->first();

        $cgId = $this->insertOperasionalCashGudang([
            ['customer_id' => $customerA->customer_id, 'cgd_nominal' => 50000, 'cgd_notes' => 'Test A'],
        ]);
        $cgdId = (int) CashGudangDetail::where('cg_id', $cgId)->firstOrFail()->cgd_id;

        $response = $this->post('/updateCashGudang', [
            'cg_id' => $cgId,
            'staff_id' => $this->staffId(),
            'jenis_input' => 'operasional',
            'photo' => '',
            'items' => json_encode([
                ['cgd_id' => $cgdId, 'customer_id' => $customerA->customer_id, 'cgd_nominal' => 70000, 'cgd_notes' => 'Edited while pending'],
            ]),
        ]);
        $response->assertOk();

        $cgd = CashGudangDetail::findOrFail($cgdId);
        $this->assertSame(70000, (int) $cgd->cgd_nominal, 'a still-pending detail row must remain editable');
    }
}

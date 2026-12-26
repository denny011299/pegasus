<?php

namespace Tests\Regression;

use App\Models\Cash;
use App\Models\CashArmada;
use App\Models\CashPengembalianRef;
use App\Models\CashSales;
use App\Models\Customer;
use App\Models\Staff;
use Illuminate\Support\Facades\Http;
use Tests\Support\ActingAsStaff;
use Tests\Support\FakesPmoReturnDocs;
use Tests\TestCase;

class CashPengembalianReturnDocsTest extends TestCase
{
    use ActingAsStaff;
    use FakesPmoReturnDocs;

    public function test_armada_pengembalian_requires_pengiriman_and_does_not_store_payment_ref(): void
    {
        $this->actingAsSuperAdminStaff();
        $this->fakePmoReturnDocs();
        $customer = Customer::where('status', 1)->firstOrFail();

        $this->post('/insertCashArmada', [
            'customer_id' => $customer->customer_id,
            'oc_transaksi' => 'saldo',
            'photo' => '',
            'cr_notes' => 'Tanpa dokumen',
            'cr_nominal' => 10000,
        ])->assertJson(['status' => -1]);

        $this->post('/insertCashArmada', [
            'customer_id' => $customer->customer_id,
            'oc_transaksi' => 'saldo',
            'photo' => '',
            'cr_notes' => 'Dengan dokumen',
            'cr_nominal' => 10000,
            'return_docs' => $this->armadaReturnDocsJson($customer),
        ])->assertStatus(200);

        $cr = CashArmada::orderByDesc('cr_id')->firstOrFail();
        $this->assertSame(1, (int) $cr->cr_aksi);
        $this->assertTrue(empty($cr->ref_payment_id));
        $this->assertDatabaseHas('cash_pengembalian_refs', [
            'owner_type' => 'armada',
            'owner_id' => $cr->cr_id,
            'ref_no' => $this->fakePengirimanNo,
        ]);

        $cashList = $this->getJson('/getCash?'.http_build_query([
            'draw' => 1,
            'start' => 0,
            'length' => 10,
            'search' => ['value' => $this->fakePengirimanNo],
        ]));
        $cashList->assertOk();
        $cashRow = collect($cashList->json('data'))->firstWhere('cash_id', (int) $cr->cash_id);
        $this->assertNotNull($cashRow);
        $this->assertSame($this->fakePengirimanNo, $cashRow['return_docs'][0]['no'] ?? null);

        $this->post('/insertCashArmada', [
            'customer_id' => $customer->customer_id,
            'oc_transaksi' => 'saldo',
            'photo' => '',
            'cr_notes' => 'Dokumen dobel',
            'cr_nominal' => 10000,
            'return_docs' => $this->armadaReturnDocsJson($customer),
        ])->assertJson(['status' => -1]);

        $this->post('/declineCashArmada', ['cash_id' => $cr->cash_id])->assertStatus(200);
        $this->assertSame([], CashPengembalianRef::usedMap('armada'));
    }

    public function test_sales_pengembalian_penagihan_is_optional(): void
    {
        $this->actingAsSuperAdminStaff();
        $this->fakePmoReturnDocs();
        $staff = Staff::where('status', 1)->firstOrFail();
        $notes = 'Tanpa penagihan '.uniqid();

        $this->post('/insertCashSales', [
            'staff_id' => $staff->staff_id,
            'bank_id' => 0,
            'oc_transaksi' => 'saldo',
            'photo' => '',
            'cs_aksi' => '3',
            'cs_notes' => $notes,
            'cs_nominal' => 10000,
        ])->assertStatus(200);

        $cs = CashSales::orderByDesc('cs_id')->firstOrFail();
        $this->assertSame(3, (int) $cs->cs_aksi);
        $this->assertDatabaseMissing('cash_pengembalian_refs', [
            'owner_type' => 'sales',
            'owner_id' => $cs->cs_id,
        ]);

        $cashList = $this->getJson('/getCash?'.http_build_query([
            'draw' => 1,
            'start' => 0,
            'length' => 10,
            'search' => ['value' => $notes],
        ]));
        $cashList->assertOk();
        $cashRow = collect($cashList->json('data'))->firstWhere('cash_id', (int) $cs->cash_id);
        $this->assertNotNull($cashRow);
        $this->assertSame([], $cashRow['return_docs'] ?? null);

        // Kas Besar ACC sales mengirim cash_id, sama seperti tombol Terima di /cash.
        $this->post('/acceptCashSales', ['cash_id' => $cs->cash_id])->assertStatus(200);
        $this->assertSame(2, (int) CashSales::find($cs->cs_id)->status);
        $this->assertSame(2, (int) Cash::find($cs->cash_id)->status);

        $cashList = $this->getJson('/getCash?'.http_build_query([
            'draw' => 1,
            'start' => 0,
            'length' => 10,
            'search' => ['value' => $notes],
        ]));
        $cashList->assertOk();
        $cashRow = collect($cashList->json('data'))->firstWhere('cash_id', (int) $cs->cash_id);
        $this->assertNotNull($cashRow);
        $this->assertSame([], $cashRow['return_docs'] ?? null);
        $this->assertNotNull($cashRow['cash_saldo'] ?? null);

        $this->post('/insertCashSales', [
            'staff_id' => $staff->staff_id,
            'bank_id' => 0,
            'oc_transaksi' => 'saldo',
            'photo' => '',
            'cs_aksi' => '3',
            'cs_notes' => 'Dengan penagihan',
            'cs_nominal' => 10000,
            'return_docs' => $this->salesReturnDocsJson($staff),
        ])->assertStatus(200);

        $cs = CashSales::orderByDesc('cs_id')->firstOrFail();
        $this->assertTrue(empty($cs->ref_payment_id));
        $this->assertDatabaseHas('cash_pengembalian_refs', [
            'owner_type' => 'sales',
            'owner_id' => $cs->cs_id,
            'ref_no' => $this->fakePenagihanNo,
        ]);

        $cashList = $this->getJson('/getCash?'.http_build_query([
            'draw' => 1,
            'start' => 0,
            'length' => 10,
            'search' => ['value' => $this->fakePenagihanNo],
        ]));
        $cashList->assertOk();
        $cashRow = collect($cashList->json('data'))->firstWhere('cash_id', (int) $cs->cash_id);
        $this->assertNotNull($cashRow);
        $this->assertSame($this->fakePenagihanNo, $cashRow['return_docs'][0]['no'] ?? null);
    }

    public function test_kas_gudang_autocomplete_still_asks_onschedule_onprocess(): void
    {
        $this->actingAsSuperAdminStaff();
        $this->fakePmoReturnDocs();
        $customer = Customer::where('status', 1)->firstOrFail();
        $this->armadaReturnDocsJson($customer);

        $this->post('/autocompletePengirimanPmo', [
            'customer_id' => $customer->customer_id,
            'keyword' => '',
        ])->assertOk();

        Http::assertSent(function ($request) {
            return str_contains($request->url(), 'getPengirimanNo')
                && str_contains($request->url(), 'onschedule')
                && str_contains($request->url(), 'onprocess')
                && ! str_contains($request->url(), 'pending');
        });
    }
}

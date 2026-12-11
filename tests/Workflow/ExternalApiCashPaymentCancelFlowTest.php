<?php

namespace Tests\Workflow;

use App\Models\Cash;
use App\Models\CashArmada;
use App\Models\CashArmadaDetail;
use App\Models\Customer;
use Tests\Support\ActingAsExternalApiClient;
use Tests\TestCase;

/**
 * PUT /payments/cash/{ref}/cancel — Dompet + Kas Besar, reverse saldo bila ACC.
 */
class ExternalApiCashPaymentCancelFlowTest extends TestCase
{
    use ActingAsExternalApiClient;

    private const STORE = '/api/external/v1/payments/cash';

    private function cancelUrl(string $ref): string
    {
        return self::STORE.'/'.$ref.'/cancel';
    }

    private function createArmada(int $saldo = 0): Customer
    {
        $customer = new Customer();
        $customer->customer_name = 'Cancel Cash Armada';
        $customer->customer_code = 'CXL'.random_int(100000, 999999);
        $customer->customer_notes = 'Armada Cancel Test';
        $customer->customer_saldo = $saldo;
        $customer->status = 1;
        $customer->save();

        return $customer;
    }

    public function test_cancel_pending_operasional_soft_deletes_without_saldo_change(): void
    {
        $headers = $this->externalApiHeaders();
        $armada = $this->createArmada(500000);
        $ref = 'G-CXL-'.uniqid();

        $this->postJson(self::STORE, [
            'ref_payment_id' => $ref,
            'payment_type' => 1,
            'armada_code' => $armada->customer_code,
            'payment_date' => '2026-10-07',
            'payment_amount' => 100000,
            'items' => [
                ['kind' => 'cash', 'type' => 1, 'amount' => 100000, 'notes' => 'Tunai'],
            ],
        ], $headers)->assertStatus(201);

        $this->putJson($this->cancelUrl($ref), [
            'armada_code' => $armada->customer_code,
        ], $headers)
            ->assertStatus(200)
            ->assertJsonPath('meta.already_cancelled', false)
            ->assertJsonPath('meta.saldo_reversed', false)
            ->assertJsonPath('data.0.status', 'deleted');

        $cr = CashArmada::where('ref_payment_id', $ref)->firstOrFail();
        $this->assertSame(0, (int) $cr->status);
        $this->assertSame(0, CashArmadaDetail::where('cr_id', $cr->cr_id)->where('status', 1)->count());
        $this->assertSame(500000, (int) $armada->fresh()->customer_saldo);
    }

    public function test_cancel_accepted_operasional_reverses_saldo(): void
    {
        $headers = $this->externalApiHeaders();
        $armada = $this->createArmada(100000);
        $ref = 'G-CXL-ACC-'.uniqid();

        $this->postJson(self::STORE, [
            'ref_payment_id' => $ref,
            'payment_type' => 1,
            'armada_code' => $armada->customer_code,
            'payment_date' => '2026-10-07',
            'auto_accept' => true,
            'payment_amount' => 1150000,
            'items' => [
                ['kind' => 'cash', 'type' => 1, 'amount' => 1000000, 'notes' => 'Tunai'],
                ['kind' => 'uang_sangu', 'type' => 1, 'amount' => 150000, 'notes' => 'Uang jalan'],
            ],
        ], $headers)->assertStatus(201);

        // Net ACC = 1150000 → saldo 100000 + 1150000 = 1250000
        $this->assertSame(1250000, (int) $armada->fresh()->customer_saldo);

        $this->putJson($this->cancelUrl($ref), [
            'armada_code' => $armada->customer_code,
        ], $headers)
            ->assertStatus(200)
            ->assertJsonPath('meta.saldo_reversed', true)
            ->assertJsonPath('data.0.status', 'deleted');

        $this->assertSame(100000, (int) $armada->fresh()->customer_saldo);
    }

    public function test_cancel_keluar1_soft_deletes_kas_besar_and_dompet(): void
    {
        $headers = $this->externalApiHeaders();
        $armada = $this->createArmada(0);
        $ref = 'G-CXL-K1-'.uniqid();

        $this->postJson(self::STORE, [
            'ref_payment_id' => $ref,
            'payment_type' => 1,
            'armada_code' => $armada->customer_code,
            'payment_date' => '2026-10-07',
            'payment_amount' => 75000,
            'items' => [
                ['kind' => 'cash', 'type' => 3, 'amount' => 75000, 'notes' => 'Keluar 1'],
            ],
        ], $headers)->assertStatus(201);

        $cr = CashArmada::where('ref_payment_id', $ref)->firstOrFail();
        $this->assertSame(1, (int) $cr->ref_direction);
        $this->assertSame(-75000, (int) $cr->cr_nominal);
        $this->assertGreaterThan(0, (int) $cr->cash_id);
        $cashId = (int) $cr->cash_id;

        $this->putJson($this->cancelUrl($ref), [
            'armada_code' => $armada->customer_code,
        ], $headers)
            ->assertStatus(200)
            ->assertJsonPath('meta.saldo_reversed', false);

        $this->assertSame(0, (int) $cr->fresh()->status);
        $this->assertSame(0, (int) Cash::findOrFail($cashId)->status);
        $this->assertSame(0, (int) $armada->fresh()->customer_saldo);
    }

    public function test_cancel_is_idempotent(): void
    {
        $headers = $this->externalApiHeaders();
        $armada = $this->createArmada(0);
        $ref = 'G-CXL-IDEM-'.uniqid();

        $this->postJson(self::STORE, [
            'ref_payment_id' => $ref,
            'payment_type' => 1,
            'armada_code' => $armada->customer_code,
            'payment_date' => '2026-10-07',
            'auto_accept' => true,
            'payment_amount' => 50000,
            'items' => [
                ['kind' => 'cash', 'type' => 1, 'amount' => 50000, 'notes' => 'Tunai'],
            ],
        ], $headers)->assertStatus(201);

        $this->putJson($this->cancelUrl($ref), ['armada_code' => $armada->customer_code], $headers)
            ->assertStatus(200)
            ->assertJsonPath('meta.already_cancelled', false);

        $saldoAfter = (int) $armada->fresh()->customer_saldo;

        $this->putJson($this->cancelUrl($ref), ['armada_code' => $armada->customer_code], $headers)
            ->assertStatus(200)
            ->assertJsonPath('meta.already_cancelled', true)
            ->assertJsonPath('meta.saldo_reversed', false);

        $this->assertSame($saldoAfter, (int) $armada->fresh()->customer_saldo);
    }

    public function test_cancel_unknown_ref_returns_404(): void
    {
        $headers = $this->externalApiHeaders();

        $this->putJson($this->cancelUrl('G-DOES-NOT-EXIST'), [], $headers)
            ->assertStatus(404)
            ->assertJsonPath('error.code', 'PAYMENT_NOT_FOUND');
    }
}

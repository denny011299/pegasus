<?php

namespace Tests\Workflow;

use App\Models\CashArmada;
use App\Models\Customer;
use Tests\Support\ActingAsExternalApiClient;
use Tests\TestCase;

/**
 * Ref. Pengiriman (ref_shipment_id header) pada POST /payments/cash untuk payment_type 1:
 * disimpan di cash_armadas.ref_shipment_id dan dikembalikan di GET /payments/cash/{ref}.
 */
class ExternalApiCashPaymentRefShipmentFlowTest extends TestCase
{
    use ActingAsExternalApiClient;

    private const URL = '/api/external/v1/payments/cash';

    private function createArmada(): Customer
    {
        $customer = new Customer();
        $customer->customer_name = 'RefShp Test Armada';
        $customer->customer_code = 'RSH'.random_int(100000, 999999);
        $customer->customer_notes = 'Armada RefShp Test';
        $customer->status = 1;
        $customer->save();

        return $customer;
    }

    public function test_armada_payment_stores_and_returns_the_shipment_ref(): void
    {
        $headers = $this->externalApiHeaders();
        $armada = $this->createArmada();
        $ref = 'G-RSH-'.uniqid();

        $this->postJson(self::URL, [
            'ref_payment_id' => $ref,
            'payment_type' => 1,
            'armada_code' => $armada->customer_code,
            'payment_date' => '2026-10-12',
            'ref_shipment_id' => ' SHP-RSH-001 ',
            'ref_shipment_no_doc' => ' 00056/FLMNT/10/2026 ',
            'payment_amount' => 50000,
            'items' => [['kind' => 'cash', 'type' => 1, 'amount' => 50000]],
        ], $headers)->assertStatus(201);

        $this->assertSame('SHP-RSH-001', CashArmada::where('ref_payment_id', $ref)->value('ref_shipment_id'));
        $this->assertSame('00056/FLMNT/10/2026', CashArmada::where('ref_payment_id', $ref)->value('ref_shipment_no_doc'));

        $this->getJson('/api/external/v1/payments/cash/'.$ref, $headers)
            ->assertOk()
            ->assertJsonPath('data.0.ref_shipment_id', 'SHP-RSH-001')
            ->assertJsonPath('data.0.ref_shipment_no_doc', '00056/FLMNT/10/2026');
    }

    public function test_armada_payment_without_shipment_ref_stores_null(): void
    {
        $headers = $this->externalApiHeaders();
        $armada = $this->createArmada();
        $ref = 'G-RSH-NONE-'.uniqid();

        $this->postJson(self::URL, [
            'ref_payment_id' => $ref,
            'payment_type' => 1,
            'armada_code' => $armada->customer_code,
            'payment_date' => '2026-10-12',
            'ref_shipment_id' => '   ',
            'payment_amount' => 50000,
            'items' => [['kind' => 'cash', 'type' => 1, 'amount' => 50000]],
        ], $headers)->assertStatus(201)
            ->assertJsonPath('data.0.ref_shipment_id', null);

        $this->assertNull(CashArmada::where('ref_payment_id', $ref)->value('ref_shipment_id'));
    }
}

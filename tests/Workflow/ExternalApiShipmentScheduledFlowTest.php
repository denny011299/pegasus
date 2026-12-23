<?php

namespace Tests\Workflow;

use App\Models\Category;
use App\Models\Customer;
use App\Models\Product;
use App\Models\ProductVariant;
use App\Models\ProductionPlanning;
use App\Models\SalesOrder;
use App\Models\SalesOrderDetail;
use App\Models\ShipmentShortageDocument;
use App\Models\Unit;
use Illuminate\Support\Facades\Schema;
use Tests\Support\ActingAsExternalApiClient;
use Tests\TestCase;

/**
 * External API v1 shipment scheduling — App\Http\Controllers\ExternalApi\V1\ShipmentController::
 * scheduled(). Real warehouse id from the committed seed snapshot: 1 = Gudang Pusat (main), see
 * SalesOrderRetailAndUnitConversionFlowTest's docblock.
 */
class ExternalApiShipmentScheduledFlowTest extends TestCase
{
    use ActingAsExternalApiClient;

    private const MAIN_WAREHOUSE_ID = 1;

    /** sales_orders.status = 4 ("Dijadwalkan"), see migration 2026_08_11_130000_*. */
    private const STATUS_SCHEDULED = 4;

    private function createArmada(): Customer
    {
        $customer = new Customer();
        $customer->customer_name = 'Shipment Test Armada';
        $customer->customer_code = 'SC'.random_int(1000, 9999);
        $customer->customer_notes = 'Armada Test';
        $customer->status = 1;
        $customer->save();

        return $customer;
    }

    private function createUnit(?int $refUnitId): Unit
    {
        $unit = new Unit();
        $unit->unit_name = 'Shipment Test Unit '.uniqid();
        $unit->unit_short_name = 'SU-'.random_int(1000, 9999);
        $unit->ref_unit_id = $refUnitId;
        $unit->status = 1;
        $unit->save();

        return $unit;
    }

    /** @return array{variant: ProductVariant, sku: string} */
    private function createProductFixture(Unit $unit): array
    {
        $category = new Category();
        $category->category_name = 'Shipment Test Category';
        $category->status = 1;
        $category->save();

        $product = new Product();
        $product->product_name = 'Shipment Test Product';
        $product->category_id = $category->category_id;
        $product->product_unit = json_encode([$unit->unit_id]);
        $product->unit_id = $unit->unit_id;
        $product->status = 1;
        $product->save();

        $sku = 'SHP-TEST-'.uniqid();
        $variant = new ProductVariant();
        $variant->product_id = $product->product_id;
        $variant->product_variant_name = 'Shipment Test Variant';
        $variant->product_variant_sku = $sku;
        $variant->product_variant_price = 0;
        $variant->status = 1;
        $variant->save();

        return ['variant' => $variant, 'sku' => $sku];
    }

    private function createStock(ProductVariant $variant, int $unitId, int $qty): void
    {
        \App\Models\ProductStock::withoutGlobalScope('active_warehouse')->create([
            'product_id' => $variant->product_id,
            'product_variant_id' => $variant->product_variant_id,
            'unit_id' => $unitId,
            'warehouse_id' => self::MAIN_WAREHOUSE_ID,
            'ps_stock' => $qty,
            'status' => 1,
        ]);
    }

    public function test_a_request_without_an_api_key_is_rejected(): void
    {
        $this->putJson('/api/external/v1/shipments/scheduled', [
            'ref_shipment_id' => 'SHP-1',
            'scheduled_date' => '2026-07-25',
            'armada_code' => 'X',
            'items' => [],
        ])->assertStatus(401)->assertJson(['success' => false, 'error' => ['code' => 'UNAUTHENTICATED']]);
    }

    public function test_scheduled_creates_a_sales_order_with_status_scheduled_and_no_shortage(): void
    {
        $headers = $this->externalApiHeaders();
        $armada = $this->createArmada();
        $refUnitId = random_int(900000, 999999);
        $unit = $this->createUnit($refUnitId);
        $fx = $this->createProductFixture($unit);
        $this->createStock($fx['variant'], $unit->unit_id, 100);
        $refShipmentId = 'SHP-'.uniqid();

        $response = $this->putJson('/api/external/v1/shipments/scheduled', [
            'ref_shipment_id' => $refShipmentId,
            'scheduled_date' => '2026-07-25',
            'armada_code' => $armada->customer_code,
            'auto_create_shortage_doc' => true,
            'items' => [
                ['sku' => $fx['sku'], 'qty' => 24, 'unit_id' => $refUnitId],
            ],
        ], $headers);

        $response->assertStatus(201)->assertJson([
            'success' => true,
            'data' => [
                'ref_shipment_id' => $refShipmentId,
                'ipm_status' => 1,
                'ipm_status_label' => 'Dijadwalkan',
                'shortage_doc_created' => false,
                'shortage_doc_number' => null,
            ],
        ]);

        $soId = $response->json('data.shipment_internal_id');
        $this->assertNotNull($soId);

        $so = SalesOrder::findOrFail($soId);
        $this->assertSame(self::STATUS_SCHEDULED, (int) $so->status);
        $this->assertSame($refShipmentId, $so->ref_shipment_id);
        $this->assertSame((string) $armada->customer_id, $so->so_customer);
        $this->assertSame('2026-07-25', $so->so_date);
        $this->assertSame(0, (int) $so->so_total);

        $detail = SalesOrderDetail::where('so_id', $soId)->firstOrFail();
        $this->assertSame($fx['variant']->product_variant_id, $detail->product_variant_id);
        $this->assertSame($unit->unit_id, $detail->unit_id, 'sales_order_details.unit_id must be the INTERNAL unit_id, not the ref_unit_id sent in the request');
        $this->assertSame(self::MAIN_WAREHOUSE_ID, $detail->warehouse_id);
        $this->assertSame(24, (int) $detail->sod_qty);
        $this->assertSame(0, (int) $detail->sod_harga);
        $this->assertSame(0, (int) $detail->sod_subtotal);

        $this->assertSame(0, ShipmentShortageDocument::where('so_id', $soId)->count());
    }

    public function test_scheduled_still_creates_the_so_when_stock_is_short_and_creates_a_shortage_doc_when_asked(): void
    {
        $headers = $this->externalApiHeaders();
        $armada = $this->createArmada();
        $refUnitId = random_int(900000, 999999);
        $unit = $this->createUnit($refUnitId);
        $fx = $this->createProductFixture($unit);
        $this->createStock($fx['variant'], $unit->unit_id, 5);
        $refShipmentId = 'SHP-'.uniqid();

        $response = $this->putJson('/api/external/v1/shipments/scheduled', [
            'ref_shipment_id' => $refShipmentId,
            'scheduled_date' => '2026-07-25',
            'armada_code' => $armada->customer_code,
            'auto_create_shortage_doc' => true,
            'items' => [
                ['sku' => $fx['sku'], 'qty' => 24, 'unit_id' => $refUnitId],
            ],
        ], $headers);

        $response->assertStatus(201)->assertJson([
            'success' => true,
            'data' => [
                'ipm_status' => 1,
                'ipm_status_label' => 'Dijadwalkan',
                'shortage_doc_created' => true,
            ],
        ]);

        $soId = $response->json('data.shipment_internal_id');
        $so = SalesOrder::findOrFail($soId);
        $this->assertSame(self::STATUS_SCHEDULED, (int) $so->status, 'shortage must NOT block scheduling');

        $docNumber = $response->json('data.shortage_doc_number');
        $this->assertMatchesRegularExpression('/^BG-\d{4}$/', $docNumber);

        $doc = ShipmentShortageDocument::where('so_id', $soId)->firstOrFail();
        $this->assertSame($docNumber, $doc->doc_number);
        $this->assertSame($refShipmentId, $doc->ref_shipment_id);
        $this->assertCount(1, $doc->items);
        $this->assertSame($fx['sku'], $doc->items[0]['sku']);
        $this->assertSame(24, $doc->items[0]['requested']);
        $this->assertSame(5, $doc->items[0]['available']);
        $this->assertSame(19, $doc->items[0]['shortage']);
    }

    public function test_scheduled_does_not_create_a_shortage_doc_when_not_asked_even_if_short(): void
    {
        $headers = $this->externalApiHeaders();
        $armada = $this->createArmada();
        $refUnitId = random_int(900000, 999999);
        $unit = $this->createUnit($refUnitId);
        $fx = $this->createProductFixture($unit);
        $this->createStock($fx['variant'], $unit->unit_id, 5);
        $refShipmentId = 'SHP-'.uniqid();

        $response = $this->putJson('/api/external/v1/shipments/scheduled', [
            'ref_shipment_id' => $refShipmentId,
            'scheduled_date' => '2026-07-25',
            'armada_code' => $armada->customer_code,
            'auto_create_shortage_doc' => false,
            'items' => [
                ['sku' => $fx['sku'], 'qty' => 24, 'unit_id' => $refUnitId],
            ],
        ], $headers);

        $response->assertStatus(201)->assertJson([
            'success' => true,
            'data' => [
                'ipm_status' => 1,
                'ipm_status_label' => 'Dijadwalkan',
                'shortage_doc_created' => false,
                'shortage_doc_number' => null,
            ],
        ]);

        $soId = $response->json('data.shipment_internal_id');
        $this->assertSame(self::STATUS_SCHEDULED, (int) SalesOrder::findOrFail($soId)->status);
        $this->assertSame(0, ShipmentShortageDocument::where('so_id', $soId)->count());
    }

    public function test_scheduled_upserts_the_same_ref_shipment_id_while_still_dijadwalkan(): void
    {
        $headers = $this->externalApiHeaders();
        $armadaA = $this->createArmada();
        $armadaB = $this->createArmada();
        $refUnitId = random_int(900000, 999999);
        $unit = $this->createUnit($refUnitId);
        $fxA = $this->createProductFixture($unit);
        $fxB = $this->createProductFixture($unit);
        $this->createStock($fxA['variant'], $unit->unit_id, 100);
        $this->createStock($fxB['variant'], $unit->unit_id, 100);
        $refShipmentId = 'SHP-'.uniqid();

        $first = $this->putJson('/api/external/v1/shipments/scheduled', [
            'ref_shipment_id' => $refShipmentId,
            'scheduled_date' => '2026-07-25',
            'armada_code' => $armadaA->customer_code,
            'items' => [
                ['sku' => $fxA['sku'], 'qty' => 1, 'unit_id' => $refUnitId],
            ],
        ], $headers);
        $first->assertStatus(201);
        $soId = $first->json('data.shipment_internal_id');

        $second = $this->putJson('/api/external/v1/shipments/scheduled', [
            'ref_shipment_id' => $refShipmentId,
            'scheduled_date' => '2026-08-01',
            'armada_code' => $armadaB->customer_code,
            'items' => [
                ['sku' => $fxB['sku'], 'qty' => 30, 'unit_id' => $refUnitId],
            ],
        ], $headers);

        $second->assertStatus(200)->assertJson([
            'success' => true,
            'data' => [
                'shipment_internal_id' => $soId,
                'ref_shipment_id' => $refShipmentId,
                'ipm_status' => 1,
                'ipm_status_label' => 'Dijadwalkan',
            ],
        ]);

        $this->assertSame(1, SalesOrder::where('ref_shipment_id', $refShipmentId)->count(), 'must update the same row, not create a second one');

        $so = SalesOrder::findOrFail($soId);
        $this->assertSame('2026-08-01', $so->so_date);
        $this->assertSame((string) $armadaB->customer_id, $so->so_customer);

        $activeDetails = SalesOrderDetail::where('so_id', $soId)->where('status', 1)->get();
        $this->assertCount(1, $activeDetails, 'old items must be replaced, not appended to');
        $this->assertSame($fxB['variant']->product_variant_id, $activeDetails->first()->product_variant_id);
        $this->assertSame(30, (int) $activeDetails->first()->sod_qty);

        $this->assertSame(1, SalesOrderDetail::where('so_id', $soId)->where('status', 0)->count(), 'old item must be soft-deactivated, not left active alongside the new one');
    }

    public function test_scheduled_rejects_updating_a_shipment_that_is_no_longer_dijadwalkan(): void
    {
        $headers = $this->externalApiHeaders();
        $armada = $this->createArmada();
        $refUnitId = random_int(900000, 999999);
        $unit = $this->createUnit($refUnitId);
        $fx = $this->createProductFixture($unit);
        $this->createStock($fx['variant'], $unit->unit_id, 100);
        $refShipmentId = 'SHP-'.uniqid();

        $this->putJson('/api/external/v1/shipments/scheduled', [
            'ref_shipment_id' => $refShipmentId,
            'scheduled_date' => '2026-07-25',
            'armada_code' => $armada->customer_code,
            'items' => [
                ['sku' => $fx['sku'], 'qty' => 1, 'unit_id' => $refUnitId],
            ],
        ], $headers)->assertStatus(201);

        $so = SalesOrder::where('ref_shipment_id', $refShipmentId)->firstOrFail();
        $so->status = 6; // "Sudah Terkirim" — no longer "Dijadwalkan".
        $so->save();

        $retry = $this->putJson('/api/external/v1/shipments/scheduled', [
            'ref_shipment_id' => $refShipmentId,
            'scheduled_date' => '2026-08-01',
            'armada_code' => $armada->customer_code,
            'items' => [
                ['sku' => $fx['sku'], 'qty' => 99, 'unit_id' => $refUnitId],
            ],
        ], $headers);

        $retry->assertStatus(409)->assertJson(['success' => false, 'error' => ['code' => 'SHIPMENT_NOT_UPDATABLE']]);

        $so->refresh();
        $this->assertSame('2026-07-25', $so->so_date, 'nothing about the existing row may change when the update is rejected');
        $detail = SalesOrderDetail::where('so_id', $so->so_id)->where('status', 1)->firstOrFail();
        $this->assertSame(1, (int) $detail->sod_qty);
    }

    public function test_scheduled_auto_creates_an_unknown_armada_code(): void
    {
        // GitHub #187: armada_code that doesn't exist yet is upserted (bare — just the code),
        // not rejected — PMO shouldn't have to call the Armada endpoints before scheduling.
        $headers = $this->externalApiHeaders();
        $refUnitId = random_int(900000, 999999);
        $unit = $this->createUnit($refUnitId);
        $fx = $this->createProductFixture($unit);
        $this->createStock($fx['variant'], $unit->unit_id, 100);
        $newArmadaCode = 'NEW-ARMADA-'.uniqid();

        $this->assertSame(0, Customer::where('customer_code', $newArmadaCode)->count());

        $response = $this->putJson('/api/external/v1/shipments/scheduled', [
            'ref_shipment_id' => 'SHP-'.uniqid(),
            'scheduled_date' => '2026-07-25',
            'armada_code' => $newArmadaCode,
            'items' => [
                ['sku' => $fx['sku'], 'qty' => 1, 'unit_id' => $refUnitId],
            ],
        ], $headers);

        $response->assertStatus(201);

        $customer = Customer::where('customer_code', $newArmadaCode)->first();
        $this->assertNotNull($customer, 'armada_code must be auto-created when it does not exist yet');
        $this->assertSame(1, (int) $customer->status);
        $this->assertNull($customer->customer_pic, 'auto-created armada must be bare — no profile data to invent');
    }

    public function test_scheduled_finds_armada_by_id_armada_when_code_is_omitted(): void
    {
        $headers = $this->externalApiHeaders();
        $armada = $this->createArmada();
        $ref = '99'.random_int(10000000000000, 99999999999999);
        $armada->ref_armada_id = $ref;
        $armada->save();
        $refUnitId = random_int(900000, 999999);
        $unit = $this->createUnit($refUnitId);
        $fx = $this->createProductFixture($unit);
        $this->createStock($fx['variant'], $unit->unit_id, 100);
        $refShipmentId = 'SHP-'.uniqid();

        $response = $this->putJson('/api/external/v1/shipments/scheduled', [
            'ref_shipment_id' => $refShipmentId,
            'scheduled_date' => '2026-07-25',
            'id_armada' => $ref,
            'items' => [
                ['sku' => $fx['sku'], 'qty' => 1, 'unit_id' => $refUnitId],
            ],
        ], $headers);

        $response->assertStatus(201);
        $so = SalesOrder::findOrFail($response->json('data.shipment_internal_id'));
        $this->assertSame((string) $armada->customer_id, $so->so_customer);
    }

    public function test_scheduled_prefers_id_armada_when_code_points_elsewhere(): void
    {
        $headers = $this->externalApiHeaders();
        $byRef = $this->createArmada();
        $byCode = $this->createArmada();
        $ref = '99'.random_int(10000000000000, 99999999999999);
        $byRef->ref_armada_id = $ref;
        $byRef->save();
        $refUnitId = random_int(900000, 999999);
        $unit = $this->createUnit($refUnitId);
        $fx = $this->createProductFixture($unit);
        $this->createStock($fx['variant'], $unit->unit_id, 100);

        $response = $this->putJson('/api/external/v1/shipments/scheduled', [
            'ref_shipment_id' => 'SHP-'.uniqid(),
            'scheduled_date' => '2026-07-25',
            'id_armada' => $ref,
            'armada_code' => $byCode->customer_code,
            'items' => [
                ['sku' => $fx['sku'], 'qty' => 1, 'unit_id' => $refUnitId],
            ],
        ], $headers);

        $response->assertStatus(201);
        $so = SalesOrder::findOrFail($response->json('data.shipment_internal_id'));
        $this->assertSame((string) $byRef->customer_id, $so->so_customer);
        $this->assertSame(1, Customer::where('customer_code', $byCode->customer_code)->count());
    }

    public function test_scheduled_unknown_id_armada_falls_back_to_code_then_creates_linked(): void
    {
        $headers = $this->externalApiHeaders();
        $refUnitId = random_int(900000, 999999);
        $unit = $this->createUnit($refUnitId);
        $fx = $this->createProductFixture($unit);
        $this->createStock($fx['variant'], $unit->unit_id, 100);
        $unknownRef = '99'.random_int(10000000000000, 99999999999999);
        $code = 'NEWARM-'.uniqid();

        $response = $this->putJson('/api/external/v1/shipments/scheduled', [
            'ref_shipment_id' => 'SHP-'.uniqid(),
            'scheduled_date' => '2026-07-25',
            'id_armada' => $unknownRef,
            'armada_code' => $code,
            'items' => [
                ['sku' => $fx['sku'], 'qty' => 1, 'unit_id' => $refUnitId],
            ],
        ], $headers);

        $response->assertStatus(201);
        $created = Customer::where('customer_code', $code)->firstOrFail();
        $this->assertSame($unknownRef, (string) $created->ref_armada_id);
        $so = SalesOrder::findOrFail($response->json('data.shipment_internal_id'));
        $this->assertSame((string) $created->customer_id, $so->so_customer);
    }

    public function test_scheduled_creates_missing_product_variant_and_stock(): void
    {
        $headers = $this->externalApiHeaders();
        $armada = $this->createArmada();
        $refUnitId = random_int(900000, 999999);
        $unit = $this->createUnit($refUnitId);
        $refShipmentId = 'SHP-'.uniqid();
        $sku = 'AUTO-'.uniqid();

        $response = $this->putJson('/api/external/v1/shipments/scheduled', [
            'ref_shipment_id' => $refShipmentId,
            'scheduled_date' => '2026-07-25',
            'armada_code' => $armada->customer_code,
            'items' => [
                ['sku' => $sku, 'qty' => 1, 'unit_id' => $refUnitId],
            ],
        ], $headers);

        $response->assertStatus(201);
        $variant = ProductVariant::where('product_variant_sku', $sku)->firstOrFail();
        $this->assertSame($sku, (string) $variant->product_variant_sku);
        $this->assertGreaterThan(0, \App\Models\ProductStock::withoutGlobalScope('active_warehouse')
            ->where('product_variant_id', $variant->product_variant_id)
            ->where('unit_id', $unit->unit_id)
            ->count());
        $so = SalesOrder::where('ref_shipment_id', $refShipmentId)->firstOrFail();
        $this->assertStringContainsString('[BELUM ADA DI MASTER]', (string) $so->notes);
        $detail = SalesOrderDetail::where('so_id', $so->so_id)->firstOrFail();
        $this->assertSame($variant->product_variant_id, $detail->product_variant_id);
        $this->assertStringStartsWith('[BELUM ADA DI MASTER]', (string) $detail->sod_nama);
    }

    public function test_scheduled_stores_the_optional_ref_nota_id_per_item(): void
    {
        $headers = $this->externalApiHeaders();
        $armada = $this->createArmada();
        $refUnitId = random_int(900000, 999999);
        $unit = $this->createUnit($refUnitId);
        $fx = $this->createProductFixture($unit);
        $this->createStock($fx['variant'], $unit->unit_id, 100);
        $refShipmentId = 'SHP-'.uniqid();

        // 16-digit PMO id (oms_order.id), see GitHub #180 — must round-trip past PHP int range
        // issues the same way ref_unit_id/ref_product_id do.
        $refNotaId = 4328012026102327;

        $response = $this->putJson('/api/external/v1/shipments/scheduled', [
            'ref_shipment_id' => $refShipmentId,
            'scheduled_date' => '2026-07-25',
            'armada_code' => $armada->customer_code,
            'items' => [
                ['sku' => $fx['sku'], 'qty' => 24, 'unit_id' => $refUnitId, 'ref_nota_id' => $refNotaId],
            ],
        ], $headers);

        $response->assertStatus(201);
        $soId = $response->json('data.shipment_internal_id');

        $detail = SalesOrderDetail::where('so_id', $soId)->firstOrFail();
        $this->assertSame($refNotaId, (int) $detail->ref_nota_id);
    }

    public function test_scheduled_leaves_ref_nota_id_null_when_not_sent(): void
    {
        $headers = $this->externalApiHeaders();
        $armada = $this->createArmada();
        $refUnitId = random_int(900000, 999999);
        $unit = $this->createUnit($refUnitId);
        $fx = $this->createProductFixture($unit);
        $this->createStock($fx['variant'], $unit->unit_id, 100);

        $response = $this->putJson('/api/external/v1/shipments/scheduled', [
            'ref_shipment_id' => 'SHP-'.uniqid(),
            'scheduled_date' => '2026-07-25',
            'armada_code' => $armada->customer_code,
            'items' => [
                ['sku' => $fx['sku'], 'qty' => 24, 'unit_id' => $refUnitId],
            ],
        ], $headers);

        $response->assertStatus(201);
        $soId = $response->json('data.shipment_internal_id');

        $detail = SalesOrderDetail::where('so_id', $soId)->firstOrFail();
        $this->assertNull($detail->ref_nota_id);
    }

    public function test_scheduled_resolves_a_sku_that_differs_only_in_case(): void
    {
        // GitHub #181: PMO's sku casing ("HGT160kg") often differs from what's stored in
        // product_variants ("HGT160KG") — Rule::exists() matches case-insensitively (MySQL's
        // default collation) so validation passes, but resolution must ALSO be case-insensitive
        // or this used to crash 500 inserting a null product_variant_id.
        $headers = $this->externalApiHeaders();
        $armada = $this->createArmada();
        $refUnitId = random_int(900000, 999999);
        $unit = $this->createUnit($refUnitId);
        $fx = $this->createProductFixture($unit);
        $this->createStock($fx['variant'], $unit->unit_id, 100);
        $refShipmentId = 'SHP-'.uniqid();

        $mixedCaseSku = strtolower($fx['sku']);
        $this->assertNotSame($fx['sku'], $mixedCaseSku, 'fixture sku must contain uppercase letters for this test to be meaningful');

        $response = $this->putJson('/api/external/v1/shipments/scheduled', [
            'ref_shipment_id' => $refShipmentId,
            'scheduled_date' => '2026-07-25',
            'armada_code' => $armada->customer_code,
            'items' => [
                ['sku' => $mixedCaseSku, 'qty' => 7, 'unit_id' => $refUnitId],
            ],
        ], $headers);

        $response->assertStatus(201);
        $soId = $response->json('data.shipment_internal_id');
        $detail = SalesOrderDetail::where('so_id', $soId)->firstOrFail();
        $this->assertSame($fx['variant']->product_variant_id, $detail->product_variant_id);
        $this->assertSame(7, (int) $detail->sod_qty);
    }

    public function test_scheduled_handles_multiple_items(): void
    {
        $headers = $this->externalApiHeaders();
        $armada = $this->createArmada();
        $refUnitIdA = random_int(900000, 949999);
        $refUnitIdB = random_int(950000, 999999);
        $unitA = $this->createUnit($refUnitIdA);
        $unitB = $this->createUnit($refUnitIdB);
        $fxA = $this->createProductFixture($unitA);
        $fxB = $this->createProductFixture($unitB);
        $this->createStock($fxA['variant'], $unitA->unit_id, 100);
        $this->createStock($fxB['variant'], $unitB->unit_id, 100);

        $response = $this->putJson('/api/external/v1/shipments/scheduled', [
            'ref_shipment_id' => 'SHP-'.uniqid(),
            'scheduled_date' => '2026-07-25',
            'armada_code' => $armada->customer_code,
            'items' => [
                ['sku' => $fxA['sku'], 'qty' => 10, 'unit_id' => $refUnitIdA],
                ['sku' => $fxB['sku'], 'qty' => 20, 'unit_id' => $refUnitIdB],
            ],
        ], $headers);

        $response->assertStatus(201);
        $soId = $response->json('data.shipment_internal_id');
        $this->assertSame(2, SalesOrderDetail::where('so_id', $soId)->count());
    }

    public function test_scheduled_shortage_creates_a_draft_pp_when_production_planning_is_on(): void
    {
        $this->requirePpTables();
        config(['features.production_planning' => true]);

        $headers = $this->externalApiHeaders();
        $armada = $this->createArmada();
        $refUnitId = random_int(900000, 999999);
        $unit = $this->createUnit($refUnitId);
        $fx = $this->createProductFixture($unit);
        $this->createStock($fx['variant'], $unit->unit_id, 5);

        $response = $this->putJson('/api/external/v1/shipments/scheduled', [
            'ref_shipment_id' => 'SHP-'.uniqid(),
            'scheduled_date' => '2026-07-25',
            'armada_code' => $armada->customer_code,
            'auto_create_shortage_doc' => true,
            'items' => [
                ['sku' => $fx['sku'], 'qty' => 24, 'unit_id' => $refUnitId],
            ],
        ], $headers);

        $response->assertStatus(201)->assertJson([
            'success' => true,
            'data' => ['shortage_doc_created' => true],
        ]);

        $soId = (int) $response->json('data.shipment_internal_id');
        $doc = ShipmentShortageDocument::where('so_id', $soId)->firstOrFail();
        $pp = ProductionPlanning::where('shipment_shortage_document_id', $doc->id)->where('status', 1)->first();

        $this->assertNotNull($pp);
        $this->assertSame('draft', $pp->pp_status);
        $this->assertSame($soId, (int) $pp->so_id);
        $this->assertSame(1, ProductionPlanning::where('shipment_shortage_document_id', $doc->id)->where('status', 1)->count());
    }

    public function test_scheduled_shortage_does_not_create_a_draft_pp_when_production_planning_is_off(): void
    {
        $this->requirePpTables();
        config(['features.production_planning' => false]);

        $headers = $this->externalApiHeaders();
        $armada = $this->createArmada();
        $refUnitId = random_int(900000, 999999);
        $unit = $this->createUnit($refUnitId);
        $fx = $this->createProductFixture($unit);
        $this->createStock($fx['variant'], $unit->unit_id, 5);

        $response = $this->putJson('/api/external/v1/shipments/scheduled', [
            'ref_shipment_id' => 'SHP-'.uniqid(),
            'scheduled_date' => '2026-07-25',
            'armada_code' => $armada->customer_code,
            'auto_create_shortage_doc' => true,
            'items' => [
                ['sku' => $fx['sku'], 'qty' => 24, 'unit_id' => $refUnitId],
            ],
        ], $headers);

        $response->assertStatus(201);
        $soId = (int) $response->json('data.shipment_internal_id');
        $doc = ShipmentShortageDocument::where('so_id', $soId)->firstOrFail();
        $this->assertSame(0, ProductionPlanning::where('shipment_shortage_document_id', $doc->id)->count());
    }

    public function test_scheduled_sufficient_stock_does_not_create_a_draft_pp(): void
    {
        $this->requirePpTables();
        config(['features.production_planning' => true]);

        $headers = $this->externalApiHeaders();
        $armada = $this->createArmada();
        $refUnitId = random_int(900000, 999999);
        $unit = $this->createUnit($refUnitId);
        $fx = $this->createProductFixture($unit);
        $this->createStock($fx['variant'], $unit->unit_id, 100);

        $response = $this->putJson('/api/external/v1/shipments/scheduled', [
            'ref_shipment_id' => 'SHP-'.uniqid(),
            'scheduled_date' => '2026-07-25',
            'armada_code' => $armada->customer_code,
            'auto_create_shortage_doc' => true,
            'items' => [
                ['sku' => $fx['sku'], 'qty' => 10, 'unit_id' => $refUnitId],
            ],
        ], $headers);

        $response->assertStatus(201)->assertJson([
            'success' => true,
            'data' => ['shortage_doc_created' => false],
        ]);
        $soId = (int) $response->json('data.shipment_internal_id');
        $this->assertSame(0, ProductionPlanning::where('so_id', $soId)->count());
    }

    public function test_shipped_after_scheduled_shortage_does_not_create_a_second_draft_pp(): void
    {
        $this->requirePpTables();
        config(['features.production_planning' => true]);

        $headers = $this->externalApiHeaders();
        $armada = $this->createArmada();
        $refUnitId = random_int(900000, 999999);
        $unit = $this->createUnit($refUnitId);
        $fx = $this->createProductFixture($unit);
        $this->createStock($fx['variant'], $unit->unit_id, 5);
        $refShipmentId = 'SHP-'.uniqid();

        $scheduled = $this->putJson('/api/external/v1/shipments/scheduled', [
            'ref_shipment_id' => $refShipmentId,
            'scheduled_date' => '2026-07-25',
            'armada_code' => $armada->customer_code,
            'auto_create_shortage_doc' => true,
            'items' => [
                ['sku' => $fx['sku'], 'qty' => 24, 'unit_id' => $refUnitId],
            ],
        ], $headers);
        $scheduled->assertStatus(201);
        $soId = (int) $scheduled->json('data.shipment_internal_id');
        $this->assertSame(1, ProductionPlanning::where('so_id', $soId)->where('status', 1)->count());

        $shipped = $this->postJson('/api/external/v1/shipments/shipped', [
            'ref_shipment_id' => $refShipmentId,
            'shipment_date' => '2026-07-26',
            'armada_code' => $armada->customer_code,
            'status' => 'onprocess',
            'auto_create_shortage_doc' => true,
            'items' => [
                [
                    'variant_sku' => $fx['sku'],
                    'qty' => 24,
                    'unit_id' => $refUnitId,
                    'product_name' => 'AIR AKI HIKARI',
                    'variant_name' => '20 x 400ml',
                ],
            ],
        ], $headers);
        $shipped->assertStatus(200)->assertJson(['success' => true]);
        $this->assertSame(1, ProductionPlanning::where('so_id', $soId)->where('status', 1)->count());
    }

    private function requirePpTables(): void
    {
        if (! Schema::hasTable('production_plannings') || ! Schema::hasTable('production_planning_items')) {
            $this->markTestSkipped('production_plannings tables missing on testing DB');
        }
    }

    public function test_scheduled_finds_variant_by_ref_product_id_and_ignores_sku(): void
    {
        $headers = $this->externalApiHeaders();
        $armada = $this->createArmada();
        $refUnitId = random_int(900000, 999999);
        $unit = $this->createUnit($refUnitId);
        $byRef = $this->createProductFixture($unit);
        $bySku = $this->createProductFixture($unit);
        $ref = '95'.random_int(10000000000000, 99999999999999);
        $byRef['variant']->ref_product_id = $ref;
        $byRef['variant']->save();
        $this->createStock($byRef['variant'], $unit->unit_id, 100);
        $this->createStock($bySku['variant'], $unit->unit_id, 100);

        $response = $this->putJson('/api/external/v1/shipments/scheduled', [
            'ref_shipment_id' => 'SHP-'.uniqid(),
            'scheduled_date' => '2026-07-25',
            'armada_code' => $armada->customer_code,
            'items' => [
                ['sku' => $bySku['sku'], 'ref_product_id' => $ref, 'qty' => 1, 'unit_id' => $refUnitId],
            ],
        ], $headers);

        $response->assertStatus(201);
        $detail = SalesOrderDetail::where('so_id', $response->json('data.shipment_internal_id'))->firstOrFail();
        $this->assertSame($byRef['variant']->product_variant_id, $detail->product_variant_id);
        $this->assertSame($byRef['sku'], $detail->sod_sku);
    }

    public function test_scheduled_falls_back_to_sku_when_ref_product_id_is_unknown(): void
    {
        $headers = $this->externalApiHeaders();
        $armada = $this->createArmada();
        $refUnitId = random_int(900000, 999999);
        $unit = $this->createUnit($refUnitId);
        $fx = $this->createProductFixture($unit);
        $this->createStock($fx['variant'], $unit->unit_id, 100);
        $unknownRef = '95'.random_int(10000000000000, 99999999999999);
        $refShipmentId = 'SHP-'.uniqid();
        $beforeVariants = ProductVariant::count();

        $response = $this->putJson('/api/external/v1/shipments/scheduled', [
            'ref_shipment_id' => $refShipmentId,
            'scheduled_date' => '2026-07-25',
            'armada_code' => $armada->customer_code,
            'items' => [
                ['sku' => $fx['sku'], 'ref_product_id' => $unknownRef, 'qty' => 1, 'unit_id' => $refUnitId],
            ],
        ], $headers);

        $response->assertStatus(201);
        $detail = SalesOrderDetail::where('so_id', $response->json('data.shipment_internal_id'))->firstOrFail();
        $this->assertSame($fx['variant']->product_variant_id, $detail->product_variant_id);
        $this->assertSame($beforeVariants, ProductVariant::count());
        $this->assertNull(ProductVariant::where('ref_product_id', $unknownRef)->first());
    }

    public function test_scheduled_matches_parent_product_ref_when_it_has_one_variant(): void
    {
        $headers = $this->externalApiHeaders();
        $armada = $this->createArmada();
        $refUnitId = random_int(900000, 999999);
        $unit = $this->createUnit($refUnitId);
        $fx = $this->createProductFixture($unit);
        $this->createStock($fx['variant'], $unit->unit_id, 100);
        $parentRef = '95'.random_int(10000000000000, 99999999999999);
        $product = Product::findOrFail($fx['variant']->product_id);
        $product->ref_product_id = $parentRef;
        $product->save();
        $this->assertNull($fx['variant']->fresh()->ref_product_id);
        $beforeVariants = ProductVariant::count();

        $response = $this->putJson('/api/external/v1/shipments/scheduled', [
            'ref_shipment_id' => 'SHP-'.uniqid(),
            'scheduled_date' => '2026-07-25',
            'armada_code' => $armada->customer_code,
            'items' => [
                ['ref_product_id' => $parentRef, 'qty' => 1, 'unit_id' => $refUnitId],
            ],
        ], $headers);

        $response->assertStatus(201);
        $detail = SalesOrderDetail::where('so_id', $response->json('data.shipment_internal_id'))->firstOrFail();
        $this->assertSame($fx['variant']->product_variant_id, $detail->product_variant_id);
        $this->assertSame($beforeVariants, ProductVariant::count());
    }

    public function test_scheduled_does_not_guess_variant_when_parent_product_has_many(): void
    {
        $headers = $this->externalApiHeaders();
        $armada = $this->createArmada();
        $refUnitId = random_int(900000, 999999);
        $unit = $this->createUnit($refUnitId);
        $fx = $this->createProductFixture($unit);
        $parentRef = '95'.random_int(10000000000000, 99999999999999);
        $product = Product::findOrFail($fx['variant']->product_id);
        $product->ref_product_id = $parentRef;
        $product->save();

        $other = new ProductVariant();
        $other->product_id = $product->product_id;
        $other->product_variant_name = 'Shipment Test Variant 2';
        $other->product_variant_sku = 'SHP-TEST-'.uniqid();
        $other->product_variant_price = 0;
        $other->status = 1;
        $other->save();

        $this->putJson('/api/external/v1/shipments/scheduled', [
            'ref_shipment_id' => 'SHP-'.uniqid(),
            'scheduled_date' => '2026-07-25',
            'armada_code' => $armada->customer_code,
            'items' => [
                ['ref_product_id' => $parentRef, 'qty' => 1, 'unit_id' => $refUnitId],
            ],
        ], $headers)->assertStatus(422)->assertJson(['success' => false, 'error' => ['code' => 'VALIDATION_FAILED']]);
    }

    public function test_scheduled_still_finds_variant_by_sku_when_ref_product_id_is_empty(): void
    {
        $headers = $this->externalApiHeaders();
        $armada = $this->createArmada();
        $refUnitId = random_int(900000, 999999);
        $unit = $this->createUnit($refUnitId);
        $fx = $this->createProductFixture($unit);
        $this->createStock($fx['variant'], $unit->unit_id, 100);

        $response = $this->putJson('/api/external/v1/shipments/scheduled', [
            'ref_shipment_id' => 'SHP-'.uniqid(),
            'scheduled_date' => '2026-07-25',
            'armada_code' => $armada->customer_code,
            'items' => [
                ['sku' => $fx['sku'], 'ref_product_id' => '', 'qty' => 1, 'unit_id' => $refUnitId],
            ],
        ], $headers);

        $response->assertStatus(201);
        $detail = SalesOrderDetail::where('so_id', $response->json('data.shipment_internal_id'))->firstOrFail();
        $this->assertSame($fx['variant']->product_variant_id, $detail->product_variant_id);
    }

    public function test_scheduled_does_not_create_a_missing_product_when_a_later_check_fails(): void
    {
        $headers = $this->externalApiHeaders();
        $refUnitId = random_int(900000, 999999);
        $this->createUnit($refUnitId);
        $sku = 'AUTO-'.uniqid();
        // Kode sudah tersambung ke armada PMO lain -> resolusi armada ditolak setelah cek item.
        $taken = $this->createArmada();
        $taken->ref_armada_id = '95'.random_int(10000000000000, 99999999999999);
        $taken->save();

        $this->putJson('/api/external/v1/shipments/scheduled', [
            'ref_shipment_id' => 'SHP-'.uniqid(),
            'scheduled_date' => '2026-07-25',
            'id_armada' => '99'.random_int(10000000000000, 99999999999999),
            'armada_code' => $taken->customer_code,
            'items' => [
                ['sku' => $sku, 'qty' => 1, 'unit_id' => $refUnitId, 'product_name' => 'Hikari'],
            ],
        ], $headers)->assertStatus(422);

        $this->assertNull(ProductVariant::where('product_variant_sku', $sku)->first());
    }

    public function test_scheduled_keeps_an_inactive_product_and_marks_the_line(): void
    {
        $headers = $this->externalApiHeaders();
        $armada = $this->createArmada();
        $refUnitId = random_int(900000, 999999);
        $unit = $this->createUnit($refUnitId);
        $fx = $this->createProductFixture($unit);
        $this->createStock($fx['variant'], $unit->unit_id, 5);
        $ref = (string) random_int(10000000000000, 99999999999999);
        $fx['variant']->ref_product_id = $ref;
        $fx['variant']->status = 0;
        $fx['variant']->save();
        Product::where('product_id', $fx['variant']->product_id)->update(['status' => 0]);
        \App\Models\ProductStock::withoutGlobalScope('active_warehouse')
            ->where('product_variant_id', $fx['variant']->product_variant_id)
            ->update(['status' => 0]);
        $before = Product::count();
        $refShipmentId = 'SHP-'.uniqid();

        $response = $this->putJson('/api/external/v1/shipments/scheduled', [
            'ref_shipment_id' => $refShipmentId,
            'scheduled_date' => '2026-07-25',
            'armada_code' => $armada->customer_code,
            'items' => [
                ['sku' => $fx['sku'], 'ref_product_id' => $ref, 'qty' => 1, 'unit_id' => $refUnitId],
            ],
        ], $headers);

        $response->assertStatus(201);
        $this->assertSame($before, Product::count());
        $fx['variant']->refresh();
        $this->assertSame(0, (int) $fx['variant']->status);
        $this->assertSame(0, (int) Product::where('product_id', $fx['variant']->product_id)->value('status'));
        $this->assertSame(0, (int) \App\Models\ProductStock::withoutGlobalScope('active_warehouse')
            ->where('product_variant_id', $fx['variant']->product_variant_id)->value('status'));
        $so = SalesOrder::where('ref_shipment_id', $refShipmentId)->firstOrFail();
        $this->assertStringContainsString('[PRODUK NONAKTIF DI IPM]', (string) $so->notes);
        $detail = SalesOrderDetail::where('so_id', $so->so_id)->firstOrFail();
        $this->assertSame($fx['variant']->product_variant_id, $detail->product_variant_id);
        $this->assertStringContainsString('[PRODUK NONAKTIF DI IPM]', (string) $detail->sod_nama);

        $acc = \App\Support\SalesOrderApproval::confirm($so, null);
        $this->assertFalse($acc['ok']);
        $this->assertStringContainsString('Produk nonaktif di IPM', (string) ($acc['message'] ?? ''));
        $this->assertSame(0, (int) $fx['variant']->fresh()->status);
    }
}

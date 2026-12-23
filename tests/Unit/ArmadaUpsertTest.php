<?php

namespace Tests\Unit;

use App\Models\Customer;
use App\Support\ArmadaUpsert;
use Tests\TestCase;

/**
 * App\Support\ArmadaUpsert (GitHub #187) — shared by ShipmentController::scheduled()/shipped() so
 * an armada_code that hasn't been created yet (via Sinkronisasi Armada or PUT /armada/{code})
 * doesn't block a shipment from being scheduled/shipped. Semantics mirror
 * MasterArmadaController::update()'s upsert (bare create, reactivate-if-inactive) minus any
 * profile payload, since a shipment body never carries PIC/No Pol/etc.
 */
class ArmadaUpsertTest extends TestCase
{
    public function test_creates_a_bare_customer_when_the_code_does_not_exist(): void
    {
        $code = 'NEW-'.uniqid();

        $customer = ArmadaUpsert::resolveOrCreate($code);

        $this->assertSame($code, $customer->customer_code);
        $this->assertSame(1, (int) $customer->status);
        $this->assertNull($customer->customer_pic);
        $this->assertNull($customer->customer_notes);
        $this->assertNotNull($customer->external_api_synced_at);
    }

    public function test_returns_the_existing_active_customer_untouched(): void
    {
        $customer = new Customer();
        $customer->customer_code = 'EXIST-'.uniqid();
        $customer->customer_name = 'Armada Sudah Ada';
        $customer->customer_pic = 'Budi';
        $customer->status = 1;
        $customer->save();

        $resolved = ArmadaUpsert::resolveOrCreate($customer->customer_code);

        $this->assertSame($customer->customer_id, $resolved->customer_id);
        $this->assertSame('Budi', $resolved->customer_pic, 'existing profile data must not be wiped');
    }

    public function test_reactivates_an_inactive_customer(): void
    {
        $customer = new Customer();
        $customer->customer_code = 'INACTIVE-'.uniqid();
        $customer->customer_name = 'Armada Nonaktif';
        $customer->status = 0;
        $customer->save();

        $resolved = ArmadaUpsert::resolveOrCreate($customer->customer_code);

        $this->assertSame($customer->customer_id, $resolved->customer_id);
        $this->assertSame(1, (int) $resolved->fresh()->status);
    }

    public function test_resolve_prefers_id_armada_over_a_different_code(): void
    {
        $ref = $this->newRef();
        $linked = $this->armada('CUS-'.uniqid(), $ref);
        $sameCodeAsPmo = 'PMO-'.uniqid();

        $resolved = ArmadaUpsert::resolve($ref, $sameCodeAsPmo, ['code' => $sameCodeAsPmo, 'pic' => 'Andi']);

        $this->assertSame($linked->customer_id, $resolved->customer_id);
        $this->assertSame('Andi', $resolved->fresh()->customer_pic);
        $this->assertSame(0, Customer::where('customer_code', $sameCodeAsPmo)->count(), 'must not create a duplicate armada');
    }

    public function test_resolve_falls_back_to_code_and_links_the_ref(): void
    {
        $ref = $this->newRef();
        $byCode = $this->armada('CODE-'.uniqid(), null);

        $resolved = ArmadaUpsert::resolve($ref, $byCode->customer_code);

        $this->assertSame($byCode->customer_id, $resolved->customer_id);
        $this->assertSame($ref, (string) $byCode->fresh()->ref_armada_id);
    }

    public function test_resolve_creates_a_linked_armada_when_neither_matches(): void
    {
        $ref = $this->newRef();
        $code = 'NEWREF-'.uniqid();

        $resolved = ArmadaUpsert::resolve($ref, $code);

        $this->assertSame($code, $resolved->customer_code);
        $this->assertSame($ref, (string) $resolved->ref_armada_id);
        $this->assertSame(1, Customer::where('ref_armada_id', $ref)->count());
    }

    public function test_resolve_rejects_a_code_already_linked_to_another_ref(): void
    {
        $other = $this->armada('TAKEN-'.uniqid(), $this->newRef());

        $this->expectException(\Illuminate\Validation\ValidationException::class);
        ArmadaUpsert::resolve($this->newRef(), $other->customer_code);
    }

    public function test_resolve_unknown_ref_without_code_creates_with_generated_code(): void
    {
        $ref = $this->newRef();

        $resolved = ArmadaUpsert::resolve($ref, null);

        $this->assertSame($ref, (string) $resolved->ref_armada_id);
        $this->assertStringStartsWith('CUS', $resolved->customer_code);
    }

    private function armada(string $code, ?string $ref): Customer
    {
        $customer = new Customer();
        $customer->customer_code = $code;
        $customer->ref_armada_id = $ref;
        $customer->status = 1;
        $customer->save();

        return $customer;
    }

    private function newRef(): string
    {
        return '98'.random_int(10000000000000, 99999999999999);
    }
}

<?php

namespace Tests\Feature;

use App\Models\Warehouse;
use Tests\Support\ActingAsStaff;
use Tests\TestCase;

class PengembalianAccessTest extends TestCase
{
    use ActingAsStaff;

    protected function setUp(): void
    {
        parent::setUp();
        $this->withActiveWarehouse(1);
        Warehouse::whereKey(1)->update(['sidebar_menus' => null]);
    }

    public function test_shipping_alone_cannot_open_returns(): void
    {
        $this->actingAsStaffWithOnlyPermission('Pengiriman', ['view','view_detail','create','edit','delete','others']);
        $this->get('/salesOrder')->assertOk()->assertSee('id="shipping-tab"', false)->assertDontSee('id="customer-return-tab"', false)->assertDontSee('id="cr-add"', false);
        foreach (['customerReturns','customerProductReturns','customerSupplyReturns'] as $route) {
            $this->getJson('/'.$route)->assertForbidden();
            $this->postJson('/'.$route.'/1/accept')->assertForbidden();
        }
    }

    public function test_list_permission_does_not_grant_detail_or_actions(): void
    {
        $this->actingAsStaffWithOnlyPermission('Pengembalian', ['view']);
        $this->get('/salesOrder')->assertOk()->assertSee('id="customer-return-tab"', false)->assertDontSee('id="shipping-tab"', false)->assertDontSee('id="cr-add"', false);
        $this->getJson('/getSalesOrder')->assertForbidden();
        $this->getJson('/customerReturns')->assertOk();
        $this->getJson('/customerReturns/S:1/print')->assertForbidden();
        foreach (['customerReturns','customerProductReturns','customerSupplyReturns'] as $route) {
            foreach (['','?intent=confirm','?intent=edit'] as $intent) {
                $this->getJson('/'.$route.'/1'.$intent)->assertForbidden();
            }
            foreach (['','/1','/1/accept','/1/decline','/1/delete'] as $action) {
                $this->postJson('/'.$route.$action)->assertForbidden();
            }
        }
    }

    public function test_detail_and_create_are_separate_from_approval_and_warehouse_scope(): void
    {
        $this->actingAsStaffWithOnlyPermission('Pengembalian', ['view','view_detail','create']);
        $this->get('/salesOrder')->assertOk()->assertSee('id="cr-add"', false);
        $this->getJson('/customerReturns/S:2147483647')->assertNotFound();
        $this->getJson('/customerReturns/S:2147483647/print')->assertNotFound();
        $this->postJson('/customerReturns/S:1/accept')->assertForbidden();
        Warehouse::whereKey(1)->update(['sidebar_menus' => '["Pengiriman"]']);
        $this->getJson('/customerReturns')->assertForbidden();
        $this->getJson('/salesOrder')->assertForbidden();
    }

    public function test_approval_permission_alone_does_not_bypass_qc_assignment(): void
    {
        $this->actingAsStaffWithOnlyPermission('Pengembalian', ['view', 'others']);
        foreach (['customerReturns', 'customerProductReturns', 'customerSupplyReturns'] as $route) {
            $this->getJson('/'.$route)->assertOk();
            $this->postJson('/'.$route.'/1/accept')->assertForbidden();
            $this->postJson('/'.$route.'/1/decline')->assertForbidden();
        }
    }
}

<?php

namespace Tests\Regression;

use Tests\Support\ActingAsStaff;
use Tests\TestCase;

class ProductionSkalaPermissionTest extends TestCase
{
    use ActingAsStaff;

    protected function setUp(): void
    {
        parent::setUp();
        config(['features.production_planning' => true]);
    }

    public function test_satuan_view_cannot_open_master_skala(): void
    {
        $this->actingAsStaffWithOnlyPermission('Satuan', ['view', 'create', 'edit', 'delete']);

        $this->get('/productionSkala')->assertStatus(403);
        $this->get('/getProductionSkala')->assertStatus(403);
    }

    public function test_skala_view_can_open_master_skala(): void
    {
        $this->actingAsStaffWithOnlyPermission('Skala', ['view']);

        $this->get('/productionSkala')->assertStatus(200);
        $this->get('/getProductionSkala')->assertOk();
    }

    public function test_planning_view_can_read_skala_list_but_not_master_page(): void
    {
        $this->actingAsStaffWithOnlyPermission('Production Planning', ['view']);

        $this->get('/getProductionSkala')->assertOk();
        $this->get('/productionSkala')->assertStatus(403);
    }

    public function test_skala_view_cannot_create(): void
    {
        $this->actingAsStaffWithOnlyPermission('Skala', ['view']);

        $this->post('/insertProductionSkala', [
            'code' => 'ZZ-TEST',
            'name' => 'Skala tes izin',
        ])->assertStatus(403);
    }
}

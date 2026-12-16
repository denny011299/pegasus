<?php

namespace Tests\Workflow;

use Tests\Support\ActingAsStaff;
use Tests\TestCase;

class StockOpnameListServerSideTest extends TestCase
{
    use ActingAsStaff;

    public function test_list_without_draw_stays_an_array(): void
    {
        $this->actingAsSuperAdminStaff();

        $produk = $this->get('/getStockOpname');
        $produk->assertStatus(200);
        $this->assertIsArray($produk->json());
        $this->assertArrayNotHasKey('draw', $produk->json());

        $bahan = $this->get('/getStockOpnameBahan');
        $bahan->assertStatus(200);
        $this->assertIsArray($bahan->json());
        $this->assertArrayNotHasKey('draw', $bahan->json());
    }

    public function test_draw_returns_one_page_and_keeps_legacy_shape_separate(): void
    {
        $this->actingAsSuperAdminStaff();

        $page = $this->get('/getStockOpname?draw=1&start=0&length=10');
        $page->assertStatus(200);
        $page->assertJsonStructure(['draw', 'recordsTotal', 'recordsFiltered', 'data']);
        $this->assertSame(1, (int) $page->json('draw'));
        $this->assertLessThanOrEqual(10, count($page->json('data')));
        $this->assertGreaterThanOrEqual(count($page->json('data')), (int) $page->json('recordsFiltered'));

        $bahan = $this->get('/getStockOpnameBahan?draw=2&start=0&length=10');
        $bahan->assertStatus(200);
        $bahan->assertJsonStructure(['draw', 'recordsTotal', 'recordsFiltered', 'data']);
        $this->assertSame(2, (int) $bahan->json('draw'));
        $this->assertLessThanOrEqual(10, count($bahan->json('data')));
    }

    public function test_page_two_does_not_repeat_page_one_when_more_than_one_page(): void
    {
        $this->actingAsSuperAdminStaff();

        $first = $this->get('/getStockOpname?draw=1&start=0&length=10')->json();
        if ((int) $first['recordsFiltered'] <= 10) {
            $this->markTestSkipped('Kurang dari 2 halaman.');
        }

        $second = $this->get('/getStockOpname?draw=2&start=10&length=10')->json();
        $firstIds = collect($first['data'])->pluck('sto_id');
        $secondIds = collect($second['data'])->pluck('sto_id');
        $this->assertTrue($firstIds->intersect($secondIds)->isEmpty());
    }
}

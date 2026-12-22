<?php

namespace Tests\Unit;

use App\Support\DevManualSync\ProductManualService;
use PHPUnit\Framework\TestCase;
use ReflectionMethod;

class ProductManualReviewRemapTest extends TestCase
{
    public function test_similar_name_with_different_ref_stays_in_review(): void
    {
        $flow = $this->classify(
            [$this->ipm(1, 'Hikari Super', '100', '100', 'SKU1')],
            [$this->pmo('200', 'Hikari Super 400ml', 'LAIN200')]
        );

        $this->assertCount(1, $flow['review']);
        $this->assertTrue($flow['review'][0]['remap']);
        $this->assertNull($flow['review'][0]['suggested_variant_id']);
        $this->assertTrue($flow['review'][0]['candidates'][0]['remap']);
        $this->assertSame('100', $flow['review'][0]['candidates'][0]['current_ref']);
    }

    public function test_several_similar_options_still_show_when_refs_differ(): void
    {
        $flow = $this->classify(
            [
                $this->ipm(1, 'Hikari Super', '100', '100', 'SKU1'),
                $this->ipm(2, 'Hikari Super 400', '300', '300', 'SKU2'),
            ],
            [$this->pmo('200', 'Hikari Super 400ml', 'LAIN200')]
        );

        $this->assertCount(1, $flow['review']);
        $ids = array_column($flow['review'][0]['candidates'], 'variant_id');
        sort($ids);
        $this->assertSame([1, 2], $ids);
        $this->assertTrue($flow['review'][0]['candidates'][0]['remap']);
        $this->assertTrue($flow['review'][0]['candidates'][1]['remap']);
    }

    public function test_linked_product_still_shows_other_similar_ref(): void
    {
        $flow = $this->classify(
            [
                $this->ipm(1, 'Produk Lama', '200', '200', 'OLD'),
                $this->ipm(2, 'Hikari Super', '100', '100', 'SKU2'),
            ],
            [$this->pmo('200', 'Hikari Super 400ml', 'LAIN200', [['product_variant_id' => 1]])]
        );

        $this->assertSame('linked', $flow['bucket']['200']);
        $this->assertCount(1, $flow['review']);
        $byId = [];
        foreach ($flow['review'][0]['candidates'] as $cand) {
            $byId[$cand['variant_id']] = $cand;
        }
        $this->assertSame('current', $byId[1]['match']);
        $this->assertTrue($byId[2]['remap']);
        $this->assertSame('100', $byId[2]['current_ref']);
        $this->assertNull($flow['review'][0]['suggested_variant_id']);
    }

    public function test_correct_ref_with_wrong_sku_is_listed_for_sync(): void
    {
        $flow = $this->classify(
            [$this->ipm(1, 'Hikari Super', '200', '200', 'SKU1')],
            [$this->pmo('200', 'Hikari Super 400ml', 'LAIN200', [['product_variant_id' => 1]])]
        );

        $this->assertCount(1, $flow['review']);
        $this->assertSame('LAIN200', $flow['review'][0]['candidates'][0]['target_sku']);
        $this->assertSame('linked', $flow['bucket']['200']);
    }

    public function test_correct_ref_and_sku_are_finished_even_with_similar_candidates(): void
    {
        $flow = $this->classify([
            $this->ipm(1, 'Hikari Super', '200', '200', 'LAIN200'),
            $this->ipm(2, 'Hikari Super 400ml', '100', '100', 'SKU2'),
        ], [$this->pmo('200', 'Hikari Super 400ml', 'LAIN200', [['product_variant_id' => 1]])]);

        $this->assertSame([], $flow['exact']);
        $this->assertSame([], $flow['review']);
        $this->assertSame('linked', $flow['bucket']['200']);
    }

    public function test_sku_match_with_different_ref_stays_in_review(): void
    {
        $flow = $this->classify(
            [$this->ipm(1, 'Nama IPM Beda', '100', '100', 'PMO200')],
            [$this->pmo('200', 'Nama PMO Lain', 'PMO200')]
        );

        $this->assertCount(1, $flow['review']);
        $this->assertTrue($flow['review'][0]['candidates'][0]['remap']);
        $this->assertSame('sku', $flow['review'][0]['candidates'][0]['match']);
        $this->assertNull($flow['review'][0]['suggested_variant_id']);
    }

    /** @param  list<array<string, mixed>>  $ipm  @param  list<array<string, mixed>>  $pmo */
    private function classify(array $ipm, array $pmo): array
    {
        $method = new ReflectionMethod(ProductManualService::class, 'classifyByName');
        $method->setAccessible(true);

        return $method->invoke(new ProductManualService(), $ipm, $pmo);
    }

    /** @return array<string, mixed> */
    private function ipm(int $id, string $name, ?string $variantRef, ?string $productRef, string $sku): array
    {
        return [
            'product_id' => $id,
            'product_name' => $name,
            'status' => 1,
            'product_ref' => $productRef,
            'variants' => [[
                'variant_id' => $id,
                'variant_name' => $name,
                'status' => 1,
                'sku' => $sku,
                'ref_product_id' => $variantRef,
                'product_ref' => $productRef,
            ]],
        ];
    }

    /**
     * @param  list<array<string, mixed>>  $ipmProducts
     * @return array<string, mixed>
     */
    private function pmo(string $id, string $name, string $sku, array $ipmProducts = []): array
    {
        return [
            'id' => $id,
            'name' => $name,
            'sku' => $sku,
            'skus' => [$sku],
            'category' => 'Pakan',
            'default_unit_name' => 'PCS',
            'is_active' => 1,
            'variants' => [['name' => $name, 'sku' => $sku]],
            'ipm_products' => $ipmProducts,
        ];
    }
}

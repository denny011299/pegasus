<?php

namespace Tests\Unit;

use App\Support\DevManualSync\ProductManualService;
use PHPUnit\Framework\TestCase;
use ReflectionMethod;

class ProductManualRemapNameTest extends TestCase
{
    public function test_same_name_still_suggests_unlinked_variant(): void
    {
        $flow = $this->classify(
            [$this->ipm(1, 'Hikari 400ml', null, null)],
            [$this->pmo('200', 'Hikari 400ml')]
        );

        $this->assertCount(1, $flow['exact']);
        $this->assertFalse($flow['exact'][0]['remap']);
        $this->assertTrue($flow['exact'][0]['unique']);
        $this->assertSame('200', $flow['exact'][0]['pmo_product_id']);
    }

    public function test_linked_variant_with_different_name_match_stays_visible_for_remap(): void
    {
        $flow = $this->classify(
            [$this->ipm(1, 'Hikari 400ml', '100', '100')],
            [
                $this->pmo('100', 'Produk Lama', [['product_variant_id' => 1]]),
                $this->pmo('200', 'Hikari 400ml'),
            ]
        );

        $this->assertCount(1, $flow['exact']);
        $this->assertTrue($flow['exact'][0]['remap']);
        $this->assertFalse($flow['exact'][0]['unique']);
        $this->assertSame('200', $flow['exact'][0]['pmo_product_id']);
        $this->assertSame('100', $flow['exact'][0]['current_ref']);
    }

    public function test_linked_variant_whose_name_matches_current_ref_is_not_listed(): void
    {
        $flow = $this->classify(
            [$this->ipm(1, 'Hikari 400ml', '200', '200')],
            [$this->pmo('200', 'Hikari 400ml', [['product_variant_id' => 1]])]
        );

        $this->assertSame([], $flow['exact']);
        $this->assertSame('linked', $flow['bucket']['200']);
    }

    public function test_product_ref_without_variant_ref_is_remap_when_name_points_elsewhere(): void
    {
        $flow = $this->classify(
            [$this->ipm(1, 'Hikari 400ml', null, '100')],
            [$this->pmo('200', 'Hikari 400ml')]
        );

        $this->assertCount(1, $flow['exact']);
        $this->assertTrue($flow['exact'][0]['remap']);
        $this->assertSame('100', $flow['exact'][0]['current_ref']);
    }

    public function test_product_ref_that_matches_the_same_name_is_still_a_normal_pair(): void
    {
        $flow = $this->classify(
            [$this->ipm(1, 'Hikari 400ml', null, '200')],
            [$this->pmo('200', 'Hikari 400ml')]
        );

        $this->assertCount(1, $flow['exact']);
        $this->assertFalse($flow['exact'][0]['remap']);
        $this->assertTrue($flow['exact'][0]['unique']);
    }

    /** @param  list<array<string, mixed>>  $ipm  @param  list<array<string, mixed>>  $pmo */
    private function classify(array $ipm, array $pmo): array
    {
        $method = new ReflectionMethod(ProductManualService::class, 'classifyByName');
        $method->setAccessible(true);

        return $method->invoke(new ProductManualService(), $ipm, $pmo);
    }

    /** @return array<string, mixed> */
    private function ipm(int $id, string $name, ?string $variantRef, ?string $productRef): array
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
                'sku' => 'SKU'.$id,
                'ref_product_id' => $variantRef,
                'product_ref' => $productRef,
            ]],
        ];
    }

    /**
     * @param  list<array<string, mixed>>  $ipmProducts
     * @return array<string, mixed>
     */
    private function pmo(string $id, string $name, array $ipmProducts = []): array
    {
        return [
            'id' => $id,
            'name' => $name,
            'sku' => 'PMO'.$id,
            'skus' => ['PMO'.$id],
            'category' => 'Pakan',
            'default_unit_name' => 'PCS',
            'is_active' => 1,
            'variants' => [['name' => $name, 'sku' => 'PMO'.$id]],
            'ipm_products' => $ipmProducts,
        ];
    }
}

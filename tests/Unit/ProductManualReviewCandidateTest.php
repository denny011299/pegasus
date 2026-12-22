<?php

namespace Tests\Unit;

use App\Support\DevManualSync\ProductManualService;
use PHPUnit\Framework\TestCase;
use ReflectionMethod;

class ProductManualReviewCandidateTest extends TestCase
{
    public function test_name_candidate_keeps_independent_sku_badge(): void
    {
        $flow = $this->classify(
            [$this->ipm(63, 'HIKARI SHIELD 24 X 50 GR', 'SHIELD', 'HS50GR', 1)],
            [$this->pmo('6707122024080349', 'HIKARI SHIELD 24 X 50 GR', 'HS50GR')]
        );

        $candidate = $flow['review'][0]['candidates'][0];
        $this->assertSame('similar', $candidate['match']);
        $this->assertSame('exact', $candidate['sku_match']);
    }

    public function test_all_inactive_candidates_can_move_to_creation_after_confirmation(): void
    {
        $inactiveProduct = $this->ipm(6, 'Air Aki Pegasus', '30 LITER', 'OLD', 1);
        $inactiveProduct['status'] = 0;
        $flow = $this->classify([
            $this->ipm(5, 'Air Aki Pegasus', '30 LITER', 'AAP30L', 0),
            $inactiveProduct,
        ], [$this->pmo('9108', 'AIR AKI PEGASUS 30 LITER', 'Aap30ltr')]);

        $row = $flow['review'][0];
        $this->assertCount(2, $row['candidates']);
        $this->assertTrue($row['inactive_candidates_only']);
        $this->assertFalse($row['create_locked']);
        $this->assertFalse($row['inactive_conflict']);
        $this->assertNull($row['suggested_variant_id']);
        $check = new ReflectionMethod(ProductManualService::class, 'createBlockedByName');
        $service = new ProductManualService();
        $this->assertFalse($check->invoke($service, '9108', $row['name'], $flow, [])['ok']);
        $this->assertNull($check->invoke($service, '9108', $row['name'], $flow, ['9108' => true]));
    }

    public function test_inactive_owner_still_reserves_its_sku_in_stage_three(): void
    {
        $flow = $this->classify(
            [$this->ipm(5, 'Air Aki Pegasus', '30 LITER', 'AAP30LTR', 0)],
            [$this->pmo('9108', 'AIR AKI PEGASUS 30 LITER', 'Aap30ltr')]
        );
        $this->assertFalse($flow['review'][0]['create_locked']);
        $this->assertTrue($flow['review'][0]['inactive_conflict']);
    }

    public function test_unique_name_is_not_displaced_by_a_similar_sku(): void
    {
        $flow = $this->classify([
            $this->ipm(1, 'Hikari', '30 LITER', 'OLD', 1),
            $this->ipm(2, 'Produk Lain', 'Besar', 'hktp30l', 1),
        ], [$this->pmo('1308', 'Hikari 30 LITER', 'hktp30ltr')]);

        $this->assertSame('exact', $flow['bucket']['1308']);
        $this->assertSame([1], array_column($flow['exact'][0]['candidates'], 'variant_id'));
    }

    public function test_same_sku_on_another_variant_requires_review_before_writing(): void
    {
        $flow = $this->classify([
            $this->ipm(1, 'Hikari', '30 LITER', 'OLD', 1),
            $this->ipm(2, 'Produk Lain', 'Besar', 'HKTP30L', 1),
        ], [$this->pmo('1308', 'Hikari 30 LITER', 'hktp30l')]);

        $this->assertSame('review', $flow['bucket']['1308']);
        $this->assertTrue($flow['review'][0]['create_locked']);
    }

    public function test_name_match_also_lists_variant_that_owns_the_sku(): void
    {
        $flow = $this->classify(
            [
                $this->ipm(51, 'HIKARI TYRE POLISH & DASHBOARD', '30 LITER', 'HKTP30L', 0),
                $this->ipm(72, 'HIKARI TYRE POLISH', '30 LITER', 'HKTP30LTR', 1),
            ],
            [$this->pmo('1308', 'HIKARI TYRE POLISH & DASHBOARD 30 LITER', 'hktp30ltr')]
        );

        $this->assertCount(1, $flow['review']);
        $this->assertFalse($flow['review'][0]['inactive_candidates_only']);
        $this->assertTrue($flow['review'][0]['create_locked']);
        $ids = array_column($flow['review'][0]['candidates'], 'variant_id');
        sort($ids);
        $this->assertSame([51, 72], $ids);
        $this->assertStringContainsString('SKU', $flow['review'][0]['note']);
    }

    public function test_similar_sku_is_listed_when_name_does_not_match(): void
    {
        $flow = $this->classify(
            [$this->ipm(8, 'Produk Lain', 'Besar', 'hktp30l', 1)],
            [$this->pmo('1308', 'Nama PMO Beda', 'hktp30ltr')]
        );

        $this->assertSame('review', $flow['bucket']['1308']);
        $this->assertSame(8, $flow['review'][0]['candidates'][0]['variant_id']);
        $this->assertSame('sku-similar', $flow['review'][0]['candidates'][0]['match']);
        $this->assertSame('similar', $flow['review'][0]['candidates'][0]['sku_match']);
        $this->assertFalse($flow['review'][0]['create_locked']);
        $check = new ReflectionMethod(ProductManualService::class, 'createBlockedByName');
        $service = new ProductManualService();
        $this->assertFalse($check->invoke($service, '1308', 'Nama PMO Beda', $flow, [])['ok']);
        $this->assertNull($check->invoke($service, '1308', 'Nama PMO Beda', $flow, ['1308' => true]));
    }

    /** @param  list<array<string, mixed>>  $ipm  @param  list<array<string, mixed>>  $pmo */
    private function classify(array $ipm, array $pmo): array
    {
        $method = new ReflectionMethod(ProductManualService::class, 'classifyByName');
        $method->setAccessible(true);

        return $method->invoke(new ProductManualService(), $ipm, $pmo);
    }

    /** @return array<string, mixed> */
    private function ipm(int $id, string $product, string $variant, string $sku, int $status): array
    {
        return [
            'product_id' => $id,
            'product_name' => $product,
            'status' => 1,
            'product_ref' => null,
            'variants' => [[
                'variant_id' => $id,
                'variant_name' => $variant,
                'status' => $status,
                'sku' => $sku,
                'ref_product_id' => null,
                'product_ref' => null,
            ]],
        ];
    }

    /** @return array<string, mixed> */
    private function pmo(string $id, string $name, string $sku): array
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
            'ipm_products' => [],
        ];
    }
}

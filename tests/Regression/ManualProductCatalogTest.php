<?php

namespace Tests\Regression;

use App\Support\DevManualSync\ManualProductCatalog;
use Illuminate\Support\Facades\DB;
use Tests\TestCase;

class ManualProductCatalogTest extends TestCase
{
    private function row(string $id, string $name, string $sku, int $active = 1): array
    {
        return [
            'id' => $id, 'name' => $name, 'is_active' => $active, 'category' => 'Test',
            'default_unit_id' => '99881', 'default_unit_name' => 'PCS',
            'sku' => $sku, 'skus' => [$sku], 'variants' => [['name' => $name, 'sku' => $sku]],
        ];
    }

    public function test_only_active_owner_can_keep_existing_sku_with_inactive_duplicates(): void
    {
        $catalog = new ManualProductCatalog();
        $sku = 'HGT'.uniqid().'KG';
        $row = $this->row('2109012025024759', 'HIKARI GREENTECH 160 KG', strtolower($sku));
        $variants = DB::table('product_variants')->orderBy('product_variant_id')->limit(4)->get();
        [$old, $target, $second, $other] = $variants->all();
        DB::table('products')->whereIn('product_id', $variants->pluck('product_id'))
            ->update(['status' => 1, 'ref_product_id' => null]);
        $variant = fn ($v) => DB::table('product_variants')->where('product_variant_id', $v->product_variant_id);
        foreach ($variants as $v) {
            $variant($v)->update(['status' => (int) ($v === $target || $v === $other),
                'ref_product_id' => null, 'product_variant_sku' => $v === $other ? 'OTHER'.uniqid() : $sku]);
        }
        $catalog->store([$row]);
        $input = fn ($v) => ['mappings' => [[
            'from_variant_id' => $v->product_variant_id, 'pmo_product_id' => $row['id'],
        ]]];
        $this->assertFalse($catalog->preview($input($old))['ok']);
        $this->assertFalse($catalog->preview($input($other))['ok']);
        $variant($second)->update(['status' => 1]);
        $this->assertFalse($catalog->preview($input($target))['ok']);
        $variant($second)->update(['status' => 0]);
        $before = [$variant($old)->first(), $variant($second)->first()];
        $this->assertTrue($catalog->preview($input($target))['ok']);
        $this->assertTrue($catalog->save($input($target) + [
            'catalog_version' => $catalog->catalog()['catalog_version'],
        ])['ok']);
        $this->assertEquals($before, [$variant($old)->first(), $variant($second)->first()]);
        $this->assertSame($row['sku'], $variant($target)->value('product_variant_sku'));
        $this->assertSame($row['id'], (string) $variant($target)->value('ref_product_id'));
        $this->assertSame(1, $catalog->catalog()['flow_counts']['linked']);
    }

    public function test_active_only_name_match_and_saved_confirmation_survive_refresh(): void
    {
        $store = new ManualProductCatalog();
        $name = 'XR '.uniqid();
        $row = $this->row('881231901', $name, 'SKU-'.uniqid());
        $inactive = $this->row('881231902', $name, 'OFF', 0);
        $v = DB::table('product_variants')->first();
        $productId = DB::table('products')->insertGetId([
            'product_name' => $name, 'status' => 1, 'product_unit' => '[1]',
            'category_id' => DB::table('categories')->value('category_id'), 'unit_id' => 1,
        ], 'product_id');
        DB::table('product_variants')->where('product_variant_id', $v->product_variant_id)
            ->update(['product_id' => $productId, 'product_variant_name' => $name, 'product_variant_sku' => 'DIFFERENT', 'ref_product_id' => null, 'status' => 1]);
        $store->store([$row, $inactive]);
        $catalog = $store->catalog();
        $this->assertSame([$row['id']], array_column($catalog['pmo_products'], 'id'));
        $this->assertCount(1, $catalog['name_matches']);
        $input = ['catalog_version' => $catalog['catalog_version'], 'mappings' => [
            ['from_variant_id' => $v->product_variant_id, 'pmo_product_id' => $row['id']],
        ]];
        $this->assertTrue($store->save($input)['ok']);
        $this->assertSame($row['sku'], DB::table('product_variants')->where('product_variant_id', $v->product_variant_id)->value('product_variant_sku'));
        $this->assertSame(0, $store->store([$row, $inactive])['new']);
        $this->assertSame(1, $store->catalog()['flow_counts']['linked']);
        $row = $this->row($row['id'], $name, 'NEW-'.uniqid());
        $this->assertSame(1, $store->store([$row, $inactive])['changed']);
        $catalog = $store->catalog();
        $this->assertCount(1, $catalog['review_pmo']);
        $store->save(['catalog_version' => $catalog['catalog_version'], 'keep' => [$row['id'] => $v->product_variant_id],
            'mappings' => $input['mappings']]);
        $this->assertSame(1, $store->catalog()['flow_counts']['linked']);
        $row['is_active'] = 0;
        $store->store([$row, $inactive]);
        $this->assertSame([], $store->catalog()['pmo_products']);
        $this->expectException(\RuntimeException::class);
        $store->save($input);
    }

    public function test_keep_survives_refresh_and_returns_to_review_if_ipm_changes(): void
    {
        $store = new ManualProductCatalog();
        $row = $this->row('881231999', 'Nama PMO berbeda', 'KEEP'.uniqid());
        $variantId = DB::table('product_variants')->value('product_variant_id');
        $variant = DB::table('product_variants')->where('product_variant_id', $variantId);
        $variant->update(['ref_product_id' => $row['id'], 'product_variant_sku' => $row['sku']]);
        $store->store([$row]);
        $data = $store->catalog();
        $this->assertCount(1, $data['review_pmo']);
        $store->save(['catalog_version' => $data['catalog_version'], 'keep' => [$row['id'] => $variantId]]);
        $store->store([$row]);
        $this->assertSame(1, $store->catalog()['flow_counts']['linked']);
        $variant->update(['product_variant_sku' => 'CHANGED'.uniqid()]);
        $this->assertCount(1, $store->catalog()['review_pmo']);
    }

    public function test_inactive_and_other_ref_candidates_can_be_declined_without_remapping(): void
    {
        $store = new ManualProductCatalog();
        $name = 'TESTGREASE'.uniqid();
        $row = $this->row('3412092024135859', $name.' 4 KG', 'HKSG'.uniqid());
        $ids = DB::table('product_variants')->orderBy('product_variant_id')->limit(3)->pluck('product_variant_id');
        $variants = DB::table('product_variants')->whereIn('product_variant_id', $ids);
        $productId = DB::table('products')->insertGetId([
            'product_name' => $name, 'status' => 1, 'product_unit' => '[1]',
            'category_id' => DB::table('categories')->value('category_id'), 'unit_id' => 1,
        ], 'product_id');
        (clone $variants)->update(['product_id' => $productId, 'product_variant_name' => '4 KG',
            'status' => 0, 'ref_product_id' => null, 'product_variant_sku' => 'OLD'.uniqid()]);
        $active = DB::table('product_variants')->where('product_variant_id', $ids[2]);
        $active->update(['status' => 1, 'ref_product_id' => '8205022025085251',
            'product_variant_name' => '4 X 4 KG', 'product_variant_sku' => 'OTHER'.uniqid()]);
        DB::table('units')->where('unit_id', DB::table('units')->value('unit_id'))
            ->update(['ref_unit_id' => $row['default_unit_id']]);
        $store->store([$row]);
        $data = $store->catalog();
        $review = $data['review_pmo'][0];
        $this->assertCount(3, $review['candidates']);
        $this->assertFalse($review['create_locked']);
        $this->assertFalse($review['inactive_conflict']);
        $create = ['creates' => [$row['id']], 'category_ids' => [
            $row['id'] => DB::table('categories')->where('status', 1)->value('category_id'),
        ]];
        $this->assertFalse($store->preview($create)['ok']);
        $before = (clone $variants)->get();
        $store->save(['catalog_version' => $data['catalog_version'], 'mark_absent' => [$row['id']]]);
        $store->store([$row]);
        $this->assertTrue($store->catalog()['confirmed_absent'][$row['id']]);
        $this->assertTrue($store->preview($create)['ok']);
        $this->assertEquals($before, (clone $variants)->get());

        $active->update(['product_variant_sku' => $row['sku']]);
        $this->assertTrue($store->catalog()['review_pmo'][0]['inactive_conflict']);
        $this->assertFalse($store->preview($create)['ok']);
        $active->update(['ref_product_id' => null]);
        $this->assertTrue($store->catalog()['review_pmo'][0]['create_locked']);
        $active->update(['ref_product_id' => $row['id']]);
        $this->assertTrue($store->catalog()['review_pmo'][0]['create_locked']);
    }

    public function test_step_three_creates_separate_products_and_rejects_group_or_attach(): void
    {
        $store = new ManualProductCatalog();
        $name = 'SYNC TEST '.uniqid();
        $first = $this->row('881231911', $name.' 1 LITER', 'NEW'.uniqid());
        $second = $this->row('881231912', $name.' 5 LITER', 'NEW'.uniqid());
        $categoryName = 'Category '.uniqid();
        $categoryId = DB::table('categories')->insertGetId(['category_name' => $categoryName, 'status' => 1], 'category_id');
        $otherCategoryId = DB::table('categories')->insertGetId(['category_name' => 'Other '.uniqid(), 'status' => 1], 'category_id');
        $inactiveCategoryId = DB::table('categories')->insertGetId(['category_name' => 'Inactive '.uniqid(), 'status' => 0], 'category_id');
        $first['category'] = strtoupper($categoryName);
        $second['category'] = 'Unmatched '.uniqid();
        DB::table('units')->where('unit_id', DB::table('units')->value('unit_id'))
            ->update(['ref_unit_id' => $first['default_unit_id']]);
        $store->store([$first, $second]);
        $data = $store->catalog();
        $this->assertSame($categoryId, $data['suggested_categories'][$first['id']]);
        $suggest = new \ReflectionMethod($store, 'suggestCategory');
        $this->assertSame($categoryId, $suggest->invoke($store, $categoryName.' Hikari', $data['ipm_categories']));
        $this->assertSame($categoryId, $suggest->invoke($store, substr($categoryName, 0, -1).'x', $data['ipm_categories']));
        $this->assertNull($data['suggested_categories'][$second['id']]);
        $this->assertFalse($data['ipm_categories']->contains('category_id', $inactiveCategoryId));
        $this->assertFalse($store->preview(['creates' => [$first['id']]])['ok']);
        $this->assertFalse($store->preview(['creates' => [$first['id']], 'category_ids' => [
            $first['id'] => $inactiveCategoryId,
        ]])['ok']);
        $this->assertSame([], $data['unmatched_groups']);
        $this->assertCount(2, $data['unmatched_pmo']);
        foreach ($data['unmatched_pmo'] as $row) {
            $this->assertSame([], $row['attach_candidates']);
            $this->assertNull($row['group_key']);
        }
        $group = ['groups' => [['name' => $name, 'pmo_product_ids' => [$first['id'], $second['id']]]]];
        $attach = ['attaches' => [['pmo_product_id' => $first['id'], 'product_id' => DB::table('products')->value('product_id')]]];
        foreach ([$group, $attach] as $invalid) {
            $this->assertFalse($store->preview($invalid)['ok']);
            try {
                $store->save($invalid + ['catalog_version' => $data['catalog_version']]);
                $this->fail('Penggabungan harus ditolak.');
            } catch (\RuntimeException $e) {
                $this->assertStringContainsString('secara terpisah', $e->getMessage());
            }
        }
        $this->assertTrue($store->save(['catalog_version' => $data['catalog_version'],
            'creates' => [$first['id'], $second['id']], 'category_ids' => [
                $first['id'] => $otherCategoryId, $second['id'] => $categoryId,
            ]])['ok']);
        $variants = DB::table('product_variants')->whereIn('ref_product_id', [$first['id'], $second['id']])->get();
        $this->assertCount(2, $variants);
        $this->assertCount(2, $variants->pluck('product_id')->unique());
        $this->assertSame($otherCategoryId, (int) DB::table('products')->where('product_id',
            $variants->firstWhere('ref_product_id', $first['id'])->product_id)->value('category_id'));
        $this->assertSame($categoryId, (int) DB::table('products')->where('product_id',
            $variants->firstWhere('ref_product_id', $second['id'])->product_id)->value('category_id'));
        $this->assertFalse(DB::table('categories')->where('category_name', $second['category'])->exists());
        $this->assertSame(2, $store->catalog()['flow_counts']['linked']);
    }

    public function test_step_three_reuses_only_deleted_skus_and_preserves_history(): void
    {
        $store = new ManualProductCatalog();
        $row = $this->row('6504092025073824', 'Grease '.uniqid(), 'HGT'.uniqid().'kg');
        $ids = DB::table('product_variants')->orderBy('product_variant_id')->limit(2)->pluck('product_variant_id');
        $old = DB::table('product_variants')->whereIn('product_variant_id', $ids);
        (clone $old)->update(['product_variant_sku' => strtoupper($row['sku']), 'status' => 0, 'ref_product_id' => null]);
        DB::table('units')->where('unit_id', DB::table('units')->value('unit_id'))
            ->update(['ref_unit_id' => $row['default_unit_id']]);
        $store->store([$row]);
        $data = $store->catalog();
        $this->assertTrue($data['review_pmo'][0]['reusable_sku']);
        $store->save(['catalog_version' => $data['catalog_version'], 'mark_absent' => [$row['id']]]);
        $input = ['creates' => [$row['id']], 'category_ids' => [
            $row['id'] => DB::table('categories')->where('status', 1)->value('category_id'),
        ]];
        $one = DB::table('product_variants')->where('product_variant_id', $ids[0]);
        $one->update(['status' => 1]);
        $this->assertFalse($store->preview($input)['ok']);
        $one->update(['status' => 0, 'ref_product_id' => $row['id']]);
        $this->assertFalse($store->preview($input)['ok']);
        $one->update(['ref_product_id' => null]);
        $before = (clone $old)->get();
        $input['catalog_version'] = $store->catalog()['catalog_version'];
        $this->assertTrue($store->save($input)['ok']);
        $this->assertEquals($before, (clone $old)->get());
        $new = DB::table('product_variants')->where('product_variant_sku', $row['sku'])->where('status', 1)->sole();
        $this->assertSame($row['id'], (string) $new->ref_product_id);
        $resolver = new \App\ExternalApi\Support\MissingProductProvisioner();
        $this->assertSame($new->product_variant_id, $resolver->locateExisting('', $row['sku'])->product_variant_id);
        $this->assertSame(1, $store->catalog()['flow_counts']['linked']);
        $this->assertFalse($store->preview($input)['ok']);
    }

    public function test_review_decision_and_new_products(): void
    {
        $store = new ManualProductCatalog();
        $v = DB::table('product_variants')->first();
        $name = 'Sample '.uniqid();
        DB::table('products')->where('product_id', $v->product_id)->update(['product_name' => $name]);
        DB::table('product_variants')->where('product_variant_id', $v->product_variant_id)
            ->update(['product_variant_name' => $name, 'ref_product_id' => null]);
        $row = $this->row('881231903', $name.' X', 'ZZ'.uniqid());
        $store->store([$row]);
        $data = $store->catalog();
        $store->save(['catalog_version' => $data['catalog_version'], 'mark_absent' => [$row['id']]]);
        $this->assertSame(1, $store->store([$row, $this->row('881231904', 'Different', 'ABC')])['new']);
        $data = $store->catalog();
        $this->assertTrue($data['confirmed_absent'][$row['id']]);
        $store->save(['catalog_version' => $data['catalog_version'], 'reopen' => [$row['id']]]);
        $this->assertSame([], $store->catalog()['confirmed_absent']);
    }
}

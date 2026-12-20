<?php

namespace App\Support\DevManualSync;

use App\Synchronization\Pmo\PmoApi;
use App\Synchronization\Pmo\PmoException;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Illuminate\Support\Facades\Session;
use RuntimeException;

/**
 * Mapping satuan manual IPM → PMO.
 *
 * Remap identitas (DOS→Dus), bukan kredit stok baru. Qty di satuan tujuan
 * tidak di-roll-up ke tangga satuan. Kalau baris stok gudang+varian+satuan
 * tujuan sudah ada, qty baris lama ditambah lalu baris lama dihapus supaya
 * unique key tidak tabrakan.
 */
class UnitRemapService
{
    /** @var list<array{0: string, 1: string}> */
    private const INT_COLUMNS = [
        ['products', 'unit_id'],
        ['product_variants', 'unit_id'],
        ['product_variants', 'retail_unit'],
        ['product_variants', 'safety_unit_id'],
        ['product_stocks', 'unit_id'],
        ['product_relations', 'pr_unit_id_1'],
        ['product_relations', 'pr_unit_id_2'],
        ['sales_order_details', 'unit_id'],
        ['sales_delivery_orders_details', 'unit_id'],
        ['purchase_orders_details', 'unit_id'],
        ['production_details', 'unit_id'],
        ['bom_details', 'unit_id'],
        ['boms', 'unit_id'],
        ['stock_transfer_details', 'unit_id'],
        ['stock_transfer_details', 'received_unit_id'],
        ['stock_opname_lines', 'unit_id'],
        ['stock_opname_bahan_lines', 'unit_id'],
        ['log_stocks', 'unit_id'],
        ['customer_product_return_details', 'unit_id'],
        ['customer_supply_return_details', 'unit_id'],
        ['product_issues_details', 'unit_id'],
        ['supplies', 'supplies_default_unit'],
        ['supplies_units', 'unit_id'],
        ['supplies_stocks', 'unit_id'],
        ['return_supplies_detail', 'unit_id'],
    ];

    /** @var list<array{0: string, 1: string}> */
    private const JSON_COLUMNS = [
        ['products', 'product_unit'],
        ['supplies', 'supplies_unit'],
    ];

    public function catalog(): array
    {
        $pmo = $this->pmoCatalog();
        $units = DB::table('units')->orderByDesc('status')->orderBy('unit_id')->get();
        $usage = $this->usageByUnit();
        $pmoName = [];
        foreach ($pmo['units'] as $pmoUnit) {
            $pmoName[$pmoUnit['id']] = $pmoUnit['name'];
        }

        $ipmByRef = [];
        $rows = [];
        foreach ($units as $unit) {
            $id = (int) $unit->unit_id;
            $used = $usage[$id] ?? 0;
            if ((int) $unit->status !== 1 && $used === 0) {
                continue;
            }

            $ref = $unit->ref_unit_id !== null ? (string) $unit->ref_unit_id : null;
            if ($ref) {
                $ipmByRef[$ref][] = [
                    'unit_id' => $id,
                    'unit_name' => (string) $unit->unit_name,
                    'status' => (int) $unit->status,
                    'usage' => $used,
                ];
            }

            $rows[] = [
                'unit_id' => $id,
                'unit_name' => (string) $unit->unit_name,
                'unit_short_name' => (string) $unit->unit_short_name,
                'ref_unit_id' => $ref,
                'pmo_unit_name' => $ref && isset($pmoName[$ref]) ? $pmoName[$ref] : null,
                'status' => (int) $unit->status,
                'usage' => $used,
            ];
        }

        foreach ($pmo['units'] as $i => $pmoUnit) {
            $pmo['units'][$i]['ipm_units'] = $ipmByRef[$pmoUnit['id']] ?? [];
        }

        return [
            'ipm_units' => $rows,
            'pmo_units' => $pmo['units'],
            'pmo_error' => $pmo['error'],
            'pmo_note' => $pmo['note'],
            'snapshot' => $this->snapshot(),
        ];
    }

    /**
     * @param  list<array{from_unit_id?: mixed, pmo_unit_id?: mixed, to_unit_id?: mixed}>  $mappings
     * @param  list<mixed>  $creates
     * @return array{ok: bool, message?: string, jobs: list<array<string, mixed>>, deactivate: bool}
     */
    public function preview(array $mappings, bool $deactivate, array $creates = []): array
    {
        $plan = $this->plan($mappings, $deactivate, $creates);
        if (! $plan['ok']) {
            return $plan;
        }

        foreach ($plan['jobs'] as $i => $job) {
            $plan['jobs'][$i]['impact'] = match ($job['action']) {
                'remap' => $this->impact((int) $job['from_unit_id'], (int) $job['to_unit_id']),
                'create' => ['insert_unit' => true],
                default => ['link_ref' => true],
            };
        }

        return $plan;
    }

    /**
     * @param  list<array{from_unit_id?: mixed, pmo_unit_id?: mixed, to_unit_id?: mixed}>  $mappings
     * @param  list<mixed>  $creates
     */
    public function apply(array $mappings, bool $deactivate, array $creates = []): array
    {
        $plan = $this->preview($mappings, $deactivate, $creates);
        if (! $plan['ok']) {
            return $plan;
        }

        if ($plan['jobs'] === []) {
            return ['ok' => false, 'message' => 'Tidak ada mapping atau satuan baru yang dipilih.', 'jobs' => []];
        }

        DB::transaction(function () use ($plan) {
            foreach ($plan['jobs'] as $job) {
                if ($job['action'] === 'create') {
                    $this->insertFromPmo($job);

                    continue;
                }

                if ($job['action'] === 'link') {
                    $this->linkRef((int) $job['from_unit_id'], (string) $job['pmo_unit_id']);

                    continue;
                }

                $this->remap((int) $job['from_unit_id'], (int) $job['to_unit_id']);
                if (! empty($job['pmo_unit_id'])) {
                    $this->linkRef((int) $job['to_unit_id'], (string) $job['pmo_unit_id']);
                }
                if ($plan['deactivate']) {
                    DB::table('units')->where('unit_id', (int) $job['from_unit_id'])->update([
                        'status' => 0,
                        'updated_at' => now(),
                    ]);
                }
            }
        });

        $plan['applied'] = true;
        $plan['snapshot'] = $this->snapshot();

        return $plan;
    }

    /**
     * @param  list<array{from_unit_id?: mixed, pmo_unit_id?: mixed, to_unit_id?: mixed}>  $mappings
     * @param  list<mixed>  $creates
     */
    private function plan(array $mappings, bool $deactivate, array $creates = []): array
    {
        $pmoById = [];
        foreach ($this->pmoUnits()['units'] as $pmo) {
            $pmoById[$pmo['id']] = $pmo;
        }

        $units = DB::table('units')->get()->keyBy('unit_id');
        $byRef = [];
        foreach ($units as $unit) {
            if ($unit->ref_unit_id) {
                $byRef[(string) $unit->ref_unit_id] = (int) $unit->unit_id;
            }
        }

        $jobs = [];
        $seenFrom = [];

        foreach ($mappings as $row) {
            $from = (int) ($row['from_unit_id'] ?? 0);
            $pmoId = trim((string) ($row['pmo_unit_id'] ?? ''));
            $toLocal = (int) ($row['to_unit_id'] ?? 0);

            if ($from <= 0 || ($pmoId === '' && $toLocal <= 0)) {
                continue;
            }
            if (! isset($units[$from])) {
                return ['ok' => false, 'message' => 'Satuan IPM #'.$from.' tidak ditemukan.', 'jobs' => []];
            }
            if (isset($seenFrom[$from])) {
                return ['ok' => false, 'message' => 'Satuan IPM #'.$from.' dipilih lebih dari sekali.', 'jobs' => []];
            }
            $seenFrom[$from] = true;

            $pmoName = '';
            if ($pmoId !== '') {
                if (! isset($pmoById[$pmoId])) {
                    return ['ok' => false, 'message' => 'Satuan PMO '.$pmoId.' tidak ada di daftar.', 'jobs' => []];
                }
                $pmoName = $pmoById[$pmoId]['name'];
                $canonical = $byRef[$pmoId] ?? 0;
                if ($canonical === $from) {
                    continue;
                }
                if ($canonical > 0) {
                    $toLocal = $canonical;
                } else {
                    $jobs[] = [
                        'action' => 'link',
                        'from_unit_id' => $from,
                        'from_name' => (string) $units[$from]->unit_name,
                        'to_unit_id' => $from,
                        'to_name' => (string) $units[$from]->unit_name,
                        'pmo_unit_id' => $pmoId,
                        'pmo_unit_name' => $pmoName,
                    ];
                    $byRef[$pmoId] = $from;

                    continue;
                }
            }

            if ($toLocal <= 0 || $toLocal === $from) {
                continue;
            }
            if (! isset($units[$toLocal])) {
                return ['ok' => false, 'message' => 'Satuan tujuan #'.$toLocal.' tidak ditemukan.', 'jobs' => []];
            }

            $jobs[] = [
                'action' => 'remap',
                'from_unit_id' => $from,
                'from_name' => (string) $units[$from]->unit_name,
                'to_unit_id' => $toLocal,
                'to_name' => (string) $units[$toLocal]->unit_name,
                'pmo_unit_id' => $pmoId !== '' ? $pmoId : null,
                'pmo_unit_name' => $pmoName,
            ];
        }

        $mappedPmo = [];
        foreach ($jobs as $job) {
            if (! empty($job['pmo_unit_id'])) {
                $mappedPmo[(string) $job['pmo_unit_id']] = true;
            }
        }

        $seenCreate = [];
        foreach ($creates as $rawId) {
            $pmoId = trim((string) $rawId);
            if ($pmoId === '') {
                continue;
            }
            if (isset($seenCreate[$pmoId])) {
                return ['ok' => false, 'message' => 'Satuan PMO '.$pmoId.' dipilih untuk dibuat lebih dari sekali.', 'jobs' => []];
            }
            $seenCreate[$pmoId] = true;

            if (! isset($pmoById[$pmoId])) {
                return ['ok' => false, 'message' => 'Satuan PMO '.$pmoId.' tidak ada di daftar.', 'jobs' => []];
            }
            if (isset($byRef[$pmoId])) {
                return ['ok' => false, 'message' => 'Satuan PMO '.$pmoId.' sudah terhubung ke IPM #'.$byRef[$pmoId].'.', 'jobs' => []];
            }
            if (isset($mappedPmo[$pmoId])) {
                return ['ok' => false, 'message' => 'Satuan PMO '.$pmoId.' sudah dipilih di mapping IPM. Jangan buat baru sekaligus.', 'jobs' => []];
            }

            $pmo = $pmoById[$pmoId];
            $sameName = [];
            foreach ($units as $unit) {
                if (mb_strtolower((string) $unit->unit_name) === mb_strtolower((string) $pmo['name'])) {
                    $sameName[] = (int) $unit->unit_id;
                }
            }

            $jobs[] = [
                'action' => 'create',
                'pmo_unit_id' => $pmoId,
                'pmo_unit_name' => $pmo['name'],
                'unit_name' => $pmo['name'],
                'unit_short_name' => ($pmo['short_name'] ?? '') !== '' ? $pmo['short_name'] : $pmo['name'],
                'same_name_unit_ids' => $sameName,
            ];
            $byRef[$pmoId] = 0;
        }

        return ['ok' => true, 'jobs' => $jobs, 'deactivate' => $deactivate];
    }

    /** @param  array<string, mixed>  $job */
    private function insertFromPmo(array $job): void
    {
        $pmoId = (string) $job['pmo_unit_id'];
        $taken = DB::table('units')->where('ref_unit_id', $pmoId)->first();
        if ($taken) {
            throw new RuntimeException('ref_unit_id '.$pmoId.' sudah dipakai satuan #'.$taken->unit_id);
        }

        $user = Session::get('user');
        DB::table('units')->insert([
            'ref_unit_id' => $pmoId,
            'unit_name' => mb_substr((string) $job['unit_name'], 0, 250),
            'unit_short_name' => mb_substr((string) $job['unit_short_name'], 0, 250),
            'status' => 1,
            'created_at' => now(),
            'updated_at' => now(),
            'created_by' => $user->staff_id ?? null,
        ]);
    }

    private function remap(int $from, int $to): void
    {
        $this->mergeProductStocks($from, $to);
        $this->mergeSuppliesStocks($from, $to);

        foreach (self::INT_COLUMNS as [$table, $column]) {
            if ($table === 'product_stocks' || $table === 'supplies_stocks') {
                continue;
            }
            if (! Schema::hasTable($table) || ! Schema::hasColumn($table, $column)) {
                continue;
            }
            DB::table($table)->where($column, $from)->update([$column => $to]);
        }

        foreach (self::JSON_COLUMNS as [$table, $column]) {
            if (! Schema::hasTable($table) || ! Schema::hasColumn($table, $column)) {
                continue;
            }
            $pk = $table === 'products' ? 'product_id' : 'supplies_id';
            DB::table($table)->whereNotNull($column)->orderBy($pk)->chunkById(200, function ($rows) use ($table, $column, $pk, $from, $to) {
                foreach ($rows as $row) {
                    $next = $this->replaceJsonUnit((string) $row->{$column}, $from, $to);
                    if ($next !== null && $next !== (string) $row->{$column}) {
                        DB::table($table)->where($pk, $row->{$pk})->update([$column => $next]);
                    }
                }
            }, $pk);
        }

        if (Schema::hasTable('product_relations')) {
            DB::table('product_relations')
                ->whereColumn('pr_unit_id_1', 'pr_unit_id_2')
                ->where('status', 1)
                ->update(['status' => 0, 'updated_at' => now()]);
        }
    }

    private function mergeProductStocks(int $from, int $to): void
    {
        if (! Schema::hasTable('product_stocks')) {
            return;
        }

        $olds = DB::table('product_stocks')->where('unit_id', $from)->get();
        foreach ($olds as $old) {
            $existing = DB::table('product_stocks')
                ->where('product_variant_id', $old->product_variant_id)
                ->where('warehouse_id', $old->warehouse_id)
                ->where('unit_id', $to)
                ->first();

            if ($existing) {
                DB::table('product_stocks')->where('ps_id', $existing->ps_id)->update([
                    'ps_stock' => (int) $existing->ps_stock + (int) $old->ps_stock,
                    'ps_safety_stock' => (int) $existing->ps_safety_stock + (int) ($old->ps_safety_stock ?? 0),
                    'updated_at' => now(),
                ]);
                DB::table('product_stocks')->where('ps_id', $old->ps_id)->delete();
            } else {
                DB::table('product_stocks')->where('ps_id', $old->ps_id)->update([
                    'unit_id' => $to,
                    'updated_at' => now(),
                ]);
            }
        }
    }

    private function mergeSuppliesStocks(int $from, int $to): void
    {
        if (! Schema::hasTable('supplies_stocks')) {
            return;
        }

        $olds = DB::table('supplies_stocks')->where('unit_id', $from)->get();
        foreach ($olds as $old) {
            $existing = DB::table('supplies_stocks')
                ->where('supplies_id', $old->supplies_id)
                ->where('warehouse_id', $old->warehouse_id)
                ->where('unit_id', $to)
                ->first();

            if ($existing) {
                DB::table('supplies_stocks')->where('ss_id', $existing->ss_id)->update([
                    'ss_stock' => (int) $existing->ss_stock + (int) $old->ss_stock,
                    'updated_at' => now(),
                ]);
                DB::table('supplies_stocks')->where('ss_id', $old->ss_id)->delete();
            } else {
                DB::table('supplies_stocks')->where('ss_id', $old->ss_id)->update([
                    'unit_id' => $to,
                    'updated_at' => now(),
                ]);
            }
        }
    }

    private function linkRef(int $unitId, string $pmoId): void
    {
        $taken = DB::table('units')->where('ref_unit_id', $pmoId)->where('unit_id', '!=', $unitId)->first();
        if ($taken) {
            throw new RuntimeException('ref_unit_id '.$pmoId.' sudah dipakai satuan #'.$taken->unit_id);
        }

        // Nama IPM boleh beda dari PMO; yang wajib hanya ref_unit_id.
        DB::table('units')->where('unit_id', $unitId)->update([
            'ref_unit_id' => $pmoId,
            'status' => 1,
            'updated_at' => now(),
        ]);
    }

    private function impact(int $from, int $to): array
    {
        $counts = [];
        foreach (self::INT_COLUMNS as [$table, $column]) {
            if (! Schema::hasTable($table) || ! Schema::hasColumn($table, $column)) {
                continue;
            }
            $n = (int) DB::table($table)->where($column, $from)->count();
            if ($n > 0) {
                $counts[$table.'.'.$column] = $n;
            }
        }

        foreach (self::JSON_COLUMNS as [$table, $column]) {
            if (! Schema::hasTable($table) || ! Schema::hasColumn($table, $column)) {
                continue;
            }
            $n = (int) DB::table($table)->where($column, 'like', '%"'.$from.'"%')->count();
            if ($n > 0) {
                $counts[$table.'.'.$column] = $n;
            }
        }

        $collisions = 0;
        if (Schema::hasTable('product_stocks')) {
            $collisions = (int) DB::table('product_stocks as a')
                ->join('product_stocks as b', function ($join) use ($to) {
                    $join->on('a.product_variant_id', '=', 'b.product_variant_id')
                        ->on('a.warehouse_id', '=', 'b.warehouse_id')
                        ->where('b.unit_id', $to);
                })
                ->where('a.unit_id', $from)
                ->count();
        }

        return [
            'rows' => $counts,
            'stock_collisions' => $collisions,
            'target_unit_id' => $to,
        ];
    }

    private function replaceJsonUnit(string $raw, int $from, int $to): ?string
    {
        $decoded = json_decode($raw, true);
        if (! is_array($decoded)) {
            return null;
        }

        $out = [];
        foreach ($decoded as $id) {
            $id = (int) $id;
            if ($id === $from) {
                $id = $to;
            }
            if ($id <= 0) {
                continue;
            }
            $out[(string) $id] = (string) $id;
        }

        return json_encode(array_values($out));
    }

    /** @return array<int, int> */
    private function usageByUnit(): array
    {
        $usage = [];
        $add = function (string $table, string $column) use (&$usage) {
            if (! Schema::hasTable($table) || ! Schema::hasColumn($table, $column)) {
                return;
            }
            foreach (DB::table($table)->select($column, DB::raw('COUNT(*) as n'))->groupBy($column)->get() as $row) {
                $id = (int) $row->{$column};
                if ($id > 0) {
                    $usage[$id] = ($usage[$id] ?? 0) + (int) $row->n;
                }
            }
        };

        $add('products', 'unit_id');
        $add('product_variants', 'unit_id');
        $add('product_stocks', 'unit_id');
        $add('supplies', 'supplies_default_unit');
        $add('supplies_stocks', 'unit_id');

        return $usage;
    }

    private function snapshot(): array
    {
        $pmoLinked = 0;
        $mismatchHint = (int) DB::table('products')->where('status', 1)->whereIn('unit_id', function ($q) {
            $q->select('unit_id')->from('units')->where('status', 0);
        })->count();

        if (Schema::hasColumn('products', 'ref_product_id')) {
            $pmoLinked = (int) DB::table('products')->where('status', 1)->whereNotNull('ref_product_id')->where('ref_product_id', '!=', 0)->count();
        }

        return [
            'units_active' => (int) DB::table('units')->where('status', 1)->count(),
            'units_active_no_ref' => (int) DB::table('units')->where('status', 1)->where(function ($q) {
                $q->whereNull('ref_unit_id')->orWhere('ref_unit_id', 0);
            })->count(),
            'products_on_inactive_unit' => $mismatchHint,
            'products_pmo_linked' => $pmoLinked,
            'open_product_opname' => Schema::hasTable('stock_opnames')
                ? (int) DB::table('stock_opnames')->where('status', 1)->count()
                : 0,
        ];
    }

    /** @return array{units: list<array{id: string, name: string}>, error: ?string} */
    private function pmoUnits(): array
    {
        $pack = $this->pmoCatalog(false);

        return ['units' => $pack['units'], 'error' => $pack['error']];
    }

    /**
     * @return array{units: list<array<string, mixed>>, error: ?string, note: ?string}
     */
    private function pmoCatalog(bool $withProducts = true): array
    {
        try {
            $rows = PmoApi::getUnits()->rows;
        } catch (PmoException $e) {
            return ['units' => [], 'error' => $e->getMessage(), 'note' => null];
        } catch (\Throwable $e) {
            return ['units' => [], 'error' => $e->getMessage(), 'note' => null];
        }

        $units = [];
        foreach ($rows as $row) {
            $id = trim((string) ($row['unit_id'] ?? $row['id'] ?? ''));
            $name = trim((string) ($row['unit_name'] ?? $row['name'] ?? $row['nama'] ?? $row['title'] ?? ''));
            if ($id === '' || $name === '') {
                continue;
            }
            $units[] = [
                'id' => $id,
                'name' => $name,
                'short_name' => trim((string) ($row['unit_short_name'] ?? '')),
                'default_active' => 0,
                'default_all' => 0,
                'listed_on_products' => 0,
                'products' => [],
            ];
        }

        if ($units === []) {
            return ['units' => [], 'error' => 'PMO tidak mengirim daftar satuan.', 'note' => null];
        }

        $note = null;
        if ($withProducts) {
            try {
                $products = PmoApi::getProducts()->rows;
            } catch (\Throwable $e) {
                return [
                    'units' => $units,
                    'error' => 'Satuan PMO terambil, produk gagal: '.$e->getMessage(),
                    'note' => null,
                ];
            }

            $index = [];
            foreach ($units as $i => $unit) {
                $index[$unit['id']] = $i;
            }

            $listedAll = true;
            foreach ($products as $product) {
                $listedIds = [];
                foreach (($product['units'] ?? []) as $listed) {
                    $listedId = trim((string) ($listed['unit_id'] ?? $listed['id'] ?? ''));
                    if ($listedId !== '' && isset($index[$listedId])) {
                        $units[$index[$listedId]]['listed_on_products']++;
                        $listedIds[$listedId] = true;
                    }
                }
                if (count($listedIds) !== count($units)) {
                    $listedAll = false;
                }

                $defaultId = trim((string) ($product['default_unit_id'] ?? $product['unit_id'] ?? ''));
                if ($defaultId === '' || ! isset($index[$defaultId])) {
                    continue;
                }

                $active = ! empty($product['is_active']);
                $sku = '';
                $variants = $product['variant'] ?? $product['variants'] ?? [];
                if (is_array($variants) && isset($variants[0]) && is_array($variants[0])) {
                    $sku = trim((string) ($variants[0]['variant_sku'] ?? $variants[0]['sku'] ?? ''));
                }

                $units[$index[$defaultId]]['default_all']++;
                if ($active) {
                    $units[$index[$defaultId]]['default_active']++;
                }
                $units[$index[$defaultId]]['products'][] = [
                    'ref_product_id' => (string) ($product['ref_product_id'] ?? $product['product_id'] ?? ''),
                    'product_name' => (string) ($product['product_name'] ?? $product['name'] ?? ''),
                    'sku' => $sku,
                    'is_active' => $active ? 1 : 0,
                ];
            }

            if ($listedAll && $products !== []) {
                $note = 'PMO menempel semua '.count($units).' satuan ke units[] tiap produk. Yang benar-benar dipakai adalah default_unit_id.';
            }
        }

        return ['units' => $units, 'error' => null, 'note' => $note];
    }
}

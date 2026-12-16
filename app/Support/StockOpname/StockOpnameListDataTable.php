<?php

namespace App\Support\StockOpname;

use App\Models\ProductStock;
use App\Models\Staff;
use App\Models\SuppliesStock;
use App\Models\Warehouse;
use App\Support\DataTableParams;
use App\Support\RoleAccess;
use Illuminate\Database\Query\Builder;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Illuminate\Support\Facades\Session;

class StockOpnameListDataTable
{
    public static function produk(array $input): array
    {
        return self::paginate($input, [
            'table' => 'stock_opnames',
            'id' => 'sto_id',
            'date' => 'sto_date',
            'code' => 'sto_code',
            'resolve_warehouse' => static fn () => (int) ProductStock::resolveWarehouseId(),
        ]);
    }

    public static function bahan(array $input): array
    {
        return self::paginate($input, [
            'table' => 'stock_opname_bahans',
            'id' => 'stob_id',
            'date' => 'stob_date',
            'code' => 'stob_code',
            'resolve_warehouse' => static fn () => (int) SuppliesStock::resolveWarehouseId(),
        ]);
    }

    /**
     * @param  array{table:string,id:string,date:string,code:string,resolve_warehouse:callable}  $cfg
     */
    private static function paginate(array $input, array $cfg): array
    {
        $dt = DataTableParams::from($input);
        $draw = $dt['draw'];
        $hasWarehouse = Schema::hasColumn($cfg['table'], 'warehouse_id');

        $base = self::visibleQuery($cfg, $hasWarehouse, $input);
        if ($base === null) {
            return self::empty($draw);
        }

        $recordsTotal = (clone $base)->count($cfg['id']);

        $filtered = clone $base;
        self::applyFilters($filtered, $cfg, $input);
        self::applySearch($filtered, $cfg, $hasWarehouse, $dt['search']);
        $recordsFiltered = (clone $filtered)->count($cfg['id']);

        $rows = $filtered
            ->orderByDesc($cfg['date'])
            ->orderByDesc($cfg['id'])
            ->skip($dt['start'])
            ->take($dt['length'])
            ->get(self::columns($cfg, $hasWarehouse));

        return [
            'draw' => $draw,
            'recordsTotal' => $recordsTotal,
            'recordsFiltered' => $recordsFiltered,
            'data' => self::enrich($rows, $cfg, $hasWarehouse),
        ];
    }

    private static function visibleQuery(array $cfg, bool $hasWarehouse, array $input): ?Builder
    {
        $query = DB::table($cfg['table'])->where('status', '>=', 1);

        $user = Session::get('user');
        if (! RoleAccess::isSuperAdmin($user)) {
            $myStaffId = (int) ($user->staff_id ?? 0);
            $query->where(function ($q) use ($myStaffId) {
                $q->where('is_draft', false)->orWhere('created_by', $myStaffId);
            });
        }

        if ($hasWarehouse) {
            $warehouseId = (int) ($input['warehouse_id'] ?? 0);
            if ($warehouseId <= 0) {
                $warehouseId = (int) ($cfg['resolve_warehouse'])();
            }
            if ($warehouseId <= 0) {
                return null;
            }
            $query->where('warehouse_id', $warehouseId);
        }

        return $query;
    }

    private static function applyFilters(Builder $query, array $cfg, array $input): void
    {
        $from = self::ymd($input['date_from'] ?? null);
        $to = self::ymd($input['date_to'] ?? null);
        if ($from) {
            $query->where($cfg['date'], '>=', $from);
        }
        if ($to) {
            $query->where($cfg['date'], '<=', $to);
        }

        $staffId = (int) ($input['staff_id'] ?? 0);
        if ($staffId > 0) {
            $query->where('staff_id', $staffId);
        }

        $status = (string) ($input['status'] ?? '');
        if ($status === 'draft') {
            $query->where('is_draft', true);
        } elseif (in_array($status, ['1', '2', '3'], true)) {
            $query->where('status', (int) $status)->where('is_draft', false);
        }
    }

    private static function applySearch(Builder $query, array $cfg, bool $hasWarehouse, string $search): void
    {
        if ($search === '') {
            return;
        }

        $like = '%'.addcslashes($search, '%_\\').'%';
        $staffIds = Staff::query()->where('staff_name', 'like', $like)->pluck('staff_id')->all();
        $warehouseIds = $hasWarehouse
            ? Warehouse::query()->where('warehouse_name', 'like', $like)->pluck('id')->all()
            : [];

        $query->where(function ($q) use ($cfg, $like, $staffIds, $warehouseIds, $search) {
            $q->where($cfg['code'], 'like', $like)
                ->orWhereRaw('DATE_FORMAT('.$cfg['date'].", '%e %b %Y') like ?", [$like])
                ->orWhere($cfg['date'], 'like', $like);

            if ($staffIds !== []) {
                $q->orWhereIn('staff_id', $staffIds)
                    ->orWhereIn('created_by', $staffIds)
                    ->orWhereIn('acc_by', $staffIds);
            }
            if ($warehouseIds !== []) {
                $q->orWhereIn('warehouse_id', $warehouseIds);
            }

            $term = mb_strtolower($search);
            if (str_contains('draft', $term)) {
                $q->orWhere('is_draft', true);
            }
            if (str_contains('menunggu', $term)) {
                $q->orWhere(function ($status) {
                    $status->where('status', 1)->where('is_draft', false);
                });
            }
            if (str_contains('disetujui', $term)) {
                $q->orWhere(function ($status) {
                    $status->where('status', 2)->where('is_draft', false);
                });
            }
            if (str_contains('ditolak', $term)) {
                $q->orWhere(function ($status) {
                    $status->where('status', 3)->where('is_draft', false);
                });
            }
        });
    }

    private static function columns(array $cfg, bool $hasWarehouse): array
    {
        $cols = [
            $cfg['id'],
            $cfg['date'],
            $cfg['code'],
            'staff_id',
            'created_by',
            'acc_by',
            'status',
            'is_draft',
        ];
        if ($hasWarehouse) {
            $cols[] = 'warehouse_id';
        }

        return $cols;
    }

    private static function enrich($rows, array $cfg, bool $hasWarehouse): array
    {
        $staffIds = [];
        $warehouseIds = [];
        foreach ($rows as $row) {
            foreach (['staff_id', 'created_by', 'acc_by'] as $key) {
                if (! empty($row->{$key})) {
                    $staffIds[(int) $row->{$key}] = true;
                }
            }
            if ($hasWarehouse && ! empty($row->warehouse_id)) {
                $warehouseIds[(int) $row->warehouse_id] = true;
            }
        }

        $staffMap = $staffIds === []
            ? []
            : Staff::whereIn('staff_id', array_keys($staffIds))->pluck('staff_name', 'staff_id')->all();
        $warehouseMap = $warehouseIds === []
            ? []
            : Warehouse::whereIn('id', array_keys($warehouseIds))->pluck('warehouse_name', 'id')->all();

        $out = [];
        foreach ($rows as $row) {
            $staffName = $staffMap[$row->staff_id] ?? '-';
            $item = [
                $cfg['id'] => (int) $row->{$cfg['id']},
                $cfg['date'] => $row->{$cfg['date']},
                $cfg['code'] => $row->{$cfg['code']},
                'staff_id' => $row->staff_id,
                'staff_name' => $staffName,
                'created_by_name' => $row->created_by ? ($staffMap[$row->created_by] ?? $staffName) : $staffName,
                'acc_by_name' => $row->acc_by ? ($staffMap[$row->acc_by] ?? '-') : '-',
                'status' => (int) $row->status,
                'is_draft' => (bool) $row->is_draft,
            ];
            if ($hasWarehouse) {
                $wid = (int) ($row->warehouse_id ?? 0);
                $item['warehouse_id'] = $wid ?: null;
                $item['warehouse_name'] = $wid > 0 ? ($warehouseMap[$wid] ?? '-') : '-';
            }
            $out[] = $item;
        }

        return $out;
    }

    private static function ymd($value): ?string
    {
        $value = trim((string) $value);

        return preg_match('/^\d{4}-\d{2}-\d{2}$/', $value) ? $value : null;
    }

    private static function empty(int $draw): array
    {
        return [
            'draw' => $draw,
            'recordsTotal' => 0,
            'recordsFiltered' => 0,
            'data' => [],
        ];
    }
}

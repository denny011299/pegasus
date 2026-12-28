<?php

namespace App\Support;

use App\Models\Cash;
use App\Models\CashArmada;
use App\Models\CashPengembalianRef;
use App\Models\CashSales;
use Carbon\Carbon;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Illuminate\Support\Facades\Session;

class CashBesarDataTable
{
    public static function paginate(array $data): array
    {
        $data = array_merge([
            'cash_id' => null,
            'cash_date' => null,
            'dates' => null,
            'status' => null,
        ], $data);

        $dt = DataTableParams::from($data);
        $user = Session::get('user');

        $base = Cash::query()
            ->where('status', '>=', 1)
            ->where('status', '<', 3);

        if ($data['cash_id']) {
            $base->where('cash_id', '=', $data['cash_id']);
        }
        if ($data['cash_date']) {
            $base->where('cash_date', '=', $data['cash_date']);
        }
        self::applyDateFilter($base, $data['dates']);
        self::applyStatusFilter($base, $data['status']);
        $creator = filter_var($data['created_by'] ?? null, FILTER_VALIDATE_INT);
        if ($creator > 0) {
            $base->where('created_by', $creator);
        }

        // Gunakan relasi asli karena cash_tujuan bisa berubah saat edit transaksi.
        $source = $data['cash_source'] ?? '';
        $table = match ($source) {
            'admin' => 'cash_admins',
            'gudang' => 'cash_gudangs',
            'armada' => 'cash_armadas',
            'sales' => 'cash_sales',
            default => null,
        };
        if ($source === 'manual') {
            $base->where('cash_tujuan', 0);
        } elseif ($table) {
            $base->whereIn('cash_id', DB::table($table)->select('cash_id')->where('cash_id', '>', 0));
        }

        $recordsTotal = Cash::where('status', '>=', 1)->where('status', '<', 3)->count();
        $filtered = clone $base;
        self::applySearch($filtered, $dt['search']);
        $recordsFiltered = (clone $filtered)->count('cash_id');

        $footer = self::footer(clone $filtered);

        $rows = (clone $filtered)
            ->orderBy('status', 'asc')
            ->orderByRaw('CASE WHEN status = 2 THEN cash_accepted_at END DESC')
            ->orderBy('cash_date', 'desc')
            ->orderBy('created_at', 'desc')
            ->orderByDesc('cash_id')
            ->skip($dt['start'])
            ->take($dt['length'])
            ->get();

        Cash::enrichCashRows($rows);
        self::attachReturnDocs($rows);

        return [
            'draw' => $dt['draw'],
            'recordsTotal' => $recordsTotal,
            'recordsFiltered' => $recordsFiltered,
            'data' => $rows->map(fn ($row) => CashBesarPresenter::row($row, $user))->values()->all(),
            'meta' => $footer,
        ];
    }

    /** Hanya menyempitkan status yang sudah tampil (1 atau 2). Kosong = query lama. */
    private static function applyStatusFilter(Builder $query, $status): void
    {
        if ($status === null || $status === '') {
            return;
        }
        $status = (int) $status;
        if ($status !== 1 && $status !== 2) {
            return;
        }
        $query->where('status', $status);
    }

    private static function applyDateFilter(Builder $query, $dates): void
    {
        if (!$dates) {
            return;
        }

        if (is_array($dates) && count($dates) === 2) {
            $start = $dates[0] ?? null;
            $end = $dates[1] ?? null;
            if ($start) {
                $query->whereDate('cash_date', '>=', Carbon::parse($start)->toDateString());
            }
            if ($end) {
                $query->whereDate('cash_date', '<=', Carbon::parse($end)->toDateString());
            }

            return;
        }

        $query->whereDate('cash_date', Carbon::parse($dates)->toDateString());
    }

    private static function applySearch(Builder $query, string $search): void
    {
        if ($search === '') {
            return;
        }

        $like = '%' . $search . '%';
        $query->where(function ($q) use ($like) {
            $q->where('cash_description', 'like', $like);
            if (! Schema::hasTable('cash_pengembalian_refs')) {
                return;
            }
            $q->orWhereExists(function ($sq) use ($like) {
                    $sq->select(DB::raw(1))
                        ->from('cash_armadas')
                        ->join('cash_pengembalian_refs', function ($join) {
                            $join->on('cash_pengembalian_refs.owner_id', '=', 'cash_armadas.cr_id')
                                ->where('cash_pengembalian_refs.owner_type', '=', 'armada');
                        })
                        ->whereColumn('cash_armadas.cash_id', 'cashes.cash_id')
                        ->where('cash_pengembalian_refs.ref_no', 'like', $like);
                })
                ->orWhereExists(function ($sq) use ($like) {
                    $sq->select(DB::raw(1))
                        ->from('cash_sales')
                        ->join('cash_pengembalian_refs', function ($join) {
                            $join->on('cash_pengembalian_refs.owner_id', '=', 'cash_sales.cs_id')
                                ->where('cash_pengembalian_refs.owner_type', '=', 'sales');
                        })
                        ->whereColumn('cash_sales.cash_id', 'cashes.cash_id')
                        ->where('cash_pengembalian_refs.ref_no', 'like', $like);
                });
        });
    }

    /** Ref pengembalian manual: No. Pengiriman armada atau No. Penagihan sales. */
    private static function attachReturnDocs($rows): void
    {
        $cashIds = $rows->pluck('cash_id')->map(fn ($id) => (int) $id)->all();
        $byCash = [];

        if ($cashIds !== [] && CashPengembalianRef::ready()) {
            $armada = CashArmada::whereIn('cash_id', $cashIds)->where('cr_aksi', 1)->get(['cr_id', 'cash_id']);
            $sales = CashSales::whereIn('cash_id', $cashIds)->where('cs_aksi', 3)->get(['cs_id', 'cash_id']);
            $armadaDocs = CashPengembalianRef::docsByOwner('armada', $armada->pluck('cr_id')->all());
            $salesDocs = CashPengembalianRef::docsByOwner('sales', $sales->pluck('cs_id')->all());

            foreach ($armada as $row) {
                $byCash[(int) $row->cash_id] = $armadaDocs[(int) $row->cr_id] ?? [];
            }
            foreach ($sales as $row) {
                $byCash[(int) $row->cash_id] = $salesDocs[(int) $row->cs_id] ?? [];
            }
        }

        foreach ($rows as $row) {
            $row->return_docs = $byCash[(int) $row->cash_id] ?? [];
        }
    }

    /** @return array{debits:int,credits1:int,credits2:int,sisa:int,setor:int} */
    private static function footer(Builder $query): array
    {
        $row = $query->where('status', 2)
            ->selectRaw('
                COALESCE(SUM(CASE WHEN cash_type = 1 THEN cash_nominal ELSE 0 END), 0) as debits,
                COALESCE(SUM(CASE WHEN cash_type = 2 THEN cash_nominal ELSE 0 END), 0) as credits1,
                COALESCE(SUM(CASE WHEN cash_type = 3 THEN cash_nominal ELSE 0 END), 0) as credits2,
                COALESCE(SUM('.CashBesarSaldo::DELTA_SQL.'), 0) as sisa,
                COALESCE(SUM(CASE WHEN cash_type = 3 AND cash_tujuan = 4 THEN cash_nominal ELSE 0 END), 0) as setor
            ')
            ->first();

        return [
            'debits' => (int) ($row->debits ?? 0),
            'credits1' => (int) ($row->credits1 ?? 0),
            'credits2' => (int) ($row->credits2 ?? 0),
            'sisa' => (int) ($row->sisa ?? 0),
            'setor' => (int) ($row->setor ?? 0),
        ];
    }
}

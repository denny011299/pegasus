<?php

namespace App\Support;

use Illuminate\Support\Facades\DB;

class CashBesarSaldo
{
    // Setoran Sales dilaporkan terpisah dari saldo kas.
    public const DELTA_SQL = 'CASE
        WHEN cash_type = 1 THEN cash_nominal
        WHEN cash_type = 2 THEN -cash_nominal
        WHEN cash_type = 3 AND cash_tujuan != 4 THEN -cash_nominal
        ELSE 0 END';

    public static function attachToPage($rows): void
    {
        $ids = $rows->where('status', 2)->pluck('cash_id');
        $balances = [];
        if ($ids->isNotEmpty()) {
            // Filter halaman setelah SUM agar saldo tetap mencakup riwayat sebelum halaman ini.
            $ledger = DB::table('cashes')->where('status', 2)
                ->select('cash_id')
                ->selectRaw('SUM('.self::DELTA_SQL.') OVER (
                    ORDER BY cash_date, created_at, cash_id ROWS UNBOUNDED PRECEDING
                ) AS running_balance');
            $balances = DB::query()->fromSub($ledger, 'ledger')
                ->whereIn('cash_id', $ids)->pluck('running_balance', 'cash_id');
        }

        foreach ($rows as $row) {
            $row->cash_saldo = (int) $row->status === 2 ? ($balances[$row->cash_id] ?? null) : null;
        }
    }
}

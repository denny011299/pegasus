<?php

use App\Support\CashOperasionalSaldo;
use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        // Jalankan saat penulisan kas dihentikan. Waktu ACC lama tidak tersedia.
        foreach (CashOperasionalSaldo::LEDGERS as $cfg) {
            $table = $cfg['table'];
            if (! Schema::hasColumn($table, 'cash_saldo')) {
                Schema::table($table, function (Blueprint $t) {
                    $t->bigInteger('cash_saldo')->nullable();
                    $t->dateTime('cash_accepted_at', 6)->nullable();
                });
            }

            // Bekukan tampilan terakhir dengan rumus lama. Jangan ubah updated_at.
            $pk = $cfg['pk'];
            $owner = $cfg['owner'];
            $delta = $cfg['delta'];
            $partition = $owner ? "PARTITION BY $owner" : '';
            $join = '';
            $offset = '';
            if ($owner) {
                $wallet = $owner === 'customer_id' ? 'customers' : 'staffs';
                $join = "LEFT JOIN $wallet w ON w.$owner = t.$owner";
                $offset = " + COALESCE(w.{$cfg['anchor']}, 0) - b.total";
            }
            DB::statement("UPDATE $table t
                JOIN (
                    SELECT $pk,
                        SUM($delta) OVER ($partition ORDER BY {$cfg['date']}, created_at, $pk ROWS UNBOUNDED PRECEDING) AS running,
                        SUM($delta) OVER ($partition) AS total
                    FROM $table WHERE status = 2
                ) b ON b.$pk = t.$pk
                $join
                SET t.cash_saldo = b.running $offset, t.updated_at = t.updated_at
                WHERE t.status = 2 AND t.cash_saldo IS NULL");
        }
    }

    public function down(): void
    {
        foreach (CashOperasionalSaldo::LEDGERS as $cfg) {
            Schema::table($cfg['table'], function (Blueprint $t) {
                $t->dropColumn(['cash_saldo', 'cash_accepted_at']);
            });
        }
    }
};

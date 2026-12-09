<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Manajemen Saldo Kas armada (Setor ke Bank) — simpan bank tujuan, pola sama cash_sales.bank_id.
 */
return new class extends Migration
{
    public function up(): void
    {
        if (! Schema::hasColumn('cash_armadas', 'bank_id')) {
            Schema::table('cash_armadas', function (Blueprint $table) {
                $table->integer('bank_id')->default(0)->after('cash_id');
            });
        }
    }

    public function down(): void
    {
        if (Schema::hasColumn('cash_armadas', 'bank_id')) {
            Schema::table('cash_armadas', function (Blueprint $table) {
                $table->dropColumn('bank_id');
            });
        }
    }
};

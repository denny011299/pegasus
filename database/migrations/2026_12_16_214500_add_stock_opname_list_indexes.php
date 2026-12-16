<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        if (Schema::hasTable('stock_opnames') && ! Schema::hasIndex('stock_opnames', 'stock_opnames_wh_date_id_idx')) {
            Schema::table('stock_opnames', function (Blueprint $table) {
                $table->index(['warehouse_id', 'sto_date', 'sto_id'], 'stock_opnames_wh_date_id_idx');
            });
        }
        if (Schema::hasTable('stock_opname_bahans') && ! Schema::hasIndex('stock_opname_bahans', 'stock_opname_bahans_wh_date_id_idx')) {
            Schema::table('stock_opname_bahans', function (Blueprint $table) {
                $table->index(['warehouse_id', 'stob_date', 'stob_id'], 'stock_opname_bahans_wh_date_id_idx');
            });
        }
    }

    public function down(): void
    {
        if (Schema::hasTable('stock_opnames') && Schema::hasIndex('stock_opnames', 'stock_opnames_wh_date_id_idx')) {
            Schema::table('stock_opnames', function (Blueprint $table) {
                $table->dropIndex('stock_opnames_wh_date_id_idx');
            });
        }
        if (Schema::hasTable('stock_opname_bahans') && Schema::hasIndex('stock_opname_bahans', 'stock_opname_bahans_wh_date_id_idx')) {
            Schema::table('stock_opname_bahans', function (Blueprint $table) {
                $table->dropIndex('stock_opname_bahans_wh_date_id_idx');
            });
        }
    }
};

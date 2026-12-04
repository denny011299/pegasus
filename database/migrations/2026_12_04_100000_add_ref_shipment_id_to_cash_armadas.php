<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    // No. Pengiriman (ref_shipment_id PMO) per setoran Dompet Virtual Armada. Dari header
    // POST /payments/cash; satu nilai per baris (satu setoran = satu pengiriman).
    public function up(): void
    {
        if (Schema::hasColumn('cash_armadas', 'ref_shipment_id')) {
            return;
        }

        Schema::table('cash_armadas', function (Blueprint $table) {
            $table->string('ref_shipment_id', 100)->nullable()->after('ref_payment_number')
                ->comment('Ref. Pengiriman PMO (header POST /payments/cash), tidak unik');
            $table->index('ref_shipment_id', 'cash_armadas_ref_shipment_id_index');
        });
    }

    public function down(): void
    {
        if (! Schema::hasColumn('cash_armadas', 'ref_shipment_id')) {
            return;
        }

        Schema::table('cash_armadas', function (Blueprint $table) {
            $table->dropIndex('cash_armadas_ref_shipment_id_index');
            $table->dropColumn('ref_shipment_id');
        });
    }
};

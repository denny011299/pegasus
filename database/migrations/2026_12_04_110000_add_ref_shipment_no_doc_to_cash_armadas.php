<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    // No. Dokumen Pengiriman PMO (mis. 00056/FLMNT/10/2026), terpisah dari ref_shipment_id (id).
    public function up(): void
    {
        if (Schema::hasColumn('cash_armadas', 'ref_shipment_no_doc')) {
            return;
        }

        Schema::table('cash_armadas', function (Blueprint $table) {
            $table->string('ref_shipment_no_doc', 100)->nullable()->after('ref_shipment_id')
                ->comment('No. Dokumen Pengiriman PMO, tidak unik');
            $table->index('ref_shipment_no_doc', 'cash_armadas_ref_shipment_no_doc_index');
        });
    }

    public function down(): void
    {
        if (! Schema::hasColumn('cash_armadas', 'ref_shipment_no_doc')) {
            return;
        }

        Schema::table('cash_armadas', function (Blueprint $table) {
            $table->dropIndex('cash_armadas_ref_shipment_no_doc_index');
            $table->dropColumn('ref_shipment_no_doc');
        });
    }
};

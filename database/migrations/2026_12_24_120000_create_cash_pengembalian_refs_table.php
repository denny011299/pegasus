<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        if (Schema::hasTable('cash_pengembalian_refs')) {
            return;
        }

        Schema::create('cash_pengembalian_refs', function (Blueprint $table) {
            $table->id();
            // armada = No. Pengiriman; sales = No. Penagihan. Bukan ref_payment_id.
            $table->string('owner_type', 16);
            $table->unsignedBigInteger('owner_id');
            $table->string('ref_id', 100)->nullable();
            $table->string('ref_no', 100);
            $table->timestamps();
            $table->index(['owner_type', 'owner_id'], 'cash_pengembalian_refs_owner_index');
            $table->index(['owner_type', 'ref_no'], 'cash_pengembalian_refs_no_index');
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('cash_pengembalian_refs');
    }
};

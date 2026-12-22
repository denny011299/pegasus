<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('manual_pmo_products', function (Blueprint $table) {
            $table->string('pmo_id', 100)->primary();
            $table->json('payload');
            $table->boolean('present')->default(true);
            $table->string('decision', 20)->default('pending');
            $table->unsignedBigInteger('variant_id')->nullable();
            $table->string('variant_signature', 64)->nullable();
            $table->unsignedBigInteger('confirmed_by')->nullable();
            $table->timestamp('confirmed_at')->nullable();
            $table->timestamp('fetched_at');
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('manual_pmo_products');
    }
};

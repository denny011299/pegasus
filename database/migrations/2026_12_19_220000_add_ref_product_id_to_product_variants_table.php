<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Id produk PMO menempel di varian IPM, karena SKU hanya ada di product_variants.
 * BIGINT UNSIGNED: id PMO 16 digit, sama seperti products.ref_product_id.
 * products.ref_product_id tetap ada untuk wizard resmi dan External API.
 */
return new class extends Migration
{
    public function up(): void
    {
        if (! Schema::hasTable('product_variants') || Schema::hasColumn('product_variants', 'ref_product_id')) {
            return;
        }

        Schema::table('product_variants', function (Blueprint $table) {
            $table->unsignedBigInteger('ref_product_id')->nullable()->after('product_variant_id')
                ->comment('ref_product_id pada sistem PMO');
            $table->unique('ref_product_id', 'product_variants_ref_product_id_unique');
        });
    }

    public function down(): void
    {
        if (! Schema::hasTable('product_variants') || ! Schema::hasColumn('product_variants', 'ref_product_id')) {
            return;
        }

        Schema::table('product_variants', function (Blueprint $table) {
            $table->dropUnique('product_variants_ref_product_id_unique');
            $table->dropColumn('ref_product_id');
        });
    }
};

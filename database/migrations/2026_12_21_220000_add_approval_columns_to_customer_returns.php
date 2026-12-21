<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Approval 2 tahap Pengembalian (Staf QC lalu Kepala Operasional), pola sama dengan sales_orders.
 */
return new class extends Migration
{
    private array $tables = ['customer_product_returns', 'customer_supply_returns'];

    public function up(): void
    {
        foreach ($this->tables as $tableName) {
            if (! Schema::hasTable($tableName)) {
                continue;
            }
            Schema::table($tableName, function (Blueprint $table) use ($tableName) {
                if (! Schema::hasColumn($tableName, 'qc_approved_by')) {
                    $table->unsignedInteger('qc_approved_by')->nullable()->after('acc_by');
                }
                if (! Schema::hasColumn($tableName, 'qc_approved_at')) {
                    $table->timestamp('qc_approved_at')->nullable()->after('qc_approved_by');
                }
                if (! Schema::hasColumn($tableName, 'ops_approved_by')) {
                    $table->unsignedInteger('ops_approved_by')->nullable()->after('qc_approved_at');
                }
                if (! Schema::hasColumn($tableName, 'ops_approved_at')) {
                    $table->timestamp('ops_approved_at')->nullable()->after('ops_approved_by');
                }
                if (! Schema::hasColumn($tableName, 'rejected_by')) {
                    $table->unsignedInteger('rejected_by')->nullable()->after('ops_approved_at');
                }
                if (! Schema::hasColumn($tableName, 'rejected_at')) {
                    $table->timestamp('rejected_at')->nullable()->after('rejected_by');
                }
                if (! Schema::hasColumn($tableName, 'reject_stage')) {
                    $table->string('reject_stage', 10)->nullable()->after('rejected_at');
                }
                if (! Schema::hasColumn($tableName, 'reject_reason')) {
                    $table->text('reject_reason')->nullable()->after('reject_stage');
                }
            });
        }
    }

    public function down(): void
    {
        foreach ($this->tables as $tableName) {
            if (! Schema::hasTable($tableName)) {
                continue;
            }
            Schema::table($tableName, function (Blueprint $table) use ($tableName) {
                foreach ([
                    'qc_approved_by', 'qc_approved_at',
                    'ops_approved_by', 'ops_approved_at',
                    'rejected_by', 'rejected_at', 'reject_stage', 'reject_reason',
                ] as $col) {
                    if (Schema::hasColumn($tableName, $col)) {
                        $table->dropColumn($col);
                    }
                }
            });
        }
    }
};

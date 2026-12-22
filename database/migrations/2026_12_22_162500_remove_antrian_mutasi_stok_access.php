<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    // Fitur antrian sudah diganti soft-block opname. Hapus sisa nama modulnya.
    public function up(): void
    {
        $dead = 'antrian mutasi stok';

        if (Schema::hasTable('roles')) {
            foreach (DB::table('roles')->select('role_id', 'role_access')->get() as $role) {
                $access = json_decode($role->role_access ?? '[]', true);
                if (! is_array($access)) {
                    continue;
                }
                $kept = array_values(array_filter($access, function ($row) use ($dead) {
                    return strtolower(trim((string) ($row['name'] ?? ''))) !== $dead;
                }));
                if (count($kept) === count($access)) {
                    continue;
                }
                DB::table('roles')->where('role_id', $role->role_id)->update([
                    'role_access' => json_encode($kept, JSON_UNESCAPED_UNICODE),
                ]);
            }
        }

        if (! Schema::hasTable('warehouses') || ! Schema::hasColumn('warehouses', 'sidebar_menus')) {
            return;
        }

        foreach (DB::table('warehouses')->select('id', 'sidebar_menus')->whereNotNull('sidebar_menus')->get() as $warehouse) {
            $menus = json_decode($warehouse->sidebar_menus ?? '[]', true);
            if (! is_array($menus)) {
                continue;
            }
            $kept = array_values(array_filter($menus, function ($name) use ($dead) {
                return strtolower(trim((string) $name)) !== $dead;
            }));
            if (count($kept) === count($menus)) {
                continue;
            }
            DB::table('warehouses')->where('id', $warehouse->id)->update([
                'sidebar_menus' => json_encode($kept, JSON_UNESCAPED_UNICODE),
            ]);
        }
    }

    public function down(): void
    {
        // Tidak dikembalikan: modulnya sudah tidak punya halaman.
    }
};

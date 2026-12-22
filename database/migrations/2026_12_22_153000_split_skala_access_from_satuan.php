<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    // Skala sebelumnya numpang hak Satuan. Salin hak itu sekali, supaya akses lama tidak putus.
    public function up(): void
    {
        if (Schema::hasTable('roles')) {
            foreach (DB::table('roles')->select('role_id', 'role_access')->get() as $role) {
                $access = json_decode($role->role_access ?? '[]', true);
                if (! is_array($access)) {
                    continue;
                }
                $hasSkala = false;
                $satuan = null;
                foreach ($access as $row) {
                    $name = strtolower(trim((string) ($row['name'] ?? '')));
                    if ($name === 'skala') {
                        $hasSkala = true;
                    }
                    if ($name === 'satuan') {
                        $satuan = $row;
                    }
                }
                if ($hasSkala || ! is_array($satuan)) {
                    continue;
                }
                $access[] = [
                    'name' => 'Skala',
                    'akses' => array_values((array) ($satuan['akses'] ?? [])),
                ];
                DB::table('roles')->where('role_id', $role->role_id)->update([
                    'role_access' => json_encode(array_values($access), JSON_UNESCAPED_UNICODE),
                ]);
            }
        }

        if (! Schema::hasTable('warehouses') || ! Schema::hasColumn('warehouses', 'sidebar_menus')) {
            return;
        }

        foreach (DB::table('warehouses')->whereNotNull('sidebar_menus')->select('id', 'sidebar_menus')->get() as $warehouse) {
            $menus = json_decode($warehouse->sidebar_menus ?? '[]', true);
            if (! is_array($menus) || $menus === []) {
                continue;
            }
            $names = array_map(fn ($name) => strtolower(trim((string) $name)), $menus);
            if (! in_array('satuan', $names, true) || in_array('skala', $names, true)) {
                continue;
            }
            $menus[] = 'Skala';
            DB::table('warehouses')->where('id', $warehouse->id)->update([
                'sidebar_menus' => json_encode(array_values($menus), JSON_UNESCAPED_UNICODE),
            ]);
        }
    }

    public function down(): void
    {
        // Hak Skala yang sudah diatur ulang tidak dikembalikan ke Satuan.
    }
};

<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;

return new class extends Migration
{
    public function up(): void
    {
        DB::transaction(function () {
            foreach (DB::table('roles')->select('role_id', 'role_access')->lockForUpdate()->get() as $role) {
                $access = json_decode($role->role_access ?? '[]', true);
                if (! is_array($access) || ! array_is_list($access)) continue;
                $modules = collect($access)->keyBy(fn ($item) => strtolower(trim($item['name'] ?? '')));
                if ($modules->has('pengembalian') || ! $modules->has('pengiriman')) continue;
                $abilities = (array) ($modules->get('pengiriman')['akses'] ?? []);
                $access[] = ['name' => 'Pengembalian', 'akses' => $abilities];
                DB::table('roles')->where('role_id', $role->role_id)->update(['role_access' => json_encode($access, JSON_THROW_ON_ERROR)]);
            }

            foreach (DB::table('warehouses')->whereNotNull('sidebar_menus')->select('id', 'sidebar_menus')->lockForUpdate()->get() as $warehouse) {
                $menus = json_decode($warehouse->sidebar_menus, true);
                if (! is_array($menus) || ! array_is_list($menus)) continue;
                $names = array_map(fn ($name) => strtolower(trim((string) $name)), $menus);
                if (! in_array('pengiriman', $names, true) || in_array('pengembalian', $names, true)) continue;
                $menus[] = 'Pengembalian';
                DB::table('warehouses')->where('id', $warehouse->id)->update(['sidebar_menus' => json_encode($menus, JSON_THROW_ON_ERROR)]);
            }
        });
    }

    public function down(): void
    {
        // Preserve independently assigned permissions when rolling back application code.
    }
};

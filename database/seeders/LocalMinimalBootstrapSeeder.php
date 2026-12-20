<?php

namespace Database\Seeders;

use App\Support\RoleAccess;
use App\Support\RoleIds;
use Illuminate\Database\Seeder;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\Route;
use Illuminate\Support\Facades\Schema;

/**
 * Bootstrap minimal untuk DB lokal kosong: cukup untuk bisa login, TANPA data
 * produk/stok/SO. Bukan pengganti DatabaseSeeder (= SnapshotSeeder).
 *
 *   php artisan migrate --force
 *   php artisan db:seed --class=LocalMinimalBootstrapSeeder --force
 *
 * Idempotent: hanya membuat baris yang belum ada. Role/staff/gudang yang sudah
 * ada (mis. dari snapshot) tidak diubah — password staff tidak di-reset.
 * Login: localadmin / localadmin123 (lihat docs/LOCAL_BOOTSTRAP.md).
 */
class LocalMinimalBootstrapSeeder extends Seeder
{
    public const USERNAME = 'localadmin';
    public const PASSWORD = 'localadmin123';

    public function run(): void
    {
        if (app()->environment('production')) {
            $this->command?->error('LocalMinimalBootstrapSeeder tidak boleh dijalankan di production.');
            return;
        }

        foreach (['roles', 'staffs', 'warehouse_types', 'warehouses', 'staff_warehouses'] as $table) {
            if (!Schema::hasTable($table)) {
                $this->command?->error("Tabel {$table} belum ada — jalankan `php artisan migrate` dulu.");
                return;
            }
        }

        $now = now();
        $fullAccess = $this->fullRoleAccess();

        // Role id tetap (App\Support\RoleIds) — kode memfilter by id, bukan nama.
        $roles = [
            RoleIds::DIREKSI => 'Direksi',
            RoleIds::DEVELOPER => 'Okejob (Developer)',
        ];
        foreach ($roles as $roleId => $roleName) {
            if (DB::table('roles')->where('role_id', $roleId)->exists()) {
                $this->command?->line("Role [{$roleId}] sudah ada — dilewati.");
                continue;
            }
            DB::table('roles')->insert([
                'role_id' => $roleId,
                'role_name' => $roleName,
                'role_access' => json_encode($fullAccess, JSON_UNESCAPED_UNICODE),
                'status' => 1,
                'created_at' => $now,
                'updated_at' => $now,
            ]);
            $this->command?->info("Role dibuat: [{$roleId}] {$roleName} (" . count($fullAccess) . ' modul)');
        }

        // Tipe gudang utama + gudang utama.
        $typeId = DB::table('warehouse_types')
            ->where('status', 1)
            ->where('is_main_warehouse', 1)
            ->orderBy('id')
            ->value('id');
        if (!$typeId) {
            $typeId = DB::table('warehouse_types')->insertGetId([
                'warehouse_type_name' => 'Gudang Utama',
                'is_main_warehouse' => 1,
                'status' => 1,
                'created_at' => $now,
                'updated_at' => $now,
            ]);
            $this->command?->info("Tipe gudang dibuat: [{$typeId}] Gudang Utama");
        }

        $warehouseId = DB::table('warehouses')
            ->where('status', 1)
            ->where('warehouse_type_id', $typeId)
            ->orderBy('id')
            ->value('id');
        if (!$warehouseId) {
            $warehouseId = DB::table('warehouses')->insertGetId([
                'warehouse_name' => 'Gudang Pusat',
                'warehouse_type_id' => $typeId,
                'status' => 1,
                'created_at' => $now,
                'updated_at' => $now,
            ]);
            $this->command?->info("Gudang dibuat: [{$warehouseId}] Gudang Pusat");
        }

        // Staff login.
        $staffId = DB::table('staffs')->where('staff_username', self::USERNAME)->value('staff_id');
        if (!$staffId) {
            $staffId = DB::table('staffs')->insertGetId([
                'staff_name' => 'Local Admin',
                'staff_username' => self::USERNAME,
                'staff_password' => Hash::make(self::PASSWORD),
                'role_id' => RoleIds::DEVELOPER,
                'status' => 1,
                'created_at' => $now,
                'updated_at' => $now,
            ]);
            $this->command?->info("Staff dibuat: [{$staffId}] " . self::USERNAME);
        } else {
            $this->command?->line("Staff " . self::USERNAME . " sudah ada — password tidak diubah.");
        }

        $assigned = DB::table('staff_warehouses')
            ->where('staff_id', $staffId)
            ->where('warehouse_id', $warehouseId)
            ->exists();
        if (!$assigned) {
            DB::table('staff_warehouses')->insert([
                'staff_id' => $staffId,
                'warehouse_id' => $warehouseId,
                'created_at' => $now,
                'updated_at' => $now,
            ]);
            $this->command?->info("staff_warehouses: staff {$staffId} → gudang {$warehouseId}");
        }
    }

    /**
     * Semua modul yang dijaga middleware check.access / check.access.any,
     * dengan semua ability — format sama dengan role_access existing:
     * [{"name":"Modul","akses":["view",...]}].
     *
     * @return array<int, array{name:string, akses:array<int,string>}>
     */
    private function fullRoleAccess(): array
    {
        $modules = [];
        foreach (Route::getRoutes() as $route) {
            foreach ($route->gatherMiddleware() as $mw) {
                if (!is_string($mw)) {
                    continue;
                }
                if (str_starts_with($mw, 'check.access.any:')) {
                    $parts = explode(',', substr($mw, strlen('check.access.any:')));
                    array_pop($parts); // ability
                    foreach ($parts as $p) {
                        $modules[trim($p)] = true;
                    }
                } elseif (str_starts_with($mw, 'check.access:')) {
                    $modules[trim(explode('|', substr($mw, strlen('check.access:')), 2)[0])] = true;
                }
            }
        }
        unset($modules['']);
        ksort($modules);

        return array_map(
            fn ($name) => ['name' => $name, 'akses' => RoleAccess::ABILITIES],
            array_keys($modules)
        );
    }
}

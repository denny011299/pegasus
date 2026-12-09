<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;

/**
 * Pengiriman: ability baru view_detail (kolom "Lihat Detail").
 * - Hapus modul lama "View Detail Pengiriman" (submodule terpisah, diganti).
 * - Backfill view_detail ke entry Pengiriman bila role punya Pengiriman|view
 *   atau punya modul View Detail Pengiriman|view.
 */
return new class extends Migration
{
    private const LEGACY_MODULE = 'View Detail Pengiriman';

    private const PENGIRIMAN = 'Pengiriman';

    public function up(): void
    {
        $roles = DB::table('roles')->select('role_id', 'role_access')->get();
        foreach ($roles as $role) {
            $access = json_decode($role->role_access ?? '[]', true);
            if (! is_array($access)) {
                continue;
            }

            $grantViewDetail = false;
            $pengirimanIndex = null;
            $filtered = [];

            foreach ($access as $i => $entry) {
                $name = trim((string) ($entry['name'] ?? ''));
                $akses = array_values(array_unique(array_map(
                    static fn ($a) => strtolower((string) $a),
                    (array) ($entry['akses'] ?? [])
                )));

                if (strcasecmp($name, self::LEGACY_MODULE) === 0) {
                    if (in_array('view', $akses, true)) {
                        $grantViewDetail = true;
                    }
                    continue; // drop legacy module
                }

                if (strcasecmp($name, self::PENGIRIMAN) === 0) {
                    $pengirimanIndex = count($filtered);
                    if (in_array('view', $akses, true)) {
                        $grantViewDetail = true;
                    }
                    $entry['akses'] = $akses;
                }

                $filtered[] = $entry;
            }

            if ($grantViewDetail) {
                if ($pengirimanIndex === null) {
                    $filtered[] = [
                        'name' => self::PENGIRIMAN,
                        'akses' => ['view_detail'],
                    ];
                } else {
                    $akses = (array) ($filtered[$pengirimanIndex]['akses'] ?? []);
                    if (! in_array('view_detail', $akses, true)) {
                        $akses[] = 'view_detail';
                        $filtered[$pengirimanIndex]['akses'] = array_values($akses);
                    }
                }
            }

            $newJson = json_encode(array_values($filtered), JSON_UNESCAPED_UNICODE);
            if ($newJson === ($role->role_access ?? '')) {
                continue;
            }

            DB::table('roles')
                ->where('role_id', $role->role_id)
                ->update(['role_access' => $newJson]);
        }
    }

    public function down(): void
    {
        $roles = DB::table('roles')->select('role_id', 'role_access')->get();
        foreach ($roles as $role) {
            $access = json_decode($role->role_access ?? '[]', true);
            if (! is_array($access)) {
                continue;
            }

            $changed = false;
            $hadViewDetail = false;
            foreach ($access as &$entry) {
                if (strcasecmp(trim((string) ($entry['name'] ?? '')), self::PENGIRIMAN) !== 0) {
                    continue;
                }
                $akses = array_values(array_filter(
                    (array) ($entry['akses'] ?? []),
                    static function ($a) use (&$hadViewDetail) {
                        if (strtolower((string) $a) === 'view_detail') {
                            $hadViewDetail = true;

                            return false;
                        }

                        return true;
                    }
                ));
                if ($hadViewDetail) {
                    $entry['akses'] = $akses;
                    $changed = true;
                }
            }
            unset($entry);

            if ($hadViewDetail) {
                $access[] = [
                    'name' => self::LEGACY_MODULE,
                    'akses' => ['view'],
                ];
                $changed = true;
            }

            if (! $changed) {
                continue;
            }

            DB::table('roles')
                ->where('role_id', $role->role_id)
                ->update(['role_access' => json_encode(array_values($access), JSON_UNESCAPED_UNICODE)]);
        }
    }
};

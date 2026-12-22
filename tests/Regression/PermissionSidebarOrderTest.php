<?php

namespace Tests\Regression;

use App\Models\Role;
use Tests\Support\ActingAsStaff;
use Tests\TestCase;

/**
 * Halaman Izin Akses menampilkan kolom # dan DataTables mengurutkan angka itu.
 * Id harus unik, berurutan, dan mengikuti urutan sidebar.
 */
class PermissionSidebarOrderTest extends TestCase
{
    use ActingAsStaff;

    public function test_permission_rows_follow_sidebar_order(): void
    {
        $rows = json_decode(file_get_contents(public_path('assets/json/permission.json')), true);
        $this->assertIsArray($rows);

        $ids = array_column($rows, 'Id');
        $this->assertSame(range(1, count($rows)), $ids);
        $this->assertSame($ids, array_values(array_unique($ids)));

        $this->assertSame([
            'Kategori',
            'Satuan',
            'Variasi',
            'Skala',
            'Gudang',
            'Tipe Gudang',
            'Daftar Produk',
            'Stok Produk',
            'Safety Stock',
            'Daftar Bahan Kimia',
            'Stok Bahan Kimia',
            'Daftar Bahan Mentah',
            'Stok Bahan Mentah',
            'Armada',
            'Pemasok',
            'Produk Bermasalah',
            'Peringatan Stok Produk',
            'Peringatan Stok Bahan Mentah',
            'Stok Opname Produk',
            'Stok Opname Bahan Mentah',
            'Pengiriman',
            'Pengembalian',
            'Pembelian',
            'Tanda Terima PO',
            'Tanda Terima PO',
            'Stock Transfer',
            'Resep Bahan Mentah',
            'Production Planning',
            'Produksi',
            'Bank Account',
            'Hutang',
            'Kategori Kas',
            'Kas Operasional Admin',
            'Kas Operasional Gudang',
            'Kas Operasional Armada',
            'Kas Operasional Sales',
            'Kas',
            'Pengelolaan Bahan Mentah',
            'Retur Produk',
            'Laporan Produksi',
            'Laporan Stock Aging',
            'Untung & Rugi',
            'Barang Masuk Keluar',
            'Pengguna',
            'Peran & Perizinan',
            'Sinkronisasi',
            'Status API Eksternal',
            'Aplikasi Eksternal',
            'Dokumentasi API Eksternal',
            'Log API Eksternal',
            'Profil',
            'Pengaturan',
            'Dokumentasi AI',
            'Asisten AI',
        ], array_column($rows, 'SubModules'));

        $this->assertNotContains('Antrian Mutasi Stok', array_column($rows, 'SubModules'));

        $master = array_values(array_filter($rows, fn ($row) => ($row['Modules'] ?? '') === 'Master'));
        $this->assertSame(['Kategori', 'Satuan', 'Variasi', 'Skala', 'Gudang', 'Tipe Gudang'], array_column($master, 'SubModules'));
        $this->assertSame([1, 2, 3, 4, 5, 6], array_column($master, 'Id'));
    }

    public function test_permission_page_renders_skala_inside_master_block(): void
    {
        $this->actingAsSuperAdminStaff();
        $roleId = Role::query()->orderBy('role_id')->value('role_id');
        $this->assertNotNull($roleId);

        $html = $this->get('/permission/'.$roleId)->assertOk()->getContent();
        preg_match_all('/module="([^"]+)"/', $html, $matches);
        $modules = $matches[1];

        $this->assertSame('Kategori', $modules[0] ?? null);
        $this->assertSame('Satuan', $modules[1] ?? null);
        $this->assertSame('Variasi', $modules[2] ?? null);
        $this->assertSame('Skala', $modules[3] ?? null);
        $this->assertSame('Gudang', $modules[4] ?? null);
        $this->assertLessThan(
            array_search('Asisten AI', $modules, true),
            array_search('Skala', $modules, true)
        );
        $this->assertNotContains('Antrian Mutasi Stok', $modules);
    }
}

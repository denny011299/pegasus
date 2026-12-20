# Local bootstrap (ganti laptop / clone baru)

SOP singkat menyiapkan okejob-pegasus di mesin baru. Detail snapshot: `database/seeders/README.md`.

## 1. Dependensi & .env

```bash
composer install
npm install && npm run build      # hanya bundle Vite (app.css/app.js)
cp .env.example .env
php artisan key:generate
```

Isi `DB_*` di `.env` ke MySQL lokal (bukan sqlite — banyak query MySQL-only), lalu buat database-nya
(`CREATE DATABASE pegasus CHARACTER SET utf8mb4;`). Secret (API key, token) minta ke tim, jangan commit.

## 2a. Full path (data snapshot — direkomendasikan)

```bash
php artisan migrate --force
php artisan db:seed --force       # DatabaseSeeder → SnapshotSeeder (data/ default)
```

Login pakai akun staff yang ada di snapshot. Snapshot lain: `php artisan snapshot:list`,
`php artisan snapshot:restore <nama>`.

## 2b. Opsional: minimal (DB kosong, cukup untuk login)

```bash
php artisan migrate --force
php artisan db:seed --class=LocalMinimalBootstrapSeeder --force
```

Membuat (kalau belum ada): role `Direksi` (id 1) + `Okejob (Developer)` (id 4) dengan semua modul
dari middleware `check.access*`, tipe gudang utama + `Gudang Pusat`, 1 staff, dan `staff_warehouses`.
Tidak ada produk/stok/SO. Idempotent — aman dijalankan ulang; data yang sudah ada tidak diubah.
Menolak jalan di `APP_ENV=production`.

| Username | Password |
| --- | --- |
| `localadmin` | `localadmin123` |

Hanya untuk lokal. Kalau staff `localadmin` sudah ada, password-nya **tidak** di-reset.

## 3. Database testing

Ikuti skill `pegasus-testing`: DB terpisah `pegasus_testing` via `.env.testing`.

```bash
php artisan migrate --env=testing --force
php artisan db:seed --env=testing --force
php vendor/bin/phpunit --testsuite=Smoke
```

## 4. Clear cache

```bash
php artisan optimize:clear
```

(Jalankan setelah ganti `.env`, pindah branch, atau kalau route/config terasa basi.)

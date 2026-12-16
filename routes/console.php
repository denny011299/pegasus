<?php

use Illuminate\Foundation\Inspiring;
use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\Schedule;

Artisan::command('inspire', function () {
    $this->comment(Inspiring::quote());
})->purpose('Display an inspiring quote');

// Auto-timeout produksi yang mangkrak (lihat ProductionOverdueAutoResolver) — dijalankan sekali
// sehari saat traffic rendah. Server masih perlu satu crontab entry yang menjalankan
// `php artisan schedule:run` tiap menit; Laravel yang menentukan kapan job ini sendiri due.
Schedule::command('production:resolve-overdue')
    ->dailyAt('01:00')
    ->withoutOverlapping()
    ->onOneServer();

// Freeze opname hanya untuk dokumen hari ini. Lewat 00:00, Menunggu/Draft kemarin
// tidak lagi memblok mutasi — tutup supaya tidak menggantung.
Schedule::command('stock-opname:cancel-expired')
    ->dailyAt('00:00')
    ->timezone('Asia/Jakarta')
    ->withoutOverlapping()
    ->onOneServer();

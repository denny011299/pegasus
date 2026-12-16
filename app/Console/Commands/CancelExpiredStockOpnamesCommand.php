<?php

namespace App\Console\Commands;

use App\Support\StockOpname\ExpiredOpnameCanceller;
use Illuminate\Console\Command;

/**
 * Jadwal: routes/console.php dailyAt 00:00 Asia/Jakarta.
 *   php artisan stock-opname:cancel-expired --dry-run
 *   php artisan stock-opname:cancel-expired
 */
class CancelExpiredStockOpnamesCommand extends Command
{
    protected $signature = 'stock-opname:cancel-expired
                            {--dry-run : Hanya tampilkan yang akan ditolak, tanpa ubah DB}';

    protected $description = 'Tolak Stock Opname produk/bahan (Menunggu atau Draft) yang masih status 1 setelah tanggal dokumen lewat';

    public function handle(ExpiredOpnameCanceller $canceller): int
    {
        $dryRun = (bool) $this->option('dry-run');
        $this->info($dryRun ? '[DRY-RUN] Cari opname kedaluwarsa…' : 'Membatalkan opname kedaluwarsa…');

        $summary = $canceller->cancelExpired(null, $dryRun);

        if ($summary['details'] === []) {
            $this->info('Tidak ada Stock Opname kemarin yang masih terbuka.');

            return self::SUCCESS;
        }

        $this->table(
            ['domain', 'id', 'code', 'draft', 'action'],
            array_map(
                fn (array $row) => [$row['domain'], $row['id'], $row['code'], $row['draft'] ? 'ya' : 'tidak', $row['action']],
                $summary['details']
            )
        );

        $this->info(sprintf(
            '%s produk: %d, bahan: %d.',
            $dryRun ? 'Akan ditolak' : 'Ditolak',
            $summary['product'],
            $summary['supplies']
        ));

        return self::SUCCESS;
    }
}

<?php

namespace App\Support\StockOpname;

use App\Models\StockOpname;
use App\Models\StockOpnameBahan;
use Carbon\Carbon;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;

/**
 * Tutup opname status=1 yang tanggalnya sudah lewat hari ini.
 * Freeze hanya berlaku untuk sto_date/stob_date = hari ini, jadi dokumen kemarin
 * tidak boleh tetap Menunggu/Draft. Tidak menulis stok gudang.
 */
class ExpiredOpnameCanceller
{
    public const NOTE = 'Dibatalkan otomatis: masih terbuka setelah tanggal opname.';

    /**
     * @return array{product: int, supplies: int, details: list<array{domain: string, id: int, code: string, draft: bool, action: string}>}
     */
    public function cancelExpired(?Carbon $today = null, bool $dryRun = false): array
    {
        $today = $today ?? now();
        $todayStr = $today->toDateString();
        $details = [];
        $product = 0;
        $supplies = 0;

        $products = StockOpname::query()
            ->where('status', 1)
            ->whereDate('sto_date', '<', $todayStr)
            ->orderBy('sto_id')
            ->get();

        foreach ($products as $sto) {
            $details[] = [
                'domain' => 'produk',
                'id' => (int) $sto->sto_id,
                'code' => (string) ($sto->sto_code ?? ''),
                'draft' => (bool) $sto->is_draft,
                'action' => $dryRun ? 'would cancel' : 'cancelled',
            ];
            if ($dryRun) {
                $product++;
                continue;
            }
            try {
                $this->cancelProduct($sto, $todayStr);
                $product++;
            } catch (\Throwable $e) {
                Log::error('Expired opname produk gagal dibatalkan', [
                    'sto_id' => $sto->sto_id,
                    'error' => $e->getMessage(),
                ]);
                $details[array_key_last($details)]['action'] = 'failed';
            }
        }

        $bahans = StockOpnameBahan::query()
            ->where('status', 1)
            ->whereDate('stob_date', '<', $todayStr)
            ->orderBy('stob_id')
            ->get();

        foreach ($bahans as $stob) {
            $details[] = [
                'domain' => 'bahan',
                'id' => (int) $stob->stob_id,
                'code' => (string) ($stob->stob_code ?? ''),
                'draft' => (bool) $stob->is_draft,
                'action' => $dryRun ? 'would cancel' : 'cancelled',
            ];
            if ($dryRun) {
                $supplies++;
                continue;
            }
            try {
                $this->cancelSupplies($stob, $todayStr);
                $supplies++;
            } catch (\Throwable $e) {
                Log::error('Expired opname bahan gagal dibatalkan', [
                    'stob_id' => $stob->stob_id,
                    'error' => $e->getMessage(),
                ]);
                $details[array_key_last($details)]['action'] = 'failed';
            }
        }

        return [
            'product' => $product,
            'supplies' => $supplies,
            'details' => $details,
        ];
    }

    private function cancelProduct(StockOpname $sto, string $todayStr): void
    {
        DB::transaction(function () use ($sto, $todayStr) {
            $fresh = StockOpname::query()->whereKey($sto->sto_id)->lockForUpdate()->first();
            if (! $fresh || (int) $fresh->status !== 1) {
                return;
            }
            if ($fresh->sto_date && Carbon::parse($fresh->sto_date)->toDateString() >= $todayStr) {
                return;
            }

            // is_draft dimatikan supaya list tampil Ditolak, bukan tetap Draft.
            $fresh->status = 3;
            $fresh->is_draft = false;
            $fresh->acc_by = null;
            $fresh->sto_notes = $this->appendNote($fresh->sto_notes);
            $fresh->save();

            if (! $fresh->is_old_version) {
                $lifecycle = new OpnameLifecycle();
                $lifecycle->freezeSystemQty($fresh);
                $lifecycle->stampDecision($fresh, null);
            }

            OpenOpnameStatusSignal::bump((int) ($fresh->warehouse_id ?? 0));
        });
    }

    private function cancelSupplies(StockOpnameBahan $stob, string $todayStr): void
    {
        DB::transaction(function () use ($stob, $todayStr) {
            $fresh = StockOpnameBahan::query()->whereKey($stob->stob_id)->lockForUpdate()->first();
            if (! $fresh || (int) $fresh->status !== 1) {
                return;
            }
            if ($fresh->stob_date && Carbon::parse($fresh->stob_date)->toDateString() >= $todayStr) {
                return;
            }

            $fresh->status = 3;
            $fresh->is_draft = false;
            $fresh->acc_by = null;
            $fresh->stob_notes = $this->appendNote($fresh->stob_notes);
            $fresh->save();

            if (! $fresh->is_old_version) {
                $lifecycle = new BahanOpnameLifecycle();
                $lifecycle->freezeSystemQty($fresh);
                $lifecycle->stampDecision($fresh, null);
            }

            OpenOpnameStatusSignal::bump((int) ($fresh->warehouse_id ?? 0));
        });
    }

    private function appendNote(?string $notes): string
    {
        $notes = trim((string) $notes);
        if ($notes === '') {
            return self::NOTE;
        }
        if (str_contains($notes, self::NOTE)) {
            return $notes;
        }

        return $notes.' '.self::NOTE;
    }
}

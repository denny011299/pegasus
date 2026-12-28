<?php

namespace App\Models;

use App\Support\CashOperasionalSaldo;
use Illuminate\Support\Facades\DB;

trait RecordsCashBalance
{
    // Jalur ACC dan transaksi yang langsung Diterima sama-sama lewat save().
    public function save(array $options = [])
    {
        if ((int) $this->status !== 2 || (int) $this->getRawOriginal('status') === 2
            || $this->cash_saldo !== null) {
            return parent::save($options);
        }

        return DB::transaction(function () use ($options) {
            if (! parent::save($options)) {
                return false;
            }

            $cfg = CashOperasionalSaldo::LEDGERS[static::LEDGER];
            $owner = $cfg['owner'];
            if ($owner) {
                // Saldo sudah dimutasi oleh proses ACC. Keluar 1 API tidak memutasi dompet.
                $table = $owner === 'customer_id' ? 'customers' : 'staffs';
                $balance = DB::table($table)->where($owner, $this->{$owner})
                    ->lockForUpdate()->firstOrFail()->{$cfg['anchor']};
            } else {
                // Locking read mencakup ACC yang baru commit meski transaksi sudah membaca data lain.
                $balance = DB::table($this->getTable())->where('status', 2)
                    ->selectRaw('COALESCE(SUM('.$cfg['delta'].'), 0) AS balance')
                    ->lockForUpdate()->first()->balance;
            }

            $snapshot = [
                'cash_saldo' => (int) $balance,
                'cash_accepted_at' => now()->format('Y-m-d H:i:s.u'),
            ];
            $written = DB::table($this->getTable())->where($this->getKeyName(), $this->getKey())
                ->whereNull('cash_saldo')->update($snapshot);
            if ($written) {
                $this->forceFill($snapshot)->syncOriginalAttributes(array_keys($snapshot));
            }

            return true;
        });
    }
}

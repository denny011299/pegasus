<?php

namespace App\Support;

use App\Models\Cash;
use App\Models\CashArmada;
use App\Models\CashArmadaDetail;
use App\Models\CashSales;
use App\Models\CashSalesDetail;
use App\Models\Customer;
use App\Models\Staff;
use Illuminate\Support\Facades\DB;

/**
 * Batalkan pembayaran External API (POST /payments/cash): soft-delete Dompet
 * (cash_armadas / cash_sales) + Kas Besar terkait, dan reverse saldo bila sudah ACC.
 *
 * Dipakai ExternalApi CashPaymentController::cancel(). Idempoten: status 0 = sudah batal.
 */
class CashPaymentCancellation
{
    public const STATUS_DELETED = 0;

    public const STATUS_PENDING = 1;

    public const STATUS_ACCEPTED = 2;

    /**
     * @param  iterable<int, array{payment: CashArmada|CashSales, type: int}>  $rows
     * @return array{ok: bool, already_cancelled: bool, saldo_reversed: bool, cancelled_count: int, message?: string}
     */
    public static function cancelMany(iterable $rows, ?string $reason = null): array
    {
        $list = collect($rows)->values();
        if ($list->isEmpty()) {
            return [
                'ok' => false,
                'already_cancelled' => false,
                'saldo_reversed' => false,
                'cancelled_count' => 0,
                'message' => 'Tidak ada pembayaran untuk dibatalkan.',
            ];
        }

        $active = $list->filter(fn (array $row) => (int) $row['payment']->status !== self::STATUS_DELETED);
        if ($active->isEmpty()) {
            return [
                'ok' => true,
                'already_cancelled' => true,
                'saldo_reversed' => false,
                'cancelled_count' => 0,
            ];
        }

        $saldoReversed = false;

        DB::transaction(function () use ($active, &$saldoReversed) {
            foreach ($active as $row) {
                $reversed = ((int) $row['type'] === 1)
                    ? self::cancelArmada($row['payment'])
                    : self::cancelSales($row['payment']);
                $saldoReversed = $saldoReversed || $reversed;
            }
        });

        return [
            'ok' => true,
            'already_cancelled' => false,
            'saldo_reversed' => $saldoReversed,
            'cancelled_count' => $active->count(),
        ];
    }

    /** @return bool true bila saldo armada di-reverse */
    private static function cancelArmada(CashArmada $cr): bool
    {
        $reversed = false;
        // Hanya operasional yang pernah ACC (status 2 + belum soft-delete) yang mutasi customer_saldo.
        // Keluar 1 API status 2 tapi tidak lewat ACC — jangan reverse saldo.
        if ((int) $cr->status === self::STATUS_ACCEPTED && (int) ($cr->ref_direction ?? 0) !== 3) {
            $customer = Customer::find($cr->customer_id);
            if ($customer) {
                // Mirror acceptCashArmada: cr_type 1 += nominal; >=2 -= nominal.
                if ((int) $cr->cr_type === 1) {
                    $customer->customer_saldo -= (int) $cr->cr_nominal;
                } elseif ((int) $cr->cr_type >= 2) {
                    $customer->customer_saldo += (int) $cr->cr_nominal;
                }
                $customer->save();
                $reversed = true;
            }
        }

        CashArmadaDetail::where('cr_id', $cr->cr_id)->where('status', 1)->update(['status' => self::STATUS_DELETED]);

        if ((int) ($cr->cash_id ?? 0) > 0) {
            $cash = Cash::find($cr->cash_id);
            if ($cash && (int) $cash->status !== self::STATUS_DELETED) {
                $cash->status = self::STATUS_DELETED;
                $cash->save();
            }
        }

        $cr->status = self::STATUS_DELETED;
        $cr->save();

        return $reversed;
    }

    /** @return bool true bila saldo sales di-reverse */
    private static function cancelSales(CashSales $cs): bool
    {
        $reversed = false;
        if ((int) $cs->status === self::STATUS_ACCEPTED && (int) ($cs->ref_direction ?? 0) !== 3) {
            $sales = Staff::find($cs->staff_id);
            if ($sales) {
                // Mirror acceptCashSales.
                if ((int) $cs->cs_type === 1 && (int) $cs->cs_aksi === 1) {
                    $sales->staff_saldo -= (int) $cs->cs_nominal;
                } elseif ((int) $cs->cs_type === 2 && (int) $cs->cs_transaction === 1) {
                    $sales->staff_saldo -= (int) $cs->cs_nominal;
                } else {
                    $sales->staff_saldo += (int) $cs->cs_nominal;
                }
                $sales->save();
                $reversed = true;
            }
        }

        CashSalesDetail::where('cs_id', $cs->cs_id)->where('status', 1)->update(['status' => self::STATUS_DELETED]);

        if ((int) ($cs->cash_id ?? 0) > 0) {
            $cash = Cash::find($cs->cash_id);
            if ($cash && (int) $cash->status !== self::STATUS_DELETED) {
                $cash->status = self::STATUS_DELETED;
                $cash->save();
            }
        }

        $cs->status = self::STATUS_DELETED;
        $cs->save();

        return $reversed;
    }
}

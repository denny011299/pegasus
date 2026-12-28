<?php

namespace App\Support;

use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

/**
 * Pengembalian PMO yang menunjuk Pengiriman (ref_shipment_id) baru boleh diproses
 * setelah Pengiriman itu di-ACC Kepala Ops. Patokannya ops_approved_by, bukan status:
 * change-status PMO bisa memaksa status 5/6 tanpa approval.
 * Tanpa ref_shipment_id (input manual / retur pembayaran "mandiri") tidak diblokir.
 */
class ReturnShipmentGate
{
    public const MSG_PENDING = 'Pengiriman asal belum di-ACC. ACC Pengiriman dulu sampai tuntas.';
    public const MSG_MISSING = 'Pengiriman asal tidak ditemukan di IPM. Sinkronkan Pengiriman dulu.';

    /**
     * @param  iterable<string|null>  $refShipmentIds
     * @return array<string, object{so_id:int, so_number:?string, status:int, ops_approved:bool}>
     */
    public static function lookup(iterable $refShipmentIds): array
    {
        $ids = collect($refShipmentIds)
            ->map(fn ($v) => trim((string) $v))
            ->filter(fn ($v) => $v !== '')
            ->unique()->values()->all();
        if ($ids === []) {
            return [];
        }

        return DB::table('sales_orders')
            ->whereIn('ref_shipment_id', $ids)
            ->get(['so_id', 'so_number', 'status', 'ops_approved_by', 'ref_shipment_id'])
            ->mapWithKeys(fn ($so) => [(string) $so->ref_shipment_id => (object) [
                'so_id' => (int) $so->so_id,
                'so_number' => $so->so_number,
                'status' => (int) $so->status,
                'ops_approved' => (int) ($so->ops_approved_by ?? 0) > 0,
            ]])->all();
    }

    /** @return string|null pesan blokir; null = boleh diproses */
    public static function blockMessage(?string $refShipmentId, ?array $lookup = null): ?string
    {
        $ref = trim((string) $refShipmentId);
        if ($ref === '') {
            return null;
        }
        $so = ($lookup ?? self::lookup([$ref]))[$ref] ?? null;
        if (! $so) {
            return self::MSG_MISSING;
        }

        return $so->ops_approved ? null : self::MSG_PENDING;
    }

    /**
     * Field untuk list/detail. shipment_pending hanya true untuk Pengembalian Pending (status 1).
     *
     * @return array{shipment_pending:bool, shipment_block:?string, shipment_missing:bool, shipment_so_id:?int, shipment_so_number:?string, shipment_status:?int}
     */
    public static function flags(?string $refShipmentId, int $returnStatus, ?array $lookup = null): array
    {
        $ref = trim((string) $refShipmentId);
        $lookup ??= self::lookup([$ref]);
        $so = $ref !== '' ? ($lookup[$ref] ?? null) : null;
        $block = $returnStatus === 1 ? self::blockMessage($ref, $lookup) : null;

        return [
            'shipment_pending' => $block !== null,
            'shipment_block' => $block,
            'shipment_missing' => $ref !== '' && $so === null,
            'shipment_so_id' => $so->so_id ?? null,
            'shipment_so_number' => $so->so_number ?? null,
            'shipment_status' => $so->status ?? null,
        ];
    }

    public static function fromPmo(?object ...$sides): bool
    {
        foreach ($sides as $side) {
            if (! $side) {
                continue;
            }
            // Retur pembayaran bisa mandiri. Retur API tanpa referensi memakai grup PKR tanpa staf pembuat.
            if (filled($side->ref_shipment_id ?? null) || filled($side->ref_payment_number ?? null)
                || filled($side->idempotency_key ?? null)
                || (str_starts_with((string) ($side->return_group ?? ''), 'PKR') && $side->created_by === null)) {
                return true;
            }
        }

        return false;
    }

    public static function assertDeclinable(?object ...$sides): void
    {
        if (self::fromPmo(...$sides)) {
            throw ValidationException::withMessages(['status' => 'Pengembalian dari PMO hanya bisa di-ACC.']);
        }
    }

    public static function sibling(object $record, string $table): ?object
    {
        return empty($record->return_group) ? null : DB::table($table)
            ->where('return_group', $record->return_group)->where('status', '>', 0)->first();
    }

    public static function assertProcessable(?string $refShipmentId): void
    {
        $message = self::blockMessage($refShipmentId);
        if ($message !== null) {
            throw ValidationException::withMessages(['ref_shipment_id' => $message]);
        }
    }

    /** ref_shipment_id sebuah sisi; bila kosong, ambil dari sisi pasangannya (return_group sama). */
    public static function refForSide(object $record, string $siblingTable): ?string
    {
        $ref = trim((string) ($record->ref_shipment_id ?? ''));
        if ($ref !== '' || empty($record->return_group)) {
            return $ref !== '' ? $ref : null;
        }

        return DB::table($siblingTable)
            ->where('return_group', $record->return_group)
            ->where('status', '>=', 1)
            ->whereNotNull('ref_shipment_id')
            ->value('ref_shipment_id');
    }
}

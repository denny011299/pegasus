<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

class CashPengembalianRef extends Model
{
    protected $table = 'cash_pengembalian_refs';

    protected $guarded = [];

    public static function ready(): bool
    {
        return Schema::hasTable('cash_pengembalian_refs');
    }

    /**
     * Dokumen yang masih dipegang pengembalian menunggu atau sudah ACC.
     * Ditolak (status 3) dan dihapus (status 0) tidak ikut, jadi nomornya bisa dipilih lagi.
     *
     * @return array<string, true>
     */
    public static function usedMap(string $ownerType, ?int $exceptOwnerId = null): array
    {
        if (! self::ready()) {
            return [];
        }

        $ownerTable = $ownerType === 'sales' ? 'cash_sales' : 'cash_armadas';
        $ownerPk = $ownerType === 'sales' ? 'cs_id' : 'cr_id';

        $rows = DB::table('cash_pengembalian_refs as r')
            ->join($ownerTable.' as o', 'o.'.$ownerPk, '=', 'r.owner_id')
            ->where('r.owner_type', $ownerType)
            ->whereIn('o.status', [1, 2])
            ->when($exceptOwnerId, fn ($q) => $q->where('r.owner_id', '!=', $exceptOwnerId))
            ->get(['r.ref_id', 'r.ref_no']);

        $map = [];
        foreach ($rows as $row) {
            $id = trim((string) ($row->ref_id ?? ''));
            $no = trim((string) ($row->ref_no ?? ''));
            if ($id !== '') {
                $map[$id] = true;
            }
            if ($no !== '') {
                $map[$no] = true;
            }
        }

        return $map;
    }

    /**
     * @param  array<int, int>  $ownerIds
     * @return array<int, array<int, array{id: string, no: string}>>
     */
    public static function docsByOwner(string $ownerType, array $ownerIds): array
    {
        if (! self::ready() || $ownerIds === []) {
            return [];
        }

        $grouped = [];
        $rows = self::query()
            ->where('owner_type', $ownerType)
            ->whereIn('owner_id', $ownerIds)
            ->orderBy('id')
            ->get(['owner_id', 'ref_id', 'ref_no']);

        foreach ($rows as $row) {
            $grouped[(int) $row->owner_id][] = [
                'id' => (string) ($row->ref_id ?? ''),
                'no' => (string) $row->ref_no,
            ];
        }

        return $grouped;
    }

    /**
     * @param  array<int, array{id: string, no: string}>  $docs
     */
    public static function replace(string $ownerType, int $ownerId, array $docs): void
    {
        if (! self::ready()) {
            return;
        }

        self::query()->where('owner_type', $ownerType)->where('owner_id', $ownerId)->delete();
        $now = now();
        foreach ($docs as $doc) {
            self::query()->insert([
                'owner_type' => $ownerType,
                'owner_id' => $ownerId,
                'ref_id' => $doc['id'] !== '' ? $doc['id'] : null,
                'ref_no' => $doc['no'],
                'created_at' => $now,
                'updated_at' => $now,
            ]);
        }
    }
}

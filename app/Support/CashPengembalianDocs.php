<?php

namespace App\Support;

use App\Models\CashPengembalianRef;
use App\Models\Customer;
use App\Models\Staff;
use App\Synchronization\Pmo\PmoApi;
use App\Synchronization\Pmo\PmoException;

class CashPengembalianDocs
{
    public static function armadaFilter(?Customer $customer): string
    {
        if (! $customer) {
            return '';
        }

        $ref = $customer->ref_armada_id ?? null;
        if ($ref !== null && $ref !== '') {
            return (string) $ref;
        }

        return trim((string) ($customer->customer_code ?? ''));
    }

    public static function salesFilter(?Staff $staff): string
    {
        return trim((string) ($staff->external_ref_id ?? ''));
    }

    /**
     * @return array<int, array{id: string, no: string}>
     */
    public static function parse(mixed $raw): array
    {
        if (is_string($raw)) {
            $raw = json_decode($raw, true);
        }
        if (! is_array($raw)) {
            return [];
        }

        $docs = [];
        $seen = [];
        foreach ($raw as $item) {
            if (! is_array($item)) {
                continue;
            }
            $no = trim((string) ($item['no'] ?? $item['ref_no'] ?? ''));
            $id = trim((string) ($item['id'] ?? $item['ref_id'] ?? ''));
            if ($no === '' || isset($seen[$no])) {
                continue;
            }
            $seen[$no] = true;
            $docs[] = ['id' => $id, 'no' => $no];
        }

        return $docs;
    }

    /**
     * @param  array<int, array{id: string, no: string}>  $docs
     * @return array{status: int, header: string, message: string}|null
     */
    public static function rejectArmada(array $docs, string $armadaFilter, ?int $exceptCrId = null): ?array
    {
        return self::reject($docs, 'armada', $armadaFilter, $exceptCrId, 'No. Pengiriman wajib dipilih', 'Armada ini belum punya kode PMO');
    }

    /**
     * @param  array<int, array{id: string, no: string}>  $docs
     * @return array{status: int, header: string, message: string}|null
     */
    public static function rejectSales(array $docs, string $salesFilter, ?int $exceptCsId = null): ?array
    {
        return self::reject($docs, 'sales', $salesFilter, $exceptCsId, 'No. Penagihan wajib dipilih', 'Sales ini belum tersinkron ke PMO');
    }

    /**
     * @return array<int, array<string, mixed>>
     *
     * @throws PmoException
     */
    public static function armadaRows(string $armadaFilter): array
    {
        return PmoApi::getPengirimanNo(['pending', 'success'], $armadaFilter)->rows;
    }

    /**
     * @return array<int, array<string, mixed>>
     *
     * @throws PmoException
     */
    public static function salesRows(string $salesFilter): array
    {
        return PmoApi::getPenagihanNo(['sudah totalan'], $salesFilter)->rows;
    }

    /**
     * @param  array<int, array{id: string, no: string}>  $docs
     * @return array{status: int, header: string, message: string}|null
     */
    private static function reject(array $docs, string $ownerType, string $filter, ?int $exceptId, string $emptyMsg, string $filterMsg): ?array
    {
        // Penagihan sales opsional. Pengiriman armada tetap wajib.
        if ($docs === []) {
            return $ownerType === 'sales'
                ? null
                : ['status' => -1, 'header' => 'Gagal Insert', 'message' => $emptyMsg];
        }
        if ($filter === '') {
            return ['status' => -1, 'header' => 'Gagal Insert', 'message' => $filterMsg];
        }

        try {
            $rows = $ownerType === 'sales' ? self::salesRows($filter) : self::armadaRows($filter);
        } catch (PmoException $e) {
            return ['status' => -1, 'header' => 'Gagal Insert', 'message' => $e->getMessage()];
        }

        $allowed = [];
        foreach ($rows as $row) {
            $no = trim((string) ($ownerType === 'sales' ? ($row['penagihan_no'] ?? '') : ($row['pengiriman_no'] ?? '')));
            $id = trim((string) ($ownerType === 'sales' ? ($row['penagihan_id'] ?? '') : ($row['pengiriman_id'] ?? '')));
            if ($no !== '') {
                $allowed[$no] = $id;
            }
        }

        $used = CashPengembalianRef::usedMap($ownerType, $exceptId);
        foreach ($docs as $doc) {
            if (! array_key_exists($doc['no'], $allowed)) {
                return ['status' => -1, 'header' => 'Gagal Insert', 'message' => 'Dokumen '.$doc['no'].' tidak tersedia untuk pengembalian ini'];
            }
            if (isset($used[$doc['no']]) || ($doc['id'] !== '' && isset($used[$doc['id']]))) {
                return ['status' => -1, 'header' => 'Gagal Insert', 'message' => 'Dokumen '.$doc['no'].' sudah dipakai pengembalian lain'];
            }
        }

        return null;
    }

    /**
     * Isi id PMO dari daftar yang sudah divalidasi, supaya yang tersimpan bukan hanya nomor.
     *
     * @param  array<int, array{id: string, no: string}>  $docs
     * @return array<int, array{id: string, no: string}>
     */
    public static function withIds(array $docs, string $ownerType, string $filter): array
    {
        if ($docs === []) {
            return [];
        }

        try {
            $rows = $ownerType === 'sales' ? self::salesRows($filter) : self::armadaRows($filter);
        } catch (PmoException) {
            return $docs;
        }

        $ids = [];
        foreach ($rows as $row) {
            $no = trim((string) ($ownerType === 'sales' ? ($row['penagihan_no'] ?? '') : ($row['pengiriman_no'] ?? '')));
            $id = trim((string) ($ownerType === 'sales' ? ($row['penagihan_id'] ?? '') : ($row['pengiriman_id'] ?? '')));
            if ($no !== '') {
                $ids[$no] = $id;
            }
        }

        foreach ($docs as &$doc) {
            if (($ids[$doc['no']] ?? '') !== '') {
                $doc['id'] = $ids[$doc['no']];
            }
        }

        return $docs;
    }
}

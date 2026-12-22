<?php

namespace App\Support\DevManualSync;

use App\Synchronization\Pmo\PmoApi;
use App\Synchronization\Pmo\PmoException;
use App\Synchronization\Support\ReferenceMatcher;
use App\Models\Customer;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Illuminate\Support\Facades\Session;
use RuntimeException;

/**
 * Mapping armada manual IPM → PMO.
 *
 * Link existing hanya menulis customers.ref_armada_id. PIC / No Pol IPM
 * yang sudah ada tidak ditimpa. Kalau PMO belum ada di IPM, baris baru
 * di-insert dari data PMO. Tidak menggabungkan dua baris IPM.
 */
class ArmadaManualService
{
    public function catalog(): array
    {
        $pmo = $this->pmoCatalog();
        $pmoById = [];
        foreach ($pmo['rows'] as $row) {
            $pmoById[$row['id']] = $row;
        }

        $soCount = $this->soCountByCustomer();
        $customers = DB::table('customers')->orderByDesc('status')->orderBy('customer_id')->get();

        $ipmByRef = [];
        $rows = [];
        foreach ($customers as $customer) {
            $id = (int) $customer->customer_id;
            $used = $soCount[$id] ?? 0;
            $ref = $customer->ref_armada_id !== null && (string) $customer->ref_armada_id !== ''
                ? (string) $customer->ref_armada_id
                : null;
            $pmoRow = $ref && isset($pmoById[$ref]) ? $pmoById[$ref] : null;

            // Pemegang ref tetap dicatat meski barisnya disembunyikan dari tabel mapping.
            if ($ref) {
                $ipmByRef[$ref][] = [
                    'customer_id' => $id,
                    'customer_pic' => (string) $customer->customer_pic,
                    'customer_notes' => (string) ($customer->customer_notes ?? ''),
                    'status' => (int) $customer->status,
                    'usage' => $used,
                ];
            }

            if ((int) $customer->status !== 1 && $used === 0) {
                continue;
            }

            $rows[] = [
                'customer_id' => $id,
                'customer_code' => (string) $customer->customer_code,
                'customer_pic' => (string) $customer->customer_pic,
                'customer_notes' => (string) ($customer->customer_notes ?? ''),
                'customer_pic_phone' => (string) ($customer->customer_pic_phone ?? ''),
                'customer_saldo' => (int) ($customer->customer_saldo ?? 0),
                'ref_armada_id' => $ref,
                'pmo_label' => $pmoRow ? $this->pmoLabel($pmoRow) : null,
                'status' => (int) $customer->status,
                'usage' => $used,
            ];
        }

        foreach ($pmo['rows'] as $i => $pmoRow) {
            $pmo['rows'][$i]['ipm_customers'] = $ipmByRef[$pmoRow['id']] ?? [];
        }
        $this->attachRecommendations($pmo['rows'], $rows);

        return [
            'ipm_customers' => $rows,
            'pmo_armadas' => $pmo['rows'],
            'pmo_error' => $pmo['error'],
            'snapshot' => $this->snapshot($soCount),
        ];
    }

    /**
     * @param  list<array{from_customer_id?: mixed, pmo_armada_id?: mixed, unlink?: mixed}>  $mappings
     * @param  list<mixed>  $creates
     * @return array{ok: bool, message?: string, jobs: list<array<string, mixed>>}
     */
    public function preview(array $mappings, array $creates = []): array
    {
        return $this->plan($mappings, $creates);
    }

    /**
     * @param  list<array{from_customer_id?: mixed, pmo_armada_id?: mixed, unlink?: mixed}>  $mappings
     * @param  list<mixed>  $creates
     */
    public function apply(array $mappings, array $creates = []): array
    {
        $plan = $this->plan($mappings, $creates);
        if (! $plan['ok']) {
            return $plan;
        }

        if ($plan['jobs'] === []) {
            return ['ok' => false, 'message' => 'Tidak ada mapping atau armada baru yang dipilih.', 'jobs' => []];
        }

        DB::transaction(function () use ($plan) {
            // Lepas dulu supaya unique ref_armada_id tidak tabrakan saat dipindah.
            foreach ($plan['jobs'] as $job) {
                if ($job['action'] === 'unlink') {
                    $this->unlinkRef((int) $job['from_customer_id']);
                }
            }
            foreach ($plan['jobs'] as $job) {
                if ($job['action'] === 'link') {
                    $this->linkRef((int) $job['from_customer_id'], (string) $job['pmo_armada_id']);
                }
                if ($job['action'] === 'create') {
                    $this->insertFromPmo($job);
                }
            }
        });

        return [
            'ok' => true,
            'jobs' => $plan['jobs'],
        ];
    }

    /**
     * @param  list<array{from_customer_id?: mixed, pmo_armada_id?: mixed, unlink?: mixed}>  $mappings
     * @param  list<mixed>  $creates
     * @return array{ok: bool, message?: string, jobs: list<array<string, mixed>>}
     */
    private function plan(array $mappings, array $creates = []): array
    {
        $jobs = [];
        $seenCustomer = [];
        $seenPmo = [];
        $pmoById = [];
        foreach ($this->pmoCatalog()['rows'] as $pmoRow) {
            $pmoById[$pmoRow['id']] = $pmoRow;
        }

        foreach ($mappings as $row) {
            $customerId = (int) ($row['from_customer_id'] ?? 0);
            if ($customerId <= 0) {
                return ['ok' => false, 'message' => 'customer_id tidak valid.', 'jobs' => []];
            }
            if (isset($seenCustomer[$customerId])) {
                return ['ok' => false, 'message' => 'Armada IPM #'.$customerId.' dipilih lebih dari sekali.', 'jobs' => []];
            }
            $seenCustomer[$customerId] = true;

            $customer = DB::table('customers')->where('customer_id', $customerId)->first();
            if (! $customer) {
                return ['ok' => false, 'message' => 'Armada IPM #'.$customerId.' tidak ditemukan.', 'jobs' => []];
            }

            $unlink = filter_var($row['unlink'] ?? false, FILTER_VALIDATE_BOOLEAN);
            $pmoId = trim((string) ($row['pmo_armada_id'] ?? ''));
            $current = $customer->ref_armada_id !== null && (string) $customer->ref_armada_id !== ''
                ? (string) $customer->ref_armada_id
                : null;

            if ($unlink) {
                if ($current === null) {
                    continue;
                }
                $jobs[] = [
                    'action' => 'unlink',
                    'from_customer_id' => $customerId,
                    'from_pic' => (string) $customer->customer_pic,
                    'from_ref' => $current,
                ];

                continue;
            }

            if ($pmoId === '') {
                continue;
            }
            if ($current === $pmoId) {
                continue;
            }
            if (isset($seenPmo[$pmoId])) {
                return ['ok' => false, 'message' => 'Armada PMO '.$pmoId.' dipilih untuk lebih dari satu armada IPM.', 'jobs' => []];
            }
            $seenPmo[$pmoId] = true;

            $taken = DB::table('customers')
                ->where('ref_armada_id', $pmoId)
                ->where('customer_id', '!=', $customerId)
                ->first();
            if ($taken && ! $this->willUnlink((int) $taken->customer_id, $mappings)) {
                return [
                    'ok' => false,
                    'message' => 'Armada PMO '.$pmoId.' sudah terhubung ke IPM #'.$taken->customer_id
                        .' ('.$taken->customer_pic.'). Lepas dulu hubungan itu.',
                    'jobs' => [],
                ];
            }

            $jobs[] = [
                'action' => 'link',
                'from_customer_id' => $customerId,
                'from_pic' => (string) $customer->customer_pic,
                'from_notes' => (string) ($customer->customer_notes ?? ''),
                'from_ref' => $current,
                'pmo_armada_id' => $pmoId,
            ];
        }

        $seenCreate = [];
        foreach ($creates as $rawId) {
            $pmoId = trim((string) $rawId);
            if ($pmoId === '') {
                continue;
            }
            if (isset($seenCreate[$pmoId])) {
                return ['ok' => false, 'message' => 'Armada PMO '.$pmoId.' dipilih untuk dibuat lebih dari sekali.', 'jobs' => []];
            }
            $seenCreate[$pmoId] = true;

            if (! isset($pmoById[$pmoId])) {
                return ['ok' => false, 'message' => 'Armada PMO '.$pmoId.' tidak ada di daftar.', 'jobs' => []];
            }
            if (isset($seenPmo[$pmoId])) {
                return ['ok' => false, 'message' => 'Armada PMO '.$pmoId.' sudah dipilih di mapping IPM. Jangan buat baru sekaligus.', 'jobs' => []];
            }

            $taken = DB::table('customers')->where('ref_armada_id', $pmoId)->first();
            if ($taken && ! $this->willUnlink((int) $taken->customer_id, $mappings)) {
                return [
                    'ok' => false,
                    'message' => 'Armada PMO '.$pmoId.' sudah terhubung ke IPM #'.$taken->customer_id.'.',
                    'jobs' => [],
                ];
            }

            $pmo = $pmoById[$pmoId];
            $pic = $pmo['pic_name'] !== '' ? $pmo['pic_name'] : $pmo['code'];
            if ($pic === '') {
                return ['ok' => false, 'message' => 'Armada PMO '.$pmoId.' tidak punya PIC/kode.', 'jobs' => []];
            }

            $jobs[] = [
                'action' => 'create',
                'pmo_armada_id' => $pmoId,
                'code' => $pmo['code'],
                'pic_name' => $pic,
                'nomer_pol' => $pmo['nomer_pol'],
                'nomer_telp' => $pmo['nomer_telp'],
                'saldo_armada' => $pmo['saldo_armada'],
            ];
        }

        return ['ok' => true, 'jobs' => $jobs];
    }

    /** @param  array<string, mixed>  $job */
    private function insertFromPmo(array $job): void
    {
        $pmoId = (string) $job['pmo_armada_id'];
        $taken = DB::table('customers')->where('ref_armada_id', $pmoId)->first();
        if ($taken) {
            throw new RuntimeException('ref_armada_id '.$pmoId.' sudah dipakai armada #'.$taken->customer_id);
        }

        $user = Session::get('user');
        DB::table('customers')->insert([
            'ref_armada_id' => $pmoId,
            'customer_code' => (new Customer())->generateCustomerID(),
            'customer_pic' => mb_substr((string) $job['pic_name'], 0, 255),
            'customer_notes' => ($job['nomer_pol'] ?? '') !== '' ? $job['nomer_pol'] : null,
            'customer_pic_phone' => ($job['nomer_telp'] ?? '') !== '' ? $job['nomer_telp'] : null,
            'customer_saldo' => (int) ($job['saldo_armada'] ?? 0),
            'status' => 1,
            'created_at' => now(),
            'updated_at' => now(),
            'created_by' => $user->staff_id ?? null,
        ]);
    }

    /**
     * @param  list<array{from_customer_id?: mixed, unlink?: mixed}>  $mappings
     */
    private function willUnlink(int $customerId, array $mappings): bool
    {
        foreach ($mappings as $row) {
            if ((int) ($row['from_customer_id'] ?? 0) !== $customerId) {
                continue;
            }

            return filter_var($row['unlink'] ?? false, FILTER_VALIDATE_BOOLEAN);
        }

        return false;
    }

    private function linkRef(int $customerId, string $pmoId): void
    {
        $taken = DB::table('customers')
            ->where('ref_armada_id', $pmoId)
            ->where('customer_id', '!=', $customerId)
            ->first();
        if ($taken) {
            throw new RuntimeException('ref_armada_id '.$pmoId.' sudah dipakai armada #'.$taken->customer_id);
        }

        // Nama/PIC/No Pol IPM boleh beda dari PMO; yang wajib hanya ref_armada_id.
        DB::table('customers')->where('customer_id', $customerId)->update([
            'ref_armada_id' => $pmoId,
            'updated_at' => now(),
        ]);
    }

    private function unlinkRef(int $customerId): void
    {
        DB::table('customers')->where('customer_id', $customerId)->update([
            'ref_armada_id' => null,
            'updated_at' => now(),
        ]);
    }

    /** @return array<int, int> */
    private function soCountByCustomer(): array
    {
        if (! Schema::hasTable('sales_orders') || ! Schema::hasColumn('sales_orders', 'so_customer')) {
            return [];
        }

        return DB::table('sales_orders')
            ->select('so_customer', DB::raw('COUNT(*) as total'))
            ->groupBy('so_customer')
            ->pluck('total', 'so_customer')
            ->map(static fn ($n) => (int) $n)
            ->all();
    }

    /** @param  array<int, int>  $soCount */
    private function snapshot(array $soCount): array
    {
        $active = (int) DB::table('customers')->where('status', 1)->count();
        $activeNoRef = (int) DB::table('customers')
            ->where('status', 1)
            ->where(function ($q) {
                $q->whereNull('ref_armada_id')->orWhere('ref_armada_id', 0)->orWhere('ref_armada_id', '');
            })
            ->count();
        $linked = (int) DB::table('customers')
            ->whereNotNull('ref_armada_id')
            ->where('ref_armada_id', '!=', 0)
            ->count();

        return [
            'customers_active' => $active,
            'customers_active_no_ref' => $activeNoRef,
            'customers_linked' => $linked,
            'so_total' => array_sum($soCount),
        ];
    }

    /**
     * @return array{rows: list<array<string, mixed>>, error: ?string}
     */
    private function pmoCatalog(): array
    {
        try {
            $rows = PmoApi::getArmada()->rows;
        } catch (PmoException $e) {
            return ['rows' => [], 'error' => $e->getMessage()];
        } catch (\Throwable $e) {
            return ['rows' => [], 'error' => $e->getMessage()];
        }

        $out = [];
        foreach ($rows as $row) {
            $id = trim((string) ($row['armada_id'] ?? $row['id'] ?? ''));
            if ($id === '') {
                continue;
            }
            $out[] = [
                'id' => $id,
                'code' => trim((string) ($row['code'] ?? '')),
                'pic_name' => trim((string) ($row['pic_name'] ?? $row['pic'] ?? '')),
                'nomer_pol' => trim((string) ($row['nomer_pol'] ?? $row['no_pol'] ?? '')),
                'nomer_telp' => trim((string) ($row['nomer_telp'] ?? $row['phone'] ?? '')),
                'saldo_armada' => (int) ($row['saldo_armada'] ?? 0),
            ];
        }

        if ($out === []) {
            return ['rows' => [], 'error' => 'PMO tidak mengirim daftar armada.'];
        }

        return ['rows' => $out, 'error' => null];
    }

    /**
     * Rekomendasi untuk armada PMO yang belum terhubung.
     * No Pol IPM sering tersimpan di catatan bersama nama PIC, contoh "L 8533 N (Khoirul)".
     *
     * @param  list<array<string, mixed>>  $pmoRows
     * @param  list<array<string, mixed>>  $ipmRows
     */
    private function attachRecommendations(array &$pmoRows, array $ipmRows): void
    {
        $free = [];
        $linked = [];
        foreach ($ipmRows as $row) {
            if ((int) ($row['status'] ?? 0) !== 1) {
                continue;
            }
            $item = [
                'customer_id' => (int) $row['customer_id'],
                'customer_pic' => (string) ($row['customer_pic'] ?? ''),
                'customer_notes' => (string) ($row['customer_notes'] ?? ''),
                'plate' => $this->plateKey((string) ($row['customer_notes'] ?? '')),
                'pic' => ReferenceMatcher::normalise((string) ($row['customer_pic'] ?? '')),
                'phone' => $this->phoneKey((string) ($row['customer_pic_phone'] ?? '')),
                'ref_armada_id' => $row['ref_armada_id'] ?? null,
            ];
            if (! empty($row['ref_armada_id'])) {
                $linked[] = $item;
            } else {
                $free[] = $item;
            }
        }

        foreach ($pmoRows as $i => $pmo) {
            if (! empty($pmo['ipm_customers'])) {
                $pmoRows[$i]['recommend'] = ['kind' => 'linked', 'customers' => [], 'label' => 'Sudah terhubung'];
                continue;
            }

            $plate = $this->plateKey((string) ($pmo['nomer_pol'] ?? ''));
            $pic = ReferenceMatcher::normalise((string) ($pmo['pic_name'] ?? ''));
            $phone = $this->phoneKey((string) ($pmo['nomer_telp'] ?? ''));

            $exact = $this->pick($free, static fn (array $row) => $plate !== '' && $pic !== '' && $row['plate'] === $plate && $row['pic'] === $pic);
            if ($exact !== []) {
                $pmoRows[$i]['recommend'] = $this->recommendOf($exact, 'exact', 'Ada rekomendasi: No Pol dan PIC sama');
                continue;
            }

            $plateHits = $this->pick($free, static fn (array $row) => $plate !== '' && $row['plate'] === $plate);
            if ($plateHits !== []) {
                $label = count($plateHits) === 1 ? 'Ada rekomendasi: No Pol sama' : 'Ada '.count($plateHits).' armada IPM dengan No Pol sama';
                $pmoRows[$i]['recommend'] = $this->recommendOf($plateHits, count($plateHits) === 1 ? 'plate' : 'ambiguous', $label);
                continue;
            }

            $picHits = $this->pick($free, static fn (array $row) => $pic !== '' && $row['pic'] === $pic);
            if ($picHits !== []) {
                $label = count($picHits) === 1 ? 'Ada rekomendasi: PIC sama' : 'Ada '.count($picHits).' armada IPM dengan PIC sama';
                $pmoRows[$i]['recommend'] = $this->recommendOf($picHits, count($picHits) === 1 ? 'pic' : 'ambiguous', $label);
                continue;
            }

            $phoneHits = $this->pick($free, static fn (array $row) => $phone !== '' && $row['phone'] === $phone);
            if ($phoneHits !== []) {
                $label = count($phoneHits) === 1 ? 'Ada rekomendasi: nomor HP sama' : 'Ada '.count($phoneHits).' armada IPM dengan nomor HP sama';
                $pmoRows[$i]['recommend'] = $this->recommendOf($phoneHits, count($phoneHits) === 1 ? 'phone' : 'ambiguous', $label);
                continue;
            }

            $taken = $this->pick($linked, static fn (array $row) => $plate !== '' && $row['plate'] === $plate);
            if ($taken !== []) {
                $pmoRows[$i]['recommend'] = $this->recommendOf($taken, 'taken', 'No Pol sama, tapi armada IPM itu sudah terhubung');
                continue;
            }

            $pmoRows[$i]['recommend'] = ['kind' => 'none', 'customers' => [], 'label' => 'Tidak ada rekomendasi'];
        }
    }

    /**
     * @param  list<array<string, mixed>>  $rows
     * @param  callable(array<string, mixed>): bool  $match
     * @return list<array{customer_id: int, customer_pic: string, customer_notes: string}>
     */
    private function pick(array $rows, callable $match): array
    {
        $hits = [];
        foreach ($rows as $row) {
            if (! $match($row)) {
                continue;
            }
            $hits[] = [
                'customer_id' => $row['customer_id'],
                'customer_pic' => $row['customer_pic'],
                'customer_notes' => $row['customer_notes'],
            ];
        }

        return $hits;
    }

    /**
     * @param  list<array{customer_id: int, customer_pic: string, customer_notes: string}>  $customers
     * @return array{kind: string, customers: list<array{customer_id: int, customer_pic: string, customer_notes: string}>, label: string}
     */
    private function recommendOf(array $customers, string $kind, string $label): array
    {
        return ['kind' => $kind, 'customers' => $customers, 'label' => $label];
    }

    private function plateKey(string $value): string
    {
        $value = trim($value);
        if ($value === '') {
            return '';
        }
        if (preg_match('/^([A-Za-z]{1,2}\s*\d{1,4}\s*[A-Za-z]{1,3})\b/u', $value, $match) === 1) {
            $value = $match[1];
        }

        return strtoupper(preg_replace('/[^A-Za-z0-9]/', '', $value) ?? '');
    }

    private function phoneKey(string $value): string
    {
        $digits = preg_replace('/\D+/', '', $value) ?? '';
        if (str_starts_with($digits, '62')) {
            $digits = '0'.substr($digits, 2);
        }

        return strlen($digits) >= 8 ? $digits : '';
    }

    /** @param  array<string, mixed>  $row */
    private function pmoLabel(array $row): string
    {
        $parts = array_filter([
            $row['code'] !== '' ? $row['code'] : null,
            $row['pic_name'] !== '' ? $row['pic_name'] : null,
            $row['nomer_pol'] !== '' ? $row['nomer_pol'] : null,
        ]);

        return implode(' · ', $parts) ?: $row['id'];
    }
}

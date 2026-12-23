<?php

namespace App\Support;

use App\Models\Customer;
use Illuminate\Database\QueryException;
use Illuminate\Validation\ValidationException;

/**
 * Resolusi armada_code menjadi baris customers, membuatnya secara otomatis (bare — hanya
 * customer_code, tanpa profil) kalau belum ada sama sekali.
 *
 * Dipakai App\Http\Controllers\ExternalApi\V1\ShipmentController::scheduled()/shipped() sejak
 * GitHub #187 — sebelumnya armada_code yang belum tersinkron (lewat Sinkronisasi Armada ATAU
 * PUT /api/external/v1/armada/{code}) ditolak VALIDATION_FAILED, memaksa PMO memanggil armada
 * dulu sebelum shipment apa pun bisa dijadwalkan. Baris yang dibuat di sini SENGAJA minim (tidak
 * ada PIC/No Pol/telepon/saldo — shipment tidak membawa data itu) — kalau armada itu nanti benar-
 * benar disinkronkan lewat Pusat Sinkronisasi atau PUT /armada/{code}, baris yang sama akan
 * diperbarui/diadopsi seperti biasa. Bila id_armada (ref_armada_id) dikirim, pencarian lewat ref
 * itu didahulukan — lihat resolve().
 *
 * Semantik "upsert"-nya sama persis dengan MasterArmadaController::update() — bare create kalau
 * belum ada, DIAKTIFKAN KEMBALI kalau sudah ada tapi nonaktif (bukan diperlakukan sebagai belum
 * ada) — cuma tanpa payload profil apa pun untuk ditimpakan, karena shipment tidak membawanya.
 */
class ArmadaUpsert
{
    /** Pengiriman: lihat resolve(). */
    public static function resolveShipmentArmada(mixed $idArmada, mixed $armadaCode): Customer
    {
        return self::resolve($idArmada, $armadaCode);
    }

    /**
     * Urutan: id_armada (customers.ref_armada_id) -> armada_code (customer_code) -> buat baru.
     * Baris yang ketemu lewat kode dan belum punya ref disambungkan ke id_armada, supaya kiriman
     * berikutnya jatuh ke baris yang sama walau kodenya beda (mencegah armada dobel). Armada baru
     * tanpa armada_code diberi kode otomatis (CUS....). Nonaktif diaktifkan kembali.
     * $allowCreate false -> null bila tidak ketemu.
     *
     * @param  array<string, mixed>|null  $profile  bentuk body.armada; hanya field terisi yang ditulis.
     */
    public static function resolve(mixed $idArmada, mixed $armadaCode, ?array $profile = null, bool $allowCreate = true): ?Customer
    {
        $ref = self::ref($idArmada);
        $code = trim((string) ($armadaCode ?? ''));
        if ($code === '' && $profile !== null) {
            $code = trim((string) ($profile['code'] ?? ''));
        }

        $customer = self::find($ref, $code);
        if ($customer === null) {
            if (! $allowCreate) {
                return null;
            }
            if ($ref === '' && $code === '') {
                throw ValidationException::withMessages([
                    'armada_code' => 'id_armada atau armada_code wajib dikirim.',
                ]);
            }

            try {
                return self::createLinked($code !== '' ? $code : (new Customer())->generateCustomerID(), $ref, $profile ?? []);
            } catch (QueryException $e) {
                // Dua permintaan armada baru yang sama nyaris bersamaan: pakai baris pemenang.
                $customer = self::find($ref, $code);
                if ($customer === null) {
                    throw $e;
                }
            }
        }

        if ((int) $customer->status !== 1) {
            $customer->status = 1;
        }
        if ($ref !== '' && $customer->ref_armada_id === null) {
            $customer->ref_armada_id = $ref;
        }
        if ($profile !== null) {
            self::applyProfileFields($customer, $profile);
        }
        if ($customer->isDirty()) {
            $customer->external_api_synced_at = now();
            $customer->save();
        }

        return $customer;
    }

    /** Cari tanpa membuat/mengubah: id_armada dulu, lalu armada_code. */
    public static function find(mixed $idArmada, mixed $armadaCode): ?Customer
    {
        $ref = self::ref($idArmada);
        $code = trim((string) ($armadaCode ?? ''));

        if ($ref !== '') {
            $byRef = Customer::where('ref_armada_id', $ref)->first();
            if ($byRef !== null) {
                return $byRef;
            }
        }
        if ($code === '') {
            return null;
        }

        $byCode = Customer::where('customer_code', $code)->first();
        // Kode milik armada PMO lain: jangan ditebak, supaya transaksi tidak masuk armada yang salah.
        if ($byCode !== null && $ref !== '' && $byCode->ref_armada_id !== null && (string) $byCode->ref_armada_id !== $ref) {
            throw ValidationException::withMessages([
                'armada_code' => 'armada_code "'.$code.'" sudah tersambung ke id_armada lain ('.$byCode->ref_armada_id.').',
            ]);
        }

        return $byCode;
    }

    /** id_armada dari JSON bisa angka; disimpan sebagai digit utuh supaya id 16 digit tidak berubah. */
    private static function ref(mixed $idArmada): string
    {
        $ref = trim((string) ($idArmada ?? ''));
        if ($ref !== '' && preg_match('/^[0-9]{1,20}$/', $ref) !== 1) {
            throw ValidationException::withMessages(['id_armada' => 'id_armada wajib berupa angka.']);
        }

        return $ref;
    }

    private static function createLinked(string $code, string $ref, array $profile): Customer
    {
        $customer = new Customer();
        $customer->customer_code = $code;
        $customer->ref_armada_id = $ref !== '' ? $ref : null;
        $customer->status = 1;
        $customer->created_by = null;
        self::applyProfileFields($customer, $profile);
        $customer->external_api_synced_at = now();
        $customer->save();

        return $customer;
    }

    public static function resolveOrCreate(string $code): Customer
    {
        $customer = Customer::where('customer_code', $code)->first();

        if ($customer !== null) {
            if ((int) $customer->status !== 1) {
                $customer->status = 1;
                $customer->external_api_synced_at = now();
                $customer->save();
            }

            return $customer;
        }

        try {
            return self::create($code);
        } catch (QueryException $e) {
            // Dua permintaan dengan armada_code baru yang sama, nyaris bersamaan: keduanya
            // sama-sama tidak menemukan baris di atas, lalu unique index menolak yang kalah cepat
            // — baris yang barusan dibuat permintaan lain itu yang dipakai, bukan galat 500.
            $existing = Customer::where('customer_code', $code)->first();

            if ($existing === null) {
                throw $e;
            }

            return $existing;
        }
    }

    private static function create(string $code): Customer
    {
        $customer = new Customer();
        $customer->customer_code = $code;
        $customer->status = 1;
        $customer->created_by = null;
        $customer->external_api_synced_at = now();
        $customer->save();

        return $customer;
    }

    /**
     * Field profil armada => kolom customers — SENGAJA sama persis dengan
     * App\Http\Controllers\ExternalApi\V1\MasterArmadaController::FIELD_MAP (PUT /armada/{code}),
     * supaya PMO memakai kosakata field yang sama di kedua tempat (pic/pic_phone/nomor_polisi/
     * category/merk_model/tahun_kendaraan/lokasi) — bukan menciptakan nama field baru untuk
     * konsep yang sama. nomor_polisi -> customer_notes mengikuti kuirk yang sama dengan endpoint
     * itu (menumpang kolom catatan umum, bukan kolom pelat nomor khusus).
     *
     * @var array<string, string>
     */
    private const PROFILE_FIELD_MAP = [
        'pic' => 'customer_pic',
        'pic_phone' => 'customer_pic_phone',
        'nomor_polisi' => 'customer_notes',
        'category' => 'customer_category',
        'merk_model' => 'customer_merk_model',
        'tahun_kendaraan' => 'customer_tahun_kendaraan',
        'lokasi' => 'customer_lokasi',
    ];

    /**
     * Upsert armada dari objek profil (GitHub #203 follow-up, 2026-09-25) — dipakai
     * App\Http\Controllers\ExternalApi\V1\ShipmentReturnController::store() ketika PMO mengirim
     * body.armada (berisi code + field profil) sebagai GANTI armada_code biasa, supaya armada yang
     * belum pernah tersinkron tidak perlu didaftarkan lebih dulu lewat PUT /armada/{code} sebelum
     * bisa membuat retur untuknya.
     *
     * BEDA SENGAJA dari MasterArmadaController::update() (PUT /armada/{code}): method itu
     * MENIMPA PENUH (field yang tidak dikirim di-null-kan, applyPayload() selalu menulis
     * `$data[$field] ?? null`) karena itu memang kanal utama sinkronisasi profil armada. Method
     * INI cuma sisipan di endpoint retur, PMO belum tentu selalu membawa profil lengkap tiap kali
     * bikin retur — jadi HANYA field yang benar-benar dikirim (bukan null/kosong) yang ditulis,
     * field yang tidak disebutkan dibiarkan APA ADANYA (baik pada baris baru maupun baris yang
     * sudah ada). Kalau field profil armada memang perlu ditimpa/dikosongkan, tetap pakai
     * PUT /armada/{code} — bukan lewat sini.
     *
     * Pencarian mengikuti resolve(): id_armada dulu, lalu code, baru buat baru.
     *
     * @param  array{code:string, id_armada?:mixed, pic?:?string, pic_phone?:?string, nomor_polisi?:?string, category?:?string, merk_model?:?string, tahun_kendaraan?:?string, lokasi?:?string}  $data
     */
    public static function upsertProfile(array $data, mixed $idArmada = null): Customer
    {
        return self::resolve($idArmada ?? ($data['id_armada'] ?? null), $data['code'], $data);
    }

    private static function applyProfileFields(Customer $customer, array $data): void
    {
        foreach (self::PROFILE_FIELD_MAP as $field => $column) {
            if (! empty($data[$field])) {
                $customer->{$column} = $data[$field];
            }
        }
    }
}

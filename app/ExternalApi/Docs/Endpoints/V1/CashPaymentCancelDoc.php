<?php

namespace App\ExternalApi\Docs\Endpoints\V1;

use App\ExternalApi\Docs\ApiEndpointDoc;

/**
 * Dokumentasi PUT /api/external/v1/payments/cash/{ref_payment_id}/cancel.
 */
class CashPaymentCancelDoc extends ApiEndpointDoc
{
    public function key(): string
    {
        return 'pembayaran-kas-batal';
    }

    public function title(): string
    {
        return 'Batalkan Pembayaran Kas';
    }

    public function method(): string
    {
        return 'PUT';
    }

    public function path(): string
    {
        return '/payments/cash/{ref_payment_id}/cancel';
    }

    public function group(): string
    {
        return 'pembayaran';
    }

    public function description(): string
    {
        return 'Membatalkan pembayaran kas yang sebelumnya dibuat lewat POST /payments/cash. '
            .'Membatalkan Kas Operasional (Dompet) dan Keluar 1 (Kas Besar + baris Dompet) '
            .'untuk ref_payment_id tersebut. Bila dokumen operasional sudah di-ACC, saldo '
            .'armada/sales di-reverse. Idempoten: kalau sudah dibatalkan, dijawab sukses dengan '
            .'meta.already_cancelled=true tanpa reverse saldo lagi.';
    }

    public function pathParameters(): array
    {
        return [
            ['name' => 'ref_payment_id', 'type' => 'string', 'required' => true,
                'description' => 'Sama dengan ref_payment_id yang dikirim PMO saat POST /payments/cash.'],
        ];
    }

    public function bodyParameters(): array
    {
        return [
            ['name' => 'id_armada', 'type' => 'string', 'required' => false,
                'description' => 'Opsional. Menyaring ke satu armada lewat customers.ref_armada_id. Dicari dulu sebelum armada_code.'],
            ['name' => 'armada_code', 'type' => 'string', 'required' => false,
                'description' => 'Opsional. Menyaring ke satu armada (customers.customer_code). Tanpa filter, semua penerima armada dengan ref ini dibatalkan.'],
            ['name' => 'staff_id', 'type' => 'string atau integer', 'required' => false,
                'description' => 'Opsional. Menyaring ke satu sales (= staffs.external_ref_id). Tanpa filter + tanpa armada_code, armada dan sales dengan ref ini ikut dibatalkan.'],
            ['name' => 'reason', 'type' => 'string', 'required' => false,
                'description' => 'Alasan pembatalan (opsional, tidak disimpan di baris kas).'],
        ];
    }

    public function requestExample(): ?array
    {
        return [
            'armada_code' => 'TRK-01',
            'reason' => 'Dibatalkan di PMO — nota salah',
        ];
    }

    public function responseExample(): array
    {
        return [
            'success' => true,
            'data' => [
                [
                    'ref_payment_id' => 'G7913082026154630',
                    'payment_id' => 512,
                    'payment_type' => 1,
                    'payment_amount' => 780000,
                    'armada_code' => 'TRK-01',
                    'status' => 'deleted',
                    'items' => [],
                ],
            ],
            'meta' => [
                'already_cancelled' => false,
                'saldo_reversed' => true,
                'cancelled_count' => 1,
                'message' => 'Pembayaran berhasil dibatalkan dan saldo telah dikembalikan.',
            ],
        ];
    }

    public function errors(): array
    {
        return [
            ['code' => 'PAYMENT_NOT_FOUND', 'http_status' => 404,
                'message' => 'Pembayaran dengan ref_payment_id "G7913082026154630" tidak ditemukan.'],
        ];
    }

    public function notes(): array
    {
        return [
            'Kunci = ref_payment_id milik PMO (bukan payment_id internal). Simpan ref yang sama saat create untuk dipakai cancel.',
            'Satu ref bisa punya 2 bucket: operasional (type 1+2) dan Keluar 1 (type 3). Cancel membatalkan keduanya untuk penerima yang cocok.',
            'Filter armada_code / staff_id sama arti dengan query di GET /payments/cash/{ref}. Tanpa filter = batalkan semua baris dengan ref itu.',
            'Status setelah batal = deleted (soft-delete). Baris Kas Besar terkait (cash_id) ikut di-soft-delete.',
            'Saldo di-reverse hanya bila dokumen operasional sudah accepted. Keluar 1 tidak pernah mutasi saldo dompet lewat ACC — hanya dihapus dari list/Kas Besar.',
            'Idempoten: panggilan ulang pada ref yang sudah deleted → 200, meta.already_cancelled=true, saldo tidak di-reverse lagi.',
            'Setelah dibatalkan, POST ulang dengan ref_payment_id yang sama tidak membuat pembayaran baru (tetap dianggap sudah ada). Koreksi = kirim ref_payment_id baru.',
            'Dokumen Pengembalian dari potongan_barang tidak otomatis dibatalkan di endpoint ini — batalkan terpisah di alur Pengembalian bila perlu.',
        ];
    }
}

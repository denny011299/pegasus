<?php

namespace App\ExternalApi\Docs\Endpoints\V1;

use App\ExternalApi\Docs\ApiEndpointDoc;

/**
 * Dokumentasi POST /api/external/v1/shipments/shipped.
 */
class ShipmentShippedDoc extends ApiEndpointDoc
{
    public function key(): string
    {
        return 'shipment-shipped';
    }

    public function title(): string
    {
        return 'Kirim / Perbarui Shipment';
    }

    public function method(): string
    {
        return 'POST';
    }

    public function path(): string
    {
        return '/shipments/shipped';
    }

    public function group(): string
    {
        return 'pengiriman';
    }

    public function description(): string
    {
        return 'Membuat shipment baru (bila ref_shipment_id belum ada) ATAU memperbarui / '
            .'mempromosikan shipment yang sudah ada (termasuk yang masih "Dijadwalkan" dari '
            .'PUT /shipments/scheduled) menjadi "Pending"/Berjalan. Status hasil selalu '
            .'"Pending" — menunggu persetujuan 2 tahap internal sebelum stok dipotong. '
            .'Stok TIDAK dipotong oleh permintaan ini. Wajib status="onprocess".';
    }

    public function bodyParameters(): array
    {
        return [
            ['name' => 'ref_shipment_id', 'type' => 'string', 'required' => true,
                'description' => 'Kunci pencarian/upsert. Belum ada -> dibuat baru. Sudah ada -> baris itu yang diperbarui, dengan syarat (lihat catatan).'],
            ['name' => 'shipment_date', 'type' => 'date', 'required' => true,
                'description' => 'Tanggal pengiriman, format YYYY-MM-DD.'],
            ['name' => 'armada_code', 'type' => 'string', 'required' => false,
                'description' => 'Id universal Armada (customers.customer_code). Wajib kalau id_armada kosong. Dipakai bila id_armada tidak dikirim atau tidak ketemu. Kalau belum ada, armada dibuat otomatis (upsert minimal, tanpa profil).'],
            ['name' => 'id_armada', 'type' => 'string', 'required' => false,
                'description' => 'customers.ref_armada_id — id armada di sistem PMO. Dicari paling dulu, sebelum armada_code. Disarankan selalu dikirim supaya transaksi tidak masuk ke armada dobel.'],
            ['name' => 'status', 'type' => 'string', 'required' => true,
                'description' => 'Wajib "onprocess" ("Berjalan"), baik untuk membuat maupun memperbarui. Nilai lain ditolak (INVALID_STATUS) — ini penanda dari kontrak, bukan penentu status akhir shipment di sini (lihat catatan).'],
            ['name' => 'notes', 'type' => 'string', 'required' => false,
                'description' => 'Catatan bebas.'],
            ['name' => 'ref_number', 'type' => 'string', 'required' => false,
                'description' => 'Nomor referensi bebas — masuk ke field "Nomor Referensi" di halaman admin Pengiriman (kolom sales_orders.so_ref_number). Bukan kunci idempotensi; idempotensi/upsert tetap lewat ref_shipment_id.'],
            ['name' => 'detail_handler', 'type' => 'string', 'required' => false,
                'description' => '"force" (bawaan) = timpa data tersimpan dengan permintaan ini bila berbeda. "validate" = tolak dengan galat SHIPMENT_DETAIL_MISMATCH bila berbeda, tidak ada yang berubah.'],
            ['name' => 'auto_create_shortage_doc', 'type' => 'boolean', 'required' => false,
                'description' => 'true = kalau ada item yang stok tersedianya kurang dari yang diminta, dibuatkan satu catatan kekurangan (untuk staf gudang/pembelian) — murni informasi, tidak menghalangi shipment tetap dibuat/diperbarui walau ada kekurangan.'],
            ['name' => 'items', 'type' => 'array', 'required' => true,
                'description' => 'Daftar item yang dikirim, minimal satu.'],
            ['name' => 'items[].variant_sku', 'type' => 'string', 'required' => true,
                'description' => 'SKU produk PMO. Wajib dikirim bersama ref_product_id. Dipakai kalau ref kosong atau tidak ketemu. Kalau keduanya tidak ketemu, SKU ini dipakai untuk membuat produk sementara.'],
            ['name' => 'items[].ref_product_id', 'type' => 'string', 'required' => true,
                'description' => 'Id produk PMO. Dicari dulu di product_variants.ref_product_id, lalu products.ref_product_id. Wajib dikirim bersama variant_sku. Kirim sebagai string digit.'],
            ['name' => 'items[].qty', 'type' => 'integer', 'required' => true,
                'description' => 'Jumlah yang dikirim, dalam satuan items[].unit_id.'],
            ['name' => 'items[].unit_id', 'type' => 'integer', 'required' => true,
                'description' => 'Rujukan id satuan pada sistem PMO. Harus merujuk satuan aktif.'],
            ['name' => 'items[].product_name', 'type' => 'string', 'required' => true,
                'description' => 'Nama produk, dipakai apa adanya (tidak di-lookup dari database).'],
            ['name' => 'items[].variant_name', 'type' => 'string', 'required' => false,
                'description' => 'Nama varian, dipakai apa adanya.'],
            ['name' => 'items[].ref_nota_id', 'type' => 'integer', 'required' => false,
                'description' => 'Id nota pada sistem PMO asal baris item ini. Murni untuk penelusuran/relasi di sisi kami — tidak divalidasi.'],
            ['name' => 'photos', 'type' => 'array', 'required' => false,
                'description' => 'Bukti pengiriman. Kirim sebagai berkas sungguhan lewat multipart/form-data (photos[] sebagai file upload, field lain tetap sebagai field form biasa — array items[] memakai notasi kurung standar HTML form: items[0][variant_sku], items[0][qty], dst.), ATAU sebagai data URI base64 lewat JSON murni. Hanya PNG/JPEG, maksimal 5MB per berkas.'],
        ];
    }

    public function requestExample(): ?array
    {
        return [
            'ref_shipment_id' => 'SHP-7788',
            'shipment_date' => '2026-07-25',
            'armada_code' => 'ARM-JKT-001',
            'id_armada' => '5219092026141343',
            'status' => 'onprocess',
            'ref_number' => 'INV1084',
            'notes' => 'Pengiriman SHP-7788',
            'detail_handler' => 'force',
            'items' => [
                [
                    'variant_sku' => 'AAHK400ML',
                    'ref_product_id' => '9508062024015348',
                    'qty' => 24,
                    'unit_id' => 2,
                    'product_name' => 'AIR AKI HIKARI',
                    'variant_name' => '20 x 400ml',
                    'ref_nota_id' => 4328012026102327,
                ],
            ],
        ];
    }

    public function responseExample(): array
    {
        return [
            'success' => true,
            'data' => [
                'ref_shipment_id' => 'SHP-7788',
                'shipment_internal_id' => 4521,
                'ref_number' => 'INV1084',
                'ipm_status' => 2,
                'ipm_status_label' => 'Berjalan',
                'shortage_doc_created' => false,
                'shortage_doc_number' => null,
            ],
        ];
    }

    public function errors(): array
    {
        return [
            ['code' => 'VALIDATION_FAILED', 'http_status' => 422,
                'message' => 'armada_code "W1289FE" sudah tersambung ke id_armada lain (1419102026170109).'],
            ['code' => 'VALIDATION_FAILED', 'http_status' => 422,
                'message' => 'items.0.ref_product_id tidak ditemukan dan SKU tidak dikirim, jadi produk sementara tidak bisa dibuat.'],
            ['code' => 'INVALID_STATUS', 'http_status' => 422,
                'message' => 'Field status harus "onprocess". Nilai lain tidak diterima endpoint ini.'],
            ['code' => 'SHIPMENT_DETAIL_MISMATCH', 'http_status' => 409,
                'message' => 'Data shipment untuk ref_shipment_id ini sudah tersimpan dan berbeda dari permintaan ini (items). Kirim detail_handler: "force" untuk menimpa, atau samakan data permintaan dengan yang sudah tersimpan.'],
            ['code' => 'SHIPMENT_NOT_UPDATABLE', 'http_status' => 409,
                'message' => 'Pengiriman dengan referensi SHP-7788 sudah berstatus "Pending (sudah disetujui Staf QC & Gudang)" di sisi kami dan tidak bisa diperbarui lagi lewat endpoint ini — hanya bisa selama masih "Pending" dan belum ada approval/penolakan sama sekali.'],
        ];
    }

    public function notes(): array
    {
        return [
            'Alur 2 langkah dengan PUT /shipments/scheduled: (1) scheduled membuat SO status Dijadwalkan + cek stok/shortage; (2) shipped dengan ref_shipment_id SAMA + status="onprocess" mempromosikan baris itu ke Pending (ipm_status Berjalan). Boleh juga dipanggil langsung tanpa scheduled (buat baru Pending).',
            'Parameter kunci promote Dijadwalkan→Berjalan: ref_shipment_id (sama dengan scheduled), status="onprocess" (wajib), shipment_date, armada_code, items[] (bentuk shipped: variant_sku/qty/unit_id/product_name). detail_handler "force" (bawaan) menimpa beda data; "validate" menolak kalau beda.',
            'Hasil insert maupun update/promote SELALU ipm_status "Berjalan" (2) / internal Pending, TAPI stok BELUM dipotong — menunggu ACC QC lalu Ops. status="onprocess" hanya kewajiban kontrak.',
            'Update/promote HANYA diterima jika status masih Dijadwalkan, atau Pending tanpa approval/tolak. Sudah ACC/tolak/status maju → SHIPMENT_NOT_UPDATABLE.',
            'auto_create_shortage_doc dihitung terhadap stok TERSEDIA SAAT INI, murni untuk info operasional — bukan jaminan stok masih tersedia saat proses persetujuan selesai nanti. Kalau ternyata stok tidak cukup di tahap akhir persetujuan, shipment tetap "Pending" (menunggu stok) sampai persetujuan berhasil, ini terjadi di luar permintaan ini.',
            'items[].product_name/variant_name dipakai apa adanya dari permintaan (tidak di-lookup ke database produk).',
            'Gudang yang dipakai tiap item, maupun perhitungan stoknya, selalu gudang utama — endpoint ini tidak menerima parameter gudang.',
            'items[].ref_nota_id disimpan apa adanya per baris dan ikut dibandingkan saat detail_handler menentukan ada tidaknya SHIPMENT_DETAIL_MISMATCH — dua baris boleh berbagi variant_sku+unit_id yang sama selama ref_nota_id-nya beda (tidak digabung).',
            'armada_code yang belum ada di kami dibuat otomatis (upsert minimal, hanya kode armada) alih-alih ditolak — tidak wajib memanggil endpoint Armada atau Pusat Sinkronisasi lebih dulu.',
            'Urutan pencarian armada: id_armada (customers.ref_armada_id) dulu; tidak ketemu, dicari lewat armada_code; tidak ketemu juga, armada baru dibuat dan disambungkan ke id_armada (tanpa armada_code diberi kode otomatis). Armada yang ketemu lewat armada_code dan belum tersambung otomatis disambungkan ke id_armada. armada_code yang sudah tersambung ke id_armada lain ditolak.',
            'items[].variant_sku dan items[].ref_product_id tetap dikirim. ref_product_id dicari dulu di varian, lalu di produk. Kalau tidak ketemu, varian dicari lewat variant_sku. Produk aktif didahulukan. Kalau yang cocok hanya produk nonaktif, referensi itu tetap dipakai dan status nonaktifnya tidak diubah. Baris diberi tanda [PRODUK NONAKTIF DI IPM], dan halaman Pengiriman menandai baris itu merah. Produk baru hanya dibuat kalau id dan SKU sama-sama belum terdaftar dan SKU dikirim. Baris produk baru diberi tanda [BELUM ADA DI MASTER]. Tanpa SKU, ref yang tidak ketemu tetap ditolak.',
            'Baris detail menyimpan SKU varian yang ketemu di Pegasus, bukan SKU yang dikirim kalau pencarian lewat ref_product_id.',
        ];
    }
}

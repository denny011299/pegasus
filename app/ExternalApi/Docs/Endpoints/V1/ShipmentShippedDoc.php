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
                'description' => 'Id universal Armada. Wajib kalau id_armada kosong. Kalau belum ada di kami, dibuat otomatis (upsert minimal, tanpa profil). Kalau id_armada juga diisi, armada_code tidak dipakai untuk mencari armada.'],
            ['name' => 'id_armada', 'type' => 'string', 'required' => false,
                'description' => 'Id armada di sistem PMO (customers.ref_armada_id). Kalau diisi, armada dicari lewat nilai ini. armada_code boleh kosong, dan kalau keduanya diisi yang dipakai tetap id_armada. Harus merujuk armada aktif yang sudah terhubung. Tidak membuat armada baru.'],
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
            ['name' => 'items[].variant_sku', 'type' => 'string', 'required' => false,
                'description' => 'product_variants.product_variant_sku. Wajib kalau items[].ref_product_id kosong. Kalau ref_product_id diisi, variant_sku tidak dipakai untuk mencari varian.'],
            ['name' => 'items[].ref_product_id', 'type' => 'string', 'required' => false,
                'description' => 'product_variants.ref_product_id — id varian di sistem PMO, bukan id produk induk. Kalau diisi, varian dicari lewat nilai ini dan variant_sku diabaikan. Harus merujuk varian aktif yang sudah terhubung. Tidak membuat produk baru. Kirim sebagai string digit (id 16 digit).'],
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
                'message' => 'id_armada tidak ditemukan atau armadanya tidak aktif.'],
            ['code' => 'VALIDATION_FAILED', 'http_status' => 422,
                'message' => 'items.0.variant_sku tidak ditemukan sebagai varian produk aktif.'],
            ['code' => 'VALIDATION_FAILED', 'http_status' => 422,
                'message' => 'items.0.ref_product_id tidak ditemukan atau variannya tidak aktif.'],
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
            'id_armada opsional. Kalau diisi, armada dicari lewat customers.ref_armada_id dan armada_code boleh kosong. Kalau keduanya diisi, yang dipakai tetap id_armada. id_armada yang tidak ketemu ditolak, tidak membuat armada baru.',
            'items[].ref_product_id opsional dan merujuk product_variants.ref_product_id, bukan products.ref_product_id. Kalau diisi, varian dicari lewat ref itu dan variant_sku boleh kosong atau salah. Kalau kosong, pencarian tetap lewat variant_sku seperti sebelumnya. Ref yang tidak ketemu atau variannya tidak aktif ditolak, tidak membuat produk baru, dan tidak jatuh kembali ke variant_sku.',
            'Baris detail menyimpan SKU varian yang ketemu di Pegasus, bukan SKU yang dikirim kalau pencarian lewat ref_product_id.',
        ];
    }
}

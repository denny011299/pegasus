<?php

namespace App\ExternalApi\Docs\Endpoints\V1;

use App\ExternalApi\Docs\ApiEndpointDoc;

/**
 * Dokumentasi POST /api/external/v1/shipments/returns (GitHub #58, diperluas GitHub #203).
 */
class ShipmentReturnCreateDoc extends ApiEndpointDoc
{
    public function key(): string
    {
        return 'shipment-returns-create';
    }

    public function title(): string
    {
        return 'Buat Pengembalian';
    }

    public function method(): string
    {
        return 'POST';
    }

    public function path(): string
    {
        return '/shipments/returns';
    }

    public function group(): string
    {
        return 'pengiriman';
    }

    public function description(): string
    {
        return 'Membuat satu dokumen pengembalian (bahan mentah/kemasan dan/atau produk jadi) '
            .'dari armada — proses yang sama dengan tombol "Tambah Pengembalian" di halaman '
            .'admin Pengiriman > Pengembalian. Dokumen dibuat berstatus Pending. Gudang tujuan '
            .'baris yang tidak mengirim gudang_id dibiarkan KOSONG — staf gudang memilihnya di '
            .'halaman admin sebelum dokumen bisa diterima.';
    }

    public function bodyParameters(): array
    {
        return [
            ['name' => 'return_date', 'type' => 'date', 'required' => true,
                'description' => 'Tanggal pengembalian, format YYYY-MM-DD.'],
            ['name' => 'id_armada', 'type' => 'string', 'required' => false,
                'description' => 'customers.ref_armada_id — id armada di sistem PMO. Dicari paling dulu, sebelum armada_code/armada.code. Disarankan selalu dikirim supaya retur tidak masuk ke armada dobel.'],
            ['name' => 'armada_code', 'type' => 'string', 'required' => false,
                'description' => 'customers.customer_code — id universal Armada, sama field yang dipakai POST /shipments/scheduled dan /shipments/shipped. Dipakai bila id_armada tidak dikirim atau tidak ketemu. Tanpa id_armada dan tanpa objek armada, armada yang tidak ditemukan ditolak VALIDATION_FAILED. Wajib kirim SALAH SATU dari id_armada, armada_code, atau armada.'],
            ['name' => 'armada', 'type' => 'object', 'required' => false,
                'description' => 'ALTERNATIF dari armada_code — kirim ini untuk armada yang belum tentu tersinkron di IPM, upsert otomatis (buat kalau belum ada, perbarui kalau sudah ada) tanpa perlu PUT /armada/{code} lebih dulu. Wajib kirim SALAH SATU dari armada_code atau armada. Kalau keduanya dikirim, code-nya harus sama.'],
            ['name' => 'armada.code', 'type' => 'string', 'required' => true,
                'description' => 'Wajib kalau objek armada dikirim. customers.customer_code — id universal armada, sama field dengan armada_code.'],
            ['name' => 'armada.pic', 'type' => 'string', 'required' => false,
                'description' => 'Nama penanggung jawab/pemilik armada — field & kolom sama persis dengan PUT /api/external/v1/armada/{code} (grup Data Master).'],
            ['name' => 'armada.pic_phone', 'type' => 'string', 'required' => false,
                'description' => 'Nomor telepon penanggung jawab.'],
            ['name' => 'armada.nomor_polisi', 'type' => 'string', 'required' => false,
                'description' => 'Nomor polisi kendaraan.'],
            ['name' => 'armada.category', 'type' => 'string', 'required' => false,
                'description' => 'Kategori armada, teks bebas (mis. "Truk Engkel").'],
            ['name' => 'armada.merk_model', 'type' => 'string', 'required' => false,
                'description' => 'Merk/model kendaraan.'],
            ['name' => 'armada.tahun_kendaraan', 'type' => 'string', 'required' => false,
                'description' => 'Tahun kendaraan.'],
            ['name' => 'armada.lokasi', 'type' => 'string', 'required' => false,
                'description' => 'Lokasi/pool armada, teks bebas.'],
            ['name' => 'ref_shipment_id', 'type' => 'string', 'required' => false,
                'description' => 'sales_orders.ref_shipment_id milik shipment asal (dipakai PUT /shipments/scheduled dan POST /shipments/shipped) — hubungkan retur ini ke shipment/SO yang memicunya. Mengirim field ini juga membuat proof/proof_base64 opsional dan permintaan ini idempoten (lihat catatan).'],
            ['name' => 'ref_number', 'type' => 'string', 'required' => false,
                'description' => 'Nomor referensi bebas yang tampil di field "Nomor Referensi" modal pengembalian admin. Boleh diisi no pembayaran/group (mis. pym-…), no nota, atau teks lain — bukan kunci idempotensi.'],
            ['name' => 'notes', 'type' => 'string', 'required' => false,
                'description' => 'Catatan bebas.'],
            ['name' => 'proof', 'type' => 'file', 'required' => false,
                'description' => 'Bukti foto pengembalian, berkas sungguhan lewat multipart/form-data. WAJIB kirim salah satu dari proof ATAU proof_base64 KECUALI ref_shipment_id dikirim (lihat catatan). JPEG/PNG/WebP, maksimal 5MB.'],
            ['name' => 'proof_base64', 'type' => 'string', 'required' => false,
                'description' => 'Alternatif proof untuk pemanggil JSON murni: data URI base64 ("data:image/jpeg;base64,..."). WAJIB kirim salah satu dari proof ATAU proof_base64 KECUALI ref_shipment_id dikirim (lihat catatan).'],
            ['name' => 'items', 'type' => 'array', 'required' => true,
                'description' => 'Daftar barang yang dikembalikan, minimal satu.'],
            ['name' => 'items[].type', 'type' => 'integer', 'required' => true,
                'description' => '1 = bahan mentah/kemasan, 2 = produk jadi.'],
            ['name' => 'items[].ref_id', 'type' => 'integer atau string', 'required' => true,
                'description' => 'type=1: supplies.ref_supplies_id (integer) — daftarkan/hubungkan dulu lewat POST /bahan atau PATCH /bahan/connect (grup Data Bahan). type=2: SKU produk, sama dengan items[].sku. PMO wajib kirim ref_id, sku, dan ref_product_id bersama-sama.'],
            ['name' => 'items[].sku', 'type' => 'string', 'required' => false,
                'description' => 'Wajib untuk type=2 dari PMO. SKU produk. Dipakai kalau ref_product_id kosong atau tidak ketemu.'],
            ['name' => 'items[].ref_product_id', 'type' => 'string', 'required' => false,
                'description' => 'Wajib untuk type=2 dari PMO. Id produk PMO. Dicari dulu di product_variants.ref_product_id, lalu products.ref_product_id. Dicari lebih dulu daripada sku.'],
            ['name' => 'items[].product_name', 'type' => 'string', 'required' => false,
                'description' => 'Nama produk dari PMO. Dipakai kalau produk sementara harus dibuat karena ref dan SKU tidak ketemu.'],
            ['name' => 'items[].qty', 'type' => 'integer', 'required' => true,
                'description' => 'Jumlah yang dikembalikan, dalam satuan items[].satuan_id.'],
            ['name' => 'items[].satuan_id', 'type' => 'integer', 'required' => true,
                'description' => 'Rujukan units.ref_unit_id (id satuan pada sistem PMO), BUKAN id internal Pegasus — sama pola dipakai items[].unit_id di seluruh modul Shipment/Stok. Harus satuan aktif YANG TERDAFTAR untuk bahan/produk itu.'],
            ['name' => 'items[].gudang_id', 'type' => 'integer', 'required' => false,
                'description' => 'Id gudang tujuan — nilai LANGSUNG dari id gudang (bukan kolom rujukan eksternal seperti satuan_id/ref_id, karena gudang tidak disinkronkan sistem PMO), ambil daftarnya dari GET /master/warehouses (grup Data Master). Dihormati untuk SEMUA tipe baris (bahan maupun produk) kalau dikirim. Kalau TIDAK dikirim, baris itu dibiarkan tanpa gudang tujuan (dipilih staf gudang), lihat catatan.'],
            ['name' => 'items[].ref_nota_id', 'type' => 'integer', 'required' => false,
                'description' => 'Id nota PMO asal baris retur ini — pola sama dengan items[].ref_nota_id pada POST /shipments/shipped, murni untuk penelusuran, tidak divalidasi. Ikut menentukan penggabungan baris: dua baris item+satuan yang sama tapi ref_nota_id berbeda TIDAK digabung.'],
        ];
    }

    public function requestExample(): ?array
    {
        return [
            'return_date' => '2026-08-17',
            'id_armada' => '1419102026170109',
            // Alternatif dari armada_code -- dipakai di sini untuk armada yang belum tentu
            // tersinkron di IPM, upsert otomatis. Kirim armada_code SAJA kalau armadanya sudah
            // pasti terdaftar aktif.
            'armada' => [
                'code' => 'ARM-JKT-001',
                'pic' => 'Budi Santoso',
                'pic_phone' => '081234567890',
            ],
            'ref_shipment_id' => 'PMO-SHP-20889',
            'ref_number' => 'RTN-7788',
            'notes' => 'Nota dibatalkan ulang admin PMO, foto tidak tersedia dari sisi PMO',
            'items' => [
                // Tanpa gudang_id -- gudang tujuan kosong, dihitung ke pending_warehouse_items.
                ['type' => 1, 'ref_id' => 12, 'qty' => 5, 'satuan_id' => 2, 'ref_nota_id' => 55201],
                // gudang_id dikirim -- langsung dipakai sebagai gudang tujuan.
                ['type' => 2, 'ref_id' => 'AAHK400ML', 'qty' => 3, 'satuan_id' => 2, 'gudang_id' => 1, 'ref_nota_id' => 55201],
            ],
        ];
    }

    public function responseExample(): array
    {
        return [
            'success' => true,
            'data' => [
                'return_number' => 'PKR0003',
                'return_type' => 'mixed',
                'supply_return_id' => 15,
                'product_return_id' => 9,
                'armada_code' => 'ARM-JKT-001',
                'pending_warehouse_items' => 1,
                'message' => 'Pengembalian berhasil disimpan. 1 baris belum punya gudang tujuan, menunggu dipilih staf gudang sebelum bisa diterima.',
            ],
        ];
    }

    public function errors(): array
    {
        return [
            ['code' => 'VALIDATION_FAILED', 'http_status' => 422,
                'message' => 'armada_code tidak ditemukan atau tidak aktif. Kirim armada (lihat parameter di atas) untuk membuat/memperbarui armada ini otomatis.'],
            ['code' => 'VALIDATION_FAILED', 'http_status' => 422,
                'message' => 'id_armada, armada_code, atau armada wajib dikirim salah satu.'],
            ['code' => 'VALIDATION_FAILED', 'http_status' => 422,
                'message' => 'armada_code dan armada.code tidak boleh berbeda kalau dikirim bersamaan.'],
            ['code' => 'VALIDATION_FAILED', 'http_status' => 422,
                'message' => 'armada_code "W1289FE" sudah tersambung ke id_armada lain (1419102026170109).'],
            ['code' => 'VALIDATION_FAILED', 'http_status' => 422,
                'message' => 'items.0.ref_id (type=1) tidak ditemukan sebagai ref_supplies_id yang aktif — daftarkan/hubungkan dulu lewat POST atau PATCH /bahan/connect.'],
            ['code' => 'VALIDATION_FAILED', 'http_status' => 422,
                'message' => 'items.1.ref_id (type=2) produk tidak ditemukan dan SKU tidak dikirim, jadi produk sementara tidak bisa dibuat.'],
            ['code' => 'VALIDATION_FAILED', 'http_status' => 422,
                'message' => 'items.*.satuan_id tidak terdaftar untuk bahan/produk pada baris itu.'],
            ['code' => 'VALIDATION_FAILED', 'http_status' => 422,
                'message' => 'items.*.gudang_id tidak ditemukan sebagai id gudang yang aktif.'],
            ['code' => 'VALIDATION_FAILED', 'http_status' => 422,
                'message' => 'proof/proof_base64 kosong, atau bukan gambar JPEG/PNG/WebP yang valid.'],
        ];
    }

    public function notes(): array
    {
        return [
            'Fiturnya sama dengan menu admin Pengiriman > Pengembalian — endpoint ini cuma jalur masuk baru untuk PMO memicunya langsung, bukan alur baru.',
            'Urutan pencarian armada: id_armada (customers.ref_armada_id) dulu; tidak ketemu, dicari lewat armada_code (atau armada.code); tidak ketemu juga, armada baru dibuat dan disambungkan ke id_armada. Armada yang ketemu lewat kode dan belum tersambung otomatis disambungkan ke id_armada. armada_code yang sudah tersambung ke id_armada lain ditolak. Tanpa id_armada dan tanpa objek armada, armada_code wajib sudah terdaftar aktif.',
            'Wajib kirim SALAH SATU dari armada_code atau armada (keduanya boleh dikirim bersamaan asal code-nya sama, tapi tidak perlu). armada_code menolak armada yang tidak ditemukan (VALIDATION_FAILED) — pakai ini kalau armadanya sudah pasti pernah tersinkron. armada meng-upsert (buat kalau belum ada, perbarui kalau sudah ada) memakai field yang SAMA PERSIS dengan PUT /api/external/v1/armada/{code} (pic/pic_phone/nomor_polisi/category/merk_model/tahun_kendaraan/lokasi) — pakai ini kalau tidak yakin armadanya sudah tersinkron, supaya tidak perlu panggil PUT /armada/{code} lebih dulu.',
            'BEDA PENTING dari PUT /api/external/v1/armada/{code}: field armada di sini TIDAK PERNAH menimpa field yang TIDAK dikirim dengan kosong/null (PUT /armada/{code} menimpa penuh — field yang tidak disebut memang ikut dikosongkan). Kirim armada.pic saja, misalnya, dan armada.lokasi yang sudah tersimpan sebelumnya TETAP UTUH. Kalau perlu mengosongkan/menimpa penuh profil armada, tetap pakai PUT /armada/{code} — bukan endpoint ini.',
            'GitHub #203: retur per-nota dari PMO. Saat shipment yang sudah "Berjalan" diedit dan sebagian/semua notanya ditandai "Belum dikirim", panggil endpoint ini dengan ref_shipment_id terisi — TERLEPAS dari shipment asal itu sudah di tahap approval mana pun (termasuk yang sudah full-approved dan stoknya sudah terpotong). Endpoint ini TIDAK menyentuh status maupun stok shipment asal sama sekali — ia murni mencatat dokumen pengembalian yang tertaut ke shipment itu lewat ref_shipment_id/items[].ref_nota_id.',
            'IDEMPOTEN HANYA ketika ref_shipment_id dikirim — key-nya dihitung dari ref_shipment_id + return_date + isi items[] (urutan baris tidak berpengaruh). Permintaan identik yang dikirim ulang (mis. retry PMO setelah timeout jaringan) mengembalikan dokumen yang SUDAH ada (HTTP 200, meta.idempotent_replay: true), TIDAK membuat dokumen kedua. Permintaan TANPA ref_shipment_id (retur manual, bukan dari alur ini) TETAP TIDAK idempoten seperti semula — setiap permintaan yang lolos validasi selalu membuat dokumen BARU.',
            'proof/proof_base64 jadi OPSIONAL ketika ref_shipment_id dikirim — form edit pengiriman PMO tidak membawa foto untuk kasus retur ini. Kalau ref_shipment_id tidak dikirim, salah satu dari proof/proof_base64 tetap WAJIB seperti semula.',
            'Gudang tujuan TIDAK diisi otomatis: items[].gudang_id dipakai kalau dikirim (baris apa pun); kalau tidak dikirim, warehouse_id baris itu dibiarkan kosong. Dokumen tetap dibuat berstatus Pending, tapi baru bisa DITERIMA (ACC, menambah stok) setelah staf gudang memilih gudang tujuan setiap baris lewat halaman admin Pengiriman > Pengembalian (modal Edit atau Konfirmasi — dropdown gudang per baris). Jumlah baris yang masih kosong dilaporkan lewat pending_warehouse_items pada respons.',
            'items[] boleh campuran type=1 dan type=2 dalam satu permintaan yang sama — satu dokumen pengembalian bisa berisi bahan mentah dan produk jadi sekaligus (return_type "mixed" pada respons), sama seperti form admin.',
            'Baris type=2 tetap mengirim ref_id, sku, dan ref_product_id. ref_product_id dicari dulu di varian, lalu di produk. Kalau tidak ketemu, varian dicari lewat sku, lalu ref_id. Produk aktif didahulukan. Kalau yang cocok hanya produk nonaktif, referensi itu tetap dipakai dan status nonaktifnya tidak diubah. Catatan diberi tanda [PRODUK NONAKTIF DI IPM], dan halaman Pengembalian menandai baris itu merah. Produk baru hanya dibuat kalau id dan SKU sama-sama belum terdaftar. Catatan produk baru diberi tanda [BELUM ADA DI MASTER]. Saat ACC, produk nonaktif ditolak dengan alasan Produk nonaktif di IPM.',
            'Baris items[] dengan type + ref_id + satuan_id + ref_nota_id yang sama digabung otomatis (qty dijumlah) sebelum disimpan — mengirim baris duplikat tidak menghasilkan baris tersimpan ganda. Baris yang item+satuannya sama TAPI ref_nota_id berbeda tetap disimpan sebagai baris terpisah, supaya keterlacakan per-nota tidak hilang.',
            'items[].satuan_id divalidasi benar-benar terdaftar untuk bahan/produk pada baris itu (satuan default, satuan tambahan, atau hasil konversi) — mengirim satuan yang valid secara umum tapi tidak pernah didaftarkan untuk bahan/produk itu tetap ditolak VALIDATION_FAILED.',
            'proof/proof_base64 disimpan dengan aturan yang SAMA PERSIS dengan form admin (folder public/customer_returns/, validasi isi berkas benar-benar gambar) — BUKAN mekanisme photos[] milik /shipments/shipped, itu fitur yang berbeda.',
            'return_number pada respons adalah return_group (format PKR####) — nomor gabungan yang sama dipakai sisi bahan (supply_return_id) maupun sisi produk (product_return_id) pada dokumen ini, ditampilkan sebagai satu baris "Campuran" di daftar admin kalau keduanya terisi.',
            'Perlakuan stok terhadap tahap approval shipment asal (apakah stok dikembalikan, item SO dikurangi, dsb) dan validasi qty retur terhadap qty yang pernah dikirim per nota BELUM ditangani endpoint ini — di luar cakupan GitHub #203, akan menyusul lewat perubahan terpisah.',
        ];
    }
}

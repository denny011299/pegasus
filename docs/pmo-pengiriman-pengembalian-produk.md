# PMO → IPM: produk pada pengiriman dan pengembalian

Tanggal: 2026-12-22
Pemanggil: PMO
Penerima: IPM External API `/api/external/v1`

Setiap baris produk wajib mengirim **id produk PMO** dan **SKU**. IPM mencari id produk dulu. Kalau tidak ketemu, IPM mencari SKU. Kalau keduanya tidak ketemu, IPM membuat produk dan varian baru supaya pengiriman atau pengembalian tetap jalan. Barang itu ditandai di halaman IPM karena belum ada di master.

Pencarian cadangan bukan izin untuk mengosongkan salah satu field.

## Endpoint

| Aksi | Method | Path |
|---|---|---|
| Jadwalkan pengiriman | `PUT` | `/api/external/v1/shipments/scheduled` |
| Konfirmasi sudah dikirim | `POST` | `/api/external/v1/shipments/shipped` |
| Pengembalian | `POST` | `/api/external/v1/shipments/returns` |

Header autentikasi sama seperti endpoint External API lain.

## Field produk yang wajib dikirim

| Endpoint | SKU | Id produk PMO | Nama produk |
|---|---|---|---|
| `PUT /shipments/scheduled` | `items[].sku` | `items[].ref_product_id` | `items[].product_name` |
| `POST /shipments/shipped` | `items[].variant_sku` | `items[].ref_product_id` | `items[].product_name` |
| `POST /shipments/returns`, `type=2` | `items[].sku` dan `items[].ref_id` | `items[].ref_product_id` | `items[].product_name` |

Aturan field:

- `ref_product_id` adalah id produk PMO, dikirim sebagai string digit. Bukan SKU, dan bukan id internal IPM.
- `sku`, `variant_sku`, dan `ref_id` pada baris produk jadi adalah SKU PMO. Ketiganya harus sama pada satu baris pengembalian.
- `product_name` dipakai sebagai nama kalau IPM harus membuat produk baru. Kirim nama yang benar dari PMO.
- Satuan tetap id satuan PMO: `unit_id` pada pengiriman, `satuan_id` pada pengembalian. Satuan yang tidak dikenal IPM tetap menolak baris itu. IPM tidak membuat satuan baru.

Pengembalian `type=1` adalah bahan. Baris itu memakai `ref_id` = `ref_supplies_id`. Jangan kirim SKU produk atau `ref_product_id` untuk bahan. Bahan yang belum terdaftar tetap ditolak.

## Urutan pencarian di IPM

1. Cari `ref_product_id` di varian IPM.
2. Kalau tidak ketemu, cari `ref_product_id` di produk IPM. Kalau produk itu punya satu varian, varian itu dipakai. Kalau lebih dari satu varian, SKU harus cocok dengan salah satu variannya.
3. Kalau id produk tidak ketemu, cari SKU.
4. Pada pengembalian, kalau `sku` tidak ketemu dan `ref_id` berbeda, IPM mencoba `ref_id` sebagai SKU.
5. Produk aktif dicari lebih dulu. Kalau id produk dan SKU hanya cocok dengan produk nonaktif di IPM, produk itu tetap dipakai. Status nonaktif pada master, varian, dan stok tidak diubah. Dokumen tetap dibuat dan ditandai **Produk nonaktif di IPM**.
6. Kalau id produk dan SKU sama-sama tidak ketemu, IPM membuat produk dan varian baru, dengan stok qty 0. Pengiriman atau pengembalian tetap diterima. Produk baru hanya dibuat setelah semua baris dan pengecekan lain lolos. Kalau ada baris yang gagal, tidak ada produk baru yang tersimpan.
7. Kalau id produk tidak ketemu dan SKU tidak dikirim, permintaan ditolak.

Kalau id produk di varian ketemu, SKU tidak dipakai untuk memilih varian lain. SKU tetap wajib dikirim.

## Yang terjadi kalau produk belum ada di IPM

- Permintaan tidak ditolak hanya karena produk belum ada, selama SKU dikirim.
- IPM membuat produk dan varian baru.
- Nama master memakai `product_name` dari PMO, atau SKU kalau nama kosong.
- Catatan dokumen dan baris pengiriman diberi tanda `[BELUM ADA DI MASTER]`.
- Halaman Pengiriman dan Pengembalian di IPM menandai baris itu merah, dengan label **Belum ada di master**.
- Staf IPM harus memperbaiki master itu. Jangan anggap produk bertanda itu sudah benar.

## Yang terjadi kalau produk sudah ada tetapi nonaktif

- Permintaan tidak ditolak dan produk baru tidak dibuat.
- Status nonaktif di IPM tidak diubah.
- Halaman Pengiriman dan Pengembalian menandai baris terkait merah, dengan label **Produk nonaktif di IPM**.
- Saat staf ACC, transaksi bisa ditolak dengan alasan **Produk nonaktif di IPM** kalau status atau stok produk itu tidak memenuhi validasi.

Respons sukses tetap seperti biasa. Tidak ada kode error khusus untuk produk yang baru dibuat.

## Contoh baris

Dijadwalkan, `PUT /api/external/v1/shipments/scheduled`:

```json
{
  "sku": "KG140",
  "ref_product_id": "804082025133109",
  "product_name": "NAMA PRODUK",
  "qty": 1,
  "unit_id": 2
}
```

Sudah dikirim, `POST /api/external/v1/shipments/shipped`:

```json
{
  "variant_sku": "KG140",
  "ref_product_id": "804082025133109",
  "product_name": "NAMA PRODUK",
  "qty": 1,
  "unit_id": 2
}
```

Pengembalian produk, `POST /api/external/v1/shipments/returns`:

```json
{
  "type": 2,
  "ref_id": "KG140",
  "sku": "KG140",
  "ref_product_id": "804082025133109",
  "product_name": "NAMA PRODUK",
  "qty": 1,
  "satuan_id": 2
}
```

## Yang tidak boleh

- Mengirim hanya SKU, tanpa `ref_product_id`.
- Mengirim hanya `ref_product_id`, tanpa SKU.
- Mengganti SKU dengan `ref_product_id`, atau sebaliknya.
- Mengirim id internal IPM sebagai `ref_product_id`.
- Mengirim `ref_product_id` yang bukan digit.
- Menganggap produk baru yang dibuat otomatis sebagai master yang sudah benar.

## Yang tidak berubah untuk PMO

- Bentuk header, satuan, qty, armada, foto, dan field lain tetap mengikuti dokumentasi endpoint masing-masing.
- Pengiriman yang produknya sudah ada di IPM tetap diproses seperti sebelumnya.
- Pembayaran tunai tidak memakai aturan buat-produk-baru ini. SKU yang tidak ada di pembayaran tunai tetap ditolak.

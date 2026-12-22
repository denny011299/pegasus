# Kontrak IPM: PMO wajib kirim ref id dan SKU

Tanggal: 2026-12-22 · Sisi: IPM External API · Pemanggil: PMO

PMO **wajib** mengirim **keduanya** di setiap baris produk: `ref_product_id` dan SKU. Pencarian cadangan di IPM bukan izin untuk mengosongkan salah satu.

Dokumentasi endpoint yang tampil di `/api-docs` ada di:

- `app/ExternalApi/Docs/Endpoints/V1/ShipmentScheduledDoc.php`
- `app/ExternalApi/Docs/Endpoints/V1/ShipmentShippedDoc.php`
- `app/ExternalApi/Docs/Endpoints/V1/ShipmentReturnCreateDoc.php`

## Urutan pencarian di IPM

1. `ref_product_id` dicocokkan ke `product_variants.ref_product_id`.
2. Kalau tidak ketemu, dicocokkan ke `products.ref_product_id`. Kalau produk itu punya satu varian, varian itu dipakai. Kalau lebih dari satu, SKU harus cocok dengan salah satu variannya.
3. Kalau id produk tidak ketemu, IPM mencari SKU (`sku` / `variant_sku`). Pengembalian juga mencoba `ref_id` kalau beda dari `sku`.
4. Pencarian mendahulukan produk aktif. Kalau `ref_product_id` dan SKU hanya cocok dengan produk nonaktif, IPM memakai produk itu. Status nonaktif pada master, varian, dan stok tidak diubah. Dokumen tetap dibuat. Catatan dan baris terkait diberi tanda `[PRODUK NONAKTIF DI IPM]`. Halaman Pengiriman dan Pengembalian menandai baris itu merah, label **Produk nonaktif di IPM**.
5. Kalau id produk dan SKU sama-sama tidak ketemu dan SKU dikirim, IPM membuat produk dan varian baru, plus baris stok qty 0. Pembuatan itu baru jalan setelah semua baris lolos pengecekan. Kalau ada yang gagal, produk baru tidak tersimpan. Nama master tidak diubah. Catatan dokumen dan baris pengiriman diberi tanda `[BELUM ADA DI MASTER]`. Halaman Pengiriman dan Pengembalian menandai baris itu merah.
6. Kalau id produk tidak ketemu **dan SKU tidak dikirim**, permintaan ditolak. Produk baru tidak dibuat tanpa SKU.
7. Saat ACC, validasi stok dan status produk tetap berlaku. Kalau produk nonaktif membuat pengiriman atau pengembalian tidak bisa diproses, staf melihat alasan **Produk nonaktif di IPM**.

Kalau id produk di varian ketemu, SKU tidak dipakai untuk memilih varian. SKU tetap wajib dikirim, karena itu cadangan kalau id belum terhubung.

`ref_product_id` adalah id produk PMO, dikirim sebagai string digit. Bukan SKU, dan bukan id internal IPM.

## Field yang wajib dikirim PMO

| Endpoint | Field SKU | Field ref | Nama produk |
|---|---|---|---|
| `PUT /shipments/scheduled` | `items[].sku` | `items[].ref_product_id` | `items[].product_name` |
| `POST /shipments/shipped` | `items[].variant_sku` | `items[].ref_product_id` | `items[].product_name` |
| `POST /shipments/returns` type=2 | `items[].sku` dan `items[].ref_id` | `items[].ref_product_id` | `items[].product_name` |

Pengembalian type=1 adalah bahan. Baris itu memakai `ref_id` = `ref_supplies_id`, bukan SKU produk.

## Contoh baris

Dijadwalkan:

```json
{
  "sku": "KG140",
  "ref_product_id": "804082025133109",
  "product_name": "NAMA PRODUK",
  "qty": 1,
  "unit_id": 2
}
```

Sudah dikirim:

```json
{
  "variant_sku": "KG140",
  "ref_product_id": "804082025133109",
  "product_name": "NAMA PRODUK",
  "qty": 1,
  "unit_id": 2
}
```

Pengembalian produk:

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
- Menganggap produk bertanda `[BELUM ADA DI MASTER]` sebagai master yang sudah benar.

Satuan (`unit_id` / `satuan_id`) tetap id satuan PMO dan harus sudah dikenal IPM. Satuan yang tidak ketemu tetap menolak baris itu.

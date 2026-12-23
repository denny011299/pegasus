# Catatan untuk Tim PMO: `id_armada` di External API IPM

## Ringkasnya

Mulai rilis ini, IPM mencari armada lewat `id_armada` (id armada di sistem PMO) **lebih dulu**, baru lewat `armada_code`.
Mohon **selalu kirim `id_armada`** di semua API yang memuat armada, supaya transaksi tidak masuk ke armada dobel.

## Urutan pencarian armada di IPM

1. `id_armada` ketemu, armada itu yang dipakai.
2. `id_armada` tidak ketemu atau tidak dikirim, dicari lewat `armada_code`.
   Kalau ketemu dan armada itu belum tersambung, `id_armada` otomatis disambungkan ke armada itu.
3. Keduanya tidak ketemu, armada baru dibuat dan disambungkan ke `id_armada`.

Ditolak (HTTP 422 `VALIDATION_FAILED`) kalau `armada_code` sudah tersambung ke `id_armada` lain:

```
armada_code "W1289FE" sudah tersambung ke id_armada lain (1419102026170109).
```

Format `id_armada`: string angka, maks. 20 digit (contoh `"1419102026170109"`).
`id_armada` opsional, tapi kalau dikirim selalu didahulukan. Kalau tidak dikirim, perilaku lama tetap berlaku (cari lewat `armada_code`).

## Field per endpoint

| Endpoint | Field `id_armada` |
|---|---|
| `PUT /api/external/v1/shipments/scheduled` | `id_armada` (sudah dikirim PMO) |
| `POST /api/external/v1/shipments/shipped` | `id_armada` (sudah dikirim PMO) |
| `POST /api/external/v1/shipments/returns` | `id_armada` **(baru)** |
| `POST /api/external/v1/payments/cash` | `id_armada`, `items[].goods.id_armada`, `armadas[].id_armada` **(baru)** |
| `GET /api/external/v1/payments/cash/{ref}` | query `?id_armada=` **(baru)** |
| `PUT /api/external/v1/payments/cash/{ref}/cancel` | `id_armada` **(baru)** |
| `GET /api/external/v1/cash-gudang/armada-allowance` | query `?id_armada=` **(baru)** |

`armada_code` tetap boleh dikirim bersamaan (disarankan), dipakai kalau `id_armada` tidak ketemu.

## Contoh

### Pengembalian

```json
POST /api/external/v1/shipments/returns
{
  "return_date": "2026-12-23",
  "id_armada": "1419102026170109",
  "armada_code": "W1289FE",
  "ref_shipment_id": "5429092026170947263",
  "items": [
    { "type": 1, "ref_id": 241, "qty": 2, "satuan_id": 2 }
  ]
}
```

### Pembayaran kas armada + potongan barang

```json
POST /api/external/v1/payments/cash
{
  "ref_payment_id": "G7913082026154630",
  "payment_type": 1,
  "id_armada": "1419102026170109",
  "armada_code": "W1289FE",
  "items": [
    { "amount": 500000, "type": 1, "kind": "cash" },
    {
      "amount": 70000, "type": 2, "kind": "potongan_barang",
      "goods": {
        "item_type": 1, "ref_id": 242, "qty": 1, "satuan_id": 2,
        "id_armada": "1419102026170109", "armada_code": "W1289FE"
      }
    }
  ],
  "armadas": [
    { "id_armada": "1419102026170109", "code": "W1289FE", "pic": "Budi", "nomor_polisi": "W 1289 FE" }
  ]
}
```

Pada `payment_type = 1`, kalau `goods.id_armada` dan `goods.armada_code` kosong, potongan barang memakai armada pembayaran.

### Cek / batal per armada

```
GET /api/external/v1/payments/cash/G7913082026154630?id_armada=1419102026170109
GET /api/external/v1/cash-gudang/armada-allowance?id_armada=1419102026170109
```

## Catatan

- Idempotensi pembayaran tidak berubah: menambah `id_armada` pada kiriman ulang yang isinya sama **tidak** dianggap kiriman berbeda.
- Dokumentasi lengkap per endpoint ada di halaman dokumentasi External API IPM.

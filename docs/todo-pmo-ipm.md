# Todo PMO ↔ IPM

Catatan kerja lintas laptop. Belum dikerjakan.

## Armada: API terima `customer_code` atau `ref_id`

Status: belum dikerjakan.

Bisa, tanpa ubah alur setelah armada ketemu. Hanya beda query pencarian.

- Field baru opsional `ref_id` = `customers.ref_armada_id` (id armada PMO).
- Kalau `ref_id` terisi: cari armada aktif `where ref_armada_id = ref_id`.
- Kalau `ref_id` kosong: tetap cari `where customer_code = armada_code`.
- Kalau keduanya terisi dan menunjuk baris berbeda: tolak, jangan tebak.
- Kalau `ref_id` tidak ketemu: error validasi yang sama, sebut `ref_id`.

Lokasi query yang sekarang hanya `customer_code`:

- `CashPaymentController::resolveArmadaCustomer()` — ini yang menolak `DOUBLEPIR`.
- `CashPaymentController::findAllByRef()` — filter GET/cancel pembayaran.
- `CashPaymentController` potongan barang `items.*.goods.armada_code`.
- `CashGudangAllowanceController` filter `armada_code`.
- `ShipmentReturnController` resolve armada.
- Shipment scheduled/shipped tetap upsert lewat `customer_code`, kecuali ikut menerima `ref_id` untuk lookup saja. Jangan auto-create dari `ref_id`.

Syarat supaya pembayaran PMO lolos: pemanggil harus mengirim `ref_id` (contoh DOUBLEPIR = `4518022026044429`). Kiriman sekarang hanya `armada_code: "DOUBLEPIR"`. Nilai itu tidak tersimpan di `customer_code` maupun No Pol, jadi pencarian `ref_id` tidak jalan selama payload masih hanya kode itu.

Dokumentasi API ikut diubah setelah query siap. Tes: kirim `armada_code` lama tetap jalan; kirim `ref_id` menemukan armada yang sudah terhubung; kirim `DOUBLEPIR` tanpa `ref_id` tetap ditolak.

## Catatan data DOUBLEPIR

Di dump DEV, armada PMO `DOUBLEPIR` terhubung ke `#15`:

- `customer_code` = `CUS0015`
- `customer_pic` = `TRUK DOUBLE BOX`
- `customer_notes` (No Pol) = `L 2222 VN`
- `ref_armada_id` = `4518022026044429`

Sinkron menulis `nomer_pol` ke No Pol (`customer_notes`), bukan kode PMO. Kode `DOUBLEPIR` tidak masuk kolom No Pol.

## Masih terbuka

- Review PM: PMO tanpa match di IPM, SKU kembar, SKU mirip. Lihat `docs/pmo-ipm-konfirmasi-produk.md`.
- Merge `fase2/main` ke branch PP belum dilakukan, supaya fitur Production Planning tidak tertimpa.

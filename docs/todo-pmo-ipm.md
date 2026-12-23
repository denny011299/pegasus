# Todo PMO ↔ IPM

Catatan kerja lintas laptop.

## Armada: API cari lewat `id_armada`

Status: selesai di lokal `fase2/main` (belum commit), uji lokal PMO 18 pengiriman + pembayaran lolos.

- Urutan: `id_armada` (`customers.ref_armada_id`) → `armada_code` → buat baru tersambung ke `id_armada`.
- Berlaku di shipments scheduled/shipped/returns, payments/cash (header, `items[].goods`, `armadas[]`, filter GET/cancel), cash-gudang/armada-allowance.
- Catatan untuk PMO: `docs/catatan-pmo-id-armada.md`.
- Sisa data: customer lama #21 "YANTO" tanpa ref (dobel dengan `CUS0014`) dibersihkan manual.

## Catatan data DOUBLEPIR

Di dump DEV, armada PMO `DOUBLEPIR` terhubung ke `#15`:

- `customer_code` = `CUS0015`
- `customer_pic` = `TRUK DOUBLE BOX`
- `customer_notes` (No Pol) = `L 2222 VN`
- `ref_armada_id` = `4518022026044429`

Sinkron menulis `nomer_pol` ke No Pol (`customer_notes`), bukan kode PMO. Kode `DOUBLEPIR` tidak masuk kolom No Pol.

## Masih terbuka

- Sinkronisasi Manual produk: beri peringatan bila satuan PMO belum terdaftar di produk IPM tujuan (kasus `HKMBHKTZ5S` Pack masuk ke produk #109 yang hanya DOS/Piece). Tanpa ini retur/stok satuan itu ditolak IPM. Satuan tidak ditambah otomatis karena konversinya tidak ada di PMO.
- Data master (user edit di menu Produk): tambah satuan Pack + konversi ke `Aahk400ml`, `Azhk400ml`, `Azhk400mly`, `Azhk400m`, `HKMBHKTZ5S`; Dus ke `Mrhk20ltr`.

- Review PM: PMO tanpa match di IPM, SKU kembar, SKU mirip. Lihat `docs/pmo-ipm-konfirmasi-produk.md`.
- Merge `fase2/main` ke branch PP belum dilakukan, supaya fitur Production Planning tidak tertimpa.

# Checklist migrasi live — sinkron master PMO

Jalankan setelah DB live di-upgrade (lihat `production-multi-warehouse-migration.md`), **sebelum** PMO mulai kirim data ke live.
Cek cepat: jalankan `database/sql/cek_sinkron_master_pmo.sql` di DB live (hanya SELECT). Tiap blok idealnya kosong.

## To do

- [ ] **Produk** — semua varian aktif punya `ref_product_id` dan SKU sama dengan PMO.
  - Halaman Integrasi > Sinkron Produk (relasi produk PMO) untuk cocokkan/sambungkan.
  - Tidak ada SKU aktif kembar (blok 2).
- [ ] **Satuan** — semua satuan aktif punya `ref_unit_id` (blok 3). `satuan_id` dari PMO dicocokkan ke kolom ini; kalau kosong, pembayaran/retur ditolak.
- [ ] **Armada** — kode armada (`customer_code`) sama dengan kode PMO, `ref_armada_id` terisi, tidak ada kode kembar (blok 4–5).
- [ ] **Bahan bekas (jerigen)** — jalankan `database/sql/sambung_ref_jerigen_bekas.sql`, lalu pastikan blok 6 berisi:
  - ref 241 = JERIGEN 35 KG / 30 LITER BEKAS (JRG35KGBKS)
  - ref 242 = JERIGEN 25 KG / 20 LITER BEKAS (JRG25KGBKS)
  - Bahan **tidak** dibuat otomatis oleh API; kalau tidak tersambung, retur jerigen dari PMO ditolak.
  - Konfirmasi ke tim PMO bahwa PMO live juga mengirim ref 241/242 untuk dua jerigen ini.
- [ ] **Sales** — semua sales aktif punya `external_ref_id` = id sales PMO (blok 7). SQL sinkron sales: `Downloads/sync_sales_pmo_ke_ipm.sql` (sesuaikan untuk live).
- [ ] **Uji 1 transaksi** dari PMO (pembayaran + retur jerigen) dan cek log di Integrasi > Log API: semua 2xx.

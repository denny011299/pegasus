-- Cek master IPM yang dipakai integrasi PMO. Hanya SELECT, aman di live.
-- Tiap blok idealnya 0 baris; kalau ada isi, perbaiki sebelum PMO mulai kirim data.

-- 1. Produk aktif tanpa ref PMO (retur/SO dari PMO dicocokkan lewat SKU + ref_product_id).
SELECT pv.product_variant_id, pv.product_variant_sku, pv.product_variant_name
FROM product_variants pv
WHERE pv.status = 1 AND pv.ref_product_id IS NULL
ORDER BY pv.product_variant_sku;

-- 2. SKU produk aktif kembar (beda huruf besar/kecil/spasi dihitung sama).
SELECT UPPER(TRIM(product_variant_sku)) sku, COUNT(*) jumlah, GROUP_CONCAT(product_variant_id) ids
FROM product_variants
WHERE status = 1
GROUP BY UPPER(TRIM(product_variant_sku))
HAVING COUNT(*) > 1;

-- 3. Satuan aktif tanpa ref_unit_id (satuan_id dari PMO = units.ref_unit_id).
SELECT unit_id, unit_name FROM units WHERE status = 1 AND ref_unit_id IS NULL;

-- 4. Armada (pernah dipakai di kas armada) tanpa ref_armada_id / kode kosong.
SELECT c.customer_id, c.customer_code, c.customer_name, c.status
FROM customers c
WHERE c.customer_id IN (SELECT DISTINCT customer_id FROM cash_armadas)
  AND (c.ref_armada_id IS NULL OR c.customer_code IS NULL OR c.customer_code = '');

-- 5. Kode armada kembar.
SELECT customer_code, COUNT(*) jumlah, GROUP_CONCAT(customer_id) ids
FROM customers
WHERE customer_code IS NOT NULL AND customer_code <> ''
GROUP BY customer_code
HAVING COUNT(*) > 1;

-- 6. Jerigen bekas harus tersambung: ref 241 = JRG35KGBKS, ref 242 = JRG25KGBKS.
SELECT s.supplies_id, s.ref_supplies_id, s.supplies_name, sv.supplies_variant_sku, s.status
FROM supplies s
JOIN supplies_variants sv ON sv.supplies_id = s.supplies_id
WHERE sv.supplies_variant_sku IN ('JRG35KGBKS', 'JRG25KGBKS') OR s.ref_supplies_id IN (241, 242);

-- 7. Sales aktif tanpa external_ref_id (staff_id dari PMO = staffs.external_ref_id).
SELECT staff_id, staff_code, staff_name FROM staffs
WHERE role_id = 3 AND status = 1 AND external_ref_id IS NULL;

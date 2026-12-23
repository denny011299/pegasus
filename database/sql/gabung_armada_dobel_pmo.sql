-- Gabung armada dobel: baris yang tersambung PMO (ref_armada_id, kode CUS00xx) dipertahankan,
-- baris buatan API (kode PMO, tanpa ref) dipindah transaksinya lalu dinonaktifkan.
-- Setelah itu kode armada tersambung diganti ke kode PMO supaya API PMO langsung ketemu
-- dan tidak membuat armada baru lagi. Aman diulang.
START TRANSACTION;

DROP TEMPORARY TABLE IF EXISTS tmp_pmo_armada;
CREATE TEMPORARY TABLE tmp_pmo_armada (ref_armada_id BIGINT UNSIGNED PRIMARY KEY, kode VARCHAR(64) NOT NULL);
INSERT INTO tmp_pmo_armada VALUES
    (4221092026193116, 'ABC'),
    (5219092026141343, 'YANTO'),
    (9818022026044148, 'L8533N'),
    (4518022026044429, 'DOUBLEPIR'),
    (1620102026225810, 'ABC123'),
    (3018022026044744, 'DOUBLEAG'),
    (1419102026170109, 'W1289FE'),
    (7318022026044557, 'DOUBLESW');

DROP TEMPORARY TABLE IF EXISTS tmp_armada_pair;
CREATE TEMPORARY TABLE tmp_armada_pair AS
SELECT k.customer_id keep_id, d.customer_id dup_id, m.kode
FROM tmp_pmo_armada m
JOIN customers k ON k.ref_armada_id = m.ref_armada_id
JOIN customers d ON d.customer_code = m.kode COLLATE utf8mb4_unicode_ci
    AND d.customer_id <> k.customer_id AND d.ref_armada_id IS NULL;

UPDATE cash_armadas t JOIN tmp_armada_pair p ON t.customer_id = p.dup_id SET t.customer_id = p.keep_id;
UPDATE cash_gudang_details t JOIN tmp_armada_pair p ON t.customer_id = p.dup_id SET t.customer_id = p.keep_id;
UPDATE customer_product_returns t JOIN tmp_armada_pair p ON t.customer_id = p.dup_id SET t.customer_id = p.keep_id;
UPDATE customer_supply_returns t JOIN tmp_armada_pair p ON t.customer_id = p.dup_id SET t.customer_id = p.keep_id;
UPDATE production_planning_items t JOIN tmp_armada_pair p ON t.armada_customer_id = p.dup_id SET t.armada_customer_id = p.keep_id;
-- so_customer varchar latin1: bandingkan sebagai angka supaya tidak bentrok collation.
UPDATE sales_orders t JOIN tmp_armada_pair p ON t.so_customer REGEXP '^[0-9]+$' AND CAST(t.so_customer AS UNSIGNED) = p.dup_id
SET t.so_customer = p.keep_id;

-- Saldo dijumlah: tiap baris mencatat transaksi IPM yang berbeda.
UPDATE customers k
JOIN tmp_armada_pair p ON k.customer_id = p.keep_id
JOIN customers d ON d.customer_id = p.dup_id
SET k.customer_saldo = k.customer_saldo + d.customer_saldo,
    k.external_api_synced_at = COALESCE(d.external_api_synced_at, k.external_api_synced_at),
    k.updated_at = NOW();

-- customer_code unik: lepas kode dari baris dobel sebelum dipakai baris yang dipertahankan.
UPDATE customers d JOIN tmp_armada_pair p ON d.customer_id = p.dup_id
SET d.customer_code = CONCAT(p.kode, '-DUP', d.customer_id), d.customer_saldo = 0, d.status = 0, d.updated_at = NOW();

UPDATE customers k JOIN tmp_pmo_armada m ON k.ref_armada_id = m.ref_armada_id
SET k.customer_code = m.kode, k.updated_at = NOW()
WHERE k.customer_code <> m.kode COLLATE utf8mb4_unicode_ci
  AND NOT EXISTS (SELECT 1 FROM (SELECT customer_code FROM customers) x WHERE x.customer_code = m.kode COLLATE utf8mb4_unicode_ci);

COMMIT;

SELECT customer_id, customer_code, ref_armada_id, customer_notes nopol, customer_saldo, status
FROM customers
WHERE ref_armada_id IS NOT NULL OR customer_code LIKE '%-DUP%'
ORDER BY customer_notes, status DESC;

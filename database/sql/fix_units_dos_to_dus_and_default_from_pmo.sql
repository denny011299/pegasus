-- =============================================================================
-- FASE 1 (bertahap): Remap satuan legacy DOS/Piece → Dus/Pcs (canonical PMO)
--            + set products.unit_id / variants.unit_id default dari PMO
--
-- CARA PAKAI (setelah download data TERBARU dari server):
--   1. Import dump PMO  → schema `audit_pmo`   (atau ganti nama di bawah)
--   2. Target IPM       → schema yang mau dibenahi (DEV lokal / copy DEV)
--      Disarankan DRY-RUN dulu di copy, baru apply ke DEV.
--   3. Set @ipm / @pmo di bawah, jalankan blok DRY RUN dulu.
--   4. Kalau angka masuk akal: set @apply := 1; jalankan ulang file ini.
--
-- TIDAK menghapus baris units (DOS/Piece tetap ada, status sudah 0).
-- TIDAK clear product_relations di fase ini (itu fase berikutnya).
-- =============================================================================

SET NAMES utf8mb4;

-- >>> CONFIG — sesuaikan setelah import dump baru <<<
SET @ipm   := 'audit_ipm';   -- ganti ke DB IPM target
SET @pmo   := 'audit_pmo';   -- ganti ke DB PMO hasil import
SET @apply := 0;             -- 0 = DRY RUN (SELECT saja), 1 = UPDATE

-- Canonical dari PMO (ref_unit_id), fallback nama
SET @dus_id := (
  SELECT u.unit_id FROM audit_ipm.units u
  WHERE u.status = 1 AND u.ref_unit_id = 9506012026014611
  ORDER BY u.unit_id LIMIT 1
);
SET @pcs_id := (
  SELECT u.unit_id FROM audit_ipm.units u
  WHERE u.status = 1 AND u.ref_unit_id = 9506012026014612
  ORDER BY u.unit_id LIMIT 1
);
-- Legacy tanpa ref (nama lama IPM)
SET @dos_id := (
  SELECT u.unit_id FROM audit_ipm.units u
  WHERE UPPER(TRIM(u.unit_name)) = 'DOS' AND u.ref_unit_id IS NULL
  ORDER BY u.unit_id LIMIT 1
);
SET @piece_id := (
  SELECT u.unit_id FROM audit_ipm.units u
  WHERE UPPER(TRIM(u.unit_name)) = 'PIECE' AND u.ref_unit_id IS NULL
  ORDER BY u.unit_id LIMIT 1
);

SELECT @dos_id AS legacy_dos, @dus_id AS canonical_dus,
       @piece_id AS legacy_piece, @pcs_id AS canonical_pcs,
       @apply AS apply_mode;

-- Guard: tanpa canonical Dus/Pcs, jangan lanjut apply
SELECT IF(@dus_id IS NULL OR @pcs_id IS NULL,
  'ABORT: Dus/Pcs canonical (ref PMO) tidak ketemu di IPM — jalankan sync satuan dulu',
  'OK: canonical units ready') AS guard;

-- =============================================================================
-- A) DRY RUN — berapa baris kena remap DOS→Dus / Piece→Pcs
-- =============================================================================
SELECT 'products.unit_id DOS' AS where_used, COUNT(*) AS n
FROM audit_ipm.products WHERE status=1 AND unit_id = @dos_id
UNION ALL SELECT 'products.unit_id Piece', COUNT(*)
FROM audit_ipm.products WHERE status=1 AND unit_id = @piece_id
UNION ALL SELECT 'variants.unit_id DOS', COUNT(*)
FROM audit_ipm.product_variants WHERE status=1 AND unit_id = @dos_id
UNION ALL SELECT 'variants.unit_id Piece', COUNT(*)
FROM audit_ipm.product_variants WHERE status=1 AND unit_id = @piece_id
UNION ALL SELECT 'product_stocks DOS', COUNT(*)
FROM audit_ipm.product_stocks WHERE unit_id = @dos_id
UNION ALL SELECT 'product_stocks Piece', COUNT(*)
FROM audit_ipm.product_stocks WHERE unit_id = @piece_id
UNION ALL SELECT 'product_relations u1 DOS', COUNT(*)
FROM audit_ipm.product_relations WHERE status=1 AND pr_unit_id_1 = @dos_id
UNION ALL SELECT 'product_relations u2 DOS', COUNT(*)
FROM audit_ipm.product_relations WHERE status=1 AND pr_unit_id_2 = @dos_id
UNION ALL SELECT 'product_relations u1 Piece', COUNT(*)
FROM audit_ipm.product_relations WHERE status=1 AND pr_unit_id_1 = @piece_id
UNION ALL SELECT 'product_relations u2 Piece', COUNT(*)
FROM audit_ipm.product_relations WHERE status=1 AND pr_unit_id_2 = @piece_id
UNION ALL SELECT 'sales_order_details DOS', COUNT(*)
FROM audit_ipm.sales_order_details WHERE unit_id = @dos_id
UNION ALL SELECT 'sales_order_details Piece', COUNT(*)
FROM audit_ipm.sales_order_details WHERE unit_id = @piece_id;

-- Stok yang akan tabrakan kalau DOS diganti Dus (sama variant sudah punya baris Dus)
SELECT ps_old.product_variant_id, ps_old.warehouse_id,
       ps_old.ps_stock AS stock_dos, ps_new.ps_stock AS stock_dus_already
FROM audit_ipm.product_stocks ps_old
JOIN audit_ipm.product_stocks ps_new
  ON ps_new.product_variant_id = ps_old.product_variant_id
 AND ps_new.warehouse_id = ps_old.warehouse_id
 AND ps_new.unit_id = @dus_id
WHERE ps_old.unit_id = @dos_id
LIMIT 30;

-- Default unit vs PMO (preview)
SELECT p.kode, LEFT(p.title, 40) AS title, pu.title AS pmo_unit,
       i.product_id, i.unit_id AS ipm_now, um.unit_id AS ipm_should
FROM audit_pmo.oms_product p
JOIN audit_pmo.oms_product_unit pu ON pu.id = p.id_product_unit
JOIN audit_ipm.products i
  ON i.ref_product_id = CAST(p.id AS UNSIGNED) AND i.status = 1
JOIN audit_ipm.units um
  ON um.ref_unit_id = CAST(p.id_product_unit AS UNSIGNED) AND um.status = 1
WHERE p.published = 'active' AND i.unit_id <> um.unit_id
LIMIT 40;

SELECT COUNT(*) AS products_needing_default_from_pmo
FROM audit_pmo.oms_product p
JOIN audit_ipm.products i
  ON i.ref_product_id = CAST(p.id AS UNSIGNED) AND i.status = 1
JOIN audit_ipm.units um
  ON um.ref_unit_id = CAST(p.id_product_unit AS UNSIGNED) AND um.status = 1
WHERE p.published = 'active' AND i.unit_id <> um.unit_id;

-- =============================================================================
-- B) APPLY — hanya jalan jika @apply = 1
-- =============================================================================
-- Cari-ganti schema: audit_ipm → DB IPM target, audit_pmo → DB PMO import.
-- USE diperlukan agar DELETE/UPDATE multi-table tidak error "No database selected".
USE audit_ipm;

-- Stop dini kalau dry-run: sisa file tetap di-parse, tapi semua DML di-gate @apply=1.
-- ---- B1. Merge stok DOS→Dus bila sudah ada baris Dus (hindari unique collision)
UPDATE audit_ipm.product_stocks ps_new
JOIN audit_ipm.product_stocks ps_old
  ON ps_old.product_variant_id = ps_new.product_variant_id
 AND COALESCE(ps_old.warehouse_id,0) = COALESCE(ps_new.warehouse_id,0)
 AND ps_old.unit_id = @dos_id
SET ps_new.ps_stock = ps_new.ps_stock + ps_old.ps_stock
WHERE @apply = 1 AND @dos_id IS NOT NULL AND @dus_id IS NOT NULL
  AND ps_new.unit_id = @dus_id;

DELETE ps_old FROM audit_ipm.product_stocks ps_old
INNER JOIN audit_ipm.product_stocks ps_new
  ON ps_new.product_variant_id = ps_old.product_variant_id
 AND COALESCE(ps_new.warehouse_id,0) = COALESCE(ps_old.warehouse_id,0)
 AND ps_new.unit_id = @dus_id
WHERE @apply = 1 AND @dos_id IS NOT NULL AND @dus_id IS NOT NULL
  AND ps_old.unit_id = @dos_id;

-- Piece→Pcs merge stok
UPDATE audit_ipm.product_stocks ps_new
JOIN audit_ipm.product_stocks ps_old
  ON ps_old.product_variant_id = ps_new.product_variant_id
 AND COALESCE(ps_old.warehouse_id,0) = COALESCE(ps_new.warehouse_id,0)
 AND ps_old.unit_id = @piece_id
SET ps_new.ps_stock = ps_new.ps_stock + ps_old.ps_stock
WHERE @apply = 1 AND @piece_id IS NOT NULL AND @pcs_id IS NOT NULL
  AND ps_new.unit_id = @pcs_id;

DELETE ps_old FROM audit_ipm.product_stocks ps_old
INNER JOIN audit_ipm.product_stocks ps_new
  ON ps_new.product_variant_id = ps_old.product_variant_id
 AND COALESCE(ps_new.warehouse_id,0) = COALESCE(ps_old.warehouse_id,0)
 AND ps_new.unit_id = @pcs_id
WHERE @apply = 1 AND @piece_id IS NOT NULL AND @pcs_id IS NOT NULL
  AND ps_old.unit_id = @piece_id;

-- ---- B2. Remap FK sederhana (DOS→Dus, Piece→Pcs)
UPDATE audit_ipm.product_stocks
SET unit_id = @dus_id
WHERE @apply = 1 AND @dos_id IS NOT NULL AND unit_id = @dos_id;

UPDATE audit_ipm.product_stocks
SET unit_id = @pcs_id
WHERE @apply = 1 AND @piece_id IS NOT NULL AND unit_id = @piece_id;

UPDATE audit_ipm.products
SET unit_id = @dus_id
WHERE @apply = 1 AND @dos_id IS NOT NULL AND unit_id = @dos_id;

UPDATE audit_ipm.products
SET unit_id = @pcs_id
WHERE @apply = 1 AND @piece_id IS NOT NULL AND unit_id = @piece_id;

UPDATE audit_ipm.product_variants
SET unit_id = @dus_id
WHERE @apply = 1 AND @dos_id IS NOT NULL AND unit_id = @dos_id;

UPDATE audit_ipm.product_variants
SET unit_id = @pcs_id
WHERE @apply = 1 AND @piece_id IS NOT NULL AND unit_id = @piece_id;

UPDATE audit_ipm.product_variants
SET retail_unit = @dus_id
WHERE @apply = 1 AND @dos_id IS NOT NULL AND retail_unit = @dos_id;

UPDATE audit_ipm.product_variants
SET retail_unit = @pcs_id
WHERE @apply = 1 AND @piece_id IS NOT NULL AND retail_unit = @piece_id;

UPDATE audit_ipm.product_variants
SET safety_unit_id = @dus_id
WHERE @apply = 1 AND @dos_id IS NOT NULL AND safety_unit_id = @dos_id;

UPDATE audit_ipm.product_variants
SET safety_unit_id = @pcs_id
WHERE @apply = 1 AND @piece_id IS NOT NULL AND safety_unit_id = @piece_id;

UPDATE audit_ipm.product_relations
SET pr_unit_id_1 = @dus_id
WHERE @apply = 1 AND @dos_id IS NOT NULL AND pr_unit_id_1 = @dos_id;

UPDATE audit_ipm.product_relations
SET pr_unit_id_2 = @dus_id
WHERE @apply = 1 AND @dos_id IS NOT NULL AND pr_unit_id_2 = @dos_id;

UPDATE audit_ipm.product_relations
SET pr_unit_id_1 = @pcs_id
WHERE @apply = 1 AND @piece_id IS NOT NULL AND pr_unit_id_1 = @piece_id;

UPDATE audit_ipm.product_relations
SET pr_unit_id_2 = @pcs_id
WHERE @apply = 1 AND @piece_id IS NOT NULL AND pr_unit_id_2 = @piece_id;

-- Dokumen / transaksi (riwayat ikut di-remap supaya konsisten tampilan)
UPDATE audit_ipm.sales_order_details SET unit_id = @dus_id
WHERE @apply = 1 AND @dos_id IS NOT NULL AND unit_id = @dos_id;
UPDATE audit_ipm.sales_order_details SET unit_id = @pcs_id
WHERE @apply = 1 AND @piece_id IS NOT NULL AND unit_id = @piece_id;

UPDATE audit_ipm.purchase_orders_details SET unit_id = @dus_id
WHERE @apply = 1 AND @dos_id IS NOT NULL AND unit_id = @dos_id;
UPDATE audit_ipm.purchase_orders_details SET unit_id = @pcs_id
WHERE @apply = 1 AND @piece_id IS NOT NULL AND unit_id = @piece_id;

UPDATE audit_ipm.production_details SET unit_id = @dus_id
WHERE @apply = 1 AND @dos_id IS NOT NULL AND unit_id = @dos_id;
UPDATE audit_ipm.production_details SET unit_id = @pcs_id
WHERE @apply = 1 AND @piece_id IS NOT NULL AND unit_id = @piece_id;

UPDATE audit_ipm.bom_details SET unit_id = @dus_id
WHERE @apply = 1 AND @dos_id IS NOT NULL AND unit_id = @dos_id;
UPDATE audit_ipm.bom_details SET unit_id = @pcs_id
WHERE @apply = 1 AND @piece_id IS NOT NULL AND unit_id = @piece_id;

UPDATE audit_ipm.boms SET unit_id = @dus_id
WHERE @apply = 1 AND @dos_id IS NOT NULL AND unit_id = @dos_id;
UPDATE audit_ipm.boms SET unit_id = @pcs_id
WHERE @apply = 1 AND @piece_id IS NOT NULL AND unit_id = @piece_id;

UPDATE audit_ipm.stock_transfer_details SET unit_id = @dus_id
WHERE @apply = 1 AND @dos_id IS NOT NULL AND unit_id = @dos_id;
UPDATE audit_ipm.stock_transfer_details SET unit_id = @pcs_id
WHERE @apply = 1 AND @piece_id IS NOT NULL AND unit_id = @piece_id;

UPDATE audit_ipm.stock_transfer_details SET received_unit_id = @dus_id
WHERE @apply = 1 AND @dos_id IS NOT NULL AND received_unit_id = @dos_id;
UPDATE audit_ipm.stock_transfer_details SET received_unit_id = @pcs_id
WHERE @apply = 1 AND @piece_id IS NOT NULL AND received_unit_id = @piece_id;

UPDATE audit_ipm.stock_opname_lines SET unit_id = @dus_id
WHERE @apply = 1 AND @dos_id IS NOT NULL AND unit_id = @dos_id;
UPDATE audit_ipm.stock_opname_lines SET unit_id = @pcs_id
WHERE @apply = 1 AND @piece_id IS NOT NULL AND unit_id = @piece_id;

UPDATE audit_ipm.log_stocks SET unit_id = @dus_id
WHERE @apply = 1 AND @dos_id IS NOT NULL AND unit_id = @dos_id;
UPDATE audit_ipm.log_stocks SET unit_id = @pcs_id
WHERE @apply = 1 AND @piece_id IS NOT NULL AND unit_id = @piece_id;

UPDATE audit_ipm.customer_product_return_details SET unit_id = @dus_id
WHERE @apply = 1 AND @dos_id IS NOT NULL AND unit_id = @dos_id;
UPDATE audit_ipm.customer_product_return_details SET unit_id = @pcs_id
WHERE @apply = 1 AND @piece_id IS NOT NULL AND unit_id = @piece_id;

UPDATE audit_ipm.product_issues_details SET unit_id = @dus_id
WHERE @apply = 1 AND @dos_id IS NOT NULL AND unit_id = @dos_id;
UPDATE audit_ipm.product_issues_details SET unit_id = @pcs_id
WHERE @apply = 1 AND @piece_id IS NOT NULL AND unit_id = @piece_id;

-- products.product_unit = JSON array id satuan, mis. ["7","9"] → ["126","127"]
UPDATE audit_ipm.products
SET product_unit = REPLACE(product_unit, CONCAT('"', @dos_id, '"'), CONCAT('"', @dus_id, '"'))
WHERE @apply = 1 AND @dos_id IS NOT NULL AND @dus_id IS NOT NULL
  AND product_unit LIKE CONCAT('%"', @dos_id, '"%');

UPDATE audit_ipm.products
SET product_unit = REPLACE(product_unit, CONCAT('"', @piece_id, '"'), CONCAT('"', @pcs_id, '"'))
WHERE @apply = 1 AND @piece_id IS NOT NULL AND @pcs_id IS NOT NULL
  AND product_unit LIKE CONCAT('%"', @piece_id, '"%');

-- ---- B3. Set default unit produk dari PMO (by ref_product_id)
UPDATE audit_ipm.products i
JOIN audit_pmo.oms_product p
  ON i.ref_product_id = CAST(p.id AS UNSIGNED) AND p.published = 'active'
JOIN audit_ipm.units um
  ON um.ref_unit_id = CAST(p.id_product_unit AS UNSIGNED) AND um.status = 1
SET i.unit_id = um.unit_id,
    i.updated_at = NOW()
WHERE @apply = 1 AND i.status = 1 AND i.unit_id <> um.unit_id;

-- Varian yang SKU-nya = kode PMO: samakan unit_id default
UPDATE audit_ipm.product_variants v
JOIN audit_pmo.oms_product p
  ON CONVERT(UPPER(TRIM(v.product_variant_sku)) USING utf8mb4)
   = CONVERT(UPPER(TRIM(p.kode)) USING utf8mb4)
  AND p.published = 'active'
JOIN audit_ipm.units um
  ON um.ref_unit_id = CAST(p.id_product_unit AS UNSIGNED) AND um.status = 1
SET v.unit_id = um.unit_id,
    v.updated_at = NOW()
WHERE @apply = 1 AND v.status = 1
  AND (v.unit_id IS NULL OR v.unit_id <> um.unit_id);

-- =============================================================================
-- C) Verifikasi setelah apply (atau setelah dry-run: angka mismatch)
-- =============================================================================
SELECT COUNT(*) AS products_still_on_DOS
FROM audit_ipm.products WHERE status=1 AND unit_id = @dos_id;

SELECT COUNT(*) AS products_default_still_mismatch_pmo
FROM audit_pmo.oms_product p
JOIN audit_ipm.products i
  ON i.ref_product_id = CAST(p.id AS UNSIGNED) AND i.status = 1
JOIN audit_ipm.units um
  ON um.ref_unit_id = CAST(p.id_product_unit AS UNSIGNED) AND um.status = 1
WHERE p.published = 'active' AND i.unit_id <> um.unit_id;

SELECT 'DONE fase1 — set @apply=1 untuk menulis; backup DB dulu' AS note;

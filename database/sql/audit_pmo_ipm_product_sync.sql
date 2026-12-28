-- =============================================================================
-- AUDIT: produk/SKU/satuan PMO (oms_*) vs IPM (products / variants / units)
-- Jalankan setelah import dump ke 2 DB scratch, mis. audit_pmo + audit_ipm.
-- Ganti nama schema di bawah jika perlu. TIDAK mengubah data.
-- =============================================================================

-- SET @pmo = 'audit_pmo'; SET @ipm = 'audit_ipm';  -- dokumentasi saja

-- 1) Ringkasan jumlah
SELECT 'PMO active' m, COUNT(*) n FROM audit_pmo.oms_product WHERE published='active'
UNION ALL SELECT 'IPM products active', COUNT(*) FROM audit_ipm.products WHERE status=1
UNION ALL SELECT 'IPM products w/ ref', COUNT(*) FROM audit_ipm.products WHERE status=1 AND ref_product_id IS NOT NULL
UNION ALL SELECT 'IPM variants active', COUNT(*) FROM audit_ipm.product_variants WHERE status=1;

-- 2) Match produk by ref_product_id = CAST(oms_product.id AS UNSIGNED)
SELECT
  SUM(i.product_id IS NOT NULL) AS matched_by_ref,
  SUM(i.product_id IS NULL) AS pmo_missing_by_ref
FROM audit_pmo.oms_product p
LEFT JOIN audit_ipm.products i
  ON i.ref_product_id = CAST(p.id AS UNSIGNED) AND i.status = 1
WHERE p.published = 'active';

-- 3) Match SKU: UPPER(TRIM(kode)) = UPPER(TRIM(product_variant_sku))
SELECT
  SUM(v.product_variant_id IS NOT NULL) AS matched_by_sku,
  SUM(v.product_variant_id IS NULL) AS pmo_sku_missing_in_ipm
FROM audit_pmo.oms_product p
LEFT JOIN audit_ipm.product_variants v
  ON CONVERT(UPPER(TRIM(v.product_variant_sku)) USING utf8mb4)
   = CONVERT(UPPER(TRIM(p.kode)) USING utf8mb4)
  AND v.status = 1
WHERE p.published = 'active' AND TRIM(IFNULL(p.kode,'')) <> '';

-- 4) Double SKU di IPM
SELECT UPPER(TRIM(product_variant_sku)) sku, COUNT(*) c,
       GROUP_CONCAT(product_variant_id) variant_ids,
       GROUP_CONCAT(product_id) product_ids
FROM audit_ipm.product_variants
WHERE status = 1 AND TRIM(IFNULL(product_variant_sku,'')) <> ''
GROUP BY UPPER(TRIM(product_variant_sku))
HAVING c > 1;

-- 5) Map satuan PMO → IPM (ref_unit_id)
SELECT pu.id pmo_unit_id, pu.title pmo_unit,
       u.unit_id, u.unit_name, u.ref_unit_id, u.status
FROM audit_pmo.oms_product_unit pu
LEFT JOIN audit_ipm.units u
  ON u.ref_unit_id = CAST(pu.id AS UNSIGNED)
ORDER BY pu.title;

-- 6) Default unit produk beda dari PMO id_product_unit
SELECT p.kode, p.title, pu.title AS pmo_unit, u.unit_name AS ipm_unit_now, um.unit_name AS ipm_should
FROM audit_pmo.oms_product p
JOIN audit_pmo.oms_product_unit pu ON pu.id = p.id_product_unit
JOIN audit_ipm.products i ON i.ref_product_id = CAST(p.id AS UNSIGNED) AND i.status = 1
LEFT JOIN audit_ipm.units u ON u.unit_id = i.unit_id
LEFT JOIN audit_ipm.units um ON um.ref_unit_id = CAST(p.id_product_unit AS UNSIGNED) AND um.status = 1
WHERE p.published = 'active'
  AND (um.unit_id IS NULL OR i.unit_id <> um.unit_id);

-- 7) Legacy unit masih kepakai (tanpa ref / status 0) — contoh DOS=7, Piece=9
SELECT 'products' src, p.unit_id, u.unit_name, u.ref_unit_id, u.status, COUNT(*) c
FROM audit_ipm.products p
LEFT JOIN audit_ipm.units u ON u.unit_id = p.unit_id
WHERE p.status = 1
GROUP BY p.unit_id, u.unit_name, u.ref_unit_id, u.status
ORDER BY c DESC;

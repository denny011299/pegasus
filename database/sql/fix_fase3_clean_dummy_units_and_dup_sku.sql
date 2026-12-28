-- =============================================================================
-- FASE 3 (clone ipm_unit_fix):
--  1) Hapus stok phantom di satuan sampah (dummy/gelasin/satuann/...)
--  2) Soft-delete satuan sampah yang TIDAK dipakai produk/varian/BOM/resep
--  3) Soft-delete double SKU (pertahankan yang punya stok)
--  4) Relink ref_product_id HANYA jika product.ref NULL + tepat 1 varian aktif
--     yang SKU-nya match 1 produk PMO (aman, tidak rusak hierarki multi-varian)
--
-- GUARD: jumlah boms / bom_details tidak boleh berubah.
-- =============================================================================

SET NAMES utf8mb4;
SET @apply := 1;
USE ipm_unit_fix;

SET @bom_before := (SELECT COUNT(*) FROM ipm_unit_fix.boms);
SET @bom_det_before := (SELECT COUNT(*) FROM ipm_unit_fix.bom_details);
SELECT @bom_before AS bom_before, @bom_det_before AS bom_det_before;

-- Satuan kandidat nonaktif (tidak boleh dipakai di boms / bom_details)
SET @junk_ids := '25,26,118,120,121,122,128,129'; -- Sak,RIM,satuann,dummy,gelasin,SATUANBARU,Lusinan,Satuann

SELECT u.unit_id, u.unit_name,
  SUM(CASE WHEN b.bom_id IS NOT NULL THEN 1 ELSE 0 END) AS used_in_boms,
  SUM(CASE WHEN d.bom_detail_id IS NOT NULL THEN 1 ELSE 0 END) AS used_in_bom_details
FROM ipm_unit_fix.units u
LEFT JOIN ipm_unit_fix.boms b ON b.unit_id = u.unit_id
LEFT JOIN ipm_unit_fix.bom_details d ON d.unit_id = u.unit_id
WHERE FIND_IN_SET(u.unit_id, @junk_ids)
GROUP BY u.unit_id, u.unit_name;

-- Abort soft-check: jika junk terpakai di resep, jangan nonaktifkan unit itu
SELECT IF(
  EXISTS (
    SELECT 1 FROM ipm_unit_fix.boms WHERE FIND_IN_SET(unit_id, @junk_ids)
    UNION ALL
    SELECT 1 FROM ipm_unit_fix.bom_details WHERE FIND_IN_SET(unit_id, @junk_ids)
  ),
  'ABORT: satuan sampah masih dipakai BOM/resep',
  'OK: satuan sampah tidak dipakai resep'
) AS resep_guard;

-- ---- 1) Hapus stok phantom di satuan sampah (Dus/Pcs sudah punya qty yang sama)
DELETE FROM ipm_unit_fix.product_stocks
WHERE @apply = 1 AND FIND_IN_SET(unit_id, @junk_ids);

-- ---- 2) Soft-delete satuan sampah (hanya yang tidak dipakai produk/varian/BOM)
UPDATE ipm_unit_fix.units u
SET u.status = 0, u.updated_at = NOW()
WHERE @apply = 1
  AND FIND_IN_SET(u.unit_id, @junk_ids)
  AND u.status = 1
  AND NOT EXISTS (SELECT 1 FROM ipm_unit_fix.products p WHERE p.status=1 AND p.unit_id=u.unit_id)
  AND NOT EXISTS (SELECT 1 FROM ipm_unit_fix.product_variants v WHERE v.status=1 AND (v.unit_id=u.unit_id OR v.retail_unit=u.unit_id OR v.safety_unit_id=u.unit_id))
  AND NOT EXISTS (SELECT 1 FROM ipm_unit_fix.boms b WHERE b.unit_id=u.unit_id)
  AND NOT EXISTS (SELECT 1 FROM ipm_unit_fix.bom_details d WHERE d.unit_id=u.unit_id)
  AND NOT EXISTS (SELECT 1 FROM ipm_unit_fix.product_relations r WHERE r.status=1 AND (r.pr_unit_id_1=u.unit_id OR r.pr_unit_id_2=u.unit_id));

-- ---- 3) Double SKU: nonaktifkan loser (stok lebih kecil; tie → id lebih besar)
DROP TEMPORARY TABLE IF EXISTS tmp_dup_sku_keys;
CREATE TEMPORARY TABLE tmp_dup_sku_keys AS
SELECT UPPER(TRIM(v2.product_variant_sku)) AS sku_key
FROM ipm_unit_fix.product_variants v2
WHERE v2.status = 1 AND TRIM(IFNULL(v2.product_variant_sku,'')) <> ''
GROUP BY UPPER(TRIM(v2.product_variant_sku))
HAVING COUNT(*) > 1;

DROP TEMPORARY TABLE IF EXISTS tmp_dup_sku_losers;
CREATE TEMPORARY TABLE tmp_dup_sku_losers AS
SELECT x.product_variant_id AS loser_id
FROM (
  SELECT v.product_variant_id,
         ROW_NUMBER() OVER (
           PARTITION BY UPPER(TRIM(v.product_variant_sku))
           ORDER BY COALESCE((
             SELECT SUM(s.ps_stock) FROM ipm_unit_fix.product_stocks s
             WHERE s.product_variant_id = v.product_variant_id
           ), 0) DESC,
           v.product_variant_id ASC
         ) AS rn
  FROM ipm_unit_fix.product_variants v
  JOIN tmp_dup_sku_keys k
    ON k.sku_key = UPPER(TRIM(v.product_variant_sku))
  WHERE v.status = 1
) x
WHERE x.rn > 1;

UPDATE ipm_unit_fix.product_variants v
JOIN tmp_dup_sku_losers d ON d.loser_id = v.product_variant_id
SET v.status = 0,
    v.product_variant_sku = CONCAT(v.product_variant_sku, '__DUP', v.product_variant_id),
    v.updated_at = NOW()
WHERE @apply = 1;

-- ---- 4) Relink ref hanya kasus aman: ref NULL + 1 varian aktif + 1 match PMO
UPDATE ipm_unit_fix.products i
JOIN (
  SELECT i2.product_id, CAST(p.id AS UNSIGNED) AS pmo_ref
  FROM ipm_unit_fix.products i2
  JOIN ipm_unit_fix.product_variants v ON v.product_id = i2.product_id AND v.status = 1
  JOIN audit_pmo.oms_product p
    ON CONVERT(UPPER(TRIM(v.product_variant_sku)) USING utf8mb4)
     = CONVERT(UPPER(TRIM(p.kode)) USING utf8mb4)
    AND p.published = 'active'
  WHERE i2.status = 1 AND i2.ref_product_id IS NULL
  GROUP BY i2.product_id, CAST(p.id AS UNSIGNED)
  HAVING COUNT(DISTINCT v.product_variant_id) = 1
     AND (
       SELECT COUNT(*) FROM ipm_unit_fix.product_variants vx
       WHERE vx.product_id = i2.product_id AND vx.status = 1
     ) = 1
) x ON x.product_id = i.product_id
SET i.ref_product_id = x.pmo_ref, i.updated_at = NOW()
WHERE @apply = 1 AND i.ref_product_id IS NULL;

-- ---- Verifikasi
SELECT COUNT(*) AS units_active_now FROM ipm_unit_fix.units WHERE status = 1;
SELECT unit_id, unit_name, ref_unit_id FROM ipm_unit_fix.units WHERE status = 1 ORDER BY unit_id;

SELECT UPPER(TRIM(product_variant_sku)) sku, COUNT(*) c
FROM ipm_unit_fix.product_variants WHERE status=1 AND TRIM(IFNULL(product_variant_sku,''))<>''
GROUP BY UPPER(TRIM(product_variant_sku)) HAVING c>1;

SELECT COUNT(*) AS bom_after FROM ipm_unit_fix.boms;
SELECT COUNT(*) AS bom_det_after FROM ipm_unit_fix.bom_details;

SELECT IF(
  (SELECT COUNT(*) FROM ipm_unit_fix.boms) = @bom_before
  AND (SELECT COUNT(*) FROM ipm_unit_fix.bom_details) = @bom_det_before,
  'OK: resep/BOM tidak berubah',
  'FAIL: jumlah BOM berubah — rollback dari backup!'
) AS resep_check;

SELECT 'DONE fase3' AS note;

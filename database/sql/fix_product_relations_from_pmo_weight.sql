-- =============================================================================
-- FASE 2: Clear product_relations (varian yang ada di PMO) + rebuild dari
--         oms_product_weight (rasio berat antar satuan).
--
-- Rumus: untuk tiap SKU PMO yang punya ≥2 baris weight:
--   1 × unit_A = (berat_A / berat_B) × unit_B
--   unit_A = satuan default PMO (id_product_unit) bila ada weight-nya,
--            else satuan dengan berat terbesar.
--   Hanya insert jika rasio bilangan bulat ≥ 1.
--
-- Target schema: ipm_unit_fix (+ audit_pmo). Ganti nama bila perlu.
-- SET @apply := 0 untuk dry-run preview; 1 untuk tulis.
-- =============================================================================

SET NAMES utf8mb4;
SET @apply := 1;

USE ipm_unit_fix;

-- Preview: berapa relasi lama kena clear (varian SKU ketemu di PMO)
SELECT COUNT(*) AS relations_to_clear
FROM ipm_unit_fix.product_relations pr
JOIN ipm_unit_fix.product_variants v ON v.product_variant_id = pr.product_variant_id AND v.status = 1
JOIN audit_pmo.oms_product p
  ON CONVERT(UPPER(TRIM(v.product_variant_sku)) USING utf8mb4)
   = CONVERT(UPPER(TRIM(p.kode)) USING utf8mb4)
  AND p.published = 'active'
WHERE pr.status = 1;

-- Preview: kandidat rebuild (rasio bulat)
SELECT p.kode, ua.title AS unit_a, wa.berat AS berat_a, ub.title AS unit_b, wb.berat AS berat_b,
       (wa.berat DIV wb.berat) AS ratio_a_to_b
FROM audit_pmo.oms_product p
JOIN audit_pmo.oms_product_weight wa ON wa.id_product = p.id AND wa.id_product_unit = p.id_product_unit
JOIN audit_pmo.oms_product_unit ua ON ua.id = wa.id_product_unit
JOIN audit_pmo.oms_product_weight wb ON wb.id_product = p.id AND wb.id_product_unit <> p.id_product_unit
JOIN audit_pmo.oms_product_unit ub ON ub.id = wb.id_product_unit
WHERE p.published = 'active'
  AND wb.berat > 0
  AND wa.berat % wb.berat = 0
  AND (wa.berat DIV wb.berat) >= 1
LIMIT 25;

SELECT COUNT(*) AS rebuild_pairs_expected
FROM audit_pmo.oms_product p
JOIN audit_pmo.oms_product_weight wa ON wa.id_product = p.id AND wa.id_product_unit = p.id_product_unit
JOIN audit_pmo.oms_product_weight wb ON wb.id_product = p.id AND wb.id_product_unit <> p.id_product_unit
JOIN ipm_unit_fix.product_variants v
  ON CONVERT(UPPER(TRIM(v.product_variant_sku)) USING utf8mb4)
   = CONVERT(UPPER(TRIM(p.kode)) USING utf8mb4) AND v.status = 1
JOIN ipm_unit_fix.units u_a ON u_a.ref_unit_id = CAST(p.id_product_unit AS UNSIGNED) AND u_a.status = 1
JOIN ipm_unit_fix.units u_b ON u_b.ref_unit_id = CAST(wb.id_product_unit AS UNSIGNED) AND u_b.status = 1
WHERE p.published = 'active'
  AND wb.berat > 0
  AND wa.berat % wb.berat = 0
  AND (wa.berat DIV wb.berat) >= 1;

-- ---- APPLY: soft-delete relations lama untuk varian PMO
UPDATE ipm_unit_fix.product_relations pr
JOIN ipm_unit_fix.product_variants v ON v.product_variant_id = pr.product_variant_id AND v.status = 1
JOIN audit_pmo.oms_product p
  ON CONVERT(UPPER(TRIM(v.product_variant_sku)) USING utf8mb4)
   = CONVERT(UPPER(TRIM(p.kode)) USING utf8mb4)
  AND p.published = 'active'
SET pr.status = 0, pr.updated_at = NOW()
WHERE @apply = 1 AND pr.status = 1;

-- ---- APPLY: insert relations baru dari rasio berat
INSERT INTO ipm_unit_fix.product_relations (
  product_variant_id, pr_unit_id_1, pr_unit_value_1, pr_unit_id_2, pr_unit_value_2,
  pr_default, status, created_at, updated_at, created_by
)
SELECT
  v.product_variant_id,
  u_a.unit_id,
  1,
  u_b.unit_id,
  (wa.berat DIV wb.berat),
  0,
  1,
  NOW(),
  NOW(),
  NULL
FROM audit_pmo.oms_product p
JOIN audit_pmo.oms_product_weight wa
  ON wa.id_product = p.id AND wa.id_product_unit = p.id_product_unit
JOIN audit_pmo.oms_product_weight wb
  ON wb.id_product = p.id AND wb.id_product_unit <> p.id_product_unit
JOIN ipm_unit_fix.product_variants v
  ON CONVERT(UPPER(TRIM(v.product_variant_sku)) USING utf8mb4)
   = CONVERT(UPPER(TRIM(p.kode)) USING utf8mb4) AND v.status = 1
JOIN ipm_unit_fix.units u_a
  ON u_a.ref_unit_id = CAST(p.id_product_unit AS UNSIGNED) AND u_a.status = 1
JOIN ipm_unit_fix.units u_b
  ON u_b.ref_unit_id = CAST(wb.id_product_unit AS UNSIGNED) AND u_b.status = 1
WHERE @apply = 1
  AND p.published = 'active'
  AND wb.berat > 0
  AND wa.berat % wb.berat = 0
  AND (wa.berat DIV wb.berat) >= 1
  -- jangan dobel kalau sudah ada aktif dengan pasangan unit sama
  AND NOT EXISTS (
    SELECT 1 FROM ipm_unit_fix.product_relations x
    WHERE x.product_variant_id = v.product_variant_id
      AND x.status = 1
      AND x.pr_unit_id_1 = u_a.unit_id
      AND x.pr_unit_id_2 = u_b.unit_id
  );

-- Verifikasi
SELECT COUNT(*) AS relations_active_now FROM ipm_unit_fix.product_relations WHERE status = 1;
SELECT COUNT(*) AS relations_soft_deleted FROM ipm_unit_fix.product_relations WHERE status = 0;

SELECT v.product_variant_sku, u1.unit_name, pr.pr_unit_value_1, u2.unit_name, pr.pr_unit_value_2
FROM ipm_unit_fix.product_relations pr
JOIN ipm_unit_fix.product_variants v ON v.product_variant_id = pr.product_variant_id
JOIN ipm_unit_fix.units u1 ON u1.unit_id = pr.pr_unit_id_1
JOIN ipm_unit_fix.units u2 ON u2.unit_id = pr.pr_unit_id_2
WHERE pr.status = 1
ORDER BY pr.pr_id DESC
LIMIT 15;

SELECT 'DONE fase2 — relations rebuilt from PMO weight ratios' AS note;

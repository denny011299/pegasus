-- Retur jerigen bekas dari PMO dikirim sebagai bahan (type 1):
--   ref_id 241 = JERIGEN 35 KG / 30 LITER BEKAS (SKU JRG35KGBKS)
--   ref_id 242 = JERIGEN 25 KG / 20 LITER BEKAS (SKU JRG25KGBKS)
-- Dicocokkan lewat SKU varian supaya benar walau supplies_id di live beda. Aman diulang.
START TRANSACTION;

-- ref_supplies_id unik: lepas dulu dari bahan lain yang salah memegangnya.
UPDATE supplies s
LEFT JOIN supplies_variants sv ON sv.supplies_id = s.supplies_id AND sv.status = 1
    AND sv.supplies_variant_sku = CASE s.ref_supplies_id WHEN 241 THEN 'JRG35KGBKS' WHEN 242 THEN 'JRG25KGBKS' END
SET s.ref_supplies_id = NULL, s.updated_at = NOW()
WHERE s.ref_supplies_id IN (241, 242) AND sv.supplies_variant_id IS NULL;

UPDATE supplies s
JOIN supplies_variants sv ON sv.supplies_id = s.supplies_id AND sv.status = 1
SET s.ref_supplies_id = CASE sv.supplies_variant_sku WHEN 'JRG35KGBKS' THEN 241 WHEN 'JRG25KGBKS' THEN 242 END,
    s.updated_at = NOW()
WHERE sv.supplies_variant_sku IN ('JRG35KGBKS', 'JRG25KGBKS')
  AND s.status = 1
  AND (s.ref_supplies_id IS NULL OR s.ref_supplies_id NOT IN (241, 242));

COMMIT;

-- Hasil yang benar: 2 baris, ref 241 = JRG35KGBKS, ref 242 = JRG25KGBKS.
SELECT s.supplies_id, s.ref_supplies_id, s.supplies_name, sv.supplies_variant_sku, s.status
FROM supplies s
JOIN supplies_variants sv ON sv.supplies_id = s.supplies_id
WHERE sv.supplies_variant_sku IN ('JRG35KGBKS', 'JRG25KGBKS') OR s.ref_supplies_id IN (241, 242);

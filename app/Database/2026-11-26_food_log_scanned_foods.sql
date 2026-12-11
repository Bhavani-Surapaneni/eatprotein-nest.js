-- Food scanner: foods that are not in the catalogue can be logged.
--   * product_id becomes NULL for them (an Open Food Facts product, or a photo estimate).
--   * source says where an entry came from; source_ref keeps the barcode.
-- Every row already stores its own macro snapshot, so no other table needs it.
-- Existing rows keep product_id and get source = 'CATALOGUE'.
-- Safe to run again: steps already applied are skipped. Run it BEFORE deploying the code.

SET @has_source := (SELECT COUNT(*) FROM information_schema.COLUMNS
  WHERE TABLE_SCHEMA = DATABASE() AND TABLE_NAME = 'nutrition_food_log' AND COLUMN_NAME = 'source');
SET @sql := IF(@has_source = 0,
  'ALTER TABLE nutrition_food_log
     MODIFY COLUMN product_id INT NULL,
     ADD COLUMN source VARCHAR(16) NOT NULL DEFAULT ''CATALOGUE'' AFTER price_id,
     ADD COLUMN source_ref VARCHAR(64) NULL AFTER source',
  'SELECT ''nutrition_food_log.source already exists'' AS skipped');
PREPARE stmt FROM @sql;
EXECUTE stmt;
DEALLOCATE PREPARE stmt;

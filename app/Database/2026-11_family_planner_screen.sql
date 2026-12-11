-- Family Protein Planner screen: member photos and the "Recommended Protein Packs" row.
-- Run after 2026-11_family_self.sql. Safe to run again: steps already applied are skipped.

-- Photo the user uploads for a family member (path under api/writable/uploads/family/).
SET @has_photo := (SELECT COUNT(*) FROM information_schema.COLUMNS
  WHERE TABLE_SCHEMA = DATABASE() AND TABLE_NAME = 'nutrition_family_member' AND COLUMN_NAME = 'photo_path');
SET @sql := IF(@has_photo = 0,
  'ALTER TABLE nutrition_family_member ADD COLUMN photo_path VARCHAR(500) DEFAULT NULL AFTER relation',
  'SELECT ''photo_path already exists'' AS skipped');
PREPARE stmt FROM @sql;
EXECUTE stmt;
DEALLOCATE PREPARE stmt;

-- Packs shown on the planner, picked by an admin (PUT /nutrition/admin/family-packs).
-- product_id is a product in product_nutrition; price_id (product_price.id) is the
-- pack size "Add to Cart" adds; without it the cheapest active price is used.
CREATE TABLE IF NOT EXISTS nutrition_family_pack (
  id          INT(11) NOT NULL AUTO_INCREMENT,
  product_id  INT(11) NOT NULL,
  price_id    INT(11) DEFAULT NULL,
  title       VARCHAR(100) DEFAULT NULL,   -- shown instead of the product name, e.g. "Family Whey Pack"
  subtitle    VARCHAR(150) DEFAULT NULL,   -- e.g. "High Quality Whey Protein"
  image_path  VARCHAR(500) DEFAULT NULL,   -- instead of the product image
  badge       VARCHAR(30)  DEFAULT NULL,   -- e.g. "Best Value", "Most Popular", "Kids Choice"
  tags        TEXT         DEFAULT NULL,   -- JSON list, e.g. ["24g Protein/serving", "Family Pack"]
  sort_order  INT(11) NOT NULL DEFAULT 0,
  active      TINYINT(1) NOT NULL DEFAULT 1,
  created_at  DATETIME(3) NOT NULL,
  updated_at  DATETIME(3) NOT NULL,
  PRIMARY KEY (id),
  KEY ix_family_pack_active (active, sort_order)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

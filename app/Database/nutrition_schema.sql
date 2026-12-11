-- ============================================================
-- Nutrition intelligence (ported from the NestJS nutrition service).
--
-- Run once on the API database (phpMyAdmin > SQL, or
-- `mysql < nutrition_schema.sql`). Safe to run again: every statement is
-- IF NOT EXISTS. Existing tables are not touched.
--
-- product_id = product_nutrition.id (the legacy product id; the platform
-- kept the same ids). Timestamps are UTC. user ids are the PHP `user.id`
-- as text (rows imported from the platform keep their identity ids).
-- ============================================================

CREATE TABLE IF NOT EXISTS nutrition_profile (
  id                    INT NOT NULL AUTO_INCREMENT,
  product_id            INT NOT NULL,
  -- Grams the values refer to (100 unless the label says otherwise)
  basis_grams           DOUBLE NOT NULL DEFAULT 100,
  calories              DOUBLE NOT NULL,
  protein               DOUBLE NOT NULL,
  carbs                 DOUBLE NOT NULL,
  fat                   DOUBLE NOT NULL,
  fiber                 DOUBLE NULL,
  sugar                 DOUBLE NULL,
  -- Grams per piece / plate / pack, for products not sold by weight
  serving_grams         DOUBLE NULL,
  -- VEG / EGG / NON_VEG; null = classified from the name
  diet_type             VARCHAR(10) NULL,
  saturated_fat         DOUBLE NULL,
  trans_fat             DOUBLE NULL,
  added_sugar           DOUBLE NULL,
  -- milligrams
  sodium                DOUBLE NULL,
  cholesterol           DOUBLE NULL,
  -- {"iron": 2.7, ...} in the units of Engine/Micronutrients.php
  micronutrients        LONGTEXT NULL,
  ingredients           TEXT NULL,
  -- JSON arrays: ["MILK", ...], ["INS 211", ...]
  allergens             LONGTEXT NOT NULL DEFAULT '[]',
  additives             LONGTEXT NOT NULL DEFAULT '[]',
  nova_group            TINYINT NULL,
  nutri_score_declared  CHAR(1) NULL,
  fruit_veg_legume_pct  DOUBLE NULL,
  is_beverage           TINYINT(1) NOT NULL DEFAULT 0,
  protein_source        VARCHAR(20) NULL,
  pdcaas                DOUBLE NULL,
  food_category         VARCHAR(20) NULL,
  -- LOOSE / FRESH_PREPARED / PACKAGED; null = from the store category
  product_form          VARCHAR(20) NULL,
  barcode               VARCHAR(32) NULL,
  brand_name            VARCHAR(120) NULL,
  source_record_id      INT NULL,
  match_confidence      DOUBLE NULL,
  needs_review          TINYINT(1) NOT NULL DEFAULT 0,
  -- {"protein": {"source": "USDA", "recordId": 12}, ...}
  provenance            LONGTEXT NULL,
  -- MANUAL, LAB_TESTED, PRODUCT_LABEL, OPEN_FOOD_FACTS, USDA, ICMR_NIN,
  -- FATSECRET, COMBO_CONTENTS, LEGACY_IMPORT
  source                VARCHAR(20) NOT NULL DEFAULT 'MANUAL',
  is_verified           TINYINT(1) NOT NULL DEFAULT 0,
  verified_at           DATETIME(3) NULL,
  updated_by            VARCHAR(64) NULL,
  -- APPROVED / REJECTED; null = waiting for a nutrition expert
  review_status         VARCHAR(10) NULL,
  review_note           TEXT NULL,
  reviewed_by           VARCHAR(64) NULL,
  reviewed_by_name      VARCHAR(255) NULL,
  reviewed_at           DATETIME(3) NULL,
  created_at            DATETIME(3) NOT NULL,
  updated_at            DATETIME(3) NOT NULL,
  PRIMARY KEY (id),
  UNIQUE KEY uq_nutrition_profile_product (product_id),
  KEY ix_nutrition_profile_diet (diet_type),
  KEY ix_nutrition_profile_barcode (barcode),
  KEY ix_nutrition_profile_review (review_status)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- Every approve / reject by a nutrition expert, with the values reviewed.
CREATE TABLE IF NOT EXISTS nutrition_review (
  id                INT NOT NULL AUTO_INCREMENT,
  product_id        INT NOT NULL,
  status            VARCHAR(10) NOT NULL,
  note              TEXT NULL,
  source            VARCHAR(20) NOT NULL,
  score             INT NULL,
  grade             VARCHAR(10) NULL,
  reviewed_by       VARCHAR(64) NOT NULL,
  reviewed_by_name  VARCHAR(255) NULL,
  created_at        DATETIME(3) NOT NULL,
  PRIMARY KEY (id),
  KEY ix_nutrition_review_product (product_id, created_at),
  KEY ix_nutrition_review_by (reviewed_by)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- Every product fetched from an external database: the raw response and our
-- mapped label values, kept for reuse and traceability.
CREATE TABLE IF NOT EXISTS nutrition_source_record (
  id            INT NOT NULL AUTO_INCREMENT,
  -- OPEN_FOOD_FACTS / USDA / FATSECRET
  source        VARCHAR(20) NOT NULL,
  -- Barcode (Open Food Facts), FDC id (USDA) or food id (FatSecret)
  external_id   VARCHAR(191) NOT NULL,
  name          VARCHAR(500) NOT NULL,
  brand         VARCHAR(255) NULL,
  data_type     VARCHAR(50) NULL,
  payload       LONGTEXT NOT NULL,
  -- Label values in the shape of the admin form (Sources/LabelValues.php)
  label_values  LONGTEXT NOT NULL,
  fetched_at    DATETIME(3) NOT NULL,
  updated_at    DATETIME(3) NOT NULL,
  PRIMARY KEY (id),
  UNIQUE KEY uq_nutrition_source_record (source, external_id)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- External records that describe a product (merged by Sources/Merge.php).
CREATE TABLE IF NOT EXISTS nutrition_source_link (
  id                INT NOT NULL AUTO_INCREMENT,
  product_id        INT NOT NULL,
  source_record_id  INT NOT NULL,
  -- BARCODE / ADMIN_PICK / NAME_MATCH
  kind              VARCHAR(12) NOT NULL,
  confidence        DOUBLE NOT NULL,
  -- user id, or "auto-fill"
  linked_by         VARCHAR(64) NULL,
  created_at        DATETIME(3) NOT NULL,
  PRIMARY KEY (id),
  UNIQUE KEY uq_nutrition_source_link (product_id, source_record_id),
  KEY ix_nutrition_source_link_product (product_id),
  CONSTRAINT fk_nutrition_source_link_record FOREIGN KEY (source_record_id)
    REFERENCES nutrition_source_record (id) ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- Last automatic lookup per product, so batch runs can resume and skip
-- products tried recently.
CREATE TABLE IF NOT EXISTS nutrition_enrichment (
  product_id        INT NOT NULL,
  -- APPLIED / SUGGESTED / NO_MATCH / ERROR
  status            VARCHAR(10) NOT NULL,
  query             VARCHAR(500) NULL,
  source_record_id  INT NULL,
  confidence        DOUBLE NULL,
  message           VARCHAR(500) NULL,
  attempted_at      DATETIME(3) NOT NULL,
  PRIMARY KEY (product_id),
  KEY ix_nutrition_enrichment_status (status)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- EatProtein Score each time a product's facts change, with the engine input
-- and breakdown, so any grade can be explained and recomputed later.
CREATE TABLE IF NOT EXISTS nutrition_score_history (
  id                 INT NOT NULL AUTO_INCREMENT,
  product_id         INT NOT NULL,
  score_version      VARCHAR(20) NOT NULL,
  score              INT NOT NULL,
  grade              VARCHAR(10) NOT NULL,
  nutri_score        CHAR(1) NULL,
  nova_group         TINYINT NULL,
  updated_by         VARCHAR(64) NULL,
  -- EDIT / AUTO_FILL / RESCORE / COMBO
  reason             VARCHAR(10) NULL,
  confidence         VARCHAR(10) NULL,
  data_completeness  INT NULL,
  food_category      VARCHAR(20) NULL,
  inputs             LONGTEXT NULL,
  breakdown          LONGTEXT NULL,
  created_at         DATETIME(3) NOT NULL,
  PRIMARY KEY (id),
  KEY ix_nutrition_score_history_product (product_id, created_at),
  KEY ix_nutrition_score_history_version (score_version)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- One food a user ate. Macros are snapshotted so later catalog corrections
-- never rewrite a user's history.
CREATE TABLE IF NOT EXISTS nutrition_food_log (
  id            CHAR(36) NOT NULL,
  user_id       VARCHAR(64) NOT NULL,
  -- The user's local (IST) calendar day
  log_date      DATE NOT NULL,
  -- BREAKFAST / LUNCH / SNACKS / DINNER
  meal          VARCHAR(10) NOT NULL,
  -- NULL for a scanned food that is not in the catalogue (see source)
  product_id    INT NULL,
  price_id      INT NULL,
  -- CATALOGUE / OPEN_FOOD_FACTS (barcode not in the catalogue) / PHOTO (meal photo estimate)
  source        VARCHAR(16) NOT NULL DEFAULT 'CATALOGUE',
  -- The barcode for OPEN_FOOD_FACTS entries
  source_ref    VARCHAR(64) NULL,
  product_name  VARCHAR(500) NOT NULL,
  quantity      DOUBLE NOT NULL DEFAULT 1,
  grams         DOUBLE NOT NULL,
  calories      DOUBLE NOT NULL,
  protein       DOUBLE NOT NULL,
  carbs         DOUBLE NOT NULL,
  fat           DOUBLE NOT NULL,
  fiber         DOUBLE NULL,
  created_at    DATETIME(3) NOT NULL,
  updated_at    DATETIME(3) NOT NULL,
  deleted_at    DATETIME(3) NULL,
  PRIMARY KEY (id),
  KEY ix_nutrition_food_log_user_date (user_id, log_date)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- Body profile for personal targets (the legacy `user` table has no height,
-- weight or birth date).
CREATE TABLE IF NOT EXISTS nutrition_user_profile (
  user_id          VARCHAR(64) NOT NULL,
  weight_kg        DOUBLE NULL,
  height_cm        DOUBLE NULL,
  date_of_birth    DATE NULL,
  -- 1 = date_of_birth was estimated from an age the user gave
  dob_estimated    TINYINT(1) NOT NULL DEFAULT 0,
  -- MALE / FEMALE / OTHER / PREFER_NOT_TO_SAY
  gender           VARCHAR(20) NULL,
  -- NONE / PREGNANT / LACTATING / BODYBUILDER (NULL = NONE); sets the protein rate
  life_stage       VARCHAR(12) NULL,
  -- SEDENTARY / LIGHTLY_ACTIVE / MODERATELY_ACTIVE / VERY_ACTIVE / EXTRA_ACTIVE
  activity_level   VARCHAR(20) NULL,
  -- WEIGHT_LOSS / MAINTENANCE / MUSCLE_GAIN
  fitness_goal     VARCHAR(20) NULL,
  -- VEG / EGG / NON_VEG
  food_preference  VARCHAR(10) NULL,
  created_at       DATETIME(3) NOT NULL,
  updated_at       DATETIME(3) NOT NULL,
  PRIMARY KEY (user_id)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- Recipe ideas shown on product screens.
CREATE TABLE IF NOT EXISTS nutrition_recipe (
  id            INT NOT NULL AUTO_INCREMENT,
  name          VARCHAR(200) NOT NULL,
  image_path    VARCHAR(1000) NULL,
  -- Photographer and licence (required for CC BY images)
  image_credit  VARCHAR(300) NULL,
  cook_minutes  INT NOT NULL,
  servings      INT NULL,
  description   TEXT NULL,
  -- JSON arrays of strings, in order
  ingredients   LONGTEXT NOT NULL DEFAULT '[]',
  steps         LONGTEXT NOT NULL DEFAULT '[]',
  is_active     TINYINT(1) NOT NULL DEFAULT 1,
  updated_by    VARCHAR(64) NULL,
  created_at    DATETIME(3) NOT NULL,
  updated_at    DATETIME(3) NOT NULL,
  deleted_at    DATETIME(3) NULL,
  PRIMARY KEY (id)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE IF NOT EXISTS nutrition_recipe_product (
  recipe_id   INT NOT NULL,
  product_id  INT NOT NULL,
  sort_order  INT NOT NULL DEFAULT 0,
  PRIMARY KEY (recipe_id, product_id),
  KEY ix_nutrition_recipe_product_product (product_id),
  CONSTRAINT fk_nutrition_recipe_product_recipe FOREIGN KEY (recipe_id)
    REFERENCES nutrition_recipe (id) ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- Combos and weekly / monthly packs built from catalog products; the pack's
-- nutrition profile (source COMBO_CONTENTS) is summed from its items.
CREATE TABLE IF NOT EXISTS nutrition_combo (
  product_id  INT NOT NULL,
  -- How long one pack lasts and for how many; null = read from the name
  days        INT NULL,
  people      INT NULL,
  -- Why the nutrition could not be calculated; null = up to date
  problem     TEXT NULL,
  updated_by  VARCHAR(64) NULL,
  created_at  DATETIME(3) NOT NULL,
  updated_at  DATETIME(3) NOT NULL,
  PRIMARY KEY (product_id)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- One product in a combo: `quantity` packs (price_id), `quantity` x `grams`,
-- or `quantity` servings when neither is set.
CREATE TABLE IF NOT EXISTS nutrition_combo_item (
  id          INT NOT NULL AUTO_INCREMENT,
  combo_id    INT NOT NULL,
  product_id  INT NOT NULL,
  price_id    INT NULL,
  grams       DOUBLE NULL,
  quantity    DOUBLE NOT NULL DEFAULT 1,
  sort_order  INT NOT NULL DEFAULT 0,
  PRIMARY KEY (id),
  KEY ix_nutrition_combo_item_combo (combo_id),
  KEY ix_nutrition_combo_item_product (product_id),
  CONSTRAINT fk_nutrition_combo_item_combo FOREIGN KEY (combo_id)
    REFERENCES nutrition_combo (product_id) ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- Shop details the legacy product table has no columns for (storefront).
CREATE TABLE IF NOT EXISTS nutrition_product_shop (
  product_id    INT NOT NULL,
  -- Name in the customer's language, e.g. "కందిపప్పు"
  local_name    VARCHAR(255) NULL,
  -- JSON arrays: ["Premium Quality", ...], ["ORGANIC", "LOW_GI", ...]
  quality_tags  LONGTEXT NOT NULL DEFAULT '[]',
  attributes    LONGTEXT NOT NULL DEFAULT '[]',
  -- Merchandising badge, e.g. "Best Seller"
  badge         VARCHAR(60) NULL,
  updated_at    DATETIME(3) NOT NULL,
  PRIMARY KEY (product_id)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- The catalog auto-fill job: one row, advanced a few products per request
-- (GET /nutrition/admin/auto-fill/batch) or by `php spark nutrition:autofill`.
CREATE TABLE IF NOT EXISTS nutrition_autofill_batch (
  id             TINYINT NOT NULL,
  running        TINYINT(1) NOT NULL DEFAULT 0,
  cancel         TINYINT(1) NOT NULL DEFAULT 0,
  -- JSON: [{"id": 12, "name": "..."}] still to do
  todo           LONGTEXT NOT NULL DEFAULT '[]',
  -- JSON: the progress shown to admins
  progress       LONGTEXT NOT NULL DEFAULT '{}',
  -- Set while a request is working on the batch, so two never overlap
  locked_until   DATETIME(3) NULL,
  updated_at     DATETIME(3) NOT NULL,
  PRIMARY KEY (id)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- Nutrition experts approve product nutrition (admins get every permission).
INSERT INTO role (name, status, created_at)
SELECT 'NUTRITION_EXPERT', 'ACTIVE', NOW()
WHERE NOT EXISTS (SELECT 1 FROM role WHERE name = 'NUTRITION_EXPERT');

-- Grade codes were renamed to plain words (PLATINUM -> EXCELLENT, GOLD ->
-- VERY_GOOD, SILVER -> GOOD, BRONZE -> MODERATE, RED -> LIMIT). Converts rows
-- saved before the rename; does nothing on a new database or a second run.
UPDATE nutrition_score_history SET grade = CASE grade
  WHEN 'PLATINUM' THEN 'EXCELLENT' WHEN 'GOLD' THEN 'VERY_GOOD' WHEN 'SILVER' THEN 'GOOD'
  WHEN 'BRONZE' THEN 'MODERATE' WHEN 'RED' THEN 'LIMIT' END
WHERE grade IN ('PLATINUM', 'GOLD', 'SILVER', 'BRONZE', 'RED');
UPDATE nutrition_review SET grade = CASE grade
  WHEN 'PLATINUM' THEN 'EXCELLENT' WHEN 'GOLD' THEN 'VERY_GOOD' WHEN 'SILVER' THEN 'GOOD'
  WHEN 'BRONZE' THEN 'MODERATE' WHEN 'RED' THEN 'LIMIT' END
WHERE grade IN ('PLATINUM', 'GOLD', 'SILVER', 'BRONZE', 'RED');

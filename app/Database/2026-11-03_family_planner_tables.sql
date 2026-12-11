-- Family Protein Planner tables and the food log's member column, which the code
-- uses but no earlier SQL file defines.
--
-- Safe to run again, and safe on a database that already has them: every table is
-- CREATE TABLE IF NOT EXISTS, and every column is added only when missing. Nothing
-- existing is changed or dropped.
--
-- These definitions match `SHOW CREATE TABLE` on the local development database
-- (MariaDB 10.4, 2026-11-03), which already had the tables. Production was not
-- checked: compare there before running; if the tables exist, this file only adds
-- what is missing.
--
-- Order on a NEW database: nutrition_schema.sql, then this file. It already includes
-- every column the 2026-10-30 / 2026-11 files add, so those are not needed there
-- (2026-10-30_life_stage.sql is not re-runnable and would fail).
-- On an EXISTING database: run this file once; it adds only what is missing.

-- One row per person in the user's family; relation SELF is the user, a linked copy
-- of nutrition_user_profile.
CREATE TABLE IF NOT EXISTS nutrition_family_member (
  id                     INT NOT NULL AUTO_INCREMENT,
  -- user.id as text, like every other nutrition table
  user_id                VARCHAR(64) NOT NULL,
  name                   VARCHAR(100) NOT NULL,
  -- SELF / SPOUSE / CHILD / PARENT / SIBLING / OTHER
  relation               VARCHAR(20) NOT NULL,
  -- Under api/writable/uploads/family/, served only by signed links
  photo_path             VARCHAR(500) DEFAULT NULL,
  date_of_birth          DATE NOT NULL,
  -- 1 = estimated from an age the user gave
  dob_estimated          TINYINT(1) NOT NULL DEFAULT 0,
  -- MALE / FEMALE / OTHER / PREFER_NOT_TO_SAY
  gender                 VARCHAR(20) NOT NULL,
  -- NONE / PREGNANT / LACTATING / BODYBUILDER (NULL = NONE)
  life_stage             VARCHAR(12) NULL,
  weight_kg              DOUBLE NULL,
  height_cm              DOUBLE NULL,
  activity_level         VARCHAR(20) NULL,
  -- WEIGHT_LOSS / MAINTENANCE / MUSCLE_GAIN / HEALTHY_GROWTH (display only)
  fitness_goal           VARCHAR(20) NULL,
  food_preference        VARCHAR(10) NULL,
  -- Manual daily protein (g); NULL = the calculator's number
  protein_goal_override  DOUBLE NULL,
  created_at             DATETIME(3) NOT NULL,
  updated_at             DATETIME(3) NOT NULL,
  deleted_at             DATETIME(3) NULL,
  -- One active SELF row per user (as 2026-11_family_self.sql adds)
  self_key               VARCHAR(64) AS (CASE WHEN relation = 'SELF' AND deleted_at IS NULL THEN user_id END) STORED,
  PRIMARY KEY (id),
  UNIQUE KEY ux_family_one_self (self_key),
  KEY ix_nutrition_family_member_user (user_id)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- The manual family protein goal; no row or NULL = the sum of the members.
CREATE TABLE IF NOT EXISTS nutrition_family_setting (
  user_id       VARCHAR(64) NOT NULL,
  protein_goal  DOUBLE NULL,
  created_at    DATETIME(3) NOT NULL,
  updated_at    DATETIME(3) NOT NULL,
  PRIMARY KEY (user_id)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- Columns a database created before these features may lack. Each is added only when missing.

-- The family member the food was logged for; NULL = the user's own food.
SET @missing := (SELECT COUNT(*) = 0 FROM information_schema.COLUMNS
  WHERE TABLE_SCHEMA = DATABASE() AND TABLE_NAME = 'nutrition_food_log' AND COLUMN_NAME = 'member_id');
SET @sql := IF(@missing,
  'ALTER TABLE nutrition_food_log ADD COLUMN member_id INT NULL AFTER user_id, ADD KEY ix_nutrition_food_log_member (user_id, member_id, log_date)',
  'SELECT ''nutrition_food_log.member_id already exists'' AS skipped');
PREPARE stmt FROM @sql; EXECUTE stmt; DEALLOCATE PREPARE stmt;

SET @missing := (SELECT COUNT(*) = 0 FROM information_schema.COLUMNS
  WHERE TABLE_SCHEMA = DATABASE() AND TABLE_NAME = 'nutrition_family_member' AND COLUMN_NAME = 'protein_goal_override');
SET @sql := IF(@missing,
  'ALTER TABLE nutrition_family_member ADD COLUMN protein_goal_override DOUBLE NULL AFTER food_preference',
  'SELECT ''nutrition_family_member.protein_goal_override already exists'' AS skipped');
PREPARE stmt FROM @sql; EXECUTE stmt; DEALLOCATE PREPARE stmt;

SET @missing := (SELECT COUNT(*) = 0 FROM information_schema.COLUMNS
  WHERE TABLE_SCHEMA = DATABASE() AND TABLE_NAME = 'nutrition_family_member' AND COLUMN_NAME = 'photo_path');
SET @sql := IF(@missing,
  'ALTER TABLE nutrition_family_member ADD COLUMN photo_path VARCHAR(500) DEFAULT NULL AFTER relation',
  'SELECT ''nutrition_family_member.photo_path already exists'' AS skipped');
PREPARE stmt FROM @sql; EXECUTE stmt; DEALLOCATE PREPARE stmt;

SET @missing := (SELECT COUNT(*) = 0 FROM information_schema.COLUMNS
  WHERE TABLE_SCHEMA = DATABASE() AND TABLE_NAME = 'nutrition_family_member' AND COLUMN_NAME = 'life_stage');
SET @sql := IF(@missing,
  'ALTER TABLE nutrition_family_member ADD COLUMN life_stage VARCHAR(12) NULL AFTER gender, ADD COLUMN dob_estimated TINYINT(1) NOT NULL DEFAULT 0 AFTER date_of_birth',
  'SELECT ''nutrition_family_member.life_stage already exists'' AS skipped');
PREPARE stmt FROM @sql; EXECUTE stmt; DEALLOCATE PREPARE stmt;

-- The unique SELF key below fails if a user already has two active SELF rows. As in
-- 2026-11_family_self.sql, keep each user's oldest and soft-delete the rest (no-op otherwise).
UPDATE nutrition_family_member m
JOIN (
    SELECT user_id, MIN(id) AS keep_id FROM nutrition_family_member
    WHERE relation = 'SELF' AND deleted_at IS NULL GROUP BY user_id
) k ON k.user_id = m.user_id
SET m.deleted_at = NOW(3)
WHERE m.relation = 'SELF' AND m.deleted_at IS NULL AND m.id <> k.keep_id;

SET @missing := (SELECT COUNT(*) = 0 FROM information_schema.COLUMNS
  WHERE TABLE_SCHEMA = DATABASE() AND TABLE_NAME = 'nutrition_family_member' AND COLUMN_NAME = 'self_key');
SET @sql := IF(@missing,
  'ALTER TABLE nutrition_family_member
     ADD COLUMN self_key VARCHAR(64)
       AS (CASE WHEN relation = ''SELF'' AND deleted_at IS NULL THEN user_id END) STORED,
     ADD UNIQUE KEY ux_family_one_self (self_key)',
  'SELECT ''nutrition_family_member.self_key already exists'' AS skipped');
PREPARE stmt FROM @sql; EXECUTE stmt; DEALLOCATE PREPARE stmt;

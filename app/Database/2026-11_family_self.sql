-- One SELF family member per user (the user's own entry, linked to nutrition_user_profile).
-- Safe to run again: steps already applied are skipped. Existing users with several
-- SELF rows keep the oldest.

UPDATE nutrition_family_member m
JOIN (
    SELECT user_id, MIN(id) AS keep_id FROM nutrition_family_member
    WHERE relation = 'SELF' AND deleted_at IS NULL GROUP BY user_id
) k ON k.user_id = m.user_id
SET m.deleted_at = NOW(3)
WHERE m.relation = 'SELF' AND m.deleted_at IS NULL AND m.id <> k.keep_id;

SET @has_self_key := (SELECT COUNT(*) FROM information_schema.COLUMNS
  WHERE TABLE_SCHEMA = DATABASE() AND TABLE_NAME = 'nutrition_family_member' AND COLUMN_NAME = 'self_key');
SET @sql := IF(@has_self_key = 0,
  'ALTER TABLE nutrition_family_member
     ADD COLUMN self_key VARCHAR(64)
       AS (CASE WHEN relation = ''SELF'' AND deleted_at IS NULL THEN user_id END) STORED,
     ADD UNIQUE KEY ux_family_one_self (self_key)',
  'SELECT ''self_key already exists'' AS skipped');
PREPARE stmt FROM @sql;
EXECUTE stmt;
DEALLOCATE PREPARE stmt;

-- Backfill SELF for users whose profile already has a birth date and gender.
INSERT INTO nutrition_family_member
  (user_id, name, relation, date_of_birth, dob_estimated, gender, life_stage, weight_kg, height_cm,
   activity_level, fitness_goal, food_preference, created_at, updated_at)
SELECT p.user_id, COALESCE(NULLIF(TRIM(u.name), ''), 'Me'), 'SELF', p.date_of_birth, p.dob_estimated, p.gender,
       p.life_stage, p.weight_kg, p.height_cm, p.activity_level, p.fitness_goal, p.food_preference, NOW(3), NOW(3)
FROM nutrition_user_profile p
LEFT JOIN user u ON u.id = p.user_id
WHERE p.date_of_birth IS NOT NULL AND p.gender IS NOT NULL
  AND NOT EXISTS (
    SELECT 1 FROM nutrition_family_member m
    WHERE m.user_id = p.user_id AND m.relation = 'SELF' AND m.deleted_at IS NULL
  );

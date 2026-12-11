-- Stored copy of each member's protein for the day, kept up to date by the API.
-- protein_date says which day the numbers belong to. Safe to run again.
SET @s = (SELECT IF(COUNT(*) = 0,
  'ALTER TABLE nutrition_family_member
     ADD COLUMN total_protein DECIMAL(8,2) NULL,
     ADD COLUMN consumed_protein DECIMAL(8,2) NOT NULL DEFAULT 0,
     ADD COLUMN remaining_protein DECIMAL(8,2) NULL,
     ADD COLUMN protein_date DATE NULL', 'DO 0')
  FROM information_schema.columns WHERE table_schema = DATABASE() AND table_name = 'nutrition_family_member' AND column_name = 'consumed_protein');
PREPARE st FROM @s; EXECUTE st; DEALLOCATE PREPARE st;

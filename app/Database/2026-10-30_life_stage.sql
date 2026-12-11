-- Phase 2 of the protein calculator: life stage + age-only birth dates.
-- Run once on each database (local, UAT, production) before deploying the code.
--
-- life_stage     NONE / PREGNANT / LACTATING / BODYBUILDER (NULL = NONE).
--                Changes the daily protein rate: 1.1 / 1.3 / 1.6 g/kg instead of
--                the age-based DRI value.
-- dob_estimated  1 when the app sent only an age (e.g. "Save to my profile" from
--                the calculator) and date_of_birth was estimated from it.

ALTER TABLE nutrition_user_profile
  ADD COLUMN life_stage    VARCHAR(12) NULL AFTER gender,
  ADD COLUMN dob_estimated TINYINT(1) NOT NULL DEFAULT 0 AFTER date_of_birth;

ALTER TABLE nutrition_family_member
  ADD COLUMN life_stage    VARCHAR(12) NULL AFTER gender,
  ADD COLUMN dob_estimated TINYINT(1) NOT NULL DEFAULT 0 AFTER date_of_birth;

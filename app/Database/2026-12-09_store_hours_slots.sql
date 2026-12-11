-- Store opening hours and per-store delivery time slots for subscriptions.
-- Safe to run again.

-- The shop's timings: its slots must fall inside them. NULL = not set (all slots allowed).
SET @s = (SELECT IF(COUNT(*) = 0, 'ALTER TABLE store ADD COLUMN open_time TIME NULL', 'DO 0')
          FROM information_schema.columns WHERE table_schema = DATABASE() AND table_name = 'store' AND column_name = 'open_time');
PREPARE st FROM @s; EXECUTE st; DEALLOCATE PREPARE st;
SET @s = (SELECT IF(COUNT(*) = 0, 'ALTER TABLE store ADD COLUMN close_time TIME NULL', 'DO 0')
          FROM information_schema.columns WHERE table_schema = DATABASE() AND table_name = 'store' AND column_name = 'close_time');
PREPARE st FROM @s; EXECUTE st; DEALLOCATE PREPARE st;

-- The shopkeeper switches slots on or off. No row = on.
CREATE TABLE IF NOT EXISTS subscription_store_slots (
  store_id   INT NOT NULL,
  slot_id    CHAR(36) NOT NULL,
  is_enabled TINYINT(1) NOT NULL DEFAULT 1,
  updated_at DATETIME(3) NOT NULL,
  PRIMARY KEY (store_id, slot_id)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

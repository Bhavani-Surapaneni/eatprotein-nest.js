-- Store acceptance of subscriptions (run after 2026-11-06_subscription_prepaid_plans.sql).
-- After the customer pays, a subscription waits in PENDING_ACCEPTANCE until the
-- store accepts it (then ACTIVE) or rejects it (then CANCELLED with a full refund).
-- Re-runnable on MySQL 8 and MariaDB 10.4+: every ALTER is guarded by an
-- information_schema check. Existing subscriptions are not changed.

-- subscriptions.status: the new PENDING_ACCEPTANCE state.
SET @s = (SELECT IF(COUNT(*) > 0, 'ALTER TABLE subscriptions DROP CONSTRAINT ck_subscriptions_status', 'DO 0')
          FROM information_schema.table_constraints
          WHERE table_schema = DATABASE() AND table_name = 'subscriptions' AND constraint_name = 'ck_subscriptions_status');
PREPARE st FROM @s; EXECUTE st; DEALLOCATE PREPARE st;
ALTER TABLE subscriptions ADD CONSTRAINT ck_subscriptions_status
  CHECK (status IN ('PENDING_PAYMENT', 'PENDING_ACCEPTANCE', 'ACTIVE', 'PAUSED', 'CANCELLED', 'COMPLETED'));

-- When the store accepted it.
SET @s = (SELECT IF(COUNT(*) = 0, 'ALTER TABLE subscriptions ADD COLUMN accepted_at DATETIME(3) NULL AFTER cancelled_at', 'DO 0')
          FROM information_schema.columns WHERE table_schema = DATABASE() AND table_name = 'subscriptions' AND column_name = 'accepted_at');
PREPARE st FROM @s; EXECUTE st; DEALLOCATE PREPARE st;

-- Who cancelled it: CUSTOMER, STORE (rejected) or SYSTEM (not paid in time). NULL for older rows.
SET @s = (SELECT IF(COUNT(*) = 0, 'ALTER TABLE subscriptions ADD COLUMN cancelled_by VARCHAR(10) NULL AFTER cancel_reason', 'DO 0')
          FROM information_schema.columns WHERE table_schema = DATABASE() AND table_name = 'subscriptions' AND column_name = 'cancelled_by');
PREPARE st FROM @s; EXECUTE st; DEALLOCATE PREPARE st;

-- The store app lists a store's subscriptions by status.
SET @s = (SELECT IF(COUNT(*) = 0, 'ALTER TABLE subscriptions ADD KEY ix_subscriptions_store_status (store_id, status)', 'DO 0')
          FROM information_schema.statistics WHERE table_schema = DATABASE() AND table_name = 'subscriptions' AND index_name = 'ix_subscriptions_store_status');
PREPARE st FROM @s; EXECUTE st; DEALLOCATE PREPARE st;

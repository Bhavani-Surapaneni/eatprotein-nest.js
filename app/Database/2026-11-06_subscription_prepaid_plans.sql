-- Prepaid subscription plans (run after 2026-11-04_subscriptions.sql).
-- A subscription is a plan of N deliveries paid upfront online (Razorpay).
-- Re-runnable on MySQL 8 and MariaDB 10.4+: every ALTER is guarded by an
-- information_schema check, and the new table uses CREATE TABLE IF NOT EXISTS.
-- Existing (COD) subscriptions keep plan_deliveries NULL and work as before.

-- subscriptions.status: wider, and a new PENDING_PAYMENT state.
SET @s = (SELECT IF(COUNT(*) > 0, 'ALTER TABLE subscriptions DROP CONSTRAINT ck_subscriptions_status', 'DO 0')
          FROM information_schema.table_constraints
          WHERE table_schema = DATABASE() AND table_name = 'subscriptions' AND constraint_name = 'ck_subscriptions_status');
PREPARE st FROM @s; EXECUTE st; DEALLOCATE PREPARE st;
ALTER TABLE subscriptions MODIFY status VARCHAR(20) NOT NULL DEFAULT 'ACTIVE';
ALTER TABLE subscriptions ADD CONSTRAINT ck_subscriptions_status CHECK (status IN ('PENDING_PAYMENT', 'ACTIVE', 'PAUSED', 'CANCELLED', 'COMPLETED'));

-- subscriptions.payment_method: ONLINE = the plan was paid upfront.
SET @s = (SELECT IF(COUNT(*) > 0, 'ALTER TABLE subscriptions DROP CONSTRAINT ck_subscriptions_payment', 'DO 0')
          FROM information_schema.table_constraints
          WHERE table_schema = DATABASE() AND table_name = 'subscriptions' AND constraint_name = 'ck_subscriptions_payment');
PREPARE st FROM @s; EXECUTE st; DEALLOCATE PREPARE st;
ALTER TABLE subscriptions ADD CONSTRAINT ck_subscriptions_payment CHECK (payment_method IN ('COD', 'PREPAID', 'ONLINE'));

-- New columns.
SET @s = (SELECT IF(COUNT(*) = 0, 'ALTER TABLE subscriptions ADD COLUMN schedule_type VARCHAR(16) NOT NULL DEFAULT ''SELECTED_DAYS'' AFTER end_date', 'DO 0')
          FROM information_schema.columns WHERE table_schema = DATABASE() AND table_name = 'subscriptions' AND column_name = 'schedule_type');
PREPARE st FROM @s; EXECUTE st; DEALLOCATE PREPARE st;

SET @s = (SELECT IF(COUNT(*) = 0, 'ALTER TABLE subscriptions ADD COLUMN plan_deliveries INT NULL AFTER schedule_type', 'DO 0')
          FROM information_schema.columns WHERE table_schema = DATABASE() AND table_name = 'subscriptions' AND column_name = 'plan_deliveries');
PREPARE st FROM @s; EXECUTE st; DEALLOCATE PREPARE st;

SET @s = (SELECT IF(COUNT(*) = 0, 'ALTER TABLE subscriptions ADD COLUMN price_per_delivery DECIMAL(10,2) NULL AFTER plan_deliveries', 'DO 0')
          FROM information_schema.columns WHERE table_schema = DATABASE() AND table_name = 'subscriptions' AND column_name = 'price_per_delivery');
PREPARE st FROM @s; EXECUTE st; DEALLOCATE PREPARE st;

SET @s = (SELECT IF(COUNT(*) = 0, 'ALTER TABLE subscriptions ADD COLUMN plan_amount DECIMAL(10,2) NULL AFTER price_per_delivery', 'DO 0')
          FROM information_schema.columns WHERE table_schema = DATABASE() AND table_name = 'subscriptions' AND column_name = 'plan_amount');
PREPARE st FROM @s; EXECUTE st; DEALLOCATE PREPARE st;

-- The prices paid for, per pack, frozen at purchase (JSON list of price lines).
SET @s = (SELECT IF(COUNT(*) = 0, 'ALTER TABLE subscriptions ADD COLUMN locked_lines TEXT NULL AFTER plan_amount', 'DO 0')
          FROM information_schema.columns WHERE table_schema = DATABASE() AND table_name = 'subscriptions' AND column_name = 'locked_lines');
PREPARE st FROM @s; EXECUTE st; DEALLOCATE PREPARE st;

SET @s = (SELECT IF(COUNT(*) = 0, 'ALTER TABLE subscriptions ADD CONSTRAINT ck_subscriptions_schedule CHECK (schedule_type IN (''EVERY_DAY'', ''ALTERNATE_DAYS'', ''SELECTED_DAYS''))', 'DO 0')
          FROM information_schema.table_constraints
          WHERE table_schema = DATABASE() AND table_name = 'subscriptions' AND constraint_name = 'ck_subscriptions_schedule');
PREPARE st FROM @s; EXECUTE st; DEALLOCATE PREPARE st;

SET @s = (SELECT IF(COUNT(*) = 0, 'ALTER TABLE subscriptions ADD CONSTRAINT ck_subscriptions_plan CHECK (plan_deliveries IS NULL OR plan_deliveries > 0)', 'DO 0')
          FROM information_schema.table_constraints
          WHERE table_schema = DATABASE() AND table_name = 'subscriptions' AND constraint_name = 'ck_subscriptions_plan');
PREPARE st FROM @s; EXECUTE st; DEALLOCATE PREPARE st;

-- Online payments of subscriptions and their refunds. One PLAN payment per
-- subscription; gateway ids are unique so a payment is never recorded twice.
CREATE TABLE IF NOT EXISTS subscription_payments (
  id CHAR(36) NOT NULL,
  subscription_id CHAR(36) NOT NULL,
  kind VARCHAR(10) NOT NULL DEFAULT 'PLAN',
  gateway VARCHAR(12) NOT NULL DEFAULT 'RAZORPAY',
  gateway_order_id VARCHAR(64) NOT NULL,
  gateway_payment_id VARCHAR(64) NULL,
  amount DECIMAL(10,2) NOT NULL,
  currency CHAR(3) NOT NULL DEFAULT 'INR',
  status VARCHAR(12) NOT NULL DEFAULT 'CREATED',
  refund_due DECIMAL(10,2) NOT NULL DEFAULT 0,
  refunded_amount DECIMAL(10,2) NOT NULL DEFAULT 0,
  refund_status VARCHAR(12) NULL,
  gateway_refund_id VARCHAR(64) NULL,
  refund_attempts INT NOT NULL DEFAULT 0,
  last_error VARCHAR(255) NULL,
  paid_at DATETIME(3) NULL,
  created_at DATETIME(3) NOT NULL,
  updated_at DATETIME(3) NOT NULL,
  PRIMARY KEY (id),
  UNIQUE KEY ux_subscription_payments_order (gateway_order_id),
  UNIQUE KEY ux_subscription_payments_payment (gateway_payment_id),
  KEY ix_subscription_payments_subscription (subscription_id),
  KEY ix_subscription_payments_refund (refund_status),
  CONSTRAINT fk_subscription_payments_subscription FOREIGN KEY (subscription_id) REFERENCES subscriptions (id) ON DELETE CASCADE,
  CONSTRAINT ck_subscription_payments_kind CHECK (kind IN ('PLAN')),
  CONSTRAINT ck_subscription_payments_status CHECK (status IN ('CREATED', 'PAID', 'FAILED')),
  CONSTRAINT ck_subscription_payments_refund CHECK (refund_status IS NULL OR refund_status IN ('PENDING', 'DONE', 'FAILED')),
  CONSTRAINT ck_subscription_payments_amounts CHECK (amount > 0 AND refund_due >= 0 AND refunded_amount >= 0 AND refunded_amount <= amount)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

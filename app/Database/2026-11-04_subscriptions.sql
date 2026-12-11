-- Subscription module: recurring deliveries (milk, eggs, bread...).
-- Re-runnable: every statement is CREATE TABLE IF NOT EXISTS or INSERT IGNORE.
-- Run by hand on each database (local, UAT, production), like the other files here.
--
-- Ids are CHAR(36) UUIDs, like the nutrition tables. References to legacy tables
-- (user, user_address, store, product_nutrition, product_price, user_order) are
-- indexed but have NO foreign key: the legacy code hard-deletes prices and
-- addresses, and a foreign key would make those deletes fail. The service checks
-- those rows instead, and a missing pack or address fails only that delivery.
-- Timestamps (created_at, updated_at) are UTC, like the nutrition layer.

CREATE TABLE IF NOT EXISTS subscription_time_slots (
  id CHAR(36) NOT NULL,
  label VARCHAR(50) NOT NULL,
  start_time TIME NOT NULL,
  end_time TIME NOT NULL,
  is_active TINYINT(1) NOT NULL DEFAULT 1,
  sort_order INT NOT NULL DEFAULT 0,
  created_at DATETIME(3) NOT NULL,
  updated_at DATETIME(3) NOT NULL,
  PRIMARY KEY (id),
  UNIQUE KEY ux_subscription_time_slots_times (start_time, end_time),
  CONSTRAINT ck_subscription_time_slots_order CHECK (end_time > start_time)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE IF NOT EXISTS subscriptions (
  id CHAR(36) NOT NULL,
  user_id INT NOT NULL,
  store_id INT NOT NULL,
  status VARCHAR(12) NOT NULL DEFAULT 'ACTIVE',
  start_date DATE NOT NULL,
  end_date DATE NOT NULL,
  delivery_address_id INT NOT NULL,
  delivery_time_slot_id CHAR(36) NOT NULL,
  payment_method VARCHAR(10) NOT NULL DEFAULT 'COD',
  pause_start DATE NULL,
  pause_end DATE NULL,
  cancel_reason VARCHAR(500) NULL,
  cancelled_at DATETIME(3) NULL,
  created_at DATETIME(3) NOT NULL,
  updated_at DATETIME(3) NOT NULL,
  PRIMARY KEY (id),
  KEY ix_subscriptions_user_status (user_id, status),
  KEY ix_subscriptions_status_end (status, end_date),
  KEY ix_subscriptions_store (store_id),
  CONSTRAINT fk_subscriptions_time_slot FOREIGN KEY (delivery_time_slot_id) REFERENCES subscription_time_slots (id),
  CONSTRAINT ck_subscriptions_status CHECK (status IN ('ACTIVE', 'PAUSED', 'CANCELLED', 'COMPLETED')),
  CONSTRAINT ck_subscriptions_payment CHECK (payment_method IN ('COD', 'PREPAID')),
  CONSTRAINT ck_subscriptions_dates CHECK (end_date >= start_date)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE IF NOT EXISTS subscription_items (
  id CHAR(36) NOT NULL,
  subscription_id CHAR(36) NOT NULL,
  product_id INT NOT NULL,
  price_id INT NOT NULL,
  quantity INT NOT NULL,
  -- Latest price of one pack incl. GST (shown to the customer). Each delivery keeps its own prices.
  price_per_item DECIMAL(10,2) NOT NULL,
  created_at DATETIME(3) NOT NULL,
  updated_at DATETIME(3) NOT NULL,
  PRIMARY KEY (id),
  UNIQUE KEY ux_subscription_items_pack (subscription_id, price_id),
  KEY ix_subscription_items_product (product_id),
  CONSTRAINT fk_subscription_items_subscription FOREIGN KEY (subscription_id) REFERENCES subscriptions (id) ON DELETE CASCADE,
  CONSTRAINT ck_subscription_items_quantity CHECK (quantity > 0)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE IF NOT EXISTS subscription_delivery_days (
  id CHAR(36) NOT NULL,
  subscription_id CHAR(36) NOT NULL,
  day_of_week TINYINT NOT NULL, -- 0 = Sunday ... 6 = Saturday
  PRIMARY KEY (id),
  UNIQUE KEY ux_subscription_delivery_days (subscription_id, day_of_week),
  CONSTRAINT fk_subscription_delivery_days_subscription FOREIGN KEY (subscription_id) REFERENCES subscriptions (id) ON DELETE CASCADE,
  CONSTRAINT ck_subscription_delivery_days_dow CHECK (day_of_week BETWEEN 0 AND 6)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE IF NOT EXISTS subscription_deliveries (
  id CHAR(36) NOT NULL,
  subscription_id CHAR(36) NOT NULL,
  delivery_date DATE NOT NULL,
  status VARCHAR(20) NOT NULL DEFAULT 'SCHEDULED',
  payment_status VARCHAR(12) NOT NULL DEFAULT 'PENDING',
  total_amount DECIMAL(10,2) NOT NULL DEFAULT 0,
  -- The normal order (user_order.id) created for this delivery at the cutoff.
  order_id INT NULL,
  -- Why it was skipped / failed: CUSTOMER, PAUSED, HOLIDAY, PRODUCTS_UNAVAILABLE...
  reason_code VARCHAR(40) NULL,
  reason VARCHAR(500) NULL,
  created_at DATETIME(3) NOT NULL,
  updated_at DATETIME(3) NOT NULL,
  PRIMARY KEY (id),
  UNIQUE KEY ux_subscription_deliveries_date (subscription_id, delivery_date),
  KEY ix_subscription_deliveries_date_status (delivery_date, status),
  KEY ix_subscription_deliveries_order (order_id),
  CONSTRAINT fk_subscription_deliveries_subscription FOREIGN KEY (subscription_id) REFERENCES subscriptions (id) ON DELETE CASCADE,
  CONSTRAINT ck_subscription_deliveries_status CHECK (status IN ('SCHEDULED', 'CONFIRMED', 'OUT_FOR_DELIVERY', 'DELIVERED', 'SKIPPED', 'CANCELLED', 'FAILED')),
  CONSTRAINT ck_subscription_deliveries_payment CHECK (payment_status IN ('PENDING', 'PAID', 'FAILED', 'NOT_REQUIRED', 'REFUNDED'))
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- What one delivery contains, with the prices of that day (history is never rewritten).
CREATE TABLE IF NOT EXISTS subscription_delivery_items (
  id CHAR(36) NOT NULL,
  delivery_id CHAR(36) NOT NULL,
  product_id INT NOT NULL,
  price_id INT NOT NULL,
  product_name VARCHAR(250) NOT NULL,
  pack VARCHAR(100) NOT NULL DEFAULT '',
  quantity INT NOT NULL,
  mrp DECIMAL(10,2) NOT NULL,          -- product_price.price
  unit_price DECIMAL(10,2) NOT NULL,   -- offer price when there is an offer, else price (before GST)
  c_gst DECIMAL(6,2) NOT NULL DEFAULT 0,
  s_gst DECIMAL(6,2) NOT NULL DEFAULT 0,
  line_total DECIMAL(10,2) NOT NULL,   -- quantity x unit price incl. GST
  created_at DATETIME(3) NOT NULL,
  PRIMARY KEY (id),
  UNIQUE KEY ux_subscription_delivery_items_pack (delivery_id, price_id),
  CONSTRAINT fk_subscription_delivery_items_delivery FOREIGN KEY (delivery_id) REFERENCES subscription_deliveries (id) ON DELETE CASCADE,
  CONSTRAINT ck_subscription_delivery_items_quantity CHECK (quantity > 0)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- No deliveries on these dates; store_id 0 = every store.
CREATE TABLE IF NOT EXISTS subscription_holidays (
  id CHAR(36) NOT NULL,
  holiday_date DATE NOT NULL,
  store_id INT NOT NULL DEFAULT 0,
  reason VARCHAR(200) NOT NULL DEFAULT '',
  created_at DATETIME(3) NOT NULL,
  PRIMARY KEY (id),
  UNIQUE KEY ux_subscription_holidays (holiday_date, store_id)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- Starting time slots (fixed ids, so re-running adds nothing). Admins can change them later.
INSERT IGNORE INTO subscription_time_slots (id, label, start_time, end_time, is_active, sort_order, created_at, updated_at) VALUES
  ('5b1f6c1e-6a52-4c39-9d0a-000000000601', '6:00 AM - 7:00 AM', '06:00:00', '07:00:00', 1, 1, UTC_TIMESTAMP(3), UTC_TIMESTAMP(3)),
  ('5b1f6c1e-6a52-4c39-9d0a-000000000702', '7:00 AM - 8:00 AM', '07:00:00', '08:00:00', 1, 2, UTC_TIMESTAMP(3), UTC_TIMESTAMP(3)),
  ('5b1f6c1e-6a52-4c39-9d0a-000000000803', '8:00 AM - 9:00 AM', '08:00:00', '09:00:00', 1, 3, UTC_TIMESTAMP(3), UTC_TIMESTAMP(3)),
  ('5b1f6c1e-6a52-4c39-9d0a-000000001704', '5:00 PM - 6:00 PM', '17:00:00', '18:00:00', 1, 4, UTC_TIMESTAMP(3), UTC_TIMESTAMP(3)),
  ('5b1f6c1e-6a52-4c39-9d0a-000000001805', '6:00 PM - 7:00 PM', '18:00:00', '19:00:00', 1, 5, UTC_TIMESTAMP(3), UTC_TIMESTAMP(3));

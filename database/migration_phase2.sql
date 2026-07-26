-- ============================================================
-- Migration: Phase 2 — Membership system
-- Run this after migration_phase1.sql if you already have an
-- existing vehicle_for_you database and don't want to lose data.
-- (Fresh installs: just import schema.sql, it already has this.)
-- ============================================================

USE vehicle_for_you;

CREATE TABLE IF NOT EXISTS membership_plans (
    id            INT AUTO_INCREMENT PRIMARY KEY,
    name          VARCHAR(100) NOT NULL,
    duration_days INT NOT NULL,
    price         DECIMAL(10,2) NOT NULL,
    discount_pct  TINYINT NOT NULL DEFAULT 10,
    description   TEXT,
    is_active     TINYINT(1) NOT NULL DEFAULT 1,
    created_at    TIMESTAMP DEFAULT CURRENT_TIMESTAMP
);

INSERT INTO membership_plans (name, duration_days, price, discount_pct, description)
SELECT * FROM (SELECT 'Monthly Member' AS name, 30 AS duration_days, 199.00 AS price, 10 AS discount_pct,
  'Get 10% off every rental for 30 days, plus early access to fleet updates and member-only vouchers.' AS description) AS tmp
WHERE NOT EXISTS (SELECT 1 FROM membership_plans WHERE name = 'Monthly Member');

INSERT INTO membership_plans (name, duration_days, price, discount_pct, description)
SELECT * FROM (SELECT 'Yearly Member' AS name, 365 AS duration_days, 1499.00 AS price, 15 AS discount_pct,
  'Our best value plan — 15% off every rental for a full year, plus early access to fleet updates and member-only vouchers.' AS description) AS tmp
WHERE NOT EXISTS (SELECT 1 FROM membership_plans WHERE name = 'Yearly Member');

CREATE TABLE IF NOT EXISTS memberships (
    id              INT AUTO_INCREMENT PRIMARY KEY,
    user_id         INT NOT NULL,
    plan_id         INT NOT NULL,
    purchased_at    DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
    expires_at      DATETIME NOT NULL,
    payment_method  ENUM('COD','UPI') NOT NULL DEFAULT 'UPI',
    transaction_id  VARCHAR(100) DEFAULT NULL,
    payment_status  ENUM('unpaid','pending_verification','paid') NOT NULL DEFAULT 'pending_verification',
    payment_confirmed_at DATETIME DEFAULT NULL,
    payment_confirmed_by VARCHAR(50) DEFAULT NULL,
    FOREIGN KEY (user_id) REFERENCES users(id) ON DELETE CASCADE,
    FOREIGN KEY (plan_id) REFERENCES membership_plans(id) ON DELETE CASCADE
);

CREATE INDEX IF NOT EXISTS idx_membership_user_active ON memberships (user_id, payment_status, expires_at);

CREATE TABLE IF NOT EXISTS member_perks (
    id            INT AUTO_INCREMENT PRIMARY KEY,
    perk_type     ENUM('update','voucher') NOT NULL DEFAULT 'update',
    title         VARCHAR(150) NOT NULL,
    description   TEXT,
    coupon_code   VARCHAR(50) DEFAULT NULL,
    discount_pct  TINYINT DEFAULT NULL,
    valid_until   DATE DEFAULT NULL,
    is_active     TINYINT(1) NOT NULL DEFAULT 1,
    created_at    TIMESTAMP DEFAULT CURRENT_TIMESTAMP
);

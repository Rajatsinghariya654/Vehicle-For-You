-- ============================================================
-- Migration: v2 updates (coupon code tracking)
-- Run this if you already have an existing database and don't
-- want to lose data. (Fresh installs: just import schema.sql.)
-- ============================================================

USE vehicle_for_you;

ALTER TABLE rentals
    ADD COLUMN IF NOT EXISTS coupon_code VARCHAR(50) DEFAULT NULL AFTER fine_confirmed_at;

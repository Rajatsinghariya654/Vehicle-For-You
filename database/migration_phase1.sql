-- ============================================================
-- Migration: Phase 1 — COD / Manual UPI payment support
-- Run this ONLY if you already have an existing vehicle_for_you
-- database and don't want to lose your data.
-- (If you are setting up fresh, just import schema.sql instead —
--  it already contains everything in this file.)
-- ============================================================

USE vehicle_for_you;

ALTER TABLE rentals
    ADD COLUMN payment_method ENUM('COD','UPI') NOT NULL DEFAULT 'COD' AFTER status,
    ADD COLUMN transaction_id VARCHAR(100) DEFAULT NULL AFTER payment_method,
    ADD COLUMN payment_status ENUM('unpaid','pending_verification','paid') NOT NULL DEFAULT 'unpaid' AFTER transaction_id,
    ADD COLUMN payment_confirmed_at DATETIME DEFAULT NULL AFTER payment_status,
    ADD COLUMN payment_confirmed_by VARCHAR(50) DEFAULT NULL AFTER payment_confirmed_at,
    ADD COLUMN fine_transaction_id VARCHAR(100) DEFAULT NULL AFTER payment_confirmed_by,
    ADD COLUMN fine_payment_status ENUM('unpaid','pending_verification','paid') NOT NULL DEFAULT 'unpaid' AFTER fine_transaction_id,
    ADD COLUMN fine_confirmed_at DATETIME DEFAULT NULL AFTER fine_payment_status;

CREATE INDEX idx_rental_vehicle_dates ON rentals (vehicle_id, pickup_datetime, return_datetime, status);

INSERT INTO settings (setting_key, setting_value) VALUES
('admin_upi_id', 'vehicleforyou@upi'),
('admin_upi_name', 'Vehicle For You'),
('admin_upi_qr_path', '')
ON DUPLICATE KEY UPDATE setting_value = VALUES(setting_value);

-- Backfill: mark any already-existing confirmed rentals as paid
-- so old bookings don't show up as "unpaid" in the new dashboard.
UPDATE rentals SET payment_status = 'paid' WHERE status IN ('confirmed','completed') AND payment_status = 'unpaid';

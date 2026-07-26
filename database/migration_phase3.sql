-- ============================================================
-- Migration: Phase 3 — User-facing notifications
-- Run after migration_phase1.sql and migration_phase2.sql if you
-- already have an existing vehicle_for_you database.
-- (Fresh installs: just import schema.sql, it already has this.)
-- ============================================================

USE vehicle_for_you;

CREATE TABLE IF NOT EXISTS user_notifications (
    id            INT AUTO_INCREMENT PRIMARY KEY,
    user_id       INT NOT NULL,
    type          VARCHAR(50) NOT NULL,
    title         VARCHAR(150) NOT NULL,
    message       TEXT NOT NULL,
    rental_id     INT DEFAULT NULL,
    membership_id INT DEFAULT NULL,
    is_read       TINYINT(1) NOT NULL DEFAULT 0,
    created_at    TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
    FOREIGN KEY (user_id) REFERENCES users(id) ON DELETE CASCADE,
    FOREIGN KEY (rental_id) REFERENCES rentals(id) ON DELETE SET NULL
);

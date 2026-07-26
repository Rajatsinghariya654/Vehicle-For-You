-- ============================================================
-- Vehicle For You — Database Schema (v2)
-- DriveEasy Rental System — Full Stack Upgrade
-- ============================================================

CREATE DATABASE IF NOT EXISTS vehicle_for_you;
USE vehicle_for_you;

-- ============================================================
-- TABLE: admins
-- ============================================================
DROP TABLE IF EXISTS vehicle_images;
DROP TABLE IF EXISTS wishlists;
DROP TABLE IF EXISTS reviews;
DROP TABLE IF EXISTS contact_messages;
DROP TABLE IF EXISTS password_resets;
DROP TABLE IF EXISTS login_attempts;
DROP TABLE IF EXISTS user_notifications;
DROP TABLE IF EXISTS admin_notifications;
DROP TABLE IF EXISTS memberships;
DROP TABLE IF EXISTS member_perks;
DROP TABLE IF EXISTS membership_plans;
DROP TABLE IF EXISTS rentals;
DROP TABLE IF EXISTS vehicles;
DROP TABLE IF EXISTS users;
DROP TABLE IF EXISTS admins;
DROP TABLE IF EXISTS settings;

CREATE TABLE admins (
    id            INT AUTO_INCREMENT PRIMARY KEY,
    username      VARCHAR(50)  NOT NULL UNIQUE,
    password_hash VARCHAR(255) NOT NULL,
    created_at    TIMESTAMP DEFAULT CURRENT_TIMESTAMP
);

-- Default admin account: username=admin, set a password_hash before first login
INSERT INTO admins (username, password_hash) VALUES
('admin', '$2y$12$oTPNArRgWN2kX9wjRHSvbecUkH5Y6UEv6uXRKvbBjMZO4yZ66as22');

-- ============================================================
-- TABLE: users
-- ============================================================
CREATE TABLE users (
    id            INT AUTO_INCREMENT PRIMARY KEY,
    name          VARCHAR(100) NOT NULL,
    email         VARCHAR(150) NOT NULL UNIQUE,
    phone         VARCHAR(20),
    city          VARCHAR(100),
    password_hash VARCHAR(255) NOT NULL,
    profile_pic   VARCHAR(255) DEFAULT NULL,
    created_at    TIMESTAMP DEFAULT CURRENT_TIMESTAMP
);

-- ============================================================
-- TABLE: vehicles
-- ============================================================
CREATE TABLE vehicles (
    id            INT AUTO_INCREMENT PRIMARY KEY,
    brand         VARCHAR(50)  NOT NULL,
    model         VARCHAR(50)  NOT NULL,
    reg_number    VARCHAR(20)  NOT NULL UNIQUE,
    base_rate     DECIMAL(10,2) NOT NULL,
    vehicle_type  ENUM('Car','Bike','Truck','Bus') NOT NULL,
    tier          ENUM('Silver','Gold','Premium') NOT NULL DEFAULT 'Silver',
    location      VARCHAR(100) NOT NULL DEFAULT 'Jaipur, Rajasthan',
    description   TEXT,
    image_path    VARCHAR(255) DEFAULT NULL,
    is_available  TINYINT(1)   NOT NULL DEFAULT 1,
    created_at    TIMESTAMP DEFAULT CURRENT_TIMESTAMP
);

-- Index for dropdown filters
CREATE INDEX idx_type_tier ON vehicles (vehicle_type, tier);

-- ============================================================
-- TABLE: rentals
-- ============================================================
CREATE TABLE rentals (
    id            INT AUTO_INCREMENT PRIMARY KEY,
    user_id       INT NOT NULL,
    vehicle_id    INT NOT NULL,
    days          INT NOT NULL,
    hours         INT NOT NULL DEFAULT 0,
    minutes       INT NOT NULL DEFAULT 0,
    rent_per_day  DECIMAL(10,2) NOT NULL,
    total_amount  DECIMAL(10,2) NOT NULL,
    discount_pct  TINYINT      NOT NULL DEFAULT 10,
    final_amount  DECIMAL(10,2) NOT NULL,
    pickup_datetime DATETIME     DEFAULT NULL,
    return_datetime DATETIME     DEFAULT NULL,
    returned_at   DATETIME       DEFAULT NULL,
    fine_amount   DECIMAL(10,2) NOT NULL DEFAULT 0.00,
    status        ENUM('pending','confirmed','completed','cancelled') NOT NULL DEFAULT 'confirmed',
    booked_at     TIMESTAMP DEFAULT CURRENT_TIMESTAMP,

    -- Rental payment (COD or manual UPI)
    payment_method     ENUM('COD','UPI') NOT NULL DEFAULT 'COD',
    transaction_id      VARCHAR(100) DEFAULT NULL,
    payment_status      ENUM('unpaid','pending_verification','paid') NOT NULL DEFAULT 'unpaid',
    payment_confirmed_at DATETIME DEFAULT NULL,
    payment_confirmed_by VARCHAR(50) DEFAULT NULL,

    -- Late-fee payment (UPI only)
    fine_transaction_id VARCHAR(100) DEFAULT NULL,
    fine_payment_status ENUM('unpaid','pending_verification','paid') NOT NULL DEFAULT 'unpaid',
    fine_confirmed_at    DATETIME DEFAULT NULL,
    coupon_code          VARCHAR(50) DEFAULT NULL,

    FOREIGN KEY (user_id)    REFERENCES users(id)    ON DELETE CASCADE,
    FOREIGN KEY (vehicle_id) REFERENCES vehicles(id) ON DELETE CASCADE
);

CREATE INDEX idx_rental_vehicle_dates ON rentals (vehicle_id, pickup_datetime, return_datetime, status);

-- ============================================================
-- TABLE: settings
-- ============================================================
CREATE TABLE settings (
    setting_key   VARCHAR(100) PRIMARY KEY,
    setting_value  VARCHAR(255) NOT NULL,
    updated_at     TIMESTAMP DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP
);

INSERT INTO settings (setting_key, setting_value) VALUES
('late_fee_multiplier', '0.25'),
('late_fee_fixed', '500'),
('admin_upi_id', 'vehicleforyou@upi'),
('admin_upi_name', 'Vehicle For You'),
('admin_upi_qr_path', '')
ON DUPLICATE KEY UPDATE setting_value = VALUES(setting_value);

-- ============================================================
-- TABLE: admin_notifications
-- ============================================================
CREATE TABLE admin_notifications (
    id            INT AUTO_INCREMENT PRIMARY KEY,
    type          VARCHAR(50) NOT NULL,
    title         VARCHAR(150) NOT NULL,
    message       TEXT NOT NULL,
    rental_id     INT DEFAULT NULL,
    is_read       TINYINT(1) NOT NULL DEFAULT 0,
    created_at    TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
    FOREIGN KEY (rental_id) REFERENCES rentals(id) ON DELETE SET NULL
);

-- ============================================================
-- TABLE: user_notifications (shown to the user on "My Bookings" /
-- "My Membership" — e.g. payment verified, cash deposit confirmed)
-- ============================================================
CREATE TABLE user_notifications (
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

-- ============================================================
-- TABLE: membership_plans (managed by admin)
-- ============================================================
CREATE TABLE membership_plans (
    id            INT AUTO_INCREMENT PRIMARY KEY,
    name          VARCHAR(100) NOT NULL,
    duration_days INT NOT NULL,
    price         DECIMAL(10,2) NOT NULL,
    discount_pct  TINYINT NOT NULL DEFAULT 10,
    description   TEXT,
    is_active     TINYINT(1) NOT NULL DEFAULT 1,
    created_at    TIMESTAMP DEFAULT CURRENT_TIMESTAMP
);

INSERT INTO membership_plans (name, duration_days, price, discount_pct, description) VALUES
('Monthly Member',  30,  199.00,  10, 'Get 10% off every rental for 30 days, plus early access to fleet updates and member-only vouchers.'),
('Yearly Member',   365, 1499.00, 15, 'Our best value plan — 15% off every rental for a full year, plus early access to fleet updates and member-only vouchers.');

-- ============================================================
-- TABLE: memberships (a user's purchased membership)
-- ============================================================
CREATE TABLE memberships (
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

CREATE INDEX idx_membership_user_active ON memberships (user_id, payment_status, expires_at);

-- ============================================================
-- TABLE: member_perks (admin-posted fleet updates, discount
-- vouchers / coupons visible only to active members)
-- ============================================================
CREATE TABLE member_perks (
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

-- ============================================================
-- TABLE: login_attempts (brute-force protection for user + admin login)
-- ============================================================
CREATE TABLE login_attempts (
    id           INT AUTO_INCREMENT PRIMARY KEY,
    identifier   VARCHAR(150) NOT NULL, -- e.g. "1.2.3.4:user" or "1.2.3.4:admin"
    attempted_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP
);
CREATE INDEX idx_login_attempts_identifier ON login_attempts (identifier, attempted_at);

-- ============================================================
-- TABLE: password_resets (forgot-password flow)
-- ============================================================
CREATE TABLE password_resets (
    id         INT AUTO_INCREMENT PRIMARY KEY,
    user_id    INT NOT NULL,
    token_hash VARCHAR(255) NOT NULL,
    expires_at DATETIME NOT NULL,
    used       TINYINT(1) NOT NULL DEFAULT 0,
    created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
    FOREIGN KEY (user_id) REFERENCES users(id) ON DELETE CASCADE
);
CREATE INDEX idx_password_resets_token ON password_resets (token_hash);

-- ============================================================
-- TABLE: contact_messages (Contact Us form submissions)
-- ============================================================
CREATE TABLE contact_messages (
    id         INT AUTO_INCREMENT PRIMARY KEY,
    name       VARCHAR(100) NOT NULL,
    email      VARCHAR(150) NOT NULL,
    subject    VARCHAR(150) NOT NULL,
    message    TEXT NOT NULL,
    is_read    TINYINT(1) NOT NULL DEFAULT 0,
    created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP
);

-- ============================================================
-- TABLE: reviews (one review per completed rental)
-- ============================================================
CREATE TABLE reviews (
    id         INT AUTO_INCREMENT PRIMARY KEY,
    user_id    INT NOT NULL,
    vehicle_id INT NOT NULL,
    rental_id  INT NOT NULL,
    rating     TINYINT NOT NULL,
    comment    TEXT,
    created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
    FOREIGN KEY (user_id) REFERENCES users(id) ON DELETE CASCADE,
    FOREIGN KEY (vehicle_id) REFERENCES vehicles(id) ON DELETE CASCADE,
    FOREIGN KEY (rental_id) REFERENCES rentals(id) ON DELETE CASCADE,
    UNIQUE KEY uniq_rental_review (rental_id),
    CONSTRAINT chk_rating CHECK (rating BETWEEN 1 AND 5)
);

-- ============================================================
-- TABLE: wishlists (saved/favorite vehicles)
-- ============================================================
CREATE TABLE wishlists (
    id         INT AUTO_INCREMENT PRIMARY KEY,
    user_id    INT NOT NULL,
    vehicle_id INT NOT NULL,
    created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
    FOREIGN KEY (user_id) REFERENCES users(id) ON DELETE CASCADE,
    FOREIGN KEY (vehicle_id) REFERENCES vehicles(id) ON DELETE CASCADE,
    UNIQUE KEY uniq_user_vehicle (user_id, vehicle_id)
);

-- ============================================================
-- TABLE: vehicle_images (extra gallery photos per vehicle,
-- in addition to vehicles.image_path which stays the cover photo)
-- ============================================================
CREATE TABLE vehicle_images (
    id         INT AUTO_INCREMENT PRIMARY KEY,
    vehicle_id INT NOT NULL,
    image_path VARCHAR(255) NOT NULL,
    sort_order INT NOT NULL DEFAULT 0,
    created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
    FOREIGN KEY (vehicle_id) REFERENCES vehicles(id) ON DELETE CASCADE
);

-- ============================================================
-- SAMPLE FLEET DATA
-- ============================================================
INSERT INTO vehicles (brand, model, reg_number, base_rate, vehicle_type, tier, location, description, is_available) VALUES
('Toyota',        'Corolla',      'RJ14-AB-1234', 1500.00, 'Car',   'Gold',    'Jaipur, Rajasthan',    'A reliable and comfortable family sedan. Spacious interiors, great AC and fuel efficient.', 1),
('Hero',          'Splendor',     'RJ14-CD-5678', 400.00,  'Bike',  'Silver',  'Jaipur, Rajasthan',    'India''s best selling bike. Perfect for city commutes. Low maintenance, great mileage.', 1),
('Tata',          'LPT 1109',     'RJ14-EF-9012', 3000.00, 'Truck', 'Premium', 'Jodhpur, Rajasthan',   'Heavy duty commercial truck. Ideal for cargo transport across Rajasthan highways.', 1),
('Maruti',        'Swift',        'RJ19-GH-3344', 900.00,  'Car',   'Silver',  'Jodhpur, Rajasthan',   'Fun-to-drive hatchback. Compact size perfect for city driving with great boot space.', 1),
('Hyundai',       'Creta',        'RJ19-IJ-5566', 2200.00, 'Car',   'Premium', 'Udaipur, Rajasthan',   'Premium SUV with panoramic sunroof, ventilated seats and BOSE sound system.', 1),
('Royal Enfield', 'Classic 350',  'RJ14-KL-7788', 700.00,  'Bike',  'Gold',    'Jaipur, Rajasthan',    'Iconic cruiser bike. Great for heritage tours and Rajasthan road trips.', 1),
('Honda',         'Activa',       'RJ19-MN-9900', 300.00,  'Bike',  'Silver',  'Udaipur, Rajasthan',   'Most popular scooter in India. Easy to ride, perfect for beginners and city use.', 1),
('Ashok Leyland', 'Dost',         'RJ20-OP-1122', 2200.00, 'Truck', 'Gold',    'Jodhpur, Rajasthan',   'Mid-size pickup truck. Excellent for medium load transport with great maneuverability.', 1),
('Mahindra',      'Bolero',       'RJ20-QR-3345', 1300.00, 'Car',   'Gold',    'Jaisalmer, Rajasthan', 'Rugged SUV built for tough terrains. Perfect for desert safaris and offroad adventures.', 1),
('Volvo',         '9400',         'RJ14-ST-5567', 5000.00, 'Bus',   'Premium', 'Jaipur, Rajasthan',    'Luxury sleeper bus with recliner seats, entertainment system and WiFi.', 1),
('Tata',          'Starbus',      'RJ19-UV-7789', 3500.00, 'Bus',   'Gold',    'Udaipur, Rajasthan',   'Comfortable AC bus. Ideal for group travel, pilgrimage trips and corporate tours.', 1),
('Bajaj',         'Pulsar',       'RJ20-WX-9901', 350.00,  'Bike',  'Gold',    'Jaisalmer, Rajasthan', 'Sporty performance bike with great power-to-weight ratio. For the thrill seekers!', 1);

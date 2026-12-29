CREATE DATABASE IF NOT EXISTS foodloop
    CHARACTER SET utf8mb4
    COLLATE utf8mb4_unicode_ci;

USE foodloop;

CREATE TABLE IF NOT EXISTS users (
    id BIGINT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
    name VARCHAR(120) NOT NULL,
    email VARCHAR(190) NOT NULL UNIQUE,
    password_hash VARCHAR(255) NOT NULL,
    role ENUM('student', 'provider', 'coordinator', 'admin') NOT NULL DEFAULT 'student',
    points INT UNSIGNED NOT NULL DEFAULT 0,
    status ENUM('active', 'disabled') NOT NULL DEFAULT 'active',
    created_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
    updated_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP
) ENGINE=InnoDB;

CREATE TABLE IF NOT EXISTS categories (
    id BIGINT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
    name VARCHAR(60) NOT NULL UNIQUE,
    created_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP
) ENGINE=InnoDB;

INSERT IGNORE INTO categories (name)
VALUES ('Bakery'), ('Dairy'), ('Drinks'), ('Meals'), ('Other'), ('Produce');

CREATE TABLE IF NOT EXISTS listings (
    id BIGINT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
    provider_id BIGINT UNSIGNED NOT NULL,
    category_id BIGINT UNSIGNED NOT NULL,
    title VARCHAR(160) NOT NULL,
    description TEXT NOT NULL,
    allergen_info TEXT NULL,
    unit_price DECIMAL(10,2) UNSIGNED NOT NULL DEFAULT 0.00,
    quantity_available INT UNSIGNED NOT NULL,
    quantity_total INT UNSIGNED NOT NULL,
    pickup_location VARCHAR(190) NOT NULL,
    pickup_start DATETIME NOT NULL,
    expires_at DATETIME NOT NULL,
    status ENUM('active', 'sold_out', 'expired', 'archived') NOT NULL DEFAULT 'active',
    created_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
    updated_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
    CONSTRAINT fk_listings_provider FOREIGN KEY (provider_id) REFERENCES users(id),
    CONSTRAINT fk_listings_category FOREIGN KEY (category_id) REFERENCES categories(id),
    INDEX idx_listings_status_expiry (status, expires_at),
    INDEX idx_listings_provider (provider_id),
    INDEX idx_listings_category (category_id)
) ENGINE=InnoDB;

CREATE TABLE IF NOT EXISTS reservations (
    id BIGINT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
    listing_id BIGINT UNSIGNED NOT NULL,
    user_id BIGINT UNSIGNED NOT NULL,
    quantity INT UNSIGNED NOT NULL DEFAULT 1,
    status ENUM('reserved', 'collected', 'cancelled', 'expired') NOT NULL DEFAULT 'reserved',
    qr_token VARCHAR(180) NULL,
    pickup_code CHAR(8) NULL,
    created_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
    collected_at DATETIME NULL,
    collected_by BIGINT UNSIGNED NULL,
    CONSTRAINT fk_reservations_listing FOREIGN KEY (listing_id) REFERENCES listings(id),
    CONSTRAINT fk_reservations_user FOREIGN KEY (user_id) REFERENCES users(id),
    CONSTRAINT fk_reservations_collector FOREIGN KEY (collected_by) REFERENCES users(id),
    UNIQUE KEY uq_reservations_qr_token (qr_token),
    UNIQUE KEY uq_reservations_pickup_code (pickup_code),
    INDEX idx_reservations_listing (listing_id),
    INDEX idx_reservations_user_status (user_id, status),
    INDEX idx_reservations_created (created_at)
) ENGINE=InnoDB;

CREATE TABLE IF NOT EXISTS reservation_rewards (
    reservation_id BIGINT UNSIGNED PRIMARY KEY,
    provider_id BIGINT UNSIGNED NOT NULL,
    points INT UNSIGNED NOT NULL DEFAULT 10,
    awarded_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
    CONSTRAINT fk_reservation_rewards_reservation FOREIGN KEY (reservation_id) REFERENCES reservations(id),
    CONSTRAINT fk_reservation_rewards_provider FOREIGN KEY (provider_id) REFERENCES users(id),
    INDEX idx_reservation_rewards_provider (provider_id, awarded_at)
) ENGINE=InnoDB;

CREATE TABLE IF NOT EXISTS collection_manual_rate_limits (
    verifier_id BIGINT UNSIGNED PRIMARY KEY,
    failed_attempts TINYINT UNSIGNED NOT NULL DEFAULT 0,
    window_started_at DATETIME NOT NULL,
    CONSTRAINT fk_collection_rate_verifier FOREIGN KEY (verifier_id) REFERENCES users(id) ON DELETE CASCADE
) ENGINE=InnoDB;

CREATE TABLE IF NOT EXISTS waste_reports (
    id BIGINT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
    reporter_id BIGINT UNSIGNED NOT NULL,
    listing_id BIGINT UNSIGNED NULL,
    category VARCHAR(80) NOT NULL,
    quantity_kg DECIMAL(8,2) NOT NULL,
    description TEXT NOT NULL,
    status ENUM('open', 'resolved') NOT NULL DEFAULT 'open',
    coordinator_id BIGINT UNSIGNED NULL,
    resolution_notes TEXT NULL,
    created_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
    resolved_at DATETIME NULL,
    CONSTRAINT fk_waste_reporter FOREIGN KEY (reporter_id) REFERENCES users(id),
    CONSTRAINT fk_waste_listing FOREIGN KEY (listing_id) REFERENCES listings(id) ON DELETE SET NULL,
    CONSTRAINT fk_waste_coordinator FOREIGN KEY (coordinator_id) REFERENCES users(id),
    INDEX idx_waste_status_created (status, created_at)
) ENGINE=InnoDB;

CREATE TABLE IF NOT EXISTS redistributions (
    id BIGINT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
    coordinator_id BIGINT UNSIGNED NOT NULL,
    listing_id BIGINT UNSIGNED NULL,
    recipient VARCHAR(160) NOT NULL,
    quantity INT UNSIGNED NOT NULL,
    notes TEXT NOT NULL,
    created_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
    CONSTRAINT fk_redistribution_coordinator FOREIGN KEY (coordinator_id) REFERENCES users(id),
    CONSTRAINT fk_redistribution_listing FOREIGN KEY (listing_id) REFERENCES listings(id) ON DELETE SET NULL,
    INDEX idx_redistributions_created (created_at)
) ENGINE=InnoDB;

CREATE TABLE IF NOT EXISTS feedback (
    id BIGINT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
    reservation_id BIGINT UNSIGNED NOT NULL UNIQUE,
    user_id BIGINT UNSIGNED NOT NULL,
    provider_id BIGINT UNSIGNED NOT NULL,
    rating TINYINT UNSIGNED NOT NULL,
    comment TEXT NOT NULL,
    created_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
    CONSTRAINT chk_feedback_rating CHECK (rating BETWEEN 1 AND 5),
    CONSTRAINT fk_feedback_reservation FOREIGN KEY (reservation_id) REFERENCES reservations(id),
    CONSTRAINT fk_feedback_user FOREIGN KEY (user_id) REFERENCES users(id),
    CONSTRAINT fk_feedback_provider FOREIGN KEY (provider_id) REFERENCES users(id),
    INDEX idx_feedback_provider (provider_id)
) ENGINE=InnoDB;

CREATE TABLE IF NOT EXISTS notifications (
    id BIGINT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
    user_id BIGINT UNSIGNED NOT NULL,
    title VARCHAR(160) NOT NULL,
    message TEXT NOT NULL,
    read_at DATETIME NULL,
    created_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
    CONSTRAINT fk_notifications_user FOREIGN KEY (user_id) REFERENCES users(id) ON DELETE CASCADE,
    INDEX idx_notifications_user_read (user_id, read_at, created_at)
) ENGINE=InnoDB;

CREATE TABLE IF NOT EXISTS coordinator_contacts (
    id BIGINT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
    contact_type ENUM('partner', 'recipient', 'volunteer') NOT NULL,
    name VARCHAR(160) NOT NULL,
    organization_type VARCHAR(80) NULL,
    contact_person VARCHAR(120) NULL,
    email VARCHAR(190) NULL,
    phone VARCHAR(40) NULL,
    location VARCHAR(190) NULL,
    notes TEXT NULL,
    status ENUM('active', 'inactive') NOT NULL DEFAULT 'active',
    created_by BIGINT UNSIGNED NOT NULL,
    created_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
    updated_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
    CONSTRAINT fk_coordinator_contact_creator FOREIGN KEY (created_by) REFERENCES users(id),
    INDEX idx_coordinator_contacts_type_status (contact_type, status, name)
) ENGINE=InnoDB;

CREATE TABLE IF NOT EXISTS rescued_food (
    id BIGINT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
    partner_id BIGINT UNSIGNED NOT NULL,
    coordinator_id BIGINT UNSIGNED NOT NULL,
    source_pickup_status ENUM('scheduled', 'collected', 'cancelled') NOT NULL DEFAULT 'collected',
    source_pickup_at DATETIME NULL,
    source_collected_at DATETIME NULL,
    food_name VARCHAR(160) NOT NULL,
    category VARCHAR(60) NOT NULL,
    quantity_received DECIMAL(10,2) NOT NULL,
    quantity_available DECIMAL(10,2) NOT NULL,
    unit ENUM('portions', 'kg', 'boxes') NOT NULL,
    safe_until DATETIME NOT NULL,
    storage_type ENUM('ambient', 'chilled', 'frozen') NOT NULL,
    temperature_c DECIMAL(5,2) NULL,
    temperature_checked_at DATETIME NULL,
    safety_status ENUM('pending', 'passed', 'hold') NOT NULL DEFAULT 'pending',
    halal_status ENUM('not_checked', 'halal', 'not_halal') NOT NULL DEFAULT 'not_checked',
    allergen_notes TEXT NULL,
    notes TEXT NULL,
    created_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
    updated_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
    CONSTRAINT fk_rescued_food_partner FOREIGN KEY (partner_id) REFERENCES coordinator_contacts(id),
    CONSTRAINT fk_rescued_food_coordinator FOREIGN KEY (coordinator_id) REFERENCES users(id),
    INDEX idx_rescued_food_expiry (safe_until, safety_status, quantity_available),
    INDEX idx_rescued_food_partner (partner_id, created_at)
) ENGINE=InnoDB;

CREATE TABLE IF NOT EXISTS food_distributions (
    id BIGINT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
    food_id BIGINT UNSIGNED NOT NULL,
    recipient_id BIGINT UNSIGNED NOT NULL,
    volunteer_id BIGINT UNSIGNED NULL,
    coordinator_id BIGINT UNSIGNED NOT NULL,
    quantity DECIMAL(10,2) NOT NULL,
    delivery_mode ENUM('recipient_pickup', 'volunteer_delivery') NOT NULL,
    scheduled_at DATETIME NOT NULL,
    status ENUM('planned', 'completed', 'cancelled') NOT NULL DEFAULT 'planned',
    notes TEXT NULL,
    completed_at DATETIME NULL,
    created_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
    CONSTRAINT fk_food_distribution_food FOREIGN KEY (food_id) REFERENCES rescued_food(id),
    CONSTRAINT fk_food_distribution_recipient FOREIGN KEY (recipient_id) REFERENCES coordinator_contacts(id),
    CONSTRAINT fk_food_distribution_volunteer FOREIGN KEY (volunteer_id) REFERENCES coordinator_contacts(id) ON DELETE SET NULL,
    CONSTRAINT fk_food_distribution_coordinator FOREIGN KEY (coordinator_id) REFERENCES users(id),
    INDEX idx_food_distributions_schedule (status, scheduled_at),
    INDEX idx_food_distributions_food (food_id, status)
) ENGINE=InnoDB;

CREATE TABLE IF NOT EXISTS login_attempts (
    attempt_key CHAR(64) PRIMARY KEY,
    failed_attempts SMALLINT UNSIGNED NOT NULL DEFAULT 0,
    window_started_at DATETIME NOT NULL
) ENGINE=InnoDB;

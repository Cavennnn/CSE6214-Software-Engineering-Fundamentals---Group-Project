USE foodloop;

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
    food_name VARCHAR(160) NOT NULL,
    category VARCHAR(60) NOT NULL,
    quantity_received DECIMAL(10,2) NOT NULL,
    quantity_available DECIMAL(10,2) NOT NULL,
    unit ENUM('portions', 'kg', 'boxes') NOT NULL,
    safe_until DATETIME NOT NULL,
    storage_type ENUM('ambient', 'chilled', 'frozen') NOT NULL,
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

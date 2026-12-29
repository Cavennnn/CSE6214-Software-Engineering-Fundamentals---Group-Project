USE foodloop;

ALTER TABLE reservations
    ADD COLUMN qr_token VARCHAR(180) NULL AFTER status,
    ADD COLUMN pickup_code CHAR(8) NULL AFTER qr_token,
    ADD COLUMN collected_by BIGINT UNSIGNED NULL AFTER collected_at,
    ADD UNIQUE KEY uq_reservations_qr_token (qr_token),
    ADD UNIQUE KEY uq_reservations_pickup_code (pickup_code),
    ADD CONSTRAINT fk_reservations_collector
        FOREIGN KEY (collected_by) REFERENCES users(id);

CREATE TABLE IF NOT EXISTS reservation_rewards (
    reservation_id BIGINT UNSIGNED PRIMARY KEY,
    provider_id BIGINT UNSIGNED NOT NULL,
    points INT UNSIGNED NOT NULL DEFAULT 10,
    awarded_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
    CONSTRAINT fk_reservation_rewards_reservation
        FOREIGN KEY (reservation_id) REFERENCES reservations(id),
    CONSTRAINT fk_reservation_rewards_provider
        FOREIGN KEY (provider_id) REFERENCES users(id),
    INDEX idx_reservation_rewards_provider (provider_id, awarded_at)
) ENGINE=InnoDB;

CREATE TABLE IF NOT EXISTS collection_manual_rate_limits (
    verifier_id BIGINT UNSIGNED PRIMARY KEY,
    failed_attempts TINYINT UNSIGNED NOT NULL DEFAULT 0,
    window_started_at DATETIME NOT NULL,
    CONSTRAINT fk_collection_rate_verifier
        FOREIGN KEY (verifier_id) REFERENCES users(id) ON DELETE CASCADE
) ENGINE=InnoDB;

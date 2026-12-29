USE foodloop;

ALTER TABLE rescued_food
    ADD COLUMN source_pickup_status ENUM('scheduled', 'collected', 'cancelled') NOT NULL DEFAULT 'collected',
    ADD COLUMN source_pickup_at DATETIME NULL,
    ADD COLUMN source_collected_at DATETIME NULL,
    ADD COLUMN temperature_c DECIMAL(5,2) NULL,
    ADD COLUMN temperature_checked_at DATETIME NULL;

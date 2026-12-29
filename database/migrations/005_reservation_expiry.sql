USE foodloop;

ALTER TABLE reservations
    MODIFY COLUMN status ENUM('reserved', 'collected', 'cancelled', 'expired') NOT NULL DEFAULT 'reserved';

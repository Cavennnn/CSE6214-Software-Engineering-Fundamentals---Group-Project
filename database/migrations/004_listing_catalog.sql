USE foodloop;

CREATE TABLE IF NOT EXISTS categories (
    id BIGINT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
    name VARCHAR(60) NOT NULL UNIQUE,
    created_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP
) ENGINE=InnoDB;

INSERT IGNORE INTO categories (name)
SELECT DISTINCT COALESCE(NULLIF(TRIM(category), ''), 'Other')
FROM listings;

INSERT IGNORE INTO categories (name)
VALUES ('Bakery'), ('Dairy'), ('Drinks'), ('Meals'), ('Other'), ('Produce');

ALTER TABLE listings
    ADD COLUMN category_id BIGINT UNSIGNED NULL AFTER provider_id,
    ADD COLUMN allergen_info TEXT NULL AFTER description,
    ADD COLUMN unit_price DECIMAL(10,2) UNSIGNED NOT NULL DEFAULT 0.00 AFTER allergen_info;

UPDATE listings l
JOIN categories c
    ON c.name = COALESCE(NULLIF(TRIM(l.category), ''), 'Other')
SET l.category_id = c.id;

ALTER TABLE listings
    MODIFY COLUMN category_id BIGINT UNSIGNED NOT NULL,
    ADD CONSTRAINT fk_listings_category FOREIGN KEY (category_id) REFERENCES categories(id),
    ADD INDEX idx_listings_category (category_id),
    DROP COLUMN category;

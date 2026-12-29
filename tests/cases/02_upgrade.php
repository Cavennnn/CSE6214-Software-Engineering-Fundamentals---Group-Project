<?php

/** An old database upgraded with migrate.php must match a new installation. */
$columns = static function () use ($t): array {
    $rows = $t->db->query(
        "SELECT CONCAT(TABLE_NAME, '.', COLUMN_NAME, ' ', COLUMN_TYPE, ' ', IS_NULLABLE)
         FROM information_schema.COLUMNS WHERE TABLE_SCHEMA = DATABASE()"
    )->fetchAll(PDO::FETCH_COLUMN);
    sort($rows);

    return $rows;
};
$fresh = $columns();

// Rebuild the layout from before the migrations.
$t->db->exec('SET FOREIGN_KEY_CHECKS = 0');
foreach (['food_distributions', 'rescued_food', 'coordinator_contacts', 'reservation_rewards', 'collection_manual_rate_limits', 'login_attempts', 'listings', 'categories', 'reservations'] as $table) {
    $t->db->exec("DROP TABLE IF EXISTS $table");
}
$t->db->exec('SET FOREIGN_KEY_CHECKS = 1');
$t->db->exec("CREATE TABLE listings (
    id BIGINT UNSIGNED AUTO_INCREMENT PRIMARY KEY, provider_id BIGINT UNSIGNED NOT NULL, title VARCHAR(160) NOT NULL,
    description TEXT NOT NULL, category VARCHAR(60) NOT NULL, quantity_available INT UNSIGNED NOT NULL,
    quantity_total INT UNSIGNED NOT NULL, pickup_location VARCHAR(190) NOT NULL, pickup_start DATETIME NOT NULL,
    expires_at DATETIME NOT NULL, status ENUM('active', 'sold_out', 'expired', 'archived') NOT NULL DEFAULT 'active',
    created_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
    updated_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP)");
$t->db->exec("CREATE TABLE reservations (
    id BIGINT UNSIGNED AUTO_INCREMENT PRIMARY KEY, listing_id BIGINT UNSIGNED NOT NULL, user_id BIGINT UNSIGNED NOT NULL,
    quantity INT UNSIGNED NOT NULL DEFAULT 1, status ENUM('reserved', 'collected', 'cancelled') NOT NULL DEFAULT 'reserved',
    created_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP, collected_at DATETIME NULL)");

$script = $t->workspace . '/database/migrate.php';
$t->check('the upgrade runs', str_contains($t->php([$script]), 'up to date'));
$upgraded = $columns();
$t->check('an upgraded database has the same columns as a new one', $upgraded === $fresh);
foreach (array_merge(array_diff($fresh, $upgraded), array_diff($upgraded, $fresh)) as $difference) {
    echo "          differs: $difference" . PHP_EOL;
}
$t->check('running the upgrade again changes nothing', !str_contains($t->php([$script]), 'apply  '));

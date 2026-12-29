<?php

/**
 * Upgrades an existing FoodLoop database:  php database/migrate.php
 *
 * Applies the files in database/migrations/ in number order and skips the ones
 * your database already has. Back up the database first. A new installation
 * needs only database/schema.sql.
 */

if (PHP_SAPI !== 'cli') {
    http_response_code(404);
    exit;
}

$pdo = (require __DIR__ . '/../app/config/database.php')['pdo'];

$exists = static function (string $table, ?string $column = null) use ($pdo): bool {
    $sql = 'SELECT COUNT(*) FROM information_schema.COLUMNS WHERE TABLE_SCHEMA = DATABASE() AND TABLE_NAME = ?';
    $parameters = [$table];
    if ($column !== null) {
        $sql .= ' AND COLUMN_NAME = ?';
        $parameters[] = $column;
    }
    $statement = $pdo->prepare($sql);
    $statement->execute($parameters);

    return (int) $statement->fetchColumn() > 0;
};

if (!$exists('users')) {
    fwrite(STDERR, 'This database is empty. Import database/schema.sql instead.' . PHP_EOL);
    exit(1);
}

// For each migration: how to tell that it is already in place.
$applied = [
    '001_coordinator_operations' => static fn (): bool => $exists('food_distributions'),
    '002_coordinator_logistics' => static fn (): bool => $exists('rescued_food', 'source_pickup_status'),
    '003_collection_verification' => static fn (): bool => $exists('reservations', 'qr_token'),
    '004_listing_catalog' => static fn (): bool => $exists('listings', 'category_id'),
    '005_reservation_expiry' => static function () use ($pdo): bool {
        $column = $pdo->query("SHOW COLUMNS FROM reservations LIKE 'status'")->fetch(PDO::FETCH_ASSOC);

        return str_contains($column['Type'], "'expired'");
    },
    '006_login_attempts' => static fn (): bool => $exists('login_attempts'),
];

foreach ($applied as $name => $isApplied) {
    if ($isApplied()) {
        echo "skip   $name" . PHP_EOL;
        continue;
    }
    $sql = preg_replace('/^USE foodloop;/m', '', file_get_contents(__DIR__ . "/migrations/$name.sql"));
    foreach (array_filter(array_map('trim', explode(';', $sql))) as $statement) {
        $pdo->exec($statement);
    }
    echo "apply  $name" . PHP_EOL;
}

echo 'The database is up to date.' . PHP_EOL;

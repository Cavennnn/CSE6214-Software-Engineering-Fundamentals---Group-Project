<?php

if (PHP_SAPI !== 'cli') {
    http_response_code(404);
    exit;
}

date_default_timezone_set('Asia/Kuala_Lumpur');
require __DIR__ . '/../vendor/autoload.php';
require __DIR__ . '/../app/includes/functions.php';
$configuration = require __DIR__ . '/../app/config/database.php';
$pdo = $configuration['pdo'];
$demoPassword = 'FoodLoopDemo123!';

$accounts = [
    ['FoodLoop Student', 'student@foodloop.local', 'student'],
    ['Green Table Cafe', 'provider@foodloop.local', 'provider'],
    ['FoodLoop Coordinator', 'coordinator@foodloop.local', 'coordinator'],
    ['FoodLoop Administrator', 'admin@foodloop.local', 'admin'],
];

$pdo->beginTransaction();
try {
    $accountIds = [];
    foreach ($accounts as [$name, $email, $role]) {
        $statement = $pdo->prepare('SELECT id FROM users WHERE email = ? LIMIT 1');
        $statement->execute([$email]);
        $id = $statement->fetchColumn();
        if (!$id) {
            $statement = $pdo->prepare(
                'INSERT INTO users (name, email, password_hash, role) VALUES (?, ?, ?, ?)'
            );
            $statement->execute([$name, $email, password_hash($demoPassword, PASSWORD_DEFAULT), $role]);
            $id = $pdo->lastInsertId();
        }
        $accountIds[$role] = (int) $id;
    }

    $providerId = $accountIds['provider'];
    $categoryIdFor = static function (string $name) use ($pdo): int {
        $statement = $pdo->prepare('INSERT IGNORE INTO categories (name) VALUES (?)');
        $statement->execute([$name]);
        $statement = $pdo->prepare('SELECT id FROM categories WHERE name = ? LIMIT 1');
        $statement->execute([$name]);
        return (int) $statement->fetchColumn();
    };
    $examples = [
        ['Harvest grain bowl', 'Roasted seasonal vegetables with brown rice.', 'Meals', 8, 1, 2, 'Library Cafe'],
        ['Bakery surprise bag', 'A selection of fresh pastries from today.', 'Bakery', 6, 2, 4, 'Student Hub'],
        ['Fresh fruit box', 'A colourful mix of fresh fruit, ready to take away.', 'Produce', 5, 3, 5, 'West Cafeteria'],
        ['Chicken rice lunch box', 'A filling chicken rice meal, packed for easy pickup.', 'Meals', 7, 0, 6, 'Library Cafe'],
        ['Tofu vegetable noodle bowl', 'Noodles with tofu and seasonal vegetables.', 'Meals', 5, 0, 5, 'Student Hub'],
        ['Banana muffin pack', 'Freshly baked banana muffins, packed to share.', 'Bakery', 8, 0, 4, 'West Cafeteria'],
    ];

    foreach ($examples as [$title, $description, $category, $quantity, $startHours, $expiryHours, $location]) {
        $categoryId = $categoryIdFor($category);
        $statement = $pdo->prepare(
            'SELECT id, status, expires_at FROM listings WHERE provider_id = ? AND title = ? LIMIT 1'
        );
        $statement->execute([$providerId, $title]);
        $existingListing = $statement->fetch();
        $now = new DateTimeImmutable();
        $start = $now->modify('+' . $startHours . ' hours');
        $expiry = $now->modify('+' . $expiryHours . ' hours');
        if (!$existingListing) {
            $statement = $pdo->prepare(
                "INSERT INTO listings
                 (provider_id, category_id, title, description, quantity_available, quantity_total,
                  pickup_location, pickup_start, expires_at)
                 VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?)"
            );
            $statement->execute([
                $providerId, $categoryId, $title, $description, $quantity, $quantity,
                $location, $start->format('Y-m-d H:i:s'), $expiry->format('Y-m-d H:i:s'),
            ]);
        } elseif (
            $existingListing['status'] === 'expired'
            || (
                in_array($existingListing['status'], ['active', 'sold_out'], true)
                && new DateTimeImmutable($existingListing['expires_at']) <= $now
            )
        ) {
            $statement = $pdo->prepare(
                "UPDATE listings
                 SET description = ?, category_id = ?, quantity_available = ?, quantity_total = ?,
                     pickup_location = ?, pickup_start = ?, expires_at = ?, status = 'active'
                 WHERE id = ?"
            );
            $statement->execute([
                $description, $categoryId, $quantity, $quantity, $location,
                $start->format('Y-m-d H:i:s'), $expiry->format('Y-m-d H:i:s'),
                $existingListing['id'],
            ]);
        }
    }

    $history = [
        ['Demo history - meals', 'Meals', 24, 18],
        ['Demo history - bakery', 'Bakery', 20, 12],
        ['Demo history - produce', 'Produce', 12, 6],
    ];
    foreach ($history as [$title, $category, $quantity, $collected]) {
        $categoryId = $categoryIdFor($category);
        $statement = $pdo->prepare(
            'SELECT id FROM listings WHERE provider_id = ? AND title = ? LIMIT 1'
        );
        $statement->execute([$providerId, $title]);
        $listingId = $statement->fetchColumn();
        if (!$listingId) {
            $statement = $pdo->prepare(
                "INSERT INTO listings
                 (provider_id, category_id, title, description, quantity_available, quantity_total, pickup_location,
                  pickup_start, expires_at, status, created_at)
                 VALUES (?, ?, ?, 'Seeded reservation history for the dashboard forecast.', 0, ?, 'Campus Cafe',
                         DATE_SUB(NOW(), INTERVAL 26 DAY), DATE_SUB(NOW(), INTERVAL 25 DAY), 'expired',
                         DATE_SUB(NOW(), INTERVAL 30 DAY))"
            );
            $statement->execute([$providerId, $categoryId, $title, $quantity]);
            $listingId = $pdo->lastInsertId();
            $statement = $pdo->prepare(
                "INSERT INTO reservations (listing_id, user_id, quantity, status, created_at, collected_at)
                 VALUES (?, ?, ?, 'collected', DATE_SUB(NOW(), INTERVAL 20 DAY), DATE_SUB(NOW(), INTERVAL 19 DAY))"
            );
            $statement->execute([$listingId, $accountIds['student'], $collected]);
            $pdo->prepare('UPDATE users SET points = points + 10 WHERE id = ?')->execute([$providerId]);
        }
    }

    $pdo->commit();
} catch (Throwable $exception) {
    if ($pdo->inTransaction()) {
        $pdo->rollBack();
    }
    throw $exception;
}

echo "Demo accounts are ready (existing accounts were left unchanged)." . PHP_EOL;
echo "Shared local demo password: " . $demoPassword . PHP_EOL;
foreach ($accounts as [, $email, $role]) {
    echo role_label($role) . ': ' . $email . PHP_EOL;
}

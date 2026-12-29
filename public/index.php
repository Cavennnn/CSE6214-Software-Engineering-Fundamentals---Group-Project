<?php

date_default_timezone_set('Asia/Kuala_Lumpur');
ini_set('session.use_strict_mode', '1');
session_set_cookie_params([
    'httponly' => true,
    'samesite' => 'Lax',
    'secure' => !empty($_SERVER['HTTPS']) && $_SERVER['HTTPS'] !== 'off',
]);
session_start();

require_once __DIR__ . '/../app/includes/functions.php';

$setupError = null;
if (!is_file(__DIR__ . '/../vendor/autoload.php')) {
    $setupError = 'Composer dependencies are missing. Run composer install from the project directory.';
} else {
    require_once __DIR__ . '/../vendor/autoload.php';
    try {
        $configuration = require __DIR__ . '/../app/config/database.php';
        $pdo = $configuration['pdo'];
        $appKey = $configuration['app_key'];
        $pdo->exec("SET time_zone = '+08:00'");
        $pdo->query('SELECT id FROM users LIMIT 0');
        $pdo->query('SELECT id, name FROM categories LIMIT 0');
        $pdo->query('SELECT category_id, allergen_info, unit_price FROM listings LIMIT 0');
        $pdo->query('SELECT id FROM coordinator_contacts LIMIT 0');
        $pdo->query('SELECT qr_token, pickup_code, collected_by FROM reservations LIMIT 0');
        $pdo->query('SELECT reservation_id FROM reservation_rewards LIMIT 0');
        $pdo->query('SELECT verifier_id FROM collection_manual_rate_limits LIMIT 0');
        $pdo->query('SELECT attempt_key FROM login_attempts LIMIT 0');
        $statusColumn = $pdo->query("SHOW COLUMNS FROM reservations LIKE 'status'")->fetch();
        if (!str_contains($statusColumn['Type'], "'expired'")) {
            throw new RuntimeException('Your FoodLoop database needs an upgrade. Back it up, then run php database/migrate.php.');
        }
    } catch (PDOException $exception) {
        $setupError = in_array($exception->getCode(), ['42S02', '42S22'], true)
            ? 'FoodLoop database tables or migrations are missing. Import database/schema.sql for a new install, or back up an existing database and run php database/migrate.php.'
            : 'Could not connect to MySQL or verify the FoodLoop schema. Check the local database settings and import database/schema.sql. The details are in the PHP error log.';
        error_log('FoodLoop setup: ' . $exception->getMessage());
    } catch (RuntimeException $exception) {
        $setupError = $exception->getMessage();
    }
}

function handle_action_error(string $message): void
{
    if (in_array($_POST['action'] ?? '', ['validate_collection', 'complete_collection'], true)) {
        json_response(['error' => $message], str_starts_with($message, 'Too many incorrect pickup codes.') ? 429 : 422);
    }
    set_flash('error', $message);
    $returnTab = is_string($_POST['return_tab'] ?? null) ? $_POST['return_tab'] : '';
    if ($returnTab === 'register') {
        redirect('index.php?mode=register');
    }
    if ($returnTab === 'login') {
        redirect('index.php?mode=login');
    }
    $safeTabs = ['home', 'explore', 'pickups', 'listings', 'network', 'stock', 'distribution', 'waste', 'collect', 'forecast', 'users', 'notifications'];
    redirect('index.php?tab=' . (in_array($returnTab, $safeTabs, true) ? rawurlencode($returnTab) : 'home'));
}

if ($setupError !== null) {
    http_response_code(503);
    ?><!DOCTYPE html>
    <html lang="en"><head><meta charset="UTF-8"><meta name="viewport" content="width=device-width, initial-scale=1"><title>FoodLoop setup required</title><link rel="stylesheet" href="assets/css/style.css"></head>
    <body class="setup-page"><main class="setup-card"><a class="brand" href="index.php"><span class="brand-mark" aria-hidden="true">🥑</span><span>food<span class="brand-light">loop</span></span></a><h1>Finish FoodLoop setup</h1><p><?= h($setupError) ?></p><ol><li>Create the local database config by copying <code>app/config/database.example.php</code> to <code>app/config/database.local.php</code>.</li><li>Import <code>database/schema.sql</code> into MySQL for a new installation. For an existing database, back it up and run <code>php database/migrate.php</code>.</li><li>Run <code>php database/seed_demo_users.php</code> to create local demo accounts.</li></ol><p>Setup instructions are in <code>README.md</code>. Your local config is ignored by Git.</p></main></body></html><?php
    exit;
}

expire_listings($pdo);
expire_reservations($pdo);

if (current_user()) {
    $statement = $pdo->prepare(
        'SELECT id, name, email, role, points, status FROM users WHERE id = ? LIMIT 1'
    );
    $statement->execute([current_user()['id']]);
    $freshUser = $statement->fetch();
    if (!$freshUser || $freshUser['status'] !== 'active') {
        $_SESSION = [];
        session_regenerate_id(true);
        set_flash('error', 'Your account is unavailable. Contact a FoodLoop administrator.');
    } else {
        $_SESSION['user'] = [
            'id' => (int) $freshUser['id'],
            'name' => $freshUser['name'],
            'email' => $freshUser['email'],
            'role' => $freshUser['role'],
            'points' => (int) $freshUser['points'],
        ];
    }
}

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    verify_csrf();
    try {
        require __DIR__ . '/../app/controllers/actions.php';
    } catch (DomainException $exception) {
        handle_action_error($exception->getMessage());
    } catch (Throwable $exception) {
        error_log('FoodLoop action failed: ' . $exception);
        handle_action_error('Something went wrong and nothing was saved. Check your details and try again.');
    }
}

$flash = take_flash();
$user = current_user();
if (
    $user
    && ($_GET['loading'] ?? '') === 'login'
    && !empty($_SESSION['login_loading'])
) {
    unset($_SESSION['login_loading']);
    require __DIR__ . '/../app/views/loading.php';
    exit;
}

if (($_GET['ajax'] ?? '') === 'collection-notifications') {
    header('Content-Type: application/json; charset=utf-8');
    header('Cache-Control: no-store, private');

    if (!$user) {
        http_response_code(401);
        echo json_encode(['error' => 'Sign in required.']);
        exit;
    }

    $afterId = filter_var($_GET['after'] ?? '0', FILTER_VALIDATE_INT);
    if ($afterId === false || $afterId < 0) {
        http_response_code(400);
        echo json_encode(['error' => 'Invalid notification cursor.']);
        exit;
    }

    session_write_close();
    $statement = $pdo->prepare(
        "SELECT id, title, message FROM notifications
         WHERE user_id = ? AND id > ?
           AND title IN ('Food collected', 'Student collection confirmed')
         ORDER BY id ASC LIMIT 20"
    );
    $statement->execute([$user['id'], $afterId]);
    echo json_encode(
        ['notifications' => $statement->fetchAll(PDO::FETCH_ASSOC)],
        JSON_UNESCAPED_UNICODE | JSON_INVALID_UTF8_SUBSTITUTE
    );
    exit;
}

if (!$user) {
    $authMode = (string) ($_GET['mode'] ?? '');
    if (in_array($authMode, ['login', 'register'], true)) {
        require __DIR__ . '/../app/views/auth.php';
    } else {
        require __DIR__ . '/../app/views/landing.php';
    }
    exit;
}

require __DIR__ . '/../app/controllers/dashboard.php';
require __DIR__ . '/../app/views/dashboard.php';

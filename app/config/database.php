<?php

$localConfig = __DIR__ . '/database.local.php';

if (!is_file($localConfig)) {
    throw new RuntimeException(
        'Database configuration is missing. Copy app/config/database.example.php to app/config/database.local.php and update it.'
    );
}

$config = require $localConfig;

if (!is_array($config) || !is_string($config['app_key'] ?? null) || !preg_match('/^[a-f0-9]{64}$/i', $config['app_key'])) {
    throw new RuntimeException('Set app_key to a private 64-character hexadecimal key in app/config/database.local.php.');
}

$dsn = sprintf(
    'mysql:host=%s;port=%d;dbname=%s;charset=utf8mb4',
    $config['host'],
    $config['port'],
    $config['database']
);

$pdo = new PDO($dsn, $config['username'], $config['password'], [
    PDO::ATTR_ERRMODE => PDO::ERRMODE_EXCEPTION,
    PDO::ATTR_DEFAULT_FETCH_MODE => PDO::FETCH_ASSOC,
    PDO::ATTR_EMULATE_PREPARES => false,
]);

return ['pdo' => $pdo, 'app_key' => $config['app_key']];

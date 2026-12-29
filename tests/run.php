<?php

/**
 * FoodLoop end-to-end tests:  php tests/run.php
 *
 * Copies the app to a temporary folder, creates a throwaway database, serves the
 * copy with PHP's built-in server and runs every file in tests/cases/.
 * Your local config and database are not used.
 *
 * Server settings (XAMPP defaults): FOODLOOP_TEST_HOST, FOODLOOP_TEST_PORT,
 * FOODLOOP_TEST_USER, FOODLOOP_TEST_PASS.
 */

if (PHP_SAPI !== 'cli') {
    http_response_code(404);
    exit;
}

require __DIR__ . '/harness.php';

$harness = new Harness(dirname(__DIR__));
try {
    $harness->start();
    foreach (glob(__DIR__ . '/cases/*.php') as $case) {
        echo PHP_EOL . basename($case, '.php') . PHP_EOL;
        $harness->freshDatabase();
        (static function (Harness $t) use ($case): void {
            require $case;
        })($harness);
    }
} finally {
    $harness->stop();
}

echo PHP_EOL . $harness->passed . ' passed, ' . $harness->failed . ' failed' . PHP_EOL;
exit($harness->failed === 0 ? 0 : 1);

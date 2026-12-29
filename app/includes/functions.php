<?php

function h($value): string
{
    return htmlspecialchars((string) $value, ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8');
}

function redirect(string $url = 'index.php'): void
{
    header('Location: ' . $url);1
    exit;
}

function set_flash(string $type, string $message, bool $popup = false, string $popupTitle = 'Success!'): void
{
    $_SESSION['flash'] = [
        'type' => $type,
        'message' => $message,
        'popup' => $popup,
        'popup_title' => $popupTitle,
    ];
}

function take_flash(): ?array
{
    $flash = $_SESSION['flash'] ?? null;
    unset($_SESSION['flash']);

    return $flash;
}

function csrf_token(): string
{
    if (empty($_SESSION['csrf_token'])) {
        $_SESSION['csrf_token'] = bin2hex(random_bytes(32));
    }

    return $_SESSION['csrf_token'];
}

function csrf_field(): string
{
    return '<input type="hidden" name="csrf_token" value="' . h(csrf_token()) . '">';
}

function verify_csrf(): void
{
    $provided = $_POST['csrf_token'] ?? '';
    if (!is_string($provided) || !hash_equals(csrf_token(), $provided)) {
        http_response_code(400);
        exit('Invalid form token. Refresh the page and try again.');
    }
}

function current_user(): ?array
{
    return $_SESSION['user'] ?? null;
}

function require_login(): array
{
    $user = current_user();
    if (!$user) {
        set_flash('error', 'Please sign in to continue.');
        redirect('index.php');
    }

    return $user;
}

function require_role(array $roles): array
{
    $user = require_login();
    if (!in_array($user['role'], $roles, true)) {
        http_response_code(403);
        exit('You do not have permission to perform this action.');
    }

    return $user;
}

function notify_user(PDO $pdo, int $userId, string $title, string $message): void
{
    $statement = $pdo->prepare(
        'INSERT INTO notifications (user_id, title, message) VALUES (?, ?, ?)'
    );
    $statement->execute([$userId, $title, $message]);
}

function create_collection_credentials(int $reservationId, string $appKey): array
{
    $nonce = bin2hex(random_bytes(24));
    $signature = hash_hmac('sha256', 'reservation:' . $reservationId . ':' . $nonce, $appKey);
    $alphabet = 'ABCDEFGHJKLMNPQRSTUVWXYZ23456789';
    $pickupCode = '';
    for ($index = 0; $index < 8; $index++) {
        $pickupCode .= $alphabet[random_int(0, strlen($alphabet) - 1)];
    }

    return [
        'qr_token' => 'FL1:' . $reservationId . ':' . $nonce . ':' . $signature,
        'pickup_code' => $pickupCode,
    ];
}

function verify_collection_qr(string $payload, string $appKey): ?int
{
    if (!preg_match('/^FL1:([1-9][0-9]*):([a-f0-9]{48}):([a-f0-9]{64})$/', trim($payload), $matches)) {
        return null;
    }

    $reservationId = (int) $matches[1];
    $expected = hash_hmac('sha256', 'reservation:' . $reservationId . ':' . $matches[2], $appKey);

    return hash_equals($expected, $matches[3]) ? $reservationId : null;
}

function json_response(array $payload, int $status = 200): void
{
    http_response_code($status);
    header('Content-Type: application/json; charset=utf-8');
    header('Cache-Control: no-store, private');
    echo json_encode($payload, JSON_UNESCAPED_UNICODE | JSON_INVALID_UTF8_SUBSTITUTE);
    exit;
}

function ensure_collection_credentials(PDO $pdo, int $reservationId, string $appKey): array
{
    for ($attempt = 0; $attempt < 5; $attempt++) {
        $statement = $pdo->prepare(
            'SELECT qr_token, pickup_code FROM reservations WHERE id = ? LIMIT 1'
        );
        $statement->execute([$reservationId]);
        $stored = $statement->fetch();
        if (!$stored) {
            throw new RuntimeException('Reservation credentials could not be loaded.');
        }
        if ($stored['qr_token'] && $stored['pickup_code']) {
            return $stored;
        }

        $credentials = create_collection_credentials($reservationId, $appKey);
        try {
            $statement = $pdo->prepare(
                'UPDATE reservations SET qr_token = COALESCE(qr_token, ?),
                        pickup_code = COALESCE(pickup_code, ?)
                 WHERE id = ?'
            );
            $statement->execute([$credentials['qr_token'], $credentials['pickup_code'], $reservationId]);
        } catch (PDOException $exception) {
            if ((int) ($exception->errorInfo[1] ?? 0) !== 1062) {
                throw $exception;
            }
        }
    }

    throw new RuntimeException('Could not generate unique reservation credentials.');
}

function find_collection_reservation(PDO $pdo, int $reservationId): ?array
{
    $statement = $pdo->prepare(
        'SELECT r.id, r.user_id, r.quantity, r.status, r.qr_token, r.pickup_code,
                student.name AS student_name, l.provider_id, l.title, l.pickup_location,
                l.pickup_start, l.expires_at
         FROM reservations r
         JOIN users student ON student.id = r.user_id
         JOIN listings l ON l.id = r.listing_id
         WHERE r.id = ? LIMIT 1'
    );
    $statement->execute([$reservationId]);
    $reservation = $statement->fetch();

    return $reservation ?: null;
}

function assert_collection_is_valid(array $reservation, array $verifier): void
{
    if ($verifier['role'] === 'provider' && (int) $reservation['provider_id'] !== (int) $verifier['id']) {
        throw new DomainException('You are not authorised to verify this food provider\'s reservation.');
    }
    if ($reservation['status'] === 'collected') {
        throw new DomainException('This reservation has already been collected.');
    }
    if ($reservation['status'] === 'cancelled') {
        throw new DomainException('This reservation was cancelled.');
    }
    if ($reservation['status'] === 'expired') {
        throw new DomainException('This reservation has expired.');
    }
    if ($reservation['status'] !== 'reserved') {
        throw new DomainException('This reservation is no longer available.');
    }

    $timezone = new DateTimeZone('Asia/Kuala_Lumpur');
    $now = new DateTimeImmutable('now', $timezone);
    $pickupStart = new DateTimeImmutable($reservation['pickup_start'], $timezone);
    $expiresAt = new DateTimeImmutable($reservation['expires_at'], $timezone);
    if ($expiresAt <= $now) {
        throw new DomainException('This reservation has expired.');
    }
    if ($pickupStart > $now) {
        throw new DomainException('This reservation is outside the permitted pickup time.');
    }
}

function resolve_collection_reservation(
    PDO $pdo,
    string $method,
    string $proof,
    string $appKey,
    array $verifier
): int {
    if ($method === 'qr') {
        $reservationId = verify_collection_qr($proof, $appKey);
        if (!$reservationId) {
            throw new DomainException('Invalid QR code.');
        }
        $statement = $pdo->prepare('SELECT qr_token FROM reservations WHERE id = ? LIMIT 1');
        $statement->execute([$reservationId]);
        $storedToken = $statement->fetchColumn();
        if (!is_string($storedToken) || !hash_equals($storedToken, trim($proof))) {
            throw new DomainException('Invalid QR code.');
        }

        return $reservationId;
    }

    if ($method !== 'manual') {
        throw new DomainException('Choose a QR image or enter a pickup code.');
    }

    $pdo->beginTransaction();
    try {
        $pdo->prepare(
            'INSERT INTO collection_manual_rate_limits (verifier_id, failed_attempts, window_started_at)
             VALUES (?, 0, NOW())
             ON DUPLICATE KEY UPDATE verifier_id = VALUES(verifier_id)'
        )->execute([$verifier['id']]);
        $statement = $pdo->prepare(
            'SELECT failed_attempts, window_started_at
             FROM collection_manual_rate_limits WHERE verifier_id = ? FOR UPDATE'
        );
        $statement->execute([$verifier['id']]);
        $rateLimit = $statement->fetch();
        $windowStart = new DateTimeImmutable($rateLimit['window_started_at'], new DateTimeZone('Asia/Kuala_Lumpur'));
        $now = new DateTimeImmutable('now', new DateTimeZone('Asia/Kuala_Lumpur'));
        if ($windowStart <= $now->modify('-15 minutes')) {
            $pdo->prepare(
                'UPDATE collection_manual_rate_limits
                 SET failed_attempts = 0, window_started_at = NOW() WHERE verifier_id = ?'
            )->execute([$verifier['id']]);
            $rateLimit['failed_attempts'] = 0;
        }
        if ((int) $rateLimit['failed_attempts'] >= 5) {
            $pdo->commit();
            throw new DomainException('Too many incorrect pickup codes. Please wait 15 minutes and try again.');
        }

        $code = strtoupper(trim($proof));
        $statement = $pdo->prepare('SELECT id FROM reservations WHERE pickup_code = ? LIMIT 1');
        $statement->execute([$code]);
        $reservationId = preg_match('/^[A-HJ-NP-Z2-9]{8}$/', $code) === 1
            ? $statement->fetchColumn()
            : false;
        if (!$reservationId) {
            $pdo->prepare(
                'UPDATE collection_manual_rate_limits SET failed_attempts = failed_attempts + 1
                 WHERE verifier_id = ?'
            )->execute([$verifier['id']]);
            $pdo->commit();
            throw new DomainException('Invalid pickup code.');
        }
        $pdo->commit();

        return (int) $reservationId;
    } catch (Throwable $exception) {
        if ($pdo->inTransaction()) {
            $pdo->rollBack();
        }
        throw $exception;
    }
}

function record_manual_collection_failure(PDO $pdo, int $verifierId): void
{
    $pdo->prepare(
        'UPDATE collection_manual_rate_limits
         SET failed_attempts = failed_attempts + 1 WHERE verifier_id = ?'
    )->execute([$verifierId]);
}

function format_datetime(?string $value, string $format = 'M j, g:i a'): string
{
    if (!$value) {
        return '—';
    }

    return date($format, strtotime($value));
}

function normalize_datetime_input(string $value): ?string
{
    $date = DateTime::createFromFormat('Y-m-d\TH:i', $value);
    if (!$date || $date->format('Y-m-d\TH:i') !== $value) {
        return null;
    }

    return $date->format('Y-m-d H:i:s');
}

function validate_positive_integer($value, string $label): int
{
    $number = filter_var($value, FILTER_VALIDATE_INT, ['options' => ['min_range' => 1]]);
    if ($number === false) {
        throw new DomainException($label . ' must be a whole number greater than zero.');
    }

    return $number;
}

function validate_positive_amount($value, string $label, bool $allowDecimal): string
{
    if (!is_scalar($value)) {
        throw new DomainException($label . ' must be a positive number.');
    }

    $amount = trim((string) $value);
    $pattern = $allowDecimal ? '/^\d+(?:\.\d{1,2})?$/' : '/^\d+$/';
    if (!preg_match($pattern, $amount) || (float) $amount <= 0 || (float) $amount > 99999999.99) {
        throw new DomainException($label . ' must be a positive number with no more than two decimal places.');
    }

    return number_format((float) $amount, $allowDecimal ? 2 : 0, '.', '');
}

function expire_listings(PDO $pdo): void
{
    $pdo->exec(
        "UPDATE listings SET status = 'expired' WHERE status IN ('active', 'sold_out') AND expires_at <= NOW()"
    );
}

function expire_reservations(PDO $pdo): void
{
    $due = "FROM reservations r JOIN listings l ON l.id = r.listing_id
            WHERE r.status = 'reserved' AND l.expires_at <= NOW()";
    if (!$pdo->query("SELECT 1 $due LIMIT 1")->fetchColumn()) {
        return;
    }

    // The row locks stop two page loads from sending the same notice twice.
    $pdo->beginTransaction();
    try {
        $rows = $pdo->query("SELECT r.id, r.user_id, l.title $due FOR UPDATE")->fetchAll();
        $update = $pdo->prepare("UPDATE reservations SET status = 'expired' WHERE id = ?");
        foreach ($rows as $row) {
            $update->execute([$row['id']]);
            notify_user($pdo, (int) $row['user_id'], 'Reservation expired', 'Your pickup of "' . $row['title'] . '" was not collected before the deadline.');
        }
        $pdo->commit();
    } catch (Throwable $exception) {
        if ($pdo->inTransaction()) {
            $pdo->rollBack();
        }
        throw $exception;
    }
}

// Sign-in limit: 5 wrong passwords per email and network address in 15 minutes.
function login_attempt_key(string $email): string
{
    return hash('sha256', $email . '|' . ($_SERVER['REMOTE_ADDR'] ?? ''));
}

function login_is_blocked(PDO $pdo, string $key): bool
{
    $statement = $pdo->prepare(
        'SELECT 1 FROM login_attempts
         WHERE attempt_key = ? AND failed_attempts >= 5 AND window_started_at > NOW() - INTERVAL 15 MINUTE'
    );
    $statement->execute([$key]);

    return (bool) $statement->fetchColumn();
}

function record_failed_login(PDO $pdo, string $key): void
{
    // MySQL applies these assignments in order, so the count reads the old window start.
    $pdo->prepare(
        'INSERT INTO login_attempts (attempt_key, failed_attempts, window_started_at) VALUES (?, 1, NOW())
         ON DUPLICATE KEY UPDATE
           failed_attempts = IF(window_started_at > NOW() - INTERVAL 15 MINUTE, failed_attempts + 1, 1),
           window_started_at = IF(failed_attempts = 1, NOW(), window_started_at)'
    )->execute([$key]);
}

function role_label(string $role): string
{
    return [
        'student' => 'Student / Staff',
        'provider' => 'Food provider',
        'coordinator' => 'Food coordinator',
        'admin' => 'Administrator',
    ][$role] ?? 'FoodLoop member';
}

function status_class(string $status): string
{
    return in_array($status, ['active', 'collected', 'completed', 'resolved'], true) ? 'status-good'
        : (in_array($status, ['expired', 'cancelled', 'archived', 'disabled'], true) ? 'status-muted' : 'status-warn');
}

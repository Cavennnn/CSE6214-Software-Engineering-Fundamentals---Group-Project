<?php

$user = current_user();
$role = $user['role'];
$tab = (string) ($_GET['tab'] ?? 'home');
$tabsByRole = [
    'student' => ['home', 'explore', 'pickups', 'waste', 'notifications'],
    'provider' => ['home', 'listings', 'collect', 'waste', 'notifications'],
    'coordinator' => ['home', 'network', 'stock', 'distribution', 'collect', 'waste', 'forecast', 'notifications'],
    'admin' => ['home', 'users', 'listings', 'collect', 'notifications'],
];

if (!in_array($tab, $tabsByRole[$role], true)) {
    $tab = 'home';
}

$data = [
    'active_listings' => (int) $pdo->query("SELECT COUNT(*) FROM listings l JOIN users u ON u.id = l.provider_id AND u.status = 'active' AND u.role = 'provider'
         WHERE l.status = 'active' AND l.expires_at > NOW()")->fetchColumn(),
    'collected_meals' => (int) $pdo->query("SELECT COALESCE(SUM(quantity), 0) FROM reservations WHERE status = 'collected'")->fetchColumn(),
    'open_reports' => (int) $pdo->query("SELECT COUNT(*) FROM waste_reports WHERE status = 'open'")->fetchColumn(),
];

$statement = $pdo->prepare(
    'SELECT COALESCE(SUM(read_at IS NULL), 0) AS unread_count, COALESCE(MAX(id), 0) AS latest_id
     FROM notifications WHERE user_id = ?'
);
$statement->execute([$user['id']]);
$notificationSummary = $statement->fetch();
$data['unread_notifications'] = (int) $notificationSummary['unread_count'];
$data['latest_notification_id'] = (int) $notificationSummary['latest_id'];

if ($role === 'coordinator') {
    $data['coordinator_summary'] = [
        'active_partners' => (int) $pdo->query(
            "SELECT COUNT(*) FROM coordinator_contacts WHERE contact_type = 'partner' AND status = 'active'"
        )->fetchColumn(),
        'ready_food' => (int) $pdo->query(
            "SELECT COUNT(*) FROM rescued_food
             WHERE source_pickup_status = 'collected' AND safety_status = 'passed'
               AND safe_until > NOW() AND quantity_available > 0"
        )->fetchColumn(),
        'planned_distributions' => (int) $pdo->query(
            "SELECT COUNT(*) FROM food_distributions WHERE status = 'planned'"
        )->fetchColumn(),
    ];
    if ($tab === 'home') {
        $data['upcoming_distributions'] = $pdo->query(
            "SELECT d.id, d.quantity, d.delivery_mode, d.scheduled_at, f.food_name, f.unit,
                    recipient.name AS recipient_name, volunteer.name AS volunteer_name
             FROM food_distributions d
             JOIN rescued_food f ON f.id = d.food_id
             JOIN coordinator_contacts recipient ON recipient.id = d.recipient_id
             LEFT JOIN coordinator_contacts volunteer ON volunteer.id = d.volunteer_id
             WHERE d.status = 'planned'
             ORDER BY d.scheduled_at ASC LIMIT 5"
        )->fetchAll();
    }
}

if ($role === 'student') {
    $search = trim((string) ($_GET['search'] ?? ''));
    $categoryId = filter_var($_GET['category'] ?? null, FILTER_VALIDATE_INT);
    $sql = "SELECT l.*, c.name AS category, u.name AS provider_name
            FROM listings l JOIN users u ON u.id = l.provider_id AND u.status = 'active' AND u.role = 'provider'
            JOIN categories c ON c.id = l.category_id
            WHERE l.status = 'active' AND l.quantity_available > 0 AND l.expires_at > NOW()";
    $parameters = [];
    if ($search !== '') {
        $sql .= ' AND (l.title LIKE ? OR l.description LIKE ? OR l.pickup_location LIKE ?
                 OR c.name LIKE ? OR l.allergen_info LIKE ?)';
        $needle = '%' . $search . '%';
        array_push($parameters, $needle, $needle, $needle, $needle, $needle);
    }
    if ($categoryId !== false && $categoryId !== null && $categoryId > 0) {
        $sql .= ' AND l.category_id = ?';
        $parameters[] = $categoryId;
    }
    $sql .= ' ORDER BY l.expires_at ASC';
    $statement = $pdo->prepare($sql);
    $statement->execute($parameters);
    $data['listings'] = $statement->fetchAll();
    $data['categories'] = $pdo->query(
        "SELECT DISTINCT c.id, c.name
         FROM categories c JOIN listings l ON l.category_id = c.id
         JOIN users u ON u.id = l.provider_id AND u.status = 'active' AND u.role = 'provider'
         WHERE l.status = 'active' AND l.expires_at > NOW()
         ORDER BY c.name"
    )->fetchAll();
    $statement = $pdo->prepare(
        'SELECT r.*, l.title, c.name AS category, l.allergen_info, l.unit_price,
                l.pickup_location, l.pickup_start, l.expires_at,
                u.name AS provider_name, f.id AS feedback_id
         FROM reservations r JOIN listings l ON l.id = r.listing_id
         JOIN categories c ON c.id = l.category_id
         JOIN users u ON u.id = l.provider_id
         LEFT JOIN feedback f ON f.reservation_id = r.id
         WHERE r.user_id = ? ORDER BY r.created_at DESC'
    );
    $statement->execute([$user['id']]);
    $data['pickups'] = $statement->fetchAll();
    foreach ($data['pickups'] as &$pickup) {
        if (
            $pickup['status'] === 'reserved'
            && strtotime($pickup['expires_at']) > time()
            && (empty($pickup['qr_token']) || empty($pickup['pickup_code']))
        ) {
            $credentials = ensure_collection_credentials($pdo, (int) $pickup['id'], $appKey);
            $pickup['qr_token'] = $credentials['qr_token'];
            $pickup['pickup_code'] = $credentials['pickup_code'];
        }
        if ($pickup['status'] === 'reserved' && strtotime($pickup['expires_at']) <= time()) {
            $pickup['display_status'] = 'expired';
        } else {
            $pickup['display_status'] = $pickup['status'];
        }
    }
    unset($pickup);
    $statement = $pdo->prepare(
        'SELECT COALESCE(SUM(quantity), 0) FROM reservations WHERE user_id = ? AND status = ?'
    );
    $statement->execute([$user['id'], 'collected']);
    $data['personal_collected'] = (int) $statement->fetchColumn();
}

if ($role === 'provider' || ($role === 'admin' && $tab === 'listings')) {
    if ($role === 'provider') {
        $data['listing_categories'] = $pdo->query(
            'SELECT id, name FROM categories ORDER BY name'
        )->fetchAll();
        $statement = $pdo->prepare(
            'SELECT l.*, c.name AS category FROM listings l
             JOIN categories c ON c.id = l.category_id
             WHERE l.provider_id = ? ORDER BY l.created_at DESC'
        );
        $statement->execute([$user['id']]);
        $data['listings'] = $statement->fetchAll();
        $statement = $pdo->prepare(
            "SELECT COALESCE(SUM(quantity), 0) FROM reservations r JOIN listings l ON l.id = r.listing_id
             WHERE l.provider_id = ? AND r.status = 'collected'"
        );
        $statement->execute([$user['id']]);
        $data['provider_collected'] = (int) $statement->fetchColumn();
        $statement = $pdo->prepare(
            'SELECT f.rating, f.comment, f.created_at, u.name AS student_name, l.title
             FROM feedback f JOIN users u ON u.id = f.user_id
             JOIN reservations r ON r.id = f.reservation_id
             JOIN listings l ON l.id = r.listing_id
             WHERE f.provider_id = ? ORDER BY f.created_at DESC LIMIT 8'
        );
        $statement->execute([$user['id']]);
        $data['feedback'] = $statement->fetchAll();
    } else {
        $data['listings'] = $pdo->query(
            'SELECT l.*, c.name AS category, u.name AS provider_name
             FROM listings l
             JOIN categories c ON c.id = l.category_id
             JOIN users u ON u.id = l.provider_id
             ORDER BY l.created_at DESC LIMIT 100'
        )->fetchAll();
    }
}

if ($role === 'coordinator') {
    $data['waste_reports'] = $pdo->query(
        'SELECT w.*, reporter.name AS reporter_name, coordinator.name AS coordinator_name, l.title AS listing_title
         FROM waste_reports w JOIN users reporter ON reporter.id = w.reporter_id
         LEFT JOIN users coordinator ON coordinator.id = w.coordinator_id
         LEFT JOIN listings l ON l.id = w.listing_id
         ORDER BY (w.status = \'open\') DESC, w.created_at DESC LIMIT 100'
    )->fetchAll();
} elseif ($tab === 'waste') {
    $statement = $pdo->prepare(
        'SELECT w.*, reporter.name AS reporter_name, coordinator.name AS coordinator_name, l.title AS listing_title
         FROM waste_reports w JOIN users reporter ON reporter.id = w.reporter_id
         LEFT JOIN users coordinator ON coordinator.id = w.coordinator_id
         LEFT JOIN listings l ON l.id = w.listing_id
         WHERE w.reporter_id = ? ORDER BY w.created_at DESC LIMIT 100'
    );
    $statement->execute([$user['id']]);
    $data['waste_reports'] = $statement->fetchAll();
}

if ($tab === 'waste') {
    if ($role === 'provider') {
        $statement = $pdo->prepare(
            "SELECT id, title FROM listings WHERE provider_id = ? AND status IN ('active', 'sold_out') ORDER BY title"
        );
        $statement->execute([$user['id']]);
        $data['report_listings'] = $statement->fetchAll();
    } elseif ($role === 'student') {
        $data['report_listings'] = $pdo->query(
            "SELECT l.id, l.title FROM listings l
             JOIN users u ON u.id = l.provider_id AND u.status = 'active' AND u.role = 'provider'
             WHERE l.status = 'active' AND l.quantity_available > 0 AND l.expires_at > NOW() ORDER BY l.title"
        )->fetchAll();
    } else {
        $data['report_listings'] = $pdo->query(
            "SELECT id, title FROM listings WHERE status IN ('active', 'sold_out') ORDER BY title"
        )->fetchAll();
    }
}

if ($role === 'coordinator' && $tab === 'network') {
    $data['contacts'] = $pdo->query(
        "SELECT * FROM coordinator_contacts
         ORDER BY FIELD(contact_type, 'partner', 'recipient', 'volunteer'), status, name"
    )->fetchAll();
}

if ($role === 'coordinator' && in_array($tab, ['stock', 'distribution'], true)) {
    $data['partner_contacts'] = $pdo->query(
        "SELECT id, name FROM coordinator_contacts
         WHERE contact_type = 'partner' AND status = 'active' ORDER BY name"
    )->fetchAll();
}

if ($role === 'coordinator' && $tab === 'stock') {
    $data['rescued_food'] = $pdo->query(
        'SELECT f.*, p.name AS partner_name FROM rescued_food f
         JOIN coordinator_contacts p ON p.id = f.partner_id
         ORDER BY (f.safe_until <= NOW()) ASC, f.safe_until ASC, f.created_at DESC LIMIT 100'
    )->fetchAll();
}

if ($role === 'coordinator' && $tab === 'distribution') {
    $data['recipient_contacts'] = $pdo->query(
        "SELECT id, name FROM coordinator_contacts
         WHERE contact_type = 'recipient' AND status = 'active' ORDER BY name"
    )->fetchAll();
    $data['volunteer_contacts'] = $pdo->query(
        "SELECT id, name FROM coordinator_contacts
         WHERE contact_type = 'volunteer' AND status = 'active' ORDER BY name"
    )->fetchAll();
    $data['distributable_food'] = $pdo->query(
        "SELECT id, food_name, quantity_available, unit, safe_until FROM rescued_food
         WHERE source_pickup_status = 'collected' AND safety_status = 'passed'
           AND safe_until > NOW() AND quantity_available > 0
         ORDER BY safe_until ASC"
    )->fetchAll();
    $data['food_distributions'] = $pdo->query(
        'SELECT d.*, f.food_name, f.unit, f.safe_until, recipient.name AS recipient_name, volunteer.name AS volunteer_name
         FROM food_distributions d
         JOIN rescued_food f ON f.id = d.food_id
         JOIN coordinator_contacts recipient ON recipient.id = d.recipient_id
         LEFT JOIN coordinator_contacts volunteer ON volunteer.id = d.volunteer_id
         ORDER BY (d.status = \'planned\') DESC, d.scheduled_at DESC LIMIT 100'
    )->fetchAll();
    $data['legacy_redistributions'] = $pdo->query(
        'SELECT r.*, u.name AS coordinator_name, l.title AS listing_title
         FROM redistributions r JOIN users u ON u.id = r.coordinator_id
         LEFT JOIN listings l ON l.id = r.listing_id ORDER BY r.created_at DESC LIMIT 100'
    )->fetchAll();
}

if ($tab === 'collect') {
    if (in_array($role, ['provider', 'coordinator', 'admin'], true)) {
        $providerFilter = $role === 'provider' ? 'WHERE l.provider_id = ? AND ' : 'WHERE ';
        $statement = $pdo->prepare(
            "SELECT r.id, r.quantity, r.status, r.created_at, l.title, l.pickup_start, l.expires_at,
                    l.provider_id, provider.name AS provider_name, student.name AS student_name
             FROM reservations r JOIN listings l ON l.id = r.listing_id
             JOIN users student ON student.id = r.user_id
             JOIN users provider ON provider.id = l.provider_id
             $providerFilter r.status = 'reserved'
             ORDER BY r.created_at DESC"
        );
        $statement->execute($role === 'provider' ? [$user['id']] : []);
        $data['pending_pickups'] = $statement->fetchAll();
    }
}

if ($role === 'admin' && $tab === 'users') {
    $data['users'] = $pdo->query(
        'SELECT id, name, email, role, points, status, created_at FROM users ORDER BY created_at DESC LIMIT 200'
    )->fetchAll();
}

if ($tab === 'notifications') {
    $statement = $pdo->prepare(
        'SELECT * FROM notifications WHERE user_id = ? ORDER BY created_at DESC LIMIT 100'
    );
    $statement->execute([$user['id']]);
    $data['notifications'] = $statement->fetchAll();
}

if ($role === 'coordinator') {
    $data['leaderboard'] = $pdo->query(
        "SELECT id, name, points FROM users WHERE role = 'provider' AND status = 'active'
         ORDER BY points DESC, name ASC LIMIT 10"
    )->fetchAll();
}

if ($tab === 'forecast') {
    $data['forecast'] = $pdo->query(
        "SELECT c.name AS category,
                COUNT(r.id) AS reservations_30_days,
                COALESCE(SUM(r.quantity), 0) AS reserved_portions_30_days,
                ROUND(SUM(r.quantity) / 30 * 7, 1) AS forecast_next_7_days,
                COALESCE(SUM(CASE WHEN r.status = 'collected' THEN r.quantity ELSE 0 END), 0) AS collected_30_days
         FROM listings l JOIN categories c ON c.id = l.category_id
         LEFT JOIN reservations r ON r.listing_id = l.id AND r.status <> 'cancelled'
             AND r.created_at >= DATE_SUB(NOW(), INTERVAL 30 DAY)
         GROUP BY c.id, c.name ORDER BY reservations_30_days DESC, c.name"
    )->fetchAll();
    $data['distribution_impact'] = $pdo->query(
        "SELECT f.unit, SUM(d.quantity) AS quantity_distributed,
                COUNT(*) AS completed_handoffs, COUNT(DISTINCT d.recipient_id) AS recipient_groups
         FROM food_distributions d JOIN rescued_food f ON f.id = d.food_id
         WHERE d.status = 'completed'
         GROUP BY f.unit ORDER BY f.unit"
    )->fetchAll();
}

$statement = $pdo->prepare(
    'SELECT * FROM notifications WHERE user_id = ? ORDER BY created_at DESC LIMIT 5'
);
$statement->execute([$user['id']]);
$data['recent_notifications'] = $statement->fetchAll();

<?php
$role = $user['role'];
$tabTitles = [
    'home' => 'Overview',
    'explore' => 'Discover food',
    'pickups' => 'My pickups',
    'listings' => $role === 'admin' ? 'Food listings' : 'My listings',
    'waste' => 'Waste reports',
    'network' => 'Food network',
    'stock' => 'Food stock & safety',
    'distribution' => 'Distributions',
    'collect' => 'Confirm Collection',
    'forecast' => 'Planning & impact',
    'users' => 'User management',
    'notifications' => 'Notifications',
];
$navLabels = [
    'home' => ['Overview', '⌂'],
    'explore' => ['Discover food', '⌕'],
    'pickups' => ['My pickups', '▣'],
    'listings' => [$role === 'admin' ? 'Food listings' : 'My listings', '♧'],
    'waste' => ['Waste reports', '↗'],
    'network' => ['Food network', '♧'],
    'stock' => ['Food stock', '▣'],
    'distribution' => ['Distributions', '⇄'],
    'collect' => ['Confirm Collection', '▣'],
    'forecast' => ['Planning & impact', '⌁'],
    'users' => ['User management', '♙'],
    'notifications' => ['Notifications', '♧'],
];
$navItems = [];
foreach (['home', 'explore', 'pickups', 'listings', 'network', 'stock', 'distribution', 'waste', 'collect', 'forecast', 'users', 'notifications'] as $candidate) {
    if (in_array($candidate, $tabsByRole[$role], true)) {
        $navItems[] = $candidate;
    }
}
$displayName = trim(explode(' ', $user['name'])[0]);
$mealCount = $role === 'student' ? ($data['personal_collected'] ?? 0)
    : ($role === 'provider' ? ($data['provider_collected'] ?? 0) : $data['collected_meals']);
$mealWeight = number_format($mealCount * 0.4, 1);
$thirdStatLabel = $role === 'provider' ? 'Recognition points'
    : ($role === 'coordinator' ? 'Food stock ready' : 'Available food listings');
$thirdStatValue = $role === 'provider' ? (int) $user['points']
    : ($role === 'coordinator' ? (int) $data['coordinator_summary']['ready_food'] : (int) $data['active_listings']);
$thirdStatHelp = $role === 'provider' ? '10 points per verified pickup'
    : ($role === 'coordinator' ? 'Safety-checked and within date' : 'Ready to reserve on campus');
$homeLinksByRole = [
    'student' => [
        ['explore', '⌕', 'Find surplus food', 'Browse, filter, and reserve available campus meals.'],
        ['pickups', '▣', 'My pickups', 'View reservations, show pickup QR codes, and leave feedback.'],
        ['waste', '↗', 'Report surplus or waste', 'Send a food report to the campus coordination team.'],
        ['notifications', '♧', 'Notifications', 'See reservation and collection updates.'],
    ],
    'provider' => [
        ['listings', '♧', 'Manage food listings', 'Publish, update, and archive surplus food.'],
        ['collect', '▣', 'Confirm a pickup', 'Scan a student QR code and verify collection.'],
        ['waste', '↗', 'Report surplus or waste', 'Share food and waste details with coordinators.'],
        ['notifications', '♧', 'Notifications', 'Review reservations, feedback, and account updates.'],
    ],
    'coordinator' => [
        ['network', '♧', 'Food network', 'Manage food partners, recipient groups, and volunteers.'],
        ['stock', '▣', 'Rescue food safely', 'Record donations, storage, expiry, and safety checks.'],
        ['distribution', '⇄', 'Plan a distribution', 'Reserve safe stock for a recipient and delivery.'],
        ['waste', '↗', 'Review waste reports', 'Track reports and record how each was resolved.'],
        ['forecast', '⌁', 'Planning & impact', 'Review demand estimates and food-saving activity.'],
    ],
    'admin' => [
        ['users', '♙', 'User management', 'Assign roles and manage account access.'],
        ['listings', '♧', 'Food listings', 'View food shared across the campus.'],
        ['notifications', '♧', 'Notifications', 'See updates for your administrator account.'],
    ],
];
?>
<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <meta name="theme-color" content="#f7f8f3">
    <title>FoodLoop | <?= h($tabTitles[$tab]) ?></title>
    <link rel="stylesheet" href="assets/css/style.css">
    <?php if ($tab === 'collect'): ?><script src="assets/js/vendor/html5-qrcode.min.js?v=2.3.9" defer></script><?php endif; ?>
    <script src="assets/js/app.js?v=<?= (int) filemtime(__DIR__ . '/../../public/assets/js/app.js') ?>" defer></script>
</head>
<body>
<div class="app-shell">
    <aside class="sidebar" aria-label="Main navigation">
        <a class="brand" href="index.php"><span class="brand-mark" aria-hidden="true">🥑</span><span>food<span class="brand-light">loop</span></span></a>
        <div class="nav-label">WORKSPACE</div>
        <nav class="primary-nav">
            <?php foreach ($navItems as $item): ?>
                <a class="nav-link <?= $tab === $item ? 'is-active' : '' ?>" href="index.php?tab=<?= h($item) ?>">
                    <span class="nav-icon" aria-hidden="true"><?= h($navLabels[$item][1]) ?></span>
                    <span><?= h($navLabels[$item][0]) ?></span>
                    <?php if ($item === 'notifications' && $data['unread_notifications'] > 0): ?><span class="nav-count"><?= (int) $data['unread_notifications'] ?></span><?php endif; ?>
                </a>
            <?php endforeach; ?>
        </nav>
        <div class="sidebar-bottom">
            <div class="sidebar-tip">
                <span class="tip-icon" aria-hidden="true">✳</span>
                <p class="tip-title">Good food. Less waste.</p>
                <p>Every rescued meal makes a difference on campus.</p>
                <?php if ($role === 'student'): ?><a href="index.php?tab=explore">Find food <span aria-hidden="true">→</span></a><?php endif; ?>
            </div>
            <div class="profile-button">
                <span class="avatar"><?= h(strtoupper(substr($user['name'], 0, 1))) ?></span>
                <span class="profile-copy"><strong><?= h($user['name']) ?></strong><small><?= h(role_label($role)) ?></small></span>
                <form method="post" class="logout-form"><?= csrf_field() ?><input type="hidden" name="action" value="logout"><button type="submit" class="text-button">Sign out</button></form>
            </div>
        </div>
    </aside>
    <main class="main-content">
        <header class="topbar">
            <a class="mobile-brand brand" href="index.php"><span class="brand-mark" aria-hidden="true">🥑</span><span>food<span class="brand-light">loop</span></span></a>
            <div class="breadcrumb"><span>FoodLoop</span><span aria-hidden="true">/</span><strong><?= h($tabTitles[$tab]) ?></strong></div>
            <div class="topbar-actions"><span class="campus-label"><span class="status-dot"></span> MMU Campus</span><a class="icon-button notification-button" href="index.php?tab=notifications" aria-label="Notifications">♧<?php if ($data['unread_notifications']): ?><span class="notification-dot"></span><?php endif; ?></a><form method="post" class="topbar-logout"><?= csrf_field() ?><input type="hidden" name="action" value="logout"><button class="text-button" type="submit">Sign out</button></form></div>
        </header>
        <div class="page-content">
            <?php if ($role === 'student' && $tab === 'home'): ?>
                <form class="mobile-food-search" action="index.php" method="get" role="search">
                    <input type="hidden" name="tab" value="explore">
                    <span aria-hidden="true">⌕</span>
                    <label class="sr-only" for="mobile-food-search">Search available food</label>
                    <input id="mobile-food-search" type="search" name="search" placeholder="Search meals, snacks, or cafes">
                    <button type="submit" aria-label="Search food">→</button>
                </form>
            <?php endif; ?>
            <?php if ($flash && empty($flash['popup'])): ?><div class="alert alert-<?= h($flash['type']) ?>" role="status"><?= h($flash['message']) ?></div><?php endif; ?>
            <section class="welcome-row">
                <div>
                    <h1><?= $tab === 'home' ? 'Good day, ' . h($displayName) : h($tabTitles[$tab]) ?></h1>
                </div>
                <?php if ($role === 'student'): ?><a class="text-link" href="index.php?tab=explore">Browse available food <span aria-hidden="true">↗</span></a><?php endif; ?>
            </section>

            <?php if ($tab === 'home'): ?>
                <section class="hero-banner">
                    <div class="hero-copy">
                        <span class="hero-kicker"><span aria-hidden="true">✳</span> YOUR CAMPUS, MORE SUSTAINABLE</span>
                        <h2><?= $role === 'student' ? 'Good food deserves another chance.' : ($role === 'provider' ? 'Share surplus. Earn recognition.' : 'Coordinate a campus with less waste.') ?></h2>
                        <p><?= $role === 'student' ? 'Discover surplus meals, reserve what you need, and collect with your personal QR code.' : ($role === 'provider' ? 'List safe, surplus food for pickup and earn 10 points for every completed collection.' : ($role === 'admin' ? 'Manage campus accounts and keep FoodLoop access organized.' : 'Connect food partners with safe storage, recipients, and reliable deliveries.')) ?></p>
                        <?php if ($role === 'student'): ?><a class="hero-button" href="index.php?tab=explore">Explore available food <span aria-hidden="true">→</span></a><?php elseif ($role === 'provider'): ?><a class="hero-button" href="index.php?tab=listings">Manage food listings <span aria-hidden="true">→</span></a><?php elseif ($role === 'admin'): ?><a class="hero-button" href="index.php?tab=users">Manage campus accounts <span aria-hidden="true">→</span></a><?php else: ?><a class="hero-button" href="index.php?tab=network">Open food network <span aria-hidden="true">→</span></a><?php endif; ?>
                    </div>
                    <div class="hero-art" aria-hidden="true"><span class="hero-sparkle sparkle-one">✳</span><span class="hero-plate"><span>🥑</span></span><span class="hero-leaf leaf-one">⌁</span><span class="hero-orbit"></span></div>
                    <span class="hero-decoration" aria-hidden="true"></span>
                </section>
                <?php if ($role === 'student'): ?>
                    <nav class="mobile-category-strip" aria-label="Browse food categories">
                        <a href="index.php?tab=explore">All food</a>
                        <?php foreach ($data['categories'] as $category): ?>
                            <a href="index.php?tab=explore&amp;category=<?= (int) $category['id'] ?>"><?= h($category['name']) ?></a>
                        <?php endforeach; ?>
                    </nav>
                <?php endif; ?>
                <section class="stats-grid" aria-label="FoodLoop summary">
                    <article class="stat-card"><div class="stat-icon stat-icon-green">▣</div><div class="stat-details"><span><?= $role === 'student' ? 'Your meals collected' : 'Meals collected' ?></span><strong><?= (int) $mealCount ?></strong><small>Confirmed through FoodLoop</small></div></article>
                    <article class="stat-card"><div class="stat-icon stat-icon-orange">♧</div><div class="stat-details"><span>Estimated food saved</span><strong><?= h($mealWeight) ?> <em>kg</em></strong><small>Based on 0.4 kg per collected meal</small></div></article>
                    <article class="stat-card"><div class="stat-icon stat-icon-purple">✦</div><div class="stat-details"><span><?= h($thirdStatLabel) ?></span><strong><?= $thirdStatValue ?></strong><small><?= h($thirdStatHelp) ?></small></div></article>
                </section>
                <?php if ($role === 'coordinator'): ?>
                    <section class="stats-grid compact-stats"><article class="stat-card"><div class="stat-icon stat-icon-orange">!</div><div class="stat-details"><span>Open waste reports</span><strong><?= (int) $data['open_reports'] ?></strong><small>Awaiting coordinator review</small></div></article><article class="stat-card"><div class="stat-icon stat-icon-green">⇄</div><div class="stat-details"><span>Planned distributions</span><strong><?= (int) $data['coordinator_summary']['planned_distributions'] ?></strong><small>Scheduled handoffs</small></div></article><article class="stat-card"><div class="stat-icon stat-icon-purple">♧</div><div class="stat-details"><span>Active food partners</span><strong><?= (int) $data['coordinator_summary']['active_partners'] ?></strong><small>Sources available to coordinate</small></div></article></section>
                <?php endif; ?>
                <section class="section-block workspace-section" aria-labelledby="workspace-heading">
                    <div class="section-heading"><div><h2 id="workspace-heading"><?= $role === 'admin' ? 'Administrator workspace' : 'Quick access' ?></h2><p><?= $role === 'admin' ? 'Open any campus management feature from one place.' : 'Jump straight to the tasks available in your FoodLoop account.' ?></p></div></div>
                    <div class="workspace-grid">
                        <?php foreach ($homeLinksByRole[$role] as [$linkTab, $icon, $title, $description]): ?>
                            <a class="workspace-card" href="index.php?tab=<?= h($linkTab) ?>">
                                <span class="workspace-icon" aria-hidden="true"><?= h($icon) ?></span>
                                <span class="workspace-card-copy"><strong><?= h($title) ?></strong><small><?= h($description) ?></small></span>
                                <span class="workspace-arrow" aria-hidden="true">→</span>
                            </a>
                        <?php endforeach; ?>
                    </div>
                </section>
                <?php if ($role === 'student'): ?>
                    <section class="section-block home-food-section">
                        <div class="section-heading"><div><div class="heading-line"><h2>Fresh finds near you</h2><span class="live-pill"><span></span> LIVE</span></div><p>Available surplus food, ordered by collection deadline.</p></div><a class="view-all-link" href="index.php?tab=explore">View all <span>→</span></a></div>
                        <?php $cards = array_slice($data['listings'], 0, 3); include __DIR__ . '/partials/listing-cards.php'; ?>
                    </section>
                    <section class="reservation-panel">
                        <div class="reservation-heading"><div class="reservation-title-wrap"><span class="reservation-icon">▣</span><div><h2>Your next pickup</h2><p>Remember to show the QR code when you collect.</p></div></div><a href="index.php?tab=pickups">My pickups →</a></div>
                        <?php $nextPickup = null; foreach ($data['pickups'] as $pickup) { if ($pickup['status'] === 'reserved') { $nextPickup = $pickup; break; } } ?>
                        <?php if ($nextPickup): ?><div class="pickup-row"><span class="pickup-illustration">🥗</span><div class="pickup-info"><strong><?= h($nextPickup['title']) ?></strong><span><?= h($nextPickup['provider_name']) ?> · <?= h($nextPickup['pickup_location']) ?></span></div><span class="pickup-time"><?= h(format_datetime($nextPickup['pickup_start'])) ?></span><span class="pickup-status"><span></span> Reserved</span></div><?php else: ?><p class="empty-inline">No upcoming pickups. Browse available food to reserve your first meal.</p><?php endif; ?>
                    </section>
                <?php elseif ($role === 'provider'): ?>
                    <section class="section-block"><div class="section-heading"><div><div class="heading-line"><h2>Your provider recognition</h2></div><p>Points are awarded only after verified collections.</p></div></div>
                        <div class="recognition-card"><div><span class="recognition-number"><?= (int) $user['points'] ?></span><span class="recognition-label">FoodLoop points</span></div><a class="primary-button" href="index.php?tab=collect">Confirm a pickup <span>→</span></a></div>
                    </section>
                    <?php if (!empty($data['feedback'])): ?><section class="section-block"><div class="section-heading"><div><h2>Recent student feedback</h2><p>Comments from completed collections.</p></div></div><?php foreach ($data['feedback'] as $review): ?><article class="feedback-card"><strong><?= h($review['title']) ?> · <?= str_repeat('★', (int) $review['rating']) ?></strong><p><?= h($review['comment']) ?></p><small><?= h($review['student_name']) ?> · <?= h(format_datetime($review['created_at'])) ?></small></article><?php endforeach; ?></section><?php endif; ?>
                <?php elseif ($role === 'coordinator'): ?>
                    <section class="section-block"><div class="section-heading"><div><h2>Next food handoffs</h2><p>Upcoming deliveries and recipient pickups.</p></div><a class="view-all-link" href="index.php?tab=distribution">View all distributions →</a></div>
                        <?php if ($data['upcoming_distributions']): ?><div class="table-wrap"><table><thead><tr><th>Food</th><th>Recipient</th><th>Quantity</th><th>How</th><th>Scheduled</th></tr></thead><tbody><?php foreach ($data['upcoming_distributions'] as $distribution): ?><tr><td><strong><?= h($distribution['food_name']) ?></strong></td><td><?= h($distribution['recipient_name']) ?></td><td><?= h($distribution['quantity']) ?> <?= h($distribution['unit']) ?></td><td><?= $distribution['delivery_mode'] === 'volunteer_delivery' ? 'Volunteer delivery' : 'Recipient pickup' ?><?php if ($distribution['volunteer_name']): ?><small class="table-subtext"><?= h($distribution['volunteer_name']) ?></small><?php endif; ?></td><td><?= h(format_datetime($distribution['scheduled_at'])) ?></td></tr><?php endforeach; ?></tbody></table></div><?php else: ?><div class="empty-panel">No handoffs are scheduled. Start by adding a food partner and recording a safe donation.</div><?php endif; ?>
                    </section>
                <?php endif; ?>
                <?php if ($data['recent_notifications']): ?><section class="section-block"><div class="section-heading"><div><h2>Recent updates</h2></div><a class="view-all-link" href="index.php?tab=notifications">All notifications →</a></div><div class="notification-list"><?php foreach ($data['recent_notifications'] as $notification): ?><article class="notification-card <?= $notification['read_at'] ? '' : 'is-unread' ?>"><strong><?= h($notification['title']) ?></strong><p><?= h($notification['message']) ?></p><small><?= h(format_datetime($notification['created_at'])) ?></small></article><?php endforeach; ?></div></section><?php endif; ?>
            <?php elseif ($tab === 'explore'): ?>
                <section class="section-block">
                    <div class="section-heading"><div><div class="heading-line"><h2>Available food</h2><span class="live-pill"><span></span> LIVE</span></div><p>Reserve what you need and collect it during the pickup window.</p></div></div>
                    <form method="get" class="listing-toolbar"><input type="hidden" name="tab" value="explore"><label class="search-box"><span aria-hidden="true">⌕</span><input type="search" name="search" value="<?= h($_GET['search'] ?? '') ?>" placeholder="Search meals, cafes, locations" aria-label="Search listings"></label><label class="filter-label">Category<select name="category"><option value="">All categories</option><?php foreach ($data['categories'] as $categoryOption): ?><option value="<?= (int) $categoryOption['id'] ?>" <?= ((string) ($_GET['category'] ?? '') === (string) $categoryOption['id']) ? 'selected' : '' ?>><?= h($categoryOption['name']) ?></option><?php endforeach; ?></select></label><button class="primary-button" type="submit">Search</button></form>
                    <?php $cards = $data['listings']; include __DIR__ . '/partials/listing-cards.php'; ?>
                </section>
            <?php elseif ($tab === 'pickups'): ?>
                <section class="section-block"><div class="section-heading"><div><h2>Your reservations and collection history</h2><p>Show the QR code to the provider when collecting reserved food.</p></div></div>
                    <?php if ($data['pickups']): ?><div class="pickup-list"><?php foreach ($data['pickups'] as $pickup): ?><article class="pickup-card">
                        <div class="pickup-card-main"><img class="pickup-food-image" src="assets/images/food-placeholder.svg" alt="Food item"><div class="pickup-card-details"><span class="eyebrow"><?= h($pickup['category']) ?> · <?= (int) $pickup['quantity'] ?> portion(s)</span><h3><?= h($pickup['title']) ?></h3><p>Provided by <?= h($pickup['provider_name']) ?></p><p>Pickup location: <?= h($pickup['pickup_location']) ?></p><p>Pickup window: <?= h(format_datetime($pickup['pickup_start'])) ?> · Expires <?= h(format_datetime($pickup['expires_at'])) ?></p><p>Price: <?= (float) $pickup['unit_price'] > 0 ? 'RM ' . h(number_format((float) $pickup['unit_price'], 2)) . ' per portion (RM ' . h(number_format((float) $pickup['unit_price'] * (int) $pickup['quantity'], 2)) . ' total)' : 'Free' ?></p><p>Allergens: <?= h(trim((string) ($pickup['allergen_info'] ?? '')) ?: 'Not provided') ?></p><?php if (!empty($pickup['collected_at'])): ?><p>Collected at <?= h(format_datetime($pickup['collected_at'])) ?> (Kuala Lumpur time)</p><?php endif; ?><span class="status-pill <?= h(status_class($pickup['display_status'])) ?>"><?= h(ucfirst($pickup['display_status'])) ?></span></div>
                            <?php if ($pickup['status'] === 'reserved' && $pickup['display_status'] !== 'expired' && !empty($pickup['qr_token'])): $qrImage = (new \chillerlan\QRCode\QRCode())->render($pickup['qr_token']); ?><div class="pickup-qr"><img src="<?= h($qrImage) ?>" alt="One-time collection QR code for reservation <?= (int) $pickup['id'] ?>"><small>Manual pickup code</small><strong class="pickup-code"><?= h($pickup['pickup_code']) ?></strong></div><?php endif; ?>
                        </div>
                        <div class="pickup-card-actions">
                            <?php if ($pickup['status'] === 'reserved' && strtotime($pickup['pickup_start']) > time()): ?><form method="post"><?= csrf_field() ?><input type="hidden" name="action" value="cancel_reservation"><input type="hidden" name="return_tab" value="pickups"><input type="hidden" name="reservation_id" value="<?= (int) $pickup['id'] ?>"><button class="secondary-button" type="submit">Cancel pickup</button></form>
                            <?php elseif ($pickup['status'] === 'collected' && !$pickup['feedback_id']): ?><form method="post" class="feedback-form"><?= csrf_field() ?><input type="hidden" name="action" value="submit_feedback"><input type="hidden" name="return_tab" value="pickups"><input type="hidden" name="reservation_id" value="<?= (int) $pickup['id'] ?>"><label>Rating<select name="rating" required><option value="">Choose</option><?php for ($rating = 5; $rating >= 1; $rating--): ?><option value="<?= $rating ?>"><?= $rating ?> star<?= $rating === 1 ? '' : 's' ?></option><?php endfor; ?></select></label><label class="feedback-comment">Feedback<input type="text" name="comment" maxlength="2000" required placeholder="How was your pickup?"></label><button class="primary-button" type="submit">Send feedback</button></form>
                            <?php elseif ($pickup['feedback_id']): ?><span class="subtle-copy">Feedback submitted — thank you.</span><?php endif; ?>
                        </div>
                    </article><?php endforeach; ?></div><?php else: ?><div class="empty-panel">You have no pickups yet. <a href="index.php?tab=explore">Browse available food →</a></div><?php endif; ?>
                </section>
            <?php elseif ($tab === 'listings'): ?>
                <?php if ($role === 'provider'): ?>
                    <section class="section-block"><div class="section-heading"><div><h2>Post surplus food</h2><p>Choose a pickup start time and a clear expiry deadline.</p></div></div>
                        <form method="post" class="panel form-grid"><?= csrf_field() ?><input type="hidden" name="action" value="save_listing"><input type="hidden" name="return_tab" value="listings">
                            <label class="field-label">Food name<input name="title" maxlength="160" required placeholder="e.g. Vegetable rice bowls"></label><label class="field-label">Category<select name="category_id" required><option value="">Choose a category</option><?php foreach ($data['listing_categories'] as $categoryOption): ?><option value="<?= (int) $categoryOption['id'] ?>"><?= h($categoryOption['name']) ?></option><?php endforeach; ?></select></label>
                            <label class="field-label">Available portions<input type="number" name="quantity" min="1" required></label><label class="field-label">Pickup location<input name="pickup_location" maxlength="190" required placeholder="Cafe or campus location"></label>
                            <label class="field-label">Pickup start<input type="datetime-local" name="pickup_start" required></label><label class="field-label">Pickup deadline<input type="datetime-local" name="expires_at" required></label>
                            <input type="hidden" name="price_enabled" value="0"><div class="full-span listing-price-control"><button class="secondary-button" type="button" data-price-toggle aria-expanded="false">Set a price</button><div class="listing-price-fields" data-price-fields hidden><label class="field-label">Price per portion (MYR)<input name="unit_price" type="number" min="0.01" max="99999999.99" step="0.01" placeholder="e.g. 5.00"><small>Leave this off to offer the food for free.</small></label></div></div>
                            <label class="field-label full-span">Allergen information<textarea name="allergen_info" rows="2" maxlength="2000" placeholder="List known allergens or leave blank if not provided"></textarea></label>
                            <label class="field-label full-span">Description<textarea name="description" rows="3" maxlength="5000" required placeholder="Describe the food and any important details"></textarea></label>
                            <div class="full-span"><button class="primary-button" type="submit">Publish listing <span>→</span></button></div>
                        </form>
                    </section>
                <?php endif; ?>
                <section class="section-block"><div class="section-heading"><div><h2><?= $role === 'admin' ? 'All food listings' : 'Your current and past listings' ?></h2><p>Listings expire automatically at the provider-selected deadline.</p></div></div>
                    <?php if ($data['listings']): ?><div class="table-wrap"><table><thead><tr><?php if ($role === 'admin'): ?><th>Provider</th><?php endif; ?><th>Food</th><th>Category</th><th>Price</th><th>Allergens</th><th>Available</th><th>Pickup start</th><th>Pickup deadline</th><th>Status</th><?php if ($role === 'provider'): ?><th>Manage</th><?php endif; ?></tr></thead><tbody>
                    <?php foreach ($data['listings'] as $listing): ?><tr>
                        <?php if ($role === 'admin'): ?><td><?= h($listing['provider_name']) ?></td><?php endif; ?><td><strong><?= h($listing['title']) ?></strong><small class="table-subtext"><?= h($listing['pickup_location']) ?></small></td><td><?= h($listing['category']) ?></td><td><?= (float) $listing['unit_price'] > 0 ? 'RM ' . h(number_format((float) $listing['unit_price'], 2)) . ' / portion' : 'Free' ?></td><td><?= h(trim((string) ($listing['allergen_info'] ?? '')) ?: 'Not provided') ?></td><td><?= (int) $listing['quantity_available'] ?> / <?= (int) $listing['quantity_total'] ?></td><td><?= h(format_datetime($listing['pickup_start'])) ?></td><td><?= h(format_datetime($listing['expires_at'])) ?></td><td><span class="status-pill <?= h(status_class($listing['status'])) ?>"><?= h(ucfirst(str_replace('_', ' ', $listing['status']))) ?></span></td>
                        <?php if ($role === 'provider'): ?><td class="table-actions">
                            <?php if (in_array($listing['status'], ['active', 'sold_out'], true)): ?><details class="inline-editor"><summary>Edit</summary><form method="post" class="editor-form"><?= csrf_field() ?><input type="hidden" name="action" value="save_listing"><input type="hidden" name="return_tab" value="listings"><input type="hidden" name="listing_id" value="<?= (int) $listing['id'] ?>">
                                <label class="field-label">Name<input name="title" value="<?= h($listing['title']) ?>" maxlength="160" required></label><label class="field-label">Category<select name="category_id" required><?php foreach ($data['listing_categories'] as $categoryOption): ?><option value="<?= (int) $categoryOption['id'] ?>" <?= (int) $listing['category_id'] === (int) $categoryOption['id'] ? 'selected' : '' ?>><?= h($categoryOption['name']) ?></option><?php endforeach; ?></select></label><label class="field-label">Set available portions<input name="quantity" type="number" min="0" value="<?= (int) $listing['quantity_available'] ?>" required></label><input type="hidden" name="original_quantity" value="<?= (int) $listing['quantity_available'] ?>"><label class="field-label">Location<input name="pickup_location" value="<?= h($listing['pickup_location']) ?>" maxlength="190" required></label><label class="field-label">Pickup start<input type="datetime-local" name="pickup_start" value="<?= h(date('Y-m-d\TH:i', strtotime($listing['pickup_start']))) ?>" required></label><label class="field-label">Pickup deadline<input type="datetime-local" name="expires_at" value="<?= h(date('Y-m-d\TH:i', strtotime($listing['expires_at']))) ?>" required></label><input type="hidden" name="price_enabled" value="<?= (float) $listing['unit_price'] > 0 ? '1' : '0' ?>"><div class="full-span listing-price-control"><button class="secondary-button" type="button" data-price-toggle aria-expanded="<?= (float) $listing['unit_price'] > 0 ? 'true' : 'false' ?>"><?= (float) $listing['unit_price'] > 0 ? 'Keep it free' : 'Set a price' ?></button><div class="listing-price-fields" data-price-fields <?= (float) $listing['unit_price'] > 0 ? '' : 'hidden' ?>><label class="field-label">Price per portion (MYR)<input name="unit_price" type="number" min="0.01" max="99999999.99" step="0.01" value="<?= h(number_format((float) $listing['unit_price'], 2, '.', '')) ?>" <?= (float) $listing['unit_price'] > 0 ? 'required' : '' ?>></label></div></div><label class="field-label full-span">Allergen information<textarea name="allergen_info" rows="2" maxlength="2000" placeholder="List known allergens or leave blank if not provided"><?= h($listing['allergen_info'] ?? '') ?></textarea></label><label class="field-label full-span">Description<textarea name="description" rows="3" maxlength="5000" required><?= h($listing['description']) ?></textarea></label><button class="primary-button" type="submit">Save changes</button></form></details>
                            <?php endif; ?>
                            <?php if (in_array($listing['status'], ['active', 'sold_out'], true)): ?><form method="post" class="inline-form"><?= csrf_field() ?><input type="hidden" name="action" value="archive_listing"><input type="hidden" name="return_tab" value="listings"><input type="hidden" name="listing_id" value="<?= (int) $listing['id'] ?>"><button class="text-button" type="submit">Archive</button></form><?php endif; ?>
                        </td><?php endif; ?>
                    </tr><?php endforeach; ?></tbody></table></div><?php else: ?><div class="empty-panel">No food listings yet. Use the form above to share surplus food.</div><?php endif; ?>
                </section>
            <?php elseif ($tab === 'waste'): ?>
                <section class="section-block"><div class="section-heading"><div><h2>Report surplus or food waste</h2><p>Send a report to the food coordination team.</p></div></div>
                    <form method="post" class="panel form-grid"><?= csrf_field() ?><input type="hidden" name="action" value="report_waste"><input type="hidden" name="return_tab" value="waste">
                        <label class="field-label">Food category<input name="category" maxlength="80" required placeholder="e.g. Prepared meals"></label><label class="field-label">Estimated quantity (kg)<input type="number" name="quantity_kg" min="0.01" max="999999" step="0.01" required></label>
                        <label class="field-label">Related listing (optional)<select name="listing_id"><option value="0">Not linked to a listing</option><?php foreach ($data['report_listings'] ?? [] as $listing): ?><option value="<?= (int) $listing['id'] ?>"><?= h($listing['title']) ?></option><?php endforeach; ?></select></label>
                        <label class="field-label full-span">Details<textarea name="description" rows="3" maxlength="5000" required placeholder="Describe the surplus, condition, and location"></textarea></label><div class="full-span"><button class="primary-button" type="submit">Submit report</button></div>
                    </form>
                </section>
                <?php if ($role === 'coordinator'): ?><section class="section-block"><div class="section-heading"><div><h2>Campus waste reports</h2><p>Review and record the resolution for each report.</p></div></div>
                    <?php if ($data['waste_reports']): ?><div class="report-list"><?php foreach ($data['waste_reports'] as $report): ?><article class="report-card"><div class="report-card-heading"><div><span class="eyebrow"><?= h($report['category']) ?> · <?= h($report['quantity_kg']) ?> kg</span><h3><?= h($report['listing_title'] ?: 'Campus food report') ?></h3><p><?= h($report['description']) ?></p></div><span class="status-pill <?= h(status_class($report['status'])) ?>"><?= h(ucfirst($report['status'])) ?></span></div><small>By <?= h($report['reporter_name']) ?> · <?= h(format_datetime($report['created_at'])) ?></small>
                        <?php if ($report['status'] === 'open'): ?><form method="post" class="resolution-form"><?= csrf_field() ?><input type="hidden" name="action" value="resolve_waste"><input type="hidden" name="return_tab" value="waste"><input type="hidden" name="report_id" value="<?= (int) $report['id'] ?>"><label class="field-label">Resolution note<input name="resolution_notes" required maxlength="2000" placeholder="How was this report addressed?"></label><button class="primary-button" type="submit">Resolve report</button></form><?php elseif ($report['resolution_notes']): ?><p class="resolution-note"><strong>Resolution:</strong> <?= h($report['resolution_notes']) ?></p><?php endif; ?>
                    </article><?php endforeach; ?></div><?php else: ?><div class="empty-panel">No waste reports have been submitted.</div><?php endif; ?>
                </section><?php else: ?><section class="section-block"><div class="section-heading"><div><h2>Your recent reports</h2></div></div><?php if ($data['waste_reports']): ?><div class="table-wrap"><table><thead><tr><th>Category</th><th>Quantity</th><th>Submitted</th><th>Status</th><th>Resolution</th></tr></thead><tbody><?php foreach ($data['waste_reports'] as $report): ?><tr><td><?= h($report['category']) ?></td><td><?= h($report['quantity_kg']) ?> kg</td><td><?= h(format_datetime($report['created_at'])) ?></td><td><span class="status-pill <?= h(status_class($report['status'])) ?>"><?= h(ucfirst($report['status'])) ?></span></td><td><?= h($report['resolution_notes'] ?: '—') ?></td></tr><?php endforeach; ?></tbody></table></div><?php else: ?><div class="empty-panel">No reports from your account yet.</div><?php endif; ?></section><?php endif; ?>
            <?php elseif ($tab === 'network'): ?>
                <section class="section-block"><div class="section-heading"><div><h2>Add a food network contact</h2><p>Keep source partners, recipient groups, and volunteers in one directory.</p></div></div>
                    <form method="post" class="panel form-grid"><?= csrf_field() ?><input type="hidden" name="action" value="save_coordinator_contact"><input type="hidden" name="return_tab" value="network">
                        <label class="field-label">Contact type<select name="contact_type" required><option value="partner">Food source partner</option><option value="recipient">Recipient organization</option><option value="volunteer">Volunteer</option></select></label>
                        <label class="field-label">Organization or person<input name="name" maxlength="160" required placeholder="e.g. Community Pantry or Alex Tan"></label>
                        <label class="field-label">Organization type<input name="organization_type" maxlength="80" placeholder="Restaurant, farm, shelter, volunteer group"></label>
                        <label class="field-label">Contact person<input name="contact_person" maxlength="120" placeholder="Optional"></label>
                        <label class="field-label">Email<input type="email" name="email" maxlength="190" placeholder="Optional if phone is provided"></label>
                        <label class="field-label">Phone<input name="phone" maxlength="40" placeholder="Optional if email is provided"></label>
                        <label class="field-label">Location<input name="location" maxlength="190" placeholder="Pickup, storage, or delivery area"></label>
                        <label class="field-label full-span">Notes<textarea name="notes" rows="2" maxlength="4000" placeholder="Useful coordination details"></textarea></label>
                        <div class="full-span"><button class="primary-button" type="submit">Add to food network</button></div>
                    </form>
                </section>
                <?php foreach (['partner' => 'Food source partners', 'recipient' => 'Recipient organizations', 'volunteer' => 'Volunteers'] as $contactType => $contactHeading): ?>
                    <section class="section-block"><div class="section-heading"><div><h2><?= h($contactHeading) ?></h2><p><?= $contactType === 'partner' ? 'Supermarkets, farms, cafes, hotels, and other food sources.' : ($contactType === 'recipient' ? 'Pantries, shelters, community centres, and other recipient groups.' : 'People available to help pack or deliver food.') ?></p></div></div>
                        <?php $groupContacts = array_values(array_filter($data['contacts'], static function ($contact) use ($contactType) { return $contact['contact_type'] === $contactType; })); ?>
                        <?php if ($groupContacts): ?><div class="operation-list"><?php foreach ($groupContacts as $contact): ?><article class="operation-card">
                            <div class="operation-card-heading"><div><span class="eyebrow"><?= h($contact['organization_type'] ?: ucfirst($contactType)) ?><?php if ($contact['location']): ?> · <?= h($contact['location']) ?><?php endif; ?></span><h3><?= h($contact['name']) ?></h3><p><?= h($contact['contact_person'] ?: 'Contact person not specified') ?><?php if ($contact['email']): ?> · <?= h($contact['email']) ?><?php endif; ?><?php if ($contact['phone']): ?> · <?= h($contact['phone']) ?><?php endif; ?></p><?php if ($contact['notes']): ?><p><?= h($contact['notes']) ?></p><?php endif; ?></div><span class="status-pill <?= $contact['status'] === 'active' ? 'status-good' : 'status-muted' ?>"><?= h(ucfirst($contact['status'])) ?></span></div>
                            <div class="operation-card-actions"><details class="inline-editor"><summary>Edit details</summary><form method="post" class="editor-form"><?= csrf_field() ?><input type="hidden" name="action" value="save_coordinator_contact"><input type="hidden" name="return_tab" value="network"><input type="hidden" name="contact_id" value="<?= (int) $contact['id'] ?>"><input type="hidden" name="contact_type" value="<?= h($contactType) ?>">
                                <label class="field-label">Organization or person<input name="name" value="<?= h($contact['name']) ?>" maxlength="160" required></label><label class="field-label">Organization type<input name="organization_type" value="<?= h($contact['organization_type']) ?>" maxlength="80"></label><label class="field-label">Contact person<input name="contact_person" value="<?= h($contact['contact_person']) ?>" maxlength="120"></label><label class="field-label">Email<input type="email" name="email" value="<?= h($contact['email']) ?>" maxlength="190"></label><label class="field-label">Phone<input name="phone" value="<?= h($contact['phone']) ?>" maxlength="40"></label><label class="field-label">Location<input name="location" value="<?= h($contact['location']) ?>" maxlength="190"></label><label class="field-label full-span">Notes<textarea name="notes" rows="2" maxlength="4000"><?= h($contact['notes']) ?></textarea></label><button class="primary-button" type="submit">Save contact</button>
                            </form></details><form method="post" class="inline-form"><?= csrf_field() ?><input type="hidden" name="action" value="toggle_coordinator_contact"><input type="hidden" name="return_tab" value="network"><input type="hidden" name="contact_id" value="<?= (int) $contact['id'] ?>"><button class="text-button" type="submit"><?= $contact['status'] === 'active' ? 'Deactivate' : 'Reactivate' ?></button></form></div>
                        </article><?php endforeach; ?></div><?php else: ?><div class="empty-panel">No <?= strtolower(h($contactHeading)) ?> added yet.</div><?php endif; ?>
                    </section>
                <?php endforeach; ?>
            <?php elseif ($tab === 'stock'): ?>
                <section class="section-block"><div class="section-heading"><div><h2>Record rescued food</h2><p>Log its source, amount, safe-until time, storage, and food-safety check before distribution.</p></div></div>
                    <?php if ($data['partner_contacts']): ?><form method="post" class="panel form-grid"><?= csrf_field() ?><input type="hidden" name="action" value="save_rescued_food"><input type="hidden" name="return_tab" value="stock">
                        <label class="field-label">Food source<select name="partner_id" required><option value="">Choose an active partner</option><?php foreach ($data['partner_contacts'] as $partner): ?><option value="<?= (int) $partner['id'] ?>"><?= h($partner['name']) ?></option><?php endforeach; ?></select></label>
                        <label class="field-label">Source pickup<select name="source_pickup_status" required><option value="collected">Already collected</option><option value="scheduled">Schedule a partner pickup</option></select></label>
                        <label class="field-label">Partner pickup time<input type="datetime-local" name="source_pickup_at"><small>Required only when scheduling a pickup.</small></label>
                        <label class="field-label">Food name<input name="food_name" maxlength="160" required placeholder="e.g. Vegetable meal boxes"></label>
                        <label class="field-label">Category<input name="category" maxlength="60" required placeholder="Meals, Bakery, Produce"></label>
                        <label class="field-label">Quantity<input type="number" name="quantity" min="0.01" step="any" required><small>Use whole numbers for portions and boxes; kilograms can use decimals.</small></label>
                        <label class="field-label">Unit<select name="unit" required><option value="portions">Portions</option><option value="kg">Kilograms</option><option value="boxes">Boxes</option></select></label>
                        <label class="field-label">Safe until<input type="datetime-local" name="safe_until" required></label>
                        <label class="field-label">Storage needed<select name="storage_type" required><option value="ambient">Room temperature / dry</option><option value="chilled">Chilled</option><option value="frozen">Frozen</option></select></label>
                        <label class="field-label">Temperature (°C)<input type="number" name="temperature_c" min="-50" max="100" step="0.1"><small>Required before clearing chilled or frozen food as safe.</small></label>
                        <label class="field-label">Safety check<select name="safety_status" required><option value="pending">Not checked yet</option><option value="passed">Checked and safe</option><option value="hold">Hold — do not distribute</option></select><small>Check condition, expiry, hygiene, and applicable dietary requirements.</small></label>
                        <label class="field-label">Halal status<select name="halal_status" required><option value="not_checked">Not checked</option><option value="halal">Halal</option><option value="not_halal">Not Halal</option></select></label>
                        <label class="field-label">Allergens or handling notes<input name="allergen_notes" maxlength="4000" placeholder="e.g. Contains nuts; keep chilled"></label>
                        <label class="field-label full-span">Other notes<textarea name="notes" rows="2" maxlength="4000" placeholder="Collection or storage details"></textarea></label>
                        <div class="full-span"><button class="primary-button" type="submit">Add rescued food</button></div>
                    </form><?php else: ?><div class="empty-panel">Add an active food source partner first. <a href="index.php?tab=network">Open the food network →</a></div><?php endif; ?>
                </section>
                <section class="section-block"><div class="section-heading"><div><h2>Food stock &amp; safety</h2><p>Only food marked “Checked and safe” and still within date can be scheduled.</p></div></div>
                    <?php if ($data['rescued_food']): ?><div class="operation-list"><?php foreach ($data['rescued_food'] as $food): ?>
                        <?php $foodState = strtotime($food['safe_until']) <= time() ? 'Expired' : ($food['source_pickup_status'] === 'cancelled' ? 'Pickup cancelled' : ($food['source_pickup_status'] === 'scheduled' ? 'Pickup scheduled' : ((float) $food['quantity_available'] <= 0 ? 'Distributed' : ($food['safety_status'] === 'passed' ? 'Ready' : ($food['safety_status'] === 'hold' ? 'On hold' : 'Safety check pending'))))); ?>
                        <article class="operation-card"><div class="operation-card-heading"><div><span class="eyebrow"><?= h($food['category']) ?> · From <?= h($food['partner_name']) ?></span><h3><?= h($food['food_name']) ?></h3><p><?= h($food['quantity_available']) ?> / <?= h($food['quantity_received']) ?> <?= h($food['unit']) ?> available · <?= h(ucfirst($food['storage_type'])) ?> storage · Safe until <?= h(format_datetime($food['safe_until'])) ?></p><p><?php if ($food['source_pickup_status'] === 'scheduled'): ?>Partner pickup: <?= h(format_datetime($food['source_pickup_at'])) ?><?php elseif ($food['source_pickup_status'] === 'cancelled'): ?>Partner pickup cancelled<?php else: ?>Collected <?= h(format_datetime($food['source_collected_at'])) ?><?php endif; ?><?php if ($food['temperature_c'] !== null): ?> · <?= h($food['temperature_c']) ?> °C checked <?= h(format_datetime($food['temperature_checked_at'])) ?><?php endif; ?></p><p>Safety: <?= h(ucfirst(str_replace('_', ' ', $food['safety_status']))) ?> · Halal: <?= h($food['halal_status'] === 'not_checked' ? 'Not checked' : ($food['halal_status'] === 'halal' ? 'Halal' : 'Not Halal')) ?><?php if ($food['allergen_notes']): ?> · <?= h($food['allergen_notes']) ?><?php endif; ?></p><?php if ($food['notes']): ?><p><?= h($food['notes']) ?></p><?php endif; ?></div><span class="status-pill <?= $foodState === 'Ready' ? 'status-good' : ($foodState === 'Expired' || $foodState === 'Distributed' || $foodState === 'Pickup cancelled' ? 'status-muted' : 'status-warn') ?>"><?= h($foodState) ?></span></div>
                            <div class="operation-card-actions">
                                <?php if ($food['source_pickup_status'] === 'scheduled'): ?><form method="post" class="inline-form"><?= csrf_field() ?><input type="hidden" name="action" value="mark_rescued_food_collected"><input type="hidden" name="return_tab" value="stock"><input type="hidden" name="food_id" value="<?= (int) $food['id'] ?>"><button class="secondary-button small-button" type="submit">Mark source pickup collected</button></form><form method="post" class="inline-form"><?= csrf_field() ?><input type="hidden" name="action" value="cancel_rescued_food_pickup"><input type="hidden" name="return_tab" value="stock"><input type="hidden" name="food_id" value="<?= (int) $food['id'] ?>"><button class="text-button" type="submit">Cancel pickup</button></form><?php endif; ?>
                                <details class="inline-editor"><summary>Update safety details</summary><form method="post" class="editor-form"><?= csrf_field() ?><input type="hidden" name="action" value="update_rescued_food"><input type="hidden" name="return_tab" value="stock"><input type="hidden" name="food_id" value="<?= (int) $food['id'] ?>">
                                    <?php if ($food['source_pickup_status'] === 'scheduled'): ?><label class="field-label">Partner pickup time<input type="datetime-local" name="source_pickup_at" value="<?= h(date('Y-m-d\TH:i', strtotime($food['source_pickup_at']))) ?>" required></label><?php endif; ?>
                                    <label class="field-label">Safe until<input type="datetime-local" name="safe_until" value="<?= h(date('Y-m-d\TH:i', strtotime($food['safe_until']))) ?>" required></label><label class="field-label">Storage<select name="storage_type"><option value="ambient" <?= $food['storage_type'] === 'ambient' ? 'selected' : '' ?>>Room temperature / dry</option><option value="chilled" <?= $food['storage_type'] === 'chilled' ? 'selected' : '' ?>>Chilled</option><option value="frozen" <?= $food['storage_type'] === 'frozen' ? 'selected' : '' ?>>Frozen</option></select></label><label class="field-label">Temperature (°C)<input type="number" name="temperature_c" min="-50" max="100" step="0.1" value="<?= h($food['temperature_c']) ?>"></label><label class="field-label">Safety check<select name="safety_status"><option value="pending" <?= $food['safety_status'] === 'pending' ? 'selected' : '' ?>>Not checked yet</option><option value="passed" <?= $food['safety_status'] === 'passed' ? 'selected' : '' ?>>Checked and safe</option><option value="hold" <?= $food['safety_status'] === 'hold' ? 'selected' : '' ?>>Hold — do not distribute</option></select></label><label class="field-label">Halal status<select name="halal_status"><option value="not_checked" <?= $food['halal_status'] === 'not_checked' ? 'selected' : '' ?>>Not checked</option><option value="halal" <?= $food['halal_status'] === 'halal' ? 'selected' : '' ?>>Halal</option><option value="not_halal" <?= $food['halal_status'] === 'not_halal' ? 'selected' : '' ?>>Not Halal</option></select></label><label class="field-label full-span">Allergens or handling notes<input name="allergen_notes" value="<?= h($food['allergen_notes']) ?>" maxlength="4000"></label><label class="field-label full-span">Safety and handoff notes<textarea name="notes" rows="2" maxlength="4000"><?= h($food['notes']) ?></textarea></label><button class="primary-button" type="submit">Save safety details</button>
                                </form></details>
                            </div>
                        </article>
                    <?php endforeach; ?></div><?php else: ?><div class="empty-panel">No rescued food recorded yet. Add a partner, then record its first donation above.</div><?php endif; ?>
                </section>
            <?php elseif ($tab === 'distribution'): ?>
                <section class="section-block"><div class="section-heading"><div><h2>Plan a food handoff</h2><p>Choose cleared stock, a recipient, and how the food will get there.</p></div></div>
                    <?php if ($data['distributable_food'] && $data['recipient_contacts']): ?><form method="post" class="panel form-grid"><?= csrf_field() ?><input type="hidden" name="action" value="plan_food_distribution"><input type="hidden" name="return_tab" value="distribution">
                        <label class="field-label full-span">Food stock<select name="food_id" required><option value="">Choose safe, available food</option><?php foreach ($data['distributable_food'] as $food): ?><option value="<?= (int) $food['id'] ?>"><?= h($food['food_name']) ?> · <?= h($food['quantity_available']) ?> <?= h($food['unit']) ?> · safe until <?= h(format_datetime($food['safe_until'])) ?></option><?php endforeach; ?></select></label>
                        <label class="field-label">Recipient organization<select name="recipient_id" required><option value="">Choose a recipient</option><?php foreach ($data['recipient_contacts'] as $recipient): ?><option value="<?= (int) $recipient['id'] ?>"><?= h($recipient['name']) ?></option><?php endforeach; ?></select></label>
                        <label class="field-label">Quantity<input type="number" name="quantity" min="0.01" step="any" required><small>Use whole numbers for portions and boxes; kilograms can use decimals.</small></label>
                        <label class="field-label">Handoff method<select name="delivery_mode" required><option value="recipient_pickup">Recipient collects</option><option value="volunteer_delivery">Volunteer delivers</option></select></label>
                        <label class="field-label">Volunteer<select name="volunteer_id"><option value="0">No volunteer assigned</option><?php foreach ($data['volunteer_contacts'] as $volunteer): ?><option value="<?= (int) $volunteer['id'] ?>"><?= h($volunteer['name']) ?></option><?php endforeach; ?></select><small>Required for volunteer delivery.</small></label>
                        <label class="field-label">Scheduled time<input type="datetime-local" name="scheduled_at" required></label>
                        <label class="field-label full-span">Handoff notes<textarea name="notes" rows="2" maxlength="4000" placeholder="Optional delivery or pickup instructions"></textarea></label>
                        <div class="full-span"><button class="primary-button" type="submit">Schedule distribution</button></div>
                    </form><?php else: ?><div class="empty-panel">Before scheduling, add an active recipient and record food that has passed its safety check. <a href="index.php?tab=network">Manage food network →</a> · <a href="index.php?tab=stock">Manage food stock →</a></div><?php endif; ?>
                </section>
                <section class="section-block"><div class="section-heading"><div><h2>Distribution schedule</h2><p>Mark a handoff delivered or cancel it to return its food to stock.</p></div></div>
                    <?php if ($data['food_distributions']): ?><div class="operation-list"><?php foreach ($data['food_distributions'] as $distribution): ?><article class="operation-card"><div class="operation-card-heading"><div><span class="eyebrow"><?= h($distribution['quantity']) ?> <?= h($distribution['unit']) ?> · <?= $distribution['delivery_mode'] === 'volunteer_delivery' ? 'Volunteer delivery' : 'Recipient pickup' ?></span><h3><?= h($distribution['food_name']) ?> → <?= h($distribution['recipient_name']) ?></h3><p><?= h(format_datetime($distribution['scheduled_at'])) ?><?php if ($distribution['volunteer_name']): ?> · Volunteer: <?= h($distribution['volunteer_name']) ?><?php endif; ?></p><?php if ($distribution['notes']): ?><p><?= h($distribution['notes']) ?></p><?php endif; ?></div><span class="status-pill <?= h(status_class($distribution['status'])) ?>"><?= h(ucfirst($distribution['status'])) ?></span></div>
                            <?php if ($distribution['status'] === 'planned'): ?><div class="operation-card-actions">
                                <?php if (strtotime($distribution['scheduled_at']) <= time() && strtotime($distribution['safe_until']) > time()): ?><form method="post" class="inline-form"><?= csrf_field() ?><input type="hidden" name="action" value="complete_food_distribution"><input type="hidden" name="return_tab" value="distribution"><input type="hidden" name="distribution_id" value="<?= (int) $distribution['id'] ?>"><button class="primary-button small-button" type="submit">Mark delivered</button></form>
                                <?php elseif (strtotime($distribution['safe_until']) <= time()): ?><span class="subtle-copy">Food is past its safe-until time; cancel this handoff.</span>
                                <?php else: ?><span class="subtle-copy">Available to mark delivered after the scheduled time.</span><?php endif; ?>
                                <form method="post" class="inline-form"><?= csrf_field() ?><input type="hidden" name="action" value="cancel_food_distribution"><input type="hidden" name="return_tab" value="distribution"><input type="hidden" name="distribution_id" value="<?= (int) $distribution['id'] ?>"><button class="text-button" type="submit">Cancel plan</button></form>
                            </div><?php elseif ($distribution['completed_at']): ?><p class="subtle-copy">Delivered <?= h(format_datetime($distribution['completed_at'])) ?></p><?php endif; ?>
                        </article><?php endforeach; ?></div><?php else: ?><div class="empty-panel">No distributions planned yet.</div><?php endif; ?>
                </section>
                <?php if ($data['legacy_redistributions']): ?><section class="section-block"><details class="legacy-history"><summary>Earlier listing allocations</summary><div class="table-wrap"><table><thead><tr><th>Food</th><th>Recipient</th><th>Quantity</th><th>Coordinator</th><th>Date</th><th>Notes</th></tr></thead><tbody><?php foreach ($data['legacy_redistributions'] as $entry): ?><tr><td><?= h($entry['listing_title'] ?: 'Food record') ?></td><td><?= h($entry['recipient']) ?></td><td><?= (int) $entry['quantity'] ?></td><td><?= h($entry['coordinator_name']) ?></td><td><?= h(format_datetime($entry['created_at'])) ?></td><td><?= h($entry['notes']) ?></td></tr><?php endforeach; ?></tbody></table></div></details></section><?php endif; ?>
            <?php elseif ($tab === 'collect'): ?>
                <section class="section-block collection-workflow">
                    <div class="section-heading"><div><h2>Confirm Collection</h2><p>Take a photo of the student's QR code or choose an image. FoodLoop decodes the image on this device and does not upload or save it.</p></div></div>
                    <form id="collection-form" class="panel form-stack collection-form"><?= csrf_field() ?><input type="hidden" name="action" value="validate_collection"><input type="hidden" name="verification_method" id="verification-method"><input type="hidden" name="verification_proof" id="verification-proof"><input type="hidden" name="reservation_id" id="verified-reservation-id">
                        <div class="scan-actions">
                            <button class="primary-button scan-button" type="button" id="take-qr-photo"><span aria-hidden="true">▣</span> Take QR Photo</button>
                            <button class="secondary-button scan-upload-button" type="button" id="choose-qr-image"><span aria-hidden="true">▧</span> Choose QR Image</button>
                        </div>
                        <input id="qr-photo-input" class="sr-only" type="file" accept="image/*" capture="environment">
                        <input id="qr-gallery-input" class="sr-only" type="file" accept="image/*">
                        <div id="qr-reader" hidden></div>
                        <div class="verification-divider"><span>OR</span></div>
                        <label class="field-label" for="manual-pickup-code">Enter Pickup Code<input id="manual-pickup-code" type="text" inputmode="text" autocomplete="off" maxlength="8" placeholder="8-character code"></label>
                        <button class="secondary-button" type="button" id="verify-pickup-code">Verify Code</button>
                        <p class="scan-help" id="collection-status" role="status" aria-live="polite"></p>
                        <article class="verification-result" id="collection-result" hidden>
                            <div class="verification-valid"><span aria-hidden="true">✓</span><strong>Valid Reservation</strong></div>
                            <dl class="reservation-details"><div><dt>Student</dt><dd data-reservation-field="student_name"></dd></div><div><dt>Reservation ID</dt><dd data-reservation-field="id"></dd></div><div><dt>Food</dt><dd data-reservation-field="food_name"></dd></div><div><dt>Quantity</dt><dd data-reservation-field="quantity"></dd></div><div><dt>Pickup location</dt><dd data-reservation-field="pickup_location"></dd></div><div><dt>Pickup time</dt><dd data-reservation-field="pickup_time"></dd></div><div><dt>Status</dt><dd data-reservation-field="status"></dd></div></dl>
                            <div class="verification-actions"><button class="primary-button" type="button" id="confirm-collection">Confirm Collection</button><button class="secondary-button" type="button" id="cancel-verification">Cancel</button></div>
                        </article>
                    </form>
                </section>
                <section class="section-block"><div class="section-heading"><div><h2>Pending collections</h2><p>Reserved pickups awaiting provider or coordinator confirmation.</p></div></div><?php if ($data['pending_pickups']): ?><div class="table-wrap"><table><thead><tr><?php if ($role !== 'provider'): ?><th>Provider</th><?php endif; ?><th>Student</th><th>Food</th><th>Quantity</th><th>Pickup window</th></tr></thead><tbody><?php foreach ($data['pending_pickups'] as $pending): ?><tr data-reservation-row="<?= (int) $pending['id'] ?>"><?php if ($role !== 'provider'): ?><td><?= h($pending['provider_name']) ?></td><?php endif; ?><td><?= h($pending['student_name']) ?></td><td><?= h($pending['title']) ?></td><td><?= (int) $pending['quantity'] ?></td><td><?= h(format_datetime($pending['pickup_start'])) ?> – <?= h(format_datetime($pending['expires_at'])) ?></td></tr><?php endforeach; ?></tbody></table></div><?php else: ?><div class="empty-panel" id="no-pending-pickups">No reserved pickups are waiting for confirmation.</div><?php endif; ?></section>
            <?php elseif ($tab === 'forecast'): ?>
                <section class="section-block"><div class="section-heading"><div><h2>Demand by food category</h2><p>Portions expected in the next 7 days, from reservations in the last 30 days.</p></div></div>
                    <?php if ($data['forecast']): ?><div class="table-wrap"><table><thead><tr><th>Category</th><th>Reservations (30 days)</th><th>Portions reserved (30 days)</th><th>Portions collected (30 days)</th><th>Estimated portions (next 7 days)</th></tr></thead><tbody><?php foreach ($data['forecast'] as $forecast): ?><tr><td><strong><?= h($forecast['category']) ?></strong></td><td><?= (int) $forecast['reservations_30_days'] ?></td><td><?= (int) $forecast['reserved_portions_30_days'] ?></td><td><?= (int) $forecast['collected_30_days'] ?></td><td><?= h($forecast['forecast_next_7_days'] ?? 'No estimate available') ?></td></tr><?php endforeach; ?></tbody></table></div><p class="subtle-copy forecast-note">Estimate = portions reserved in the last 30 days (cancelled ones excluded) ÷ 30 × 7. It is a planning guide, not a guarantee.</p><?php else: ?><div class="empty-panel">Reservation history will appear here as food is reserved.</div><?php endif; ?>
                    <section class="section-block"><div class="section-heading"><div><h2>Completed food distributions</h2><p>Rescue totals are shown separately by unit so portions, kilograms, and boxes are not mixed together.</p></div></div>
                        <?php if ($data['distribution_impact']): ?><div class="table-wrap"><table><thead><tr><th>Unit</th><th>Quantity delivered</th><th>Completed handoffs</th><th>Recipient groups</th></tr></thead><tbody><?php foreach ($data['distribution_impact'] as $impact): ?><tr><td><?= h(ucfirst($impact['unit'])) ?></td><td><?= h($impact['quantity_distributed']) ?></td><td><?= (int) $impact['completed_handoffs'] ?></td><td><?= (int) $impact['recipient_groups'] ?></td></tr><?php endforeach; ?></tbody></table></div><?php else: ?><div class="empty-panel">Completed food distributions will appear here.</div><?php endif; ?>
                    </section>
                    <section class="section-block"><div class="section-heading"><div><h2>Provider recognition leaderboard</h2><p>Points are earned through provider-confirmed QR collection.</p></div></div><div class="table-wrap"><table><thead><tr><th>Rank</th><th>Provider</th><th>Points</th></tr></thead><tbody><?php foreach ($data['leaderboard'] as $index => $provider): ?><tr><td><?= $index + 1 ?></td><td><?= h($provider['name']) ?></td><td><?= (int) $provider['points'] ?></td></tr><?php endforeach; ?></tbody></table></div></section>
                </section>
            <?php elseif ($tab === 'users'): ?>
                <section class="section-block"><div class="section-heading"><div><h2>Manage campus accounts</h2><p>Assign a role or disable an account. Disabled users cannot sign in.</p></div></div>
                    <?php if ($data['users']): ?><div class="table-wrap"><table><thead><tr><th>Name</th><th>Email</th><th>Points</th><th>Role &amp; status</th><th>Save</th></tr></thead><tbody><?php foreach ($data['users'] as $account): $userFormId = 'user-form-' . (int) $account['id']; ?><tr><td><?= h($account['name']) ?></td><td><?= h($account['email']) ?></td><td><?= (int) $account['points'] ?></td><td><form id="<?= h($userFormId) ?>" method="post" class="user-edit-form"><?= csrf_field() ?><input type="hidden" name="action" value="update_user"><input type="hidden" name="return_tab" value="users"><input type="hidden" name="user_id" value="<?= (int) $account['id'] ?>"><select name="role" aria-label="Role for <?= h($account['name']) ?>"><?php foreach (['student', 'provider', 'coordinator', 'admin'] as $accountRole): ?><option value="<?= h($accountRole) ?>" <?= $account['role'] === $accountRole ? 'selected' : '' ?>><?= h(role_label($accountRole)) ?></option><?php endforeach; ?></select><select name="status" aria-label="Status for <?= h($account['name']) ?>"><option value="active" <?= $account['status'] === 'active' ? 'selected' : '' ?>>Active</option><option value="disabled" <?= $account['status'] === 'disabled' ? 'selected' : '' ?>>Disabled</option></select></form></td><td><button form="<?= h($userFormId) ?>" class="secondary-button small-button" type="submit">Save</button></td></tr><?php endforeach; ?></tbody></table></div><?php else: ?><div class="empty-panel">No user accounts found.</div><?php endif; ?>
                </section>
            <?php elseif ($tab === 'notifications'): ?>
                <section class="section-block"><div class="section-heading"><div><h2>Notifications</h2><p>Reservation, collection, report, and redistribution updates.</p></div></div><?php if ($data['notifications']): ?><div class="notification-list"><?php foreach ($data['notifications'] as $notification): ?><article class="notification-card <?= $notification['read_at'] ? '' : 'is-unread' ?>"><div><strong><?= h($notification['title']) ?></strong><p><?= h($notification['message']) ?></p><small><?= h(format_datetime($notification['created_at'])) ?></small></div><?php if (!$notification['read_at']): ?><form method="post"><?= csrf_field() ?><input type="hidden" name="action" value="mark_notification_read"><input type="hidden" name="return_tab" value="notifications"><input type="hidden" name="notification_id" value="<?= (int) $notification['id'] ?>"><button class="text-button" type="submit">Mark read</button></form><?php endif; ?></article><?php endforeach; ?></div><?php else: ?><div class="empty-panel">You are all caught up.</div><?php endif; ?></section>
            <?php endif; ?>
            <footer class="page-footer"><span>Made for a campus with less waste <span aria-hidden="true">♥</span></span><span>FoodLoop <span class="footer-divider">·</span> MMU Campus</span></footer>
        </div>
    </main>
</div>
<dialog class="collection-dialog" id="collection-dialog" aria-labelledby="collection-dialog-title" aria-describedby="collection-dialog-message" data-popup-title="<?= $flash && !empty($flash['popup']) ? h($flash['popup_title'] ?? 'Success!') : '' ?>" data-popup-message="<?= $flash && !empty($flash['popup']) ? h($flash['message']) : '' ?>" data-notification-cursor="<?= (int) ($data['latest_notification_id'] ?? 0) ?>" data-current-role="<?= h($role) ?>" data-current-tab="<?= h($tab) ?>">
    <div class="collection-dialog-icon" aria-hidden="true">✓</div>
    <h2 id="collection-dialog-title">Success!</h2>
    <p id="collection-dialog-message"></p>
    <button class="collection-dialog-continue" id="collection-dialog-continue" type="button">Continue</button>
</dialog>
</body>
</html>

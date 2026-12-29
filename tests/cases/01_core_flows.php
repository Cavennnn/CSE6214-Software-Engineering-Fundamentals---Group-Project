<?php

/** Sign-in, page rendering, reserve, collect, feedback and coordinator basics. */
$roles = [
    'student' => ['home', 'explore', 'pickups', 'waste', 'notifications'],
    'provider' => ['home', 'listings', 'collect', 'waste', 'notifications'],
    'coordinator' => ['home', 'network', 'stock', 'distribution', 'collect', 'waste', 'forecast', 'notifications'],
    'admin' => ['home', 'users', 'listings', 'collect', 'notifications'],
];
foreach ($roles as $role => $tabs) {
    $client = $t->as($role);
    $broken = [];
    foreach ($tabs as $tab) {
        $client->get("?tab=$tab");
        if ($client->code !== 200 || preg_match('/(Warning|Notice|Fatal error|Deprecated)<\/b>/', $client->body)) {
            $broken[] = $tab;
        }
    }
    $t->check("$role pages render" . ($broken ? ': ' . implode(', ', $broken) : ''), !$broken);
}

$t->visitor()->post(['action' => 'register', 'name' => 'New Person', 'email' => 'new@foodloop.local', 'password' => 'LongPassword1!']);
$t->check('registration creates a student', $t->value("SELECT role FROM users WHERE email = 'new@foodloop.local'") === 'student');

$provider = $t->as('provider');
$student = $t->as('student');
$listing = $t->listing($provider, 'Core listing');
$t->check('provider creates a listing', $listing > 0);
$reservation = $t->reserve($student, $listing, 2);
$t->check('reserving takes stock', (int) $t->value('SELECT quantity_available FROM listings WHERE id = ?', [$listing]) === 3);
$t->check('over-reserving is refused', $t->reserve($student, $listing, 99) === 0);

$code = $t->value('SELECT pickup_code FROM reservations WHERE id = ?', [$reservation]);
$verify = ['verification_method' => 'manual', 'verification_proof' => $code];
$provider->get('?tab=collect');
$provider->post(['action' => 'validate_collection'] + $verify);
$t->check('collection before pickup start is refused', $provider->code === 422);

$t->db->exec("UPDATE listings SET pickup_start = DATE_SUB(NOW(), INTERVAL 1 MINUTE) WHERE id = $listing");
$provider->get('?tab=collect');
$provider->post(['action' => 'validate_collection', 'verification_method' => 'qr',
    'verification_proof' => $t->value('SELECT qr_token FROM reservations WHERE id = ?', [$reservation])]);
$t->check('a valid QR code is accepted', $provider->code === 200);
$provider->get('?tab=collect');
$provider->post(['action' => 'validate_collection', 'verification_method' => 'qr',
    'verification_proof' => "FL1:$reservation:" . str_repeat('a', 48) . ':' . str_repeat('b', 64)]);
$t->check('a tampered QR code is refused', $provider->code === 422);

$points = (int) $t->value('SELECT points FROM users WHERE id = ?', [$t->userId('provider')]);
$provider->get('?tab=collect');
$provider->post(['action' => 'complete_collection', 'reservation_id' => $reservation] + $verify);
$t->check('collection completes', $t->value('SELECT status FROM reservations WHERE id = ?', [$reservation]) === 'collected');
$provider->get('?tab=collect');
$provider->post(['action' => 'complete_collection', 'reservation_id' => $reservation] + $verify);
$t->check('a second collection is refused', $provider->code === 422);
$t->check('points are awarded once', (int) $t->value('SELECT points FROM users WHERE id = ?', [$t->userId('provider')]) === $points + 10);

$student->get('?tab=pickups');
$student->post(['action' => 'submit_feedback', 'reservation_id' => $reservation, 'rating' => 5, 'comment' => 'Good']);
$t->check('feedback is saved', (int) $t->value('SELECT COUNT(*) FROM feedback') === 1);

$student->get('?tab=waste');
$student->post(['action' => 'report_waste', 'category' => 'Rice', 'quantity_kg' => '1.5', 'description' => 'Leftover', 'listing_id' => 0]);
$report = (int) $t->value('SELECT MAX(id) FROM waste_reports');
$coordinator = $t->as('coordinator');
$coordinator->get('?tab=waste');
$coordinator->post(['action' => 'resolve_waste', 'report_id' => $report, 'resolution_notes' => 'Composted']);
$t->check('coordinator resolves a waste report', $t->value('SELECT status FROM waste_reports WHERE id = ?', [$report]) === 'resolved');

foreach (['partner', 'recipient'] as $type) {
    $coordinator->get('?tab=network');
    $coordinator->post(['action' => 'save_coordinator_contact', 'contact_type' => $type, 'name' => "Test $type", 'phone' => '012']);
}
$coordinator->get('?tab=stock');
$coordinator->post(['action' => 'save_rescued_food', 'partner_id' => $t->value("SELECT id FROM coordinator_contacts WHERE contact_type = 'partner'"),
    'source_pickup_status' => 'collected', 'food_name' => 'Buns', 'category' => 'Bakery', 'quantity' => '10', 'unit' => 'portions',
    'safe_until' => Harness::inputTime(86400), 'storage_type' => 'ambient', 'safety_status' => 'passed', 'halal_status' => 'halal']);
$food = (int) $t->value('SELECT MAX(id) FROM rescued_food');
$t->check('rescued food is recorded', $food > 0);
$coordinator->get('?tab=distribution');
$coordinator->post(['action' => 'plan_food_distribution', 'food_id' => $food, 'volunteer_id' => 0, 'quantity' => '4',
    'recipient_id' => $t->value("SELECT id FROM coordinator_contacts WHERE contact_type = 'recipient'"),
    'delivery_mode' => 'recipient_pickup', 'scheduled_at' => Harness::inputTime(3600)]);
$t->check('planning a distribution reserves stock', (float) $t->value('SELECT quantity_available FROM rescued_food WHERE id = ?', [$food]) === 6.0);
$coordinator->get('?tab=distribution');
$coordinator->post(['action' => 'cancel_food_distribution', 'distribution_id' => $t->value('SELECT MAX(id) FROM food_distributions')]);
$t->check('cancelling it returns the stock', (float) $t->value('SELECT quantity_available FROM rescued_food WHERE id = ?', [$food]) === 10.0);

$student->get('?tab=home');
$student->post(['action' => 'update_user', 'user_id' => 1, 'role' => 'admin', 'status' => 'active']);
$t->check('a student cannot manage users', $student->code === 403);
$visitor = $t->visitor();
$visitor->post(['action' => 'login', 'email' => 'student@foodloop.local', 'password' => DEMO_PASSWORD, 'csrf_token' => 'bad']);
$t->check('a bad form token is refused', $visitor->code === 400);

<?php

/** Cancellation cut-off and reservation expiry. */
$provider = $t->as('provider');
$student = $t->as('student');
$status = static fn (string $table, int $id) => $t->value("SELECT status FROM $table WHERE id = ?", [$id]);
$cancel = static function (int $reservation) use ($student): void {
    $student->get('?tab=pickups');
    $student->post(['action' => 'cancel_reservation', 'return_tab' => 'pickups', 'reservation_id' => $reservation]);
};

$listing = $t->listing($provider, 'Cancel before pickup');
$reservation = $t->reserve($student, $listing, 2);
$cancel($reservation);
$t->check('cancelling before pickup start works', $status('reservations', $reservation) === 'cancelled');
$t->check('it returns the stock', (int) $t->value('SELECT quantity_available FROM listings WHERE id = ?', [$listing]) === 5);

$listing = $t->listing($provider, 'Sold out then cancelled', ['quantity' => 1]);
$reservation = $t->reserve($student, $listing);
$cancel($reservation);
$t->check('a sold-out listing becomes active again', $status('listings', $listing) === 'active');

$listing = $t->listing($provider, 'Archived listing');
$reservation = $t->reserve($student, $listing);
$provider->get('?tab=listings');
$provider->post(['action' => 'archive_listing', 'listing_id' => $listing]);
$cancel($reservation);
$t->check('an archived listing stays archived', $status('listings', $listing) === 'archived');

$listing = $t->listing($provider, 'Pickup already started');
$reservation = $t->reserve($student, $listing);
$t->db->exec("UPDATE listings SET pickup_start = DATE_SUB(NOW(), INTERVAL 1 MINUTE) WHERE id = $listing");
$cancel($reservation);
$t->check('cancelling after pickup start is refused', $status('reservations', $reservation) === 'reserved');
$t->check('and the button is gone', !str_contains($student->get('?tab=pickups'), 'name="reservation_id" value="' . $reservation . '"'));

$listing = $t->listing($provider, 'Will expire');
$reservation = $t->reserve($student, $listing);
$t->db->exec("UPDATE listings SET pickup_start = DATE_SUB(NOW(), INTERVAL 2 HOUR), expires_at = DATE_SUB(NOW(), INTERVAL 1 HOUR) WHERE id = $listing");
$student->get('?tab=pickups');
$student->get('?tab=pickups');
$t->check('a missed reservation is stored as expired', $status('reservations', $reservation) === 'expired');
$t->check('the student is told once', (int) $t->value("SELECT COUNT(*) FROM notifications WHERE user_id = ? AND title = 'Reservation expired'", [$t->userId('student')]) === 1);
$provider->get('?tab=collect');
$provider->post(['action' => 'validate_collection', 'verification_method' => 'manual',
    'verification_proof' => $t->value('SELECT pickup_code FROM reservations WHERE id = ?', [$reservation])]);
$t->check('an expired reservation cannot be collected', $provider->code === 422 && str_contains($provider->body, 'expired'));

<?php

/** The student gets one notice for each reservation event. */
$provider = $t->as('provider');
$student = $t->as('student');
$count = static fn (string $title) => (int) $t->value('SELECT COUNT(*) FROM notifications WHERE user_id = ? AND title = ?', [$t->userId('student'), $title]);

$listing = $t->listing($provider, 'Notice listing');
$reservation = $t->reserve($student, $listing);
$t->check('reserving notifies the student', $count('Reservation confirmed') === 1);
$student->get('?tab=pickups');
$student->post(['action' => 'cancel_reservation', 'reservation_id' => $reservation]);
$student->post(['action' => 'cancel_reservation', 'reservation_id' => $reservation]);
$t->check('cancelling notifies the student once', $count('Reservation cancelled') === 1);

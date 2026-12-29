<?php

/** The forecast counts portions, not the number of reservations. */
$provider = $t->as('provider');
$student = $t->as('student');
$coordinator = $t->as('coordinator');
$t->db->exec('DELETE FROM feedback');
$t->db->exec('DELETE FROM reservations');
$t->check('it says when there is no history', str_contains($coordinator->get('?tab=forecast'), 'No estimate available'));
$listing = $t->listing($provider, 'Forecast listing', ['quantity' => 40]);
$t->reserve($student, $listing, 20);
$t->reserve($student, $listing, 10);
// 30 portions in 30 days is 7.0 portions in 7 days.
$t->check('30 portions in 30 days gives 7.0 for 7 days', preg_match('/<strong>Meals<\/strong><\/td><td>2<\/td><td>30<\/td><td>\d+<\/td><td>7\.0</', $coordinator->get('?tab=forecast')) === 1);

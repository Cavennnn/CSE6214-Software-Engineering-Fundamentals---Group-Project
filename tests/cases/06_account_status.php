<?php

/** A disabled provider's listings are hidden and cannot be reserved. */
$provider = $t->as('provider');
$student = $t->as('student');
$listing = $t->listing($provider, 'Status listing');
$admin = $t->as('admin');
$setStatus = static function (string $status) use ($admin, $t): void {
    $admin->get('?tab=users');
    $admin->post(['action' => 'update_user', 'user_id' => $t->userId('provider'), 'role' => 'provider', 'status' => $status]);
};

$setStatus('disabled');
$t->check('listings of a disabled provider are hidden', !str_contains($student->get('?tab=explore'), 'Status listing'));
$t->check('they cannot be reserved', $t->reserve($student, $listing) === 0);
$setStatus('active');
$t->check('they return when the account is enabled', str_contains($student->get('?tab=explore'), 'Status listing'));
$t->check('and can be reserved again', $t->reserve($student, $listing) > 0);

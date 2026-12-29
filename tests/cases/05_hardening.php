<?php

/** Sign-in limits and safe handling of bad input. */
$guesser = $t->visitor();
for ($attempt = 0; $attempt < 5; $attempt++) {
    $guesser->login('admin@foodloop.local', 'wrong-password');
}
$t->check('the right password is refused after 5 wrong ones', !$guesser->login('admin@foodloop.local')->signedIn());
$t->check('another account is not affected', $t->as('student')->signedIn());
$t->db->exec("UPDATE login_attempts SET window_started_at = DATE_SUB(NOW(), INTERVAL 16 MINUTE)");
$t->check('sign-in works again after 15 minutes', $t->as('admin')->signedIn());

$provider = $t->as('provider');
$clean = static fn () => $provider->code < 500 && !preg_match('/Fatal error|SQLSTATE|Warning<\/b>/', $provider->body);
$t->listing($provider, 'Too long', ['description' => str_repeat('x', 70000)]);
$t->check('an oversized description is refused cleanly', $clean() && str_contains($provider->body, 'field limits'));
$t->listing($provider, 'Array input', ['description' => ['a']]);
$t->check('unexpected input does not show a PHP error', $clean());
$t->listing($provider, 'Huge quantity', ['quantity' => '99999999999']);
$t->check('a database error shows a friendly message', $clean() && str_contains($provider->body, 'Something went wrong'));

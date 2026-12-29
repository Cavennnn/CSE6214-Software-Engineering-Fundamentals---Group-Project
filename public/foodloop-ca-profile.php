<?php

$profile = __DIR__ . '/foodloop-local-ca.mobileconfig';

if (!is_file($profile)) {
    http_response_code(404);
    exit('FoodLoop local HTTPS profile is unavailable.');
}

header('Content-Type: application/x-apple-aspen-config');
header('Content-Disposition: attachment; filename="FoodLoop-Local-HTTPS.mobileconfig"');
header('Content-Length: ' . filesize($profile));

readfile($profile);

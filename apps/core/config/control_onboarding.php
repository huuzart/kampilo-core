<?php

$management = env('KAMPILO_ORGANISATION_MANAGEMENT', 'control');
if (! in_array($management, ['control', 'local'], true)) {
    throw new RuntimeException('INVALID_ORGANISATION_MANAGEMENT');
}

return [
    'management' => $management,
    'origin' => env('KAMPILO_CONTROL_URL'),
    'core_origin' => env('KAMPILO_CONTROL_CORE_URL'),
    'production' => env('KAMPILO_PUBLIC_LIVE', false),
];

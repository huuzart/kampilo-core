<?php

return [
    // Installation-wide, set by the operator. Never read recipients from a request or a tenant.
    'recipient' => env('KAMPILO_SECURITY_ALERT_TO'),
    'environment' => env('KAMPILO_SECURITY_ALERT_ENVIRONMENT'),
    'threshold' => (int) env('KAMPILO_SECURITY_ALERT_THRESHOLD', 10),
];

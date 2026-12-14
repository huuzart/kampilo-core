<?php

return [
    'live_email_enabled' => (bool) env('KAMPILO_TEST_SMTP_ENABLED', false),
    'allowed_recipient' => env('KAMPILO_TEST_SMTP_RECIPIENT'),
];

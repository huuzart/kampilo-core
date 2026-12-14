<?php

return [
    'database_principal' => env('KAMPILO_FIRST_INSTALL_DATABASE_PRINCIPAL'),
    'database_grants_sha256' => env('KAMPILO_FIRST_INSTALL_DATABASE_GRANTS_SHA256'),

    // Explicit operator opt-in. A database error never opens the installer.
    'enabled' => (bool) env('KAMPILO_INSTALLATION_ENABLED', false),
    'state_path' => env('KAMPILO_INSTALLATION_STATE_PATH', storage_path('app/private/installation')),
    'expires_minutes' => 30,
];

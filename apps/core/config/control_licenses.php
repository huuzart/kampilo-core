<?php

return [
    // Exact out-of-band public trust; Core never receives Control's signing private key.
    'key_id' => env('KAMPILO_CONTROL_LICENSE_KEY_ID'),
    'public_key_path' => env('KAMPILO_CONTROL_LICENSE_PUBLIC_KEY_PATH'),
];

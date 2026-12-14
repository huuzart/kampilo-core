<?php

return [
    'suffix' => env('KAMPILO_TENANT_SUFFIX'),
    'reserved' => env('KAMPILO_RESERVED_DOMAIN'),
    'cname' => env('KAMPILO_TENANT_CNAME'),
    // Trusted local deployment projection only; never request input or provider credentials.
    // Empty by default. Control remains the source for tenancy; no automatic domain activation.
    'bindings' => env('CORE_TEST_HOST_BINDINGS', ''),
];

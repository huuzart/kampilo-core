<?php

return [
    // Enable only after migration. Retention needs its own operator approval.
    'enabled' => env('KAMPILO_ACCESS_AUDIT', false),
    'retention_days' => env('KAMPILO_AUDIT_RETENTION_DAYS'),
    'prune_approved' => env('KAMPILO_AUDIT_PRUNE_APPROVED', false),
    'hold_ids' => env('KAMPILO_AUDIT_HOLD_IDS', ''),
    'hold_until' => env('KAMPILO_AUDIT_HOLD_UNTIL'),
];

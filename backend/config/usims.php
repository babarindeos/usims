<?php

/** Operational settings that belong to the deployment, not to institution policy. */
return [
    'backup' => [
        // Keep backups on a different disk or mount, and copy them off the server (see docs/OPERATIONS.md).
        'path' => env('BACKUP_PATH', storage_path('app/backups')),
        'keep_days' => (int) env('BACKUP_KEEP_DAYS', 14),
    ],
    // Request limits per minute. Campus networks often put many students behind one address, so
    // raise the per-address limits there rather than the per-account one.
    'limits' => [
        'login_per_account' => (int) env('LOGIN_LIMIT_PER_ACCOUNT', 5),
        'login_per_address' => (int) env('LOGIN_LIMIT_PER_ADDRESS', 30),
        'api_per_user' => (int) env('API_LIMIT_PER_USER', 240),
    ],
];

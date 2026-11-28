<?php

/** Operational settings that belong to the deployment, not to institution policy. */
return [
    'backup' => [
        // Keep backups on a different disk or mount, and copy them off the server (see docs/OPERATIONS.md).
        'path' => env('BACKUP_PATH', storage_path('app/backups')),
        'keep_days' => (int) env('BACKUP_KEEP_DAYS', 14),
    ],
];

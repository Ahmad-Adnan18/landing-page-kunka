<?php

return [
    /*
    |--------------------------------------------------------------------------
    | Backup Destination Directory
    |--------------------------------------------------------------------------
    |
    | For production, point BACKUP_PATH to a separate mounted volume or off-site
    | synced directory outside the web root.
    |
    */
    'path' => env('BACKUP_PATH', storage_path('app/backups')),

    /*
    |--------------------------------------------------------------------------
    | Retention Period (Days)
    |--------------------------------------------------------------------------
    */
    'retention_days' => (int) env('BACKUP_RETENTION_DAYS', 14),
];

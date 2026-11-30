<?php

/**
 * Daily database backups (php artisan db:backup), run by the scheduler.
 */
return [
    // Kept on the same server: copy them elsewhere from time to time
    'path' => env('BACKUP_PATH') ?: storage_path('app/backups'),

    // age public key ("age1..."): the backups are encrypted to it, and only
    // its private key, kept off the server, can open them
    'age_recipient' => env('BACKUP_AGE_RECIPIENT'),

    // The privacy notice promises deleted data is gone from backups by then
    'keep_days' => (int) env('BACKUP_KEEP_DAYS', 30),
];

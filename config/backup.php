<?php

/*
 * FTA plan F20: backups (App\Services\BackupService).
 */
return [
    /*
     * The key the backups are encrypted with (AES-256-GCM). Blank: derived from APP_KEY. Keep a copy of it
     * away from the server — without it a backup cannot be opened.
     */
    'key' => env('BACKUP_KEY', ''),

    // daily backups are kept this many days; the first backup of each month is kept as a monthly one
    'keep_daily_days' => (int) env('BACKUP_KEEP_DAILY_DAYS', 30),
    'keep_monthly_months' => (int) env('BACKUP_KEEP_MONTHLY_MONTHS', 60), // FTA: records are kept 5 years

    // the backup e-mail carries the encrypted file up to this size, above it a notice only
    'mail_attach_max_mb' => (int) env('BACKUP_MAIL_ATTACH_MAX_MB', 20),

    /*
     * A spare database connection (config/database.php) a backup is restored into to verify it. Blank: the
     * verification decrypts the file and checks its checksum, structure and row counts without restoring.
     */
    'verify_connection' => env('BACKUP_VERIFY_CONNECTION', ''),

    /*
     * The largest backup file an administrator can upload to restore (MB). The forms show the smallest of
     * this, PHP's upload_max_filesize and post_max_size. The panel's uploads go through Livewire's
     * temporary upload, whose own limit (config/livewire.php) follows this value.
     */
    'upload_max_mb' => (int) env('BACKUP_UPLOAD_MAX_MB', 64),

    // never in a backup: the register of backups itself (so a restore keeps it) and Laravel's caches
    'skip_tables' => ['tbl_backup_file', 'sessions', 'cache', 'cache_locks', 'jobs', 'job_batches', 'failed_jobs'],
];

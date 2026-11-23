<?php

/*
 * Only what this app changes from Livewire's defaults (vendor/livewire/livewire/config/livewire.php); the
 * other keys keep the package's values.
 */
return [
    /*
     * Temporary file uploads (Filament FileUpload). Livewire allows 12 MB by default; a backup file uploaded
     * to restore (Settings > Backup, App\Services\BackupService::import()) may be bigger, so the limit follows
     * BACKUP_UPLOAD_MAX_MB (config/backup.php). PHP's upload_max_filesize and post_max_size still apply.
     * The other FileUpload fields keep their own maxSize. The files stay on the private "local" disk
     * (storage/app/private/livewire-tmp) and are cleaned after 24 hours.
     */
    'temporary_file_upload' => [
        'disk' => env('LIVEWIRE_TEMPORARY_FILE_UPLOAD_DISK'),
        'rules' => ['required', 'file', 'max:'.(max(12, (int) env('BACKUP_UPLOAD_MAX_MB', 64)) * 1024)],
        'directory' => null,
        'middleware' => null,
        'preview_mimes' => [
            'png', 'gif', 'bmp', 'svg', 'wav', 'mp4',
            'mov', 'avi', 'wmv', 'mp3', 'm4a',
            'jpg', 'jpeg', 'mpga', 'webp', 'wma',
        ],
        'max_upload_time' => 30, // minutes: a big backup on a slow line
        'cleanup' => true,
    ],
];

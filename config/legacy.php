<?php

/*
|--------------------------------------------------------------------------
| Easy Jewelry legacy settings
|--------------------------------------------------------------------------
| Values that were hard-coded in the original config/main.php now come
| from the environment so they never end up in version control.
*/

return [
    'branch_limit' => (int) env('BRANCH_LIMIT', 4),

    'seed_admin' => [
        'name' => env('SEED_ADMIN_NAME', 'Super Admin'),
        'email' => env('SEED_ADMIN_EMAIL', 'superadmin@example.com'),
        'password' => env('SEED_ADMIN_PASSWORD'),
    ],

    'shopify' => [
        'store_id' => env('SHOPIFY_STORE_ID', ''),
        'access_token' => env('SHOPIFY_ACCESS_TOKEN', ''),
        'api_version' => env('SHOPIFY_API_VERSION', '2025-10'),
        'webhook_secret' => env('SHOPIFY_WEBHOOK_SECRET', ''),
    ],

    'openai_api_key' => env('OPENAI_API_KEY', ''),

    // Background jobs the legacy app ran on every page load. Disable in
    // development so no e-mails are sent and the live Shopify store is untouched.
    'backup_enabled' => (bool) env('BACKUP_ENABLED', true),
    'shopify_sync_enabled' => (bool) env('SHOPIFY_SYNC_ENABLED', true),

    // Where uploaded attachments are stored (relative to storage/app).
    'attachments_dir' => 'attachments',

    // Attachment type ids used by the legacy modals/ajax (attachmenttype field).
    'attachment_types' => [
        1 => 'orders',
        2 => 'expenses',
        3 => 'bills',
        4 => 'parties',
        5 => 'transactionsc',
        6 => 'transactionsm',
        7 => 'invoices',
    ],
];

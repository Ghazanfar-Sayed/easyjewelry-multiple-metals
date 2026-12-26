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

    // true = the site is licensed for gold only (App\Support\Metal::goldOnly()): no Metal Types page and no
    // other metal can be added. false (default) = several metals.
    'gold_only' => (bool) env('GOLD_ONLY', false),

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

    // Two-factor authentication (App\Support\TwoFactor): authenticator app + recovery codes, or a
    // code by e-mail. 'enabled' = false is the emergency off-switch (no challenge, no forced setup);
    // users of the 'required_roles' (1 = admin) must set it up before they can use the app;
    // 'trusted_days' is how long "Remember this device" skips the code on that browser.
    'two_factor' => [
        'enabled' => (bool) env('TWO_FACTOR_ENABLED', true),
        'required_roles' => array_values(array_filter(array_map('intval', explode(',', (string) env('TWO_FACTOR_REQUIRED_ROLES', '1'))))),
        'trusted_days' => (int) env('TWO_FACTOR_TRUSTED_DAYS', 30),
    ],

    // The published Dubai retail gold rate the "Sync" button in the karat-rates dropdown reads
    // (App\Services\GoldRateFeed). Dubai Jewellery Group let us use this undocumented WordPress
    // admin-ajax action but support nothing about it, so every field is overridable from .env:
    // when they move or break it the rates can be pointed elsewhere without a deploy.
    // 'agent' is not cosmetic — their nginx returns 403 to the HTTP client's default GuzzleHttp UA.
    'gold_rate_feed' => [
        'url' => env('GOLD_RATE_FEED_URL', 'https://dubaicityofgold.com/wp-admin/admin-ajax.php'),
        'action' => env('GOLD_RATE_FEED_ACTION', 'sortd_gold_price'),
        'timeout' => (int) env('GOLD_RATE_FEED_TIMEOUT', 15),
        // The invoice pages sync on load, so a reading is replayed for this long instead of
        // asking DJG again; the Sync button always ignores it and asks for the rate now.
        // A failure is remembered for the shorter window so an outage is not retried on every load.
        'cache_ttl' => (int) env('GOLD_RATE_FEED_CACHE_TTL', 300),
        'failure_cache_ttl' => (int) env('GOLD_RATE_FEED_FAILURE_CACHE_TTL', 60),
        'agent' => env('GOLD_RATE_FEED_AGENT', 'Mozilla/5.0 (Windows NT 10.0; Win64; x64) AppleWebKit/537.36 (KHTML, like Gecko) Chrome/131.0.0.0 Safari/537.36'),
    ],

    // Background jobs the legacy app ran on every page load. Disable in
    // development so no e-mails are sent and the live Shopify store is untouched.
    'backup_enabled' => (bool) env('BACKUP_ENABLED', true),
    'shopify_sync_enabled' => (bool) env('SHOPIFY_SYNC_ENABLED', true),

    // Edit lock (App\Support\EditGuard): an open edit form renews its claim every few minutes
    // (seen_at); a claim not renewed for this many minutes (a closed laptop, a crashed browser, a
    // goodbye that never arrived) no longer holds the document.
    'edit_lock_minutes' => (int) env('EDIT_LOCK_MINUTES', 30),

    // Where uploaded attachments are stored (relative to the "local" disk, storage/app/private).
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
        // port-era: sales returns (tbl_sales_return) had no attachments in the legacy app; their
        // own folder, so a return never shows the files of the invoice with the same id
        8 => 'salesreturns',
    ],
];

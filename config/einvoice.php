<?php

/*
 * E-invoicing (UAE PINT-AE through an Accredited Service Provider). Our data is stored in PINT-AE terms
 * (App\Support\EInvoiceCodes); the provider adapter (App\Services\EInvoice\Provider\*) translates it.
 * Credentials of a provider live in .env under that provider's own keys, never in the database; the shop's
 * taxpayer id / grant id at the provider are tbl_config.einvoice_taxpayer_id / einvoice_grant_id.
 */
return [
    // The ASP the documents go through and come from: 'wafeq' (App\Services\EInvoice\Provider\WafeqProvider) or
    // 'sample' (App\Services\EInvoice\Provider\SampleProvider: made-up supplier documents to try the screens
    // without a key). Readiness checks that only one provider needs are listed per provider in
    // App\Services\EInvoice\Readiness.
    'provider' => env('EINVOICE_PROVIDER', 'wafeq'),

    'providers' => [
        'wafeq' => [
            // pk_test_… = Sandbox, pk_live_… = Live (the key picks the mode; the base URL is the same)
            'api_key' => env('WAFEQ_API_KEY', ''),
            'base_url' => env('WAFEQ_BASE_URL', 'https://api.wafeq.com/ae/v1'),
            'timeout' => (int) env('WAFEQ_TIMEOUT', 30),
        ],
    ],

    'inbound' => [
        // Received documents are listed by issue date from this many days back on every sync (documents already
        // stored are skipped without reading them again), so a document dated earlier but delivered late is found.
        'lookback_days' => (int) env('EINVOICE_INBOUND_LOOKBACK_DAYS', 31),
        // Largest XML file accepted (provider or upload), in bytes.
        'max_xml_bytes' => 5 * 1024 * 1024,
        // Pages read per sync run at most (the next run carries on from the cursor).
        'max_pages' => 50,
    ],
];

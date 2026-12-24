<?php

/*
 * E-invoicing (UAE PINT-AE through an Accredited Service Provider). Our data is stored in PINT-AE terms
 * (App\Support\EInvoiceCodes); the provider adapter (App\Services\EInvoice\Provider\*) translates it.
 * The ASP can be changed: the connection is in .env under neutral keys (EINVOICE_PROVIDER + EINVOICE_ASP_*), never in the
 * database; the shop's taxpayer id / grant id at the ASP are tbl_config.einvoice_taxpayer_id / einvoice_grant_id. How to
 * change it: App\Services\EInvoice\Provider\ProviderFactory.
 */
return [
    // The connector of the ASP the documents go through and come from, a key of ProviderFactory::PROVIDERS:
    // 'wafeq', 'vyapar' (the one that also sends our posted documents) or 'sample' (made-up supplier documents to try the screens without a
    // key). What only one ASP needs is in its connector (EInvoiceProvider::CHECKS / NOTES).
    'provider' => env('EINVOICE_PROVIDER', 'wafeq'),

    // The connection of that ASP, whichever it is.
    'asp' => [
        'api_key' => env('EINVOICE_ASP_API_KEY', ''),
        // only for an ASP that signs its requests with a secret (vyapar)
        'api_secret' => env('EINVOICE_ASP_API_SECRET', ''),
        // empty = the connector's own address
        'base_url' => env('EINVOICE_ASP_BASE_URL', ''),
        'timeout' => (int) env('EINVOICE_ASP_TIMEOUT', 30),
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

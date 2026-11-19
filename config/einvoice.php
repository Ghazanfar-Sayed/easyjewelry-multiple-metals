<?php

/*
 * E-invoicing (UAE PINT-AE through an Accredited Service Provider). Our data is stored in PINT-AE terms
 * (App\Support\EInvoiceCodes); the provider adapter (W1) translates it. Credentials of a provider live in
 * .env under that provider's own keys, never in the database.
 */
return [
    // The ASP the documents are sent through. Only 'wafeq' exists (W1 adds its adapter); readiness checks
    // that only this provider needs are listed per provider in App\Services\EInvoice\Readiness.
    'provider' => env('EINVOICE_PROVIDER', 'wafeq'),
];

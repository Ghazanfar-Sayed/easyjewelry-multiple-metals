<?php

namespace App\Services\EInvoice\Provider;

use App\Services\EInvoice\Inbound\InboundDocument;

/**
 * An e-invoicing Accredited Service Provider (ASP), provider-neutral (config('einvoice.provider'), made by
 * ProviderFactory::make()). Our data is in PINT-AE terms; an adapter translates to its API. Credentials are in
 * .env under the provider's own keys; the shop's taxpayer id / grant id are tbl_config.einvoice_taxpayer_id /
 * einvoice_grant_id (App\Services\EInvoice\Connection).
 *
 * W3 (received documents) uses the methods below. W1 adds sending — submit / validate a document, its status
 * (delivery + FTA report), void, webhook verification — which is not part of this interface yet.
 *
 * Every method that calls the provider may throw:
 *  - ProviderNotConfigured  no key / no taxpayer id
 *  - ProviderAuthError      401 / 403
 *  - ProviderNoCredit       402 (no document credit: a received document is held; ->documentId names it)
 *  - ProviderRateLimited    429 after backing off
 *  - ProviderError          anything else (the provider's message)
 */
interface EInvoiceProvider
{
    /** Short id: 'wafeq', 'sample' … (stored as tbl_einvoice_inbound.provider). */
    public function name(): string;

    /** Display name: "Wafeq", "Sample data". */
    public function label(): string;

    /** 'sandbox' | 'live' | 'sample' | 'unconfigured' */
    public function mode(): string;

    /** Has the key and the shop's taxpayer id (whatever the provider needs before any call). */
    public function isConfigured(): bool;

    /**
     * Check the credentials and read the shop's profile at the provider. Never throws.
     *
     * @return array{ok: bool, mode: string, name?: ?string, trn?: ?string, peppol_id?: ?string, error?: string}
     */
    public function testConnection(): array;

    /** One page of received documents from $cursor (null = the first sync). */
    public function listInbound(?string $cursor): InboundPage;

    /** The full document (lines, totals …) by the provider's id; $kind = an InboundDocument kind. */
    public function getInbound(string $id, string $kind): InboundDocument;

    /** The document's official XML (PINT-AE UBL, possibly in a Peppol envelope), or null when not ready yet. */
    public function fetchXml(string $id, string $kind): ?string;
}

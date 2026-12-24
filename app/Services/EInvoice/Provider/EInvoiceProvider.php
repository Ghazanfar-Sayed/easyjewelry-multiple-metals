<?php

namespace App\Services\EInvoice\Provider;

use App\Services\EInvoice\Inbound\InboundDocument;

/**
 * An e-invoicing Accredited Service Provider (ASP), provider-neutral (config('einvoice.provider'), made by
 * ProviderFactory::make(), which says how to change the ASP). Our data is in PINT-AE terms; an adapter translates to its
 * API. Credentials are in .env (EINVOICE_ASP_*); the shop's taxpayer id / grant id are tbl_config.einvoice_taxpayer_id /
 * einvoice_grant_id (App\Services\EInvoice\Connection).
 *
 * W3 (received documents) uses the methods below. A connector that can send our documents also implements SendsDocuments.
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
    /**
     * The readiness checks only this ASP needs (PINT-AE does not), done by App\Services\EInvoice\Readiness:
     * 'due_date_always' = a due date on every invoice, also when nothing is due;
     * 'trn_form' = the customer's TRN starts with 1 and ends in 01 or 03 (the ASP takes any and does not check it).
     *
     * @var list<string>
     */
    public const CHECKS = [];

    /**
     * Readiness target => how this ASP sends it, where it differs from the standard (shown next to "Sent as").
     *
     * @var array<string, string>
     */
    public const NOTES = [];

    /** Whether the ASP's API gives received documents (false: no scheduled fetch, only the XML upload). */
    public const RECEIVES = true;

    /** The connector's short id, a key of ProviderFactory::PROVIDERS (stored as tbl_einvoice_inbound.provider). */
    public function name(): string;

    /** Display name: "ASP" for every real ASP (ProviderFactory::ASP), "Sample data" for the sample. */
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

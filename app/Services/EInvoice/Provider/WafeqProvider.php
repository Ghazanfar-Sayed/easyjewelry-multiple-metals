<?php

namespace App\Services\EInvoice\Provider;

use App\Services\EInvoice\Connection;
use App\Services\EInvoice\EventLog;
use App\Services\EInvoice\Inbound\InboundDocument;
use App\Services\EInvoice\Readiness;
use App\Support\PostedDocument;
use Illuminate\Http\Client\ConnectionException;
use Illuminate\Http\Client\Response;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Sleep;

/**
 * The connector of ONE ASP: Wafeq (https://wafeq-e-invoicing-asp.readme.io/). This is the only place that
 * knows this company: its addresses, headers, key prefixes, CHECKS and NOTES; the messages shown to users say "the ASP"
 * (how to change the ASP: ProviderFactory). Written from the docs (API 0.1.0,
 * reference pages dated 2026-10-04) and tested with HTTP fakes; check against the sandbox once a key exists.
 *
 *  - Base URL https://api.wafeq.com/ae/v1 for Sandbox and Live (BASE_URL, unless config('einvoice.asp.base_url')); the key
 *    picks the mode: pk_test_… / wat_test_… = Sandbox, pk_live_… / wat_live_… = Live (WG getting-started, sandbox).
 *  - Every taxpayer call: `Authorization: Api-Key <key>` (a wat_ OAuth token: `Bearer`), `x-ae-taxpayer-id:
 *    txpay_…` (tbl_config.einvoice_taxpayer_id), optional `x-ae-grant-id: tgr_…` (WG authentication).
 *  - Received documents: GET /invoices, /credit-notes, /self-billing/invoices, /self-billing/credit-notes with
 *    direction=inbound, date_from, limit ≤ 200, offset → InvoiceListResponse {items: InvoiceSummary[], total, limit,
 *    offset} (WR list_invoices_endpoint_api_v1_invoices_get and its siblings). GET /invoices/{id} → InvoiceDetail
 *    for every type; inbound line prices exclude VAT (WR get_invoice_endpoint…). GET /invoices/{id}/xml → usually
 *    302 to a download link valid 15 minutes (downloaded at once, without our headers), or 200 with the XML for a
 *    queued document (WR download_invoice_xml…).
 *  - Errors (WG errors): `detail` object {code, message, …} / text / 422 list of {loc, msg, type}; 429 {"error":
 *    "Rate limit exceeded: …"} without Retry-After (fixed 1-minute windows, 120 reads/min per organization: WG
 *    rate-limits) → exponential back-off with jitter, then ProviderRateLimited; 402 wallet_insufficient_funds (a
 *    received document held, detail.document_id) / subscription_required → ProviderNoCredit.
 *  - Field names of what we store (App\Support\EInvoiceCodes; the codes are the same): emirate `address.country_subentity`;
 *    legal registration `legal_registration.type` TL / EID / PAS / CD (their extra "CL" is not offered); payment means
 *    `payment_means.code` (default 30) + `payment_means.iban`; credit note reason `credit_note_reason_code`; unit
 *    `unit_code` (default H87); VAT category `tax_category`; the buyer is `customer`.
 *  - Each request is logged in tbl_einvoice_event (EventLog::http): method, path + query, status, duration, error;
 *    never the key or the signed download URL's query.
 */
class WafeqProvider implements EInvoiceProvider
{
    public const NAME = 'wafeq';

    public const BASE_URL = 'https://api.wafeq.com/ae/v1';

    /**
     * `due_date` is required on every invoice, also the self-billed one, whose body is the invoice body; PINT-AE
     * IBR-127-AE only when an amount is due (/reference/send_invoice_api_v1_invoices_post).
     */
    public const CHECKS = ['due_date_always'];

    /**
     * There is no debit-note endpoint or type code (/docs/ "document types"), and the self-billing endpoints require the
     * supplier (`supplier.id`, the Peppol ID) to be registered on Peppol, which only the ASP can check
     * (/reference/ send_self_billed_invoice).
     */
    public const NOTES = [
        Readiness::DEBIT_NOTE => 'no debit-note type — sent as a tax invoice referencing the original invoice.',
        Readiness::SELF_BILLED_INVOICE => 'the supplier must be registered on Peppol (checked when sent).',
        Readiness::SELF_BILLED_CREDIT_NOTE => 'the supplier must be registered on Peppol (checked when sent).',
    ];

    /** path => our kind; listed in this order on every sync */
    public const INBOUND_ENDPOINTS = [
        'invoices' => InboundDocument::INVOICE,
        'credit-notes' => InboundDocument::CREDIT_NOTE,
        'self-billing/invoices' => InboundDocument::SELF_BILLED_INVOICE,
        'self-billing/credit-notes' => InboundDocument::SELF_BILLED_CREDIT_NOTE,
    ];

    public const PAGE_SIZE = 100;

    /** Attempts of one request when Wafeq answers 429 (then ProviderRateLimited). */
    public const RATE_LIMIT_ATTEMPTS = 3;

    private string $apiKey;

    private string $baseUrl;

    private int $timeout;

    public function __construct(?string $apiKey = null, ?string $baseUrl = null, ?int $timeout = null)
    {
        $this->apiKey = trim((string) ($apiKey ?? config('einvoice.asp.api_key', '')));
        $this->baseUrl = rtrim(trim((string) ($baseUrl ?? config('einvoice.asp.base_url', ''))) ?: self::BASE_URL, '/');
        $this->timeout = max(5, (int) ($timeout ?? config('einvoice.asp.timeout', 30)));
    }

    public function name(): string
    {
        return self::NAME;
    }

    public function label(): string
    {
        return ProviderFactory::ASP;
    }

    public function mode(): string
    {
        return match (true) {
            str_starts_with($this->apiKey, 'pk_test_'), str_starts_with($this->apiKey, 'wat_test_') => 'sandbox',
            str_starts_with($this->apiKey, 'pk_live_'), str_starts_with($this->apiKey, 'wat_live_') => 'live',
            default => 'unconfigured',
        };
    }

    public function isConfigured(): bool
    {
        return $this->mode() !== 'unconfigured' && Connection::taxpayerId() !== null;
    }

    public function testConnection(): array
    {
        try {
            $profile = $this->json('GET', 'settings/profile');
        } catch (ProviderException $e) {
            return ['ok' => false, 'mode' => $this->mode(), 'error' => $e->getMessage()];
        }
        $p = (array) ($profile['profile'] ?? []);

        return [
            'ok' => true,
            'mode' => ($profile['environment'] ?? null) === 'sandbox' ? 'sandbox' : $this->mode(),
            'name' => $p['legal_name'] ?? $p['trade_name'] ?? null,
            'trade_name' => $p['trade_name'] ?? null,
            'trn' => $p['vat_number'] ?? null,
            'peppol_id' => $profile['participant_id'] ?? null,
            'tin' => $profile['tin'] ?? null,
            'address' => (array) ($p['address'] ?? []),
        ];
    }

    // ---- received documents ---------------------------------------------------------------------

    /**
     * Cursor = JSON {"from": "Y-m-d" (date_from), "ep": index in INBOUND_ENDPOINTS, "offset": n}. null starts from
     * the e-invoicing start date or lookback_days ago, whichever is earlier; after the last page of the last
     * endpoint the next run starts again lookback_days back (stored documents are skipped by InboundSync).
     */
    public function listInbound(?string $cursor): InboundPage
    {
        $state = $this->cursor($cursor);
        $paths = array_keys(self::INBOUND_ENDPOINTS);
        $path = $paths[$state['ep']];
        $body = $this->json('GET', $path, [
            'direction' => 'inbound',
            'date_from' => $state['from'],
            'limit' => self::PAGE_SIZE,
            'offset' => $state['offset'],
        ]);

        $items = array_values(array_filter((array) ($body['items'] ?? []), 'is_array'));
        $documents = array_map(fn (array $item) => $this->map($item, self::INBOUND_ENDPOINTS[$path]), $items);
        $total = (int) ($body['total'] ?? count($items));
        $offset = (int) ($body['offset'] ?? $state['offset']);

        if ($items !== [] && $offset + count($items) < $total) {
            $next = ['from' => $state['from'], 'ep' => $state['ep'], 'offset' => $offset + count($items)];
        } elseif (count($paths) > $state['ep'] + 1) {
            $next = ['from' => $state['from'], 'ep' => $state['ep'] + 1, 'offset' => 0];
        } else {
            return new InboundPage($documents, $this->encodeCursor(['from' => self::lookbackDate(), 'ep' => 0, 'offset' => 0]), false);
        }

        return new InboundPage($documents, $this->encodeCursor($next), true);
    }

    public function getInbound(string $id, string $kind): InboundDocument
    {
        return $this->map($this->json('GET', 'invoices/'.rawurlencode($id)), $kind, true);
    }

    public function fetchXml(string $id, string $kind): ?string
    {
        $response = $this->send('GET', 'invoices/'.rawurlencode($id).'/xml', [], 'application/xml, application/json');
        $status = $response->status();

        if (in_array($status, [301, 302, 303, 307, 308], true)) {
            $location = (string) $response->header('Location');

            return $location === '' ? null : $this->download($location);
        }
        if ($status === 202 || $status === 204) {
            return null; // not prepared yet
        }
        $body = $response->body();
        if (str_starts_with(ltrim($body), '<')) {
            return $body;
        }
        $json = $response->json();
        $url = is_array($json) ? ($json['url'] ?? $json['download_url'] ?? null) : null;

        return is_string($url) && $url !== '' ? $this->download($url) : null;
    }

    // ---- mapping --------------------------------------------------------------------------------

    /** An InvoiceSummary / InvoiceDetail as an InboundDocument (the seller's TRN and address come from the XML). */
    public function map(array $item, string $kind, bool $detail = false): InboundDocument
    {
        $code = isset($item['invoice_type_code']) ? (string) $item['invoice_type_code'] : null;
        $lines = [];
        foreach ($detail ? (array) ($item['line_items'] ?? []) : [] as $line) {
            if (! is_array($line)) {
                continue;
            }
            $qty = (float) ($line['quantity'] ?? 0);
            $price = (float) ($line['unit_price'] ?? 0);
            $net = (float) ($line['line_extension_amount'] ?? $line['net_amount'] ?? $line['amount'] ?? round($qty * $price, 2));
            $rate = (float) ($line['tax_percent'] ?? $line['tax_rate'] ?? 0);
            $lines[] = [
                'description' => (string) ($line['description'] ?? $line['name'] ?? ''),
                'quantity' => $qty,
                'unit_code' => isset($line['unit_code']) ? (string) $line['unit_code'] : null,
                'unit_price' => $price,
                'net' => $net,
                'vat_category' => isset($line['tax_category']) ? (string) $line['tax_category'] : null,
                'vat_rate' => $rate,
                'vat' => (float) ($line['tax_amount'] ?? round($net * $rate / 100, 2)),
            ];
        }

        $sellerId = isset($item['seller_id']) ? (string) $item['seller_id'] : null;
        $buyerId = isset($item['buyer_id']) ? (string) $item['buyer_id'] : null;

        return new InboundDocument(
            kind: $code !== null && isset(InboundDocument::TYPE_CODES[$code]) ? InboundDocument::TYPE_CODES[$code] : $kind,
            number: isset($item['invoice_number']) ? (string) $item['invoice_number'] : null,
            issueDate: isset($item['issue_date']) ? substr((string) $item['issue_date'], 0, 10) : null,
            dueDate: isset($item['due_date']) ? substr((string) $item['due_date'], 0, 10) : null,
            seller: ['name' => $item['seller_name'] ?? null, 'peppol_id' => $sellerId],
            buyerTrn: null,
            buyerName: isset($item['buyer_name']) ? (string) $item['buyer_name'] : null,
            buyerPeppolId: $buyerId,
            currency: strtoupper((string) ($item['currency'] ?? 'AED')),
            fxRate: 1.0, // the detail has no rate: the XML gives it
            net: (float) ($item['tax_exclusive_amount'] ?? $item['subtotal'] ?? 0),
            vat: (float) ($item['tax_total'] ?? 0),
            total: (float) ($item['total'] ?? 0),
            previousNumber: isset($item['preceding_invoice_number']) ? (string) $item['preceding_invoice_number'] : null,
            lines: $lines,
            typeCode: $code,
            provider: self::NAME,
            providerDocumentId: (string) ($item['id'] ?? ''),
            providerStatus: isset($item['status']) ? (string) $item['status'] : null,
            raw: $item,
        );
    }

    // ---- HTTP -----------------------------------------------------------------------------------

    /** @return array<string, mixed> the decoded JSON of a 2xx answer */
    private function json(string $method, string $path, array $query = []): array
    {
        $response = $this->send($method, $path, $query);
        $json = $response->json();

        return is_array($json) ? $json : [];
    }

    /**
     * One request with the taxpayer headers; 429 → back off and retry (RATE_LIMIT_ATTEMPTS), then
     * ProviderRateLimited; any other non-2xx / non-3xx → the typed exception. Redirects are not followed.
     */
    private function send(string $method, string $path, array $query = [], string $accept = 'application/json'): Response
    {
        if ($this->mode() === 'unconfigured') {
            throw new ProviderNotConfigured($this->apiKey === ''
                ? 'The ASP is not connected: EINVOICE_ASP_API_KEY is missing in .env.'
                : 'The ASP\'s API key in .env (EINVOICE_ASP_API_KEY) must start with pk_test_ (Sandbox) or pk_live_ (Live).');
        }
        $taxpayer = Connection::taxpayerId();
        if ($taxpayer === null && $path !== 'taxpayers') {
            throw new ProviderNotConfigured('Enter the shop\'s taxpayer ID at the ASP (txpay_…) in Settings › Tax › E-invoicing first.');
        }

        $headers = [
            'Authorization' => (str_starts_with($this->apiKey, 'wat_') ? 'Bearer ' : 'Api-Key ').$this->apiKey,
            'Accept' => $accept,
        ];
        if ($taxpayer !== null) {
            $headers['x-ae-taxpayer-id'] = $taxpayer;
        }
        if (($grant = Connection::grantId()) !== null) {
            $headers['x-ae-grant-id'] = $grant;
        }
        $logPath = '/'.$path.($query !== [] ? '?'.http_build_query($query) : '');

        for ($attempt = 1; ; $attempt++) {
            $started = microtime(true);
            try {
                $response = Http::withHeaders($headers)
                    ->timeout($this->timeout)
                    ->withOptions(['allow_redirects' => false])
                    ->send($method, $this->baseUrl.'/'.$path, $query !== [] ? ['query' => $query] : []);
            } catch (ConnectionException $e) {
                $ms = (int) round((microtime(true) - $started) * 1000);
                EventLog::http(self::NAME, $method, $logPath, null, $ms, 'No answer: '.$e->getMessage());
                throw new ProviderError('The ASP did not answer ('.$e->getMessage().'). Try again later.', null, 0, true, $e);
            }
            $ms = (int) round((microtime(true) - $started) * 1000);
            $status = $response->status();

            if ($status === 429) {
                EventLog::http(self::NAME, $method, $logPath, 429, $ms, 'Rate limited (attempt '.$attempt.')', self::errorBody($response));
                if ($attempt >= self::RATE_LIMIT_ATTEMPTS) {
                    $retry = (int) ($response->header('Retry-After') ?: 60);
                    throw new ProviderRateLimited('The ASP\'s request limit is reached (it counts per minute): try again in about a minute.', max(1, $retry));
                }
                // exponential back-off with jitter: 1 s, 2 s, 4 s … + up to 0.5 s
                Sleep::for((2 ** ($attempt - 1)) * 1000 + random_int(0, 500))->milliseconds();

                continue;
            }

            if ($status >= 400) {
                $error = self::exceptionFor($response);
                EventLog::http(self::NAME, $method, $logPath, $status, $ms, $error->getMessage(), self::errorBody($response));
                throw $error;
            }
            EventLog::http(self::NAME, $method, $logPath, $status, $ms);

            return $response;
        }
    }

    /** Download a signed link right away (no Wafeq headers: it is another host); logged without its query. */
    private function download(string $url): ?string
    {
        $parts = parse_url($url);
        $logPath = ($parts['host'] ?? '').($parts['path'] ?? '');
        $started = microtime(true);
        try {
            $response = Http::timeout($this->timeout)->get($url);
        } catch (ConnectionException $e) {
            EventLog::http(self::NAME, 'GET', $logPath, null, (int) round((microtime(true) - $started) * 1000), 'No answer: '.$e->getMessage());
            throw new ProviderError('The XML download did not answer: try again later.', null, 0, true, $e);
        }
        $ms = (int) round((microtime(true) - $started) * 1000);
        if (! $response->successful()) {
            EventLog::http(self::NAME, 'GET', $logPath, $response->status(), $ms, 'XML download failed');
            throw new ProviderError('The XML download failed (HTTP '.$response->status().'): the link may have expired; fetch again.', null, $response->status(), true);
        }
        EventLog::http(self::NAME, 'GET', $logPath, $response->status(), $ms, null, ['bytes' => strlen($response->body())]);

        return $response->body();
    }

    /** The typed exception of a refused request. */
    public static function exceptionFor(Response $response): ProviderException
    {
        $status = $response->status();
        $json = $response->json();
        $detail = is_array($json) ? ($json['detail'] ?? null) : null;
        $code = is_array($detail) && isset($detail['code']) && is_string($detail['code']) ? $detail['code'] : null;
        $message = self::message($json, $response->body());

        return match (true) {
            $status === 401 => new ProviderAuthError('The ASP refused the API key (missing, unknown, expired or from the other mode): '.$message, $code, 401),
            $status === 403 => new ProviderAuthError(match ($code) {
                'grant_not_active' => 'The shop\'s grant at the ASP is no longer active: connect the shop again.',
                'insufficient_scope' => 'The shop\'s grant at the ASP lacks the scope '.(is_array($detail) ? ($detail['scope'] ?? '') : '').' (received documents need inbound:read and invoices:read).',
                default => 'The ASP refused access: '.$message,
            }, $code, 403),
            $status === 402 => new ProviderNoCredit(
                $code === 'subscription_required'
                    ? 'The ASP needs an active subscription first.'
                    : 'No document credit left at the ASP: the received document is held until credit is added.'.(is_array($detail) && isset($detail['document_id']) ? ' (document '.$detail['document_id'].')' : ''),
                $code ?? 'wallet_insufficient_funds',
                is_array($detail) && isset($detail['document_id']) ? (string) $detail['document_id'] : null,
            ),
            $status === 404 => new ProviderError('The ASP does not know it (404): '.$message.' — check the taxpayer ID (txpay_…, not the TIN) and the mode of the key.', $code, 404),
            $status >= 500 => new ProviderError('The ASP had a problem (HTTP '.$status.'): '.$message.' Try again later.', $code, $status, true),
            default => new ProviderError('The ASP refused the request (HTTP '.$status.'): '.$message, $code, $status, $status === 409 && $code === 'idempotency_in_progress'),
        };
    }

    /** The text of the documented error formats: detail object / text / 422 list, or {"error": …}. */
    public static function message(mixed $json, string $body = ''): string
    {
        if (is_array($json)) {
            $detail = $json['detail'] ?? null;
            if (is_string($detail) && $detail !== '') {
                return $detail;
            }
            if (is_array($detail) && array_is_list($detail)) {
                return implode('; ', array_map(fn ($e) => is_array($e)
                    ? trim(implode('.', array_map('strval', array_slice((array) ($e['loc'] ?? []), 1))).': '.($e['msg'] ?? ''), ': ')
                    : (string) $e, $detail));
            }
            if (is_array($detail)) {
                return (string) ($detail['message'] ?? $detail['code'] ?? json_encode($detail));
            }
            if (isset($json['error']) && is_string($json['error'])) {
                return $json['error'].(isset($json['error_description']) ? ': '.$json['error_description'] : '');
            }
            if (isset($json['message']) && is_string($json['message'])) {
                return $json['message'];
            }
        }
        $body = trim(strip_tags($body));

        return $body !== '' ? mb_substr($body, 0, 300) : 'no details';
    }

    private static function errorBody(Response $response): mixed
    {
        $json = $response->json();

        return is_array($json) ? $json : mb_strcut($response->body(), 0, EventLog::MAX_DETAILS);
    }

    // ---- cursor ---------------------------------------------------------------------------------

    /** @return array{from: string, ep: int, offset: int} */
    private function cursor(?string $cursor): array
    {
        $state = $cursor !== null ? json_decode($cursor, true) : null;
        $from = is_array($state) && preg_match('/^\d{4}-\d{2}-\d{2}$/', (string) ($state['from'] ?? '')) ? $state['from'] : null;
        if ($from === null) {
            $from = self::lookbackDate();
            $start = PostedDocument::startDate();
            if ($start !== null && $start < $from) {
                $from = $start;
            }
        }
        $ep = is_array($state) ? (int) ($state['ep'] ?? 0) : 0;

        return [
            'from' => $from,
            'ep' => $ep >= 0 && $ep < count(self::INBOUND_ENDPOINTS) ? $ep : 0,
            'offset' => is_array($state) ? max(0, (int) ($state['offset'] ?? 0)) : 0,
        ];
    }

    private function encodeCursor(array $state): string
    {
        return (string) json_encode($state);
    }

    public static function lookbackDate(): string
    {
        return date('Y-m-d', strtotime('-'.max(1, (int) config('einvoice.inbound.lookback_days', 31)).' days'));
    }
}

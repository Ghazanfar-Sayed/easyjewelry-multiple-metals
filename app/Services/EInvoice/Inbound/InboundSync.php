<?php

namespace App\Services\EInvoice\Inbound;

use App\Services\EInvoice\Connection;
use App\Services\EInvoice\EventLog;
use App\Services\EInvoice\Provider\EInvoiceProvider;
use App\Services\EInvoice\Provider\ProviderAuthError;
use App\Services\EInvoice\Provider\ProviderError;
use App\Services\EInvoice\Provider\ProviderException;
use App\Services\EInvoice\Provider\ProviderFactory;
use App\Services\EInvoice\Provider\ProviderNoCredit;
use App\Services\EInvoice\Provider\ProviderNotConfigured;
use App\Services\EInvoice\Provider\ProviderRateLimited;
use App\Support\PostedDocument;
use Illuminate\Database\QueryException;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;
use Throwable;

/**
 * E-invoicing W3: brings received supplier e-invoices into tbl_einvoice_inbound (provider-neutral).
 *
 *  - run(): reads the provider's pages from tbl_config.einvoice_inbound_cursor; a document not stored yet (or
 *    stored without its XML) is read in full (getInbound) with its official XML (fetchXml, parsed by UblParser —
 *    the XML is authoritative for the seller's TRN, address, lines and totals); one already stored is only
 *    updated when its provider status changed (no extra calls). Upsert on (provider, provider_document_id): never
 *    a duplicate, received_at / status / match kept. The cursor is saved after every page; the last sync time at
 *    the end. Stops on a 401/403, 402 (no credit), 429 (after back-off) or missing configuration and says so.
 *  - importXml(): a PINT-AE XML file a supplier sent by e-mail — provider 'upload', id = sha256 of the file, the
 *    same pipeline; refused when it is not addressed to the shop's TRN.
 *  - The supplier is recognised by the seller's TRN (digits only) or, without one, by its Peppol ID 0235:<TIN>.
 *  - The XML is kept at storage/app/private/einvoices/inbound/{Y}/{m}/{provider}-{id}.xml with its sha256.
 *
 * Scheduled every 15 minutes (routes/console.php, `ej:einvoice:inbound`) when shouldSchedule().
 */
class InboundSync
{
    public const DIR = 'einvoices/inbound';

    public const DISK = 'local';

    public const SOURCE_PROVIDER = 'provider';

    public const SOURCE_UPLOAD = 'upload';

    public const UPLOAD_PROVIDER = 'upload';

    private EInvoiceProvider $provider;

    public function __construct(?EInvoiceProvider $provider = null)
    {
        $this->provider = $provider ?? ProviderFactory::make();
    }

    public function provider(): EInvoiceProvider
    {
        return $this->provider;
    }

    /** Should the scheduler run the sync: e-invoicing is on and the configured provider is set up. */
    public static function shouldSchedule(): bool
    {
        try {
            $provider = ProviderFactory::make();

            return PostedDocument::enabled() && $provider::RECEIVES && $provider->isConfigured();
        } catch (Throwable) {
            return false;
        }
    }

    /**
     * Fetch new / changed received documents. $progress(int $page, array $counts) after every page.
     *
     * @return array{provider: string, new: int, updated: int, unchanged: int, unknown_suppliers: int, pages: int,
     *               errors: list<string>, error: ?string, error_code: ?string, held_document_id: ?string, finished: bool}
     *   error_code: not_configured / auth / no_credit / rate_limited / provider (the run stopped), null = it ran through
     */
    public function run(?callable $progress = null): array
    {
        $result = [
            'provider' => $this->provider->name(), 'new' => 0, 'updated' => 0, 'unchanged' => 0, 'unknown_suppliers' => 0,
            'pages' => 0, 'errors' => [], 'error' => null, 'error_code' => null, 'held_document_id' => null, 'finished' => false,
        ];
        $started = microtime(true);
        $maxPages = max(1, (int) config('einvoice.inbound.max_pages', 50));

        try {
            // an unconfigured provider throws ProviderNotConfigured on its first call, saying what is missing
            $cursor = Connection::inboundCursor();
            while (true) {
                $page = $this->provider->listInbound($cursor);
                $result['pages']++;
                foreach ($page->documents as $summary) {
                    try {
                        $stored = $this->receive($summary);
                        $result[$stored['created'] ? 'new' : ($stored['changed'] ? 'updated' : 'unchanged')]++;
                        if ($stored['created'] && $stored['party_id'] === null) {
                            $result['unknown_suppliers']++;
                        }
                    } catch (ProviderNoCredit|ProviderRateLimited|ProviderAuthError|ProviderNotConfigured $e) {
                        throw $e; // the whole run stops
                    } catch (ProviderError|InboundException $e) {
                        $label = ($summary->number ?? $summary->providerDocumentId ?? '?');
                        $result['errors'][] = $label.': '.$e->getMessage();
                        EventLog::action(EventLog::RECEIVED, null, null, ['provider_document_id' => $summary->providerDocumentId, 'number' => $summary->number], $this->provider->name(), $e->getMessage());
                    }
                }
                Connection::save(['einvoice_inbound_cursor' => $page->nextCursor]);
                $cursor = $page->nextCursor;
                if ($progress !== null) {
                    $progress($result['pages'], $result);
                }
                if (! $page->hasMore) {
                    $result['finished'] = true;
                    break;
                }
                if ($result['pages'] >= $maxPages) {
                    break; // the next run carries on from the cursor
                }
            }
            Connection::save(['einvoice_inbound_last_sync' => date('Y-m-d H:i:s')]);
        } catch (ProviderException $e) {
            $result['error'] = $e->getMessage();
            $result['error_code'] = match (true) {
                $e instanceof ProviderNotConfigured => 'not_configured',
                $e instanceof ProviderAuthError => 'auth',
                $e instanceof ProviderNoCredit => 'no_credit',
                $e instanceof ProviderRateLimited => 'rate_limited',
                default => 'provider',
            };
            $result['held_document_id'] = $e instanceof ProviderNoCredit ? $e->documentId : null;
        }

        EventLog::action(EventLog::SYNC, null, null, array_merge($result, ['duration_ms' => (int) round((microtime(true) - $started) * 1000)]), $this->provider->name(), $result['error']);

        return $result;
    }

    /**
     * One document of a list page: unchanged / status update / full read + XML + store.
     *
     * @return array{id: int, created: bool, changed: bool, party_id: ?int}
     */
    public function receive(InboundDocument $summary): array
    {
        $id = (string) $summary->providerDocumentId;
        if ($id === '') {
            throw new InboundException('The provider sent a document without an id.');
        }
        $existing = DB::table('tbl_einvoice_inbound')->where('provider', $this->provider->name())->where('provider_document_id', $id)->first();
        if ($existing !== null && $existing->xml_path !== null) {
            if ($summary->providerStatus === null || $summary->providerStatus === $existing->provider_status) {
                return ['id' => (int) $existing->id, 'created' => false, 'changed' => false, 'party_id' => $existing->party_id !== null ? (int) $existing->party_id : null];
            }
            DB::table('tbl_einvoice_inbound')->where('id', $existing->id)->update([
                'provider_status' => $summary->providerStatus,
                'raw' => self::json($summary->raw),
                'updated_at' => date('Y-m-d H:i:s'),
            ]);

            return ['id' => (int) $existing->id, 'created' => false, 'changed' => true, 'party_id' => $existing->party_id !== null ? (int) $existing->party_id : null];
        }

        $document = $summary->mergeFrom($this->provider->getInbound($id, $summary->kind));
        $document->provider = $this->provider->name();
        $document->providerDocumentId = $id;
        $xml = $this->provider->fetchXml($id, $document->kind);
        $warning = null;
        if ($xml !== null) {
            try {
                $parsed = UblParser::parse($xml, null, false);
                $raw = $document->raw;
                $status = $document->providerStatus;
                $document->mergeFrom($parsed);
                $document->raw = $raw;
                $document->providerStatus = $status;
                try {
                    UblParser::checkAddressedTo($document, (string) cfg('trn'));
                } catch (InboundException $e) {
                    $warning = $e->getMessage(); // the provider delivered it to us: kept, the warning is logged
                }
            } catch (InboundException $e) {
                $warning = 'The XML could not be read: '.$e->getMessage();
            }
        }

        $stored = $this->store($document, $xml, self::SOURCE_PROVIDER, null);
        if ($warning !== null) {
            EventLog::action(EventLog::RECEIVED, $stored['id'], null, ['warning' => $warning], $this->provider->name(), $warning);
        }

        return $stored;
    }

    /**
     * A PINT-AE UBL file uploaded by a user (a supplier e-mailed it).
     *
     * @return array{id: int, created: bool, duplicate: bool, message: string}
     *
     * @throws InboundException when it is not a readable PINT-AE invoice / credit note, not addressed to the shop,
     *                          too large, or the user may not manage received e-invoices
     */
    public function importXml(UploadedFile|string $xml, int $userId, ?string $filename = null): array
    {
        if (! InboundMatcher::canManage($userId)) {
            throw new InboundException('You are not allowed to manage received e-invoices.');
        }
        $max = (int) config('einvoice.inbound.max_xml_bytes', UblParser::MAX_BYTES);
        if ($xml instanceof UploadedFile) {
            if (! $xml->isValid()) {
                throw new InboundException('The file did not upload: '.$xml->getErrorMessage());
            }
            if ((int) $xml->getSize() > $max) {
                throw new InboundException('The XML file is larger than '.round($max / 1048576, 1).' MB.');
            }
            $filename ??= $xml->getClientOriginalName();
            $xml = (string) file_get_contents($xml->getRealPath());
        }

        $document = UblParser::parse($xml); // checks it is addressed to the shop
        $hash = hash('sha256', $xml);
        $same = DB::table('tbl_einvoice_inbound')->where('provider', self::UPLOAD_PROVIDER)->where('provider_document_id', $hash)->first();
        if ($same !== null) {
            return ['id' => (int) $same->id, 'created' => false, 'duplicate' => true, 'message' => 'This file was uploaded already ('.($same->number ?? '').').'];
        }
        $counterparty = $document->counterparty();
        $sellerTrn = InboundDocument::digits($counterparty['trn']);
        $twin = $sellerTrn !== null && $document->number !== null
            ? DB::table('tbl_einvoice_inbound')->where('seller_trn', $sellerTrn)->where('number', $document->number)->where('doc_kind', $document->kind)->first()
            : null;
        if ($twin !== null) {
            return ['id' => (int) $twin->id, 'created' => false, 'duplicate' => true,
                'message' => InboundDocument::KINDS[$document->kind].' '.$document->number.' of this supplier was received already ('.($twin->provider === self::UPLOAD_PROVIDER ? 'uploaded' : 'from '.$twin->provider).').'];
        }

        $document->provider = self::UPLOAD_PROVIDER;
        $document->providerDocumentId = $hash;
        $document->providerStatus = 'uploaded';
        $document->raw = ['filename' => $filename !== null ? mb_substr(basename($filename), 0, 255) : null, 'bytes' => strlen($xml), 'uploaded_by' => $userId];
        $stored = $this->store($document, $xml, self::SOURCE_UPLOAD, $userId);

        return ['id' => $stored['id'], 'created' => true, 'duplicate' => false,
            'message' => InboundDocument::KINDS[$document->kind].' '.$document->number.' added for review.'];
    }

    /**
     * Insert or update the row of a document (and write its XML file). A stored row keeps received_at, its status,
     * match, ignore data and a party a user chose.
     *
     * @return array{id: int, created: bool, changed: bool, party_id: ?int}
     */
    public function store(InboundDocument $doc, ?string $xml, string $source, ?int $userId): array
    {
        $provider = (string) ($doc->provider ?? $this->provider->name());
        $providerId = (string) $doc->providerDocumentId;
        $existing = DB::table('tbl_einvoice_inbound')->where('provider', $provider)->where('provider_document_id', $providerId)->first();
        $now = date('Y-m-d H:i:s');
        $counterparty = $doc->counterparty();
        $sellerTrn = InboundDocument::digits($counterparty['trn']);
        $partyId = $existing !== null && $existing->party_id !== null
            ? (int) $existing->party_id
            : self::recognise($sellerTrn, $counterparty['peppol_id']);

        $row = [
            'source' => $source,
            'doc_kind' => $doc->kind,
            'type_code' => $doc->typeCode !== null ? mb_substr($doc->typeCode, 0, 4) : null,
            'number' => $doc->number !== null ? mb_substr($doc->number, 0, 64) : null,
            'issue_date' => $doc->issueDate,
            'due_date' => $doc->dueDate,
            'seller_trn' => $sellerTrn !== null ? substr($sellerTrn, 0, 20) : null,
            'seller_name' => $counterparty['name'] !== null ? mb_substr($counterparty['name'], 0, 512) : null,
            'seller_peppol_id' => $counterparty['peppol_id'] !== null ? mb_substr($counterparty['peppol_id'], 0, 64) : null,
            'seller_address' => self::json(['street' => $counterparty['address'], 'city' => $counterparty['city'], 'emirate' => $counterparty['emirate'], 'country' => $counterparty['country']]),
            'buyer_trn' => ($t = InboundDocument::digits($doc->ourTrn())) !== null ? substr($t, 0, 20) : null,
            'party_id' => $partyId,
            'currency' => strtoupper(substr($doc->currency ?: 'AED', 0, 3)),
            'fx_rate' => $doc->fxRate > 0 ? round($doc->fxRate, 6) : 1,
            'net' => round($doc->net, 4),
            'vat' => round($doc->vat, 4),
            'total' => round($doc->total, 4),
            'previous_number' => $doc->previousNumber !== null ? mb_substr($doc->previousNumber, 0, 64) : null,
            'lines' => self::json($doc->lines),
            'raw' => self::json($doc->raw),
            'provider_status' => $doc->providerStatus !== null ? mb_substr($doc->providerStatus, 0, 40) : null,
        ];

        $receivedAt = $existing->received_at ?? $now;
        if ($xml !== null) {
            $sha = hash('sha256', $xml);
            if ($existing === null || $existing->xml_sha256 !== $sha || $existing->xml_path === null) {
                $path = self::DIR.'/'.date('Y/m', strtotime((string) $receivedAt)).'/'.$provider.'-'.preg_replace('/[^A-Za-z0-9._-]+/', '_', mb_substr($providerId, 0, 100)).'.xml';
                Storage::disk(self::DISK)->put($path, $xml);
                $row['xml_path'] = $path;
                $row['xml_sha256'] = $sha;
            }
        }

        if ($existing !== null) {
            $changed = false;
            foreach ($row as $column => $value) {
                if ((string) ($existing->{$column} ?? '') !== (string) ($value ?? '') && ! (is_numeric($value) && is_numeric($existing->{$column} ?? null) && (float) $value == (float) $existing->{$column})) {
                    $changed = true;
                    break;
                }
            }
            if ($changed) {
                DB::table('tbl_einvoice_inbound')->where('id', $existing->id)->update($row + ['updated_at' => $now]);
            }

            return ['id' => (int) $existing->id, 'created' => false, 'changed' => $changed, 'party_id' => $partyId];
        }

        try {
            $id = (int) DB::table('tbl_einvoice_inbound')->insertGetId($row + [
                'provider' => $provider,
                'provider_document_id' => $providerId,
                'status' => InboundMatcher::STATUS_NEW,
                'received_at' => $now,
                'created_at' => $now,
                'updated_at' => $now,
            ]);
        } catch (QueryException $e) {
            // another run stored it a moment ago (unique provider + id)
            $again = DB::table('tbl_einvoice_inbound')->where('provider', $provider)->where('provider_document_id', $providerId)->first();
            if ($again === null) {
                throw $e;
            }

            return ['id' => (int) $again->id, 'created' => false, 'changed' => false, 'party_id' => $again->party_id !== null ? (int) $again->party_id : null];
        }

        EventLog::action($source === self::SOURCE_UPLOAD ? EventLog::IMPORTED : EventLog::RECEIVED, $id, $userId, [
            'number' => $doc->number, 'kind' => $doc->kind, 'seller_trn' => $sellerTrn, 'party_id' => $partyId, 'total' => $doc->total, 'currency' => $doc->currency,
        ], $provider);

        return ['id' => $id, 'created' => true, 'changed' => true, 'party_id' => $partyId];
    }

    /**
     * Our party of a supplier: the one whose TRN (digits only) is $trn, else — without a TRN — the only TRN that
     * starts with the 10-digit TIN of a 0235: Peppol ID. The oldest party wins when several share a TRN.
     */
    public static function recognise(?string $trn, ?string $peppolId = null): ?int
    {
        $clean = "replace(replace(replace(coalesce(trn, ''), ' ', ''), '-', ''), '.', '')";
        $trn = InboundDocument::digits($trn);
        if ($trn !== null && strlen($trn) === 15) {
            $id = DB::table('tbl_party')->whereRaw($clean.' = ?', [$trn])->orderBy('id')->value('id');
            if ($id !== null) {
                return (int) $id;
            }
        }
        $tin = InboundDocument::tinOfPeppolId($peppolId);
        if ($trn === null && $tin !== null) {
            $rows = DB::table('tbl_party')->whereRaw($clean.' like ?', [$tin.'%'])->orderBy('id')->get(['id', 'trn']);
            $trns = $rows->map(fn ($r) => InboundDocument::digits($r->trn))->filter(fn ($t) => $t !== null && strlen($t) === 15)->unique();
            if ($trns->count() === 1) {
                return (int) $rows->first()->id;
            }
        }

        return null;
    }

    /** Recognise the supplier again on every row still without a party (after parties were added). Returns how many were found. */
    public static function recogniseUnknown(): int
    {
        $found = 0;
        foreach (DB::table('tbl_einvoice_inbound')->whereNull('party_id')->get(['id', 'seller_trn', 'seller_peppol_id']) as $row) {
            $party = self::recognise($row->seller_trn, $row->seller_peppol_id);
            if ($party !== null) {
                DB::table('tbl_einvoice_inbound')->where('id', $row->id)->update(['party_id' => $party, 'updated_at' => date('Y-m-d H:i:s')]);
                $found++;
            }
        }

        return $found;
    }

    /** The stored XML of a received document, or null. */
    public static function xml(int $inboundId): ?string
    {
        $path = DB::table('tbl_einvoice_inbound')->where('id', $inboundId)->value('xml_path');

        return $path !== null && Storage::disk(self::DISK)->exists($path) ? Storage::disk(self::DISK)->get($path) : null;
    }

    private static function json(mixed $value): ?string
    {
        if ($value === null || $value === []) {
            return $value === [] ? '[]' : null;
        }
        $json = json_encode($value, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES | JSON_PRESERVE_ZERO_FRACTION | JSON_PARTIAL_OUTPUT_ON_ERROR);

        return $json === false ? null : $json;
    }
}

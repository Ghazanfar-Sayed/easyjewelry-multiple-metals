<?php

namespace App\Support;

use App\Filament\Resources\Bills\BillResource;
use App\Filament\Resources\Expenses\ExpenseResource;
use App\Filament\Resources\Invoices\InvoiceResource;
use App\Filament\Resources\PurchaseReturns\PurchaseReturnResource;
use App\Filament\Resources\SalesReturns\SalesReturnResource;
use App\Services\EInvoice\Connection;
use App\Services\EInvoice\Inbound\InboundDocument;
use App\Services\EInvoice\Inbound\InboundException;
use App\Services\EInvoice\Inbound\InboundMatcher;
use App\Services\EInvoice\Inbound\InboundSync;
use App\Services\EInvoice\Provider\EInvoiceProvider;
use App\Services\EInvoice\Provider\ProviderFactory;
use App\Services\EInvoice\Readiness;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;
use Throwable;

/**
 * E-invoicing W3 screens: what the "Received e-invoices" page (Classic /einvoicereceived, panel VAT Filing ›
 * Received e-invoices), the create forms (prefill + link on save) and our documents' view pages share. The
 * provider is named neutrally ("e-invoicing provider" + ProviderFactory's label); the rules live in
 * App\Services\EInvoice\Inbound\InboundMatcher / InboundSync.
 */
class EInvoiceReceivedUi
{
    /** The query parameter / hidden field a create form gets the received document through. */
    public const PARAM = 'einvoice_inbound';

    /** mode => [label, Filament colour, Bootstrap badge class] */
    public const MODES = [
        'sandbox' => ['Sandbox', 'warning', 'badge-warning'],
        'live' => ['Live', 'success', 'badge-success'],
        'sample' => ['Sample — test data', 'gray', 'badge-secondary'],
        'unconfigured' => ['Not connected', 'danger', 'badge-danger'],
    ];

    /** received kind => the list's "Kind" column */
    public const KIND_LABELS = [
        InboundDocument::INVOICE => 'Tax invoice',
        InboundDocument::CREDIT_NOTE => 'Credit note',
        InboundDocument::SELF_BILLED_INVOICE => 'Self-billed invoice',
        InboundDocument::SELF_BILLED_CREDIT_NOTE => 'Self-billed credit note',
    ];

    /** The page's tabs: the three statuses and the purchases still waiting for theirs. */
    public const TABS = [
        InboundMatcher::STATUS_NEW => 'For review',
        InboundMatcher::STATUS_MATCHED => 'Matched',
        InboundMatcher::STATUS_IGNORED => 'Ignored',
        'waiting' => 'Purchases without a received e-invoice',
    ];

    public const WAITING_TAB = 'waiting';

    /** status => Filament colour / Bootstrap badge class */
    public const STATUS_COLORS = [
        InboundMatcher::STATUS_NEW => ['info', 'badge-info'],
        InboundMatcher::STATUS_MATCHED => ['success', 'badge-success'],
        InboundMatcher::STATUS_IGNORED => ['gray', 'badge-secondary'],
    ];

    /** PostedDocument type => [Classic create page(s) (legacy page name => label), panel resource + page] */
    public const CREATE_PAGES = [
        PostedDocument::BILL => [['enterbillwholesale' => 'Purchase bill (wholesale)', 'enterbill' => 'Purchase bill'], [BillResource::class, ['create-wholesale' => 'Purchase bill (wholesale)', 'create' => 'Purchase bill']]],
        PostedDocument::EXPENSE => [['enterexpense' => 'Expense'], [ExpenseResource::class, ['create' => 'Expense']]],
        PostedDocument::PURCHASE_RETURN => [['enterpurchasereturn' => 'Purchase return'], [PurchaseReturnResource::class, ['create' => 'Purchase return']]],
        PostedDocument::INVOICE => [['createinvoice' => 'Sales invoice', 'createinvoicewholesale' => 'Sales invoice (wholesale)'], [InvoiceResource::class, ['create' => 'Sales invoice', 'create-wholesale' => 'Sales invoice (wholesale)']]],
        PostedDocument::SALES_RETURN => [['entersalesreturn' => 'Sales return'], [SalesReturnResource::class, ['create' => 'Sales return']]],
    ];

    // ---- the connection -------------------------------------------------------------------------

    /** The configured provider, or null when EINVOICE_PROVIDER names none we know. */
    public static function provider(): ?EInvoiceProvider
    {
        try {
            return ProviderFactory::make();
        } catch (Throwable) {
            return null;
        }
    }

    /**
     * The header's connection badge.
     *
     * @return array{name: string, label: string, mode: string, mode_label: string, mode_color: string, mode_class: string,
     *               configured: bool, taxpayer_id: ?string, grant_id: ?string, last_sync: ?string, last_sync_text: string}
     */
    public static function connection(): array
    {
        $provider = self::provider();
        $mode = 'unconfigured';
        $configured = false;
        if ($provider !== null) {
            try {
                $configured = $provider->isConfigured();
                $mode = $configured ? $provider->mode() : 'unconfigured';
            } catch (Throwable) {
                $mode = 'unconfigured';
            }
        }
        $mode = isset(self::MODES[$mode]) ? $mode : 'unconfigured';
        $last = Connection::lastSync();

        return [
            'name' => $provider?->name() ?? ProviderFactory::configuredName(),
            'label' => $provider?->label() ?? ProviderFactory::ASP,
            'mode' => $mode,
            'mode_label' => self::MODES[$mode][0],
            'mode_color' => self::MODES[$mode][1],
            'mode_class' => self::MODES[$mode][2],
            'configured' => $configured,
            'taxpayer_id' => Connection::taxpayerId(),
            'grant_id' => Connection::grantId(),
            'last_sync' => $last,
            'last_sync_text' => $last !== null ? date('d/m/Y H:i', strtotime($last)) : 'never',
        ];
    }

    /**
     * "Fetch now": run the sync and say what happened.
     *
     * @return array{ok: bool, title: string, text: string, icon: string, error_code: ?string, result: array}
     */
    public static function fetch(bool $panel = false): array
    {
        $provider = self::provider();
        if ($provider === null) {
            $result = ['new' => 0, 'updated' => 0, 'unchanged' => 0, 'unknown_suppliers' => 0, 'errors' => [], 'error_code' => 'not_configured',
                'error' => 'The e-invoicing provider "'.ProviderFactory::configuredName().'" (EINVOICE_PROVIDER in .env) is not one this system knows.', 'held_document_id' => null];
        } else {
            $result = (new InboundSync($provider))->run();
        }
        InboundSync::recogniseUnknown();

        return self::syncMessage($result, $panel) + ['result' => $result];
    }

    /** @return array{ok: bool, title: string, text: string, icon: string, error_code: ?string} */
    public static function syncMessage(array $result, bool $panel = false): array
    {
        $code = $result['error_code'] ?? null;
        if ($code === null) {
            $parts = [(int) $result['new'].' new', (int) $result['updated'].' updated', (int) $result['unchanged'].' unchanged'];
            $text = implode(', ', $parts).'.';
            if ((int) ($result['unknown_suppliers'] ?? 0) > 0) {
                $text .= ' '.(int) $result['unknown_suppliers'].' from a supplier not in your parties yet.';
            }
            if (($result['errors'] ?? []) !== []) {
                $text .= ' Not read: '.implode('; ', $result['errors']);
            }

            return ['ok' => true, 'title' => 'Fetched from the e-invoicing provider', 'text' => $text,
                'icon' => ($result['errors'] ?? []) === [] ? 'success' : 'warning', 'error_code' => null];
        }

        $text = match ($code) {
            'not_configured' => 'The e-invoicing provider is not set up: '.($result['error'] ?? '').' Enter the taxpayer ID in General Settings › Tax › E-invoicing ('.self::settingsUrl($panel).'); the API key goes in .env.',
            'no_credit' => 'Your provider account has no document credit left'.(! empty($result['held_document_id']) ? '; document '.$result['held_document_id'].' is held' : '').'. Top up the credit at the provider, then fetch again.',
            'auth' => 'The e-invoicing provider refused the credentials (API key, taxpayer ID or grant ID): '.($result['error'] ?? ''),
            'rate_limited' => 'The e-invoicing provider asks to slow down: try again in '.self::retrySeconds($result['error'] ?? '').' s.',
            default => 'The e-invoicing provider answered with an error: '.($result['error'] ?? ''),
        };

        return ['ok' => false, 'title' => 'Not fetched', 'text' => trim($text), 'icon' => 'error', 'error_code' => $code];
    }

    private static function retrySeconds(string $error): int
    {
        return preg_match('/(\d+)\s*(?:s\b|sec|second)/i', $error, $m) ? (int) $m[1] : 60;
    }

    /** "Test connection". @return array{ok: bool, title: string, text: string, icon: string} */
    public static function testConnection(): array
    {
        $provider = self::provider();
        if ($provider === null) {
            return ['ok' => false, 'title' => 'Not connected', 'text' => 'EINVOICE_PROVIDER in .env names no e-invoicing provider this system knows.', 'icon' => 'error'];
        }
        try {
            $test = $provider->testConnection();
        } catch (Throwable $e) {
            return ['ok' => false, 'title' => 'Not connected', 'text' => $e->getMessage(), 'icon' => 'error'];
        }
        if (! ($test['ok'] ?? false)) {
            return ['ok' => false, 'title' => 'Not connected', 'text' => (string) ($test['error'] ?? 'The e-invoicing provider did not answer.'), 'icon' => 'error'];
        }
        $mode = self::MODES[$test['mode'] ?? ''][0] ?? (string) ($test['mode'] ?? '');

        return ['ok' => true, 'title' => 'Connected to '.($provider->label() === ProviderFactory::ASP ? 'the ' : '').$provider->label(), 'icon' => 'success',
            'text' => trim($mode.': '.($test['name'] ?? '').(! empty($test['trn']) ? ', TRN '.$test['trn'] : '').(! empty($test['peppol_id']) ? ', Peppol ID '.$test['peppol_id'] : ''), ': ')];
    }

    /** "Upload e-invoice XML". @return array{ok: bool, title: string, text: string, icon: string, id: ?int, duplicate: bool} */
    public static function upload(UploadedFile|string $file, int $userId, ?string $filename = null): array
    {
        try {
            $r = (new InboundSync(self::provider()))->importXml($file, $userId, $filename);
        } catch (InboundException $e) {
            return ['ok' => false, 'title' => 'Not uploaded', 'text' => $e->getMessage(), 'icon' => 'error', 'id' => null, 'duplicate' => false];
        }

        return ['ok' => true, 'title' => $r['duplicate'] ? 'Received already' : 'Uploaded', 'text' => $r['message'],
            'icon' => $r['duplicate'] ? 'info' : 'success', 'id' => $r['id'], 'duplicate' => $r['duplicate']];
    }

    // ---- the list -------------------------------------------------------------------------------

    /** The list filters of the page's input (tab = status). */
    public static function filters(array $input): array
    {
        $tab = (string) ($input['tab'] ?? InboundMatcher::STATUS_NEW);

        return array_filter([
            'status' => isset(InboundMatcher::STATUS_LABELS[$tab]) ? $tab : InboundMatcher::STATUS_NEW,
            'kind' => isset(InboundDocument::KINDS[$input['kind'] ?? '']) ? $input['kind'] : null,
            'party' => (int) ($input['party'] ?? 0) ?: null,
            'unknown' => ! empty($input['unknown']),
            'old' => ! empty($input['old']),
            'from' => $input['from'] ?? null,
            'to' => $input['to'] ?? null,
            'search' => trim((string) ($input['search'] ?? '')) ?: null,
        ], fn ($v) => $v !== null && $v !== false);
    }

    public static function kindLabel(?string $kind): string
    {
        return self::KIND_LABELS[$kind] ?? (string) $kind;
    }

    public static function money(mixed $value): string
    {
        return number_format((float) $value, (int) cfg('amount_accuracy'));
    }

    public static function date(?string $date): string
    {
        return $date ? date('d/m/Y', strtotime($date)) : '';
    }

    /** The best candidate of a row for review (memoised per request), or null. */
    public static function bestMatch(object $row): ?array
    {
        if (($row->status ?? null) !== InboundMatcher::STATUS_NEW) {
            return null;
        }
        static $memo = [];
        $key = (int) $row->id.':'.($row->updated_at ?? '');
        if (! array_key_exists($key, $memo)) {
            $memo[$key] = InboundMatcher::candidates((int) $row->id)[0] ?? null;
        }

        return $memo[$key];
    }

    /** Our document a matched row is linked to (matcher shape + view url), or null. */
    public static function matchedDoc(object $row, bool $panel = false): ?array
    {
        if (($row->status ?? null) !== InboundMatcher::STATUS_MATCHED || empty($row->match_type)) {
            return null;
        }
        $ours = InboundMatcher::ours($row->match_type, (int) $row->match_id);

        return $ours === null ? null : $ours + ['url' => EInvoiceUi::viewUrl($ours['type'], $ours['id'], $panel)];
    }

    /** Score pill colour: 70+ green, 40+ amber, else grey. @return array{0: string, 1: string} [Filament colour, Bootstrap class] */
    public static function scoreColor(int $score): array
    {
        return $score >= 70 ? ['success', 'badge-success'] : ($score >= 40 ? ['warning', 'badge-warning'] : ['gray', 'badge-secondary']);
    }

    /** The history of a received row (newest first). */
    public static function events(int $inboundId): Collection
    {
        return DB::table('tbl_einvoice_event as e')->leftJoin('tbl_user as u', 'u.userid', '=', 'e.user_id')
            ->where('e.inbound_id', $inboundId)->orderByDesc('e.id')->limit(50)
            ->get(['e.*', 'u.username'])
            ->map(function ($e) {
                $details = json_decode((string) ($e->details ?? ''), true);
                $e->text = self::eventText((string) $e->event, is_array($details) ? $details : []);

                return $e;
            });
    }

    private static function eventText(string $event, array $d): string
    {
        return match ($event) {
            'received' => 'Received from the e-invoicing provider'.(! empty($d['warning']) ? ' — '.$d['warning'] : ''),
            'imported' => 'Uploaded as an XML file'.(! empty($d['filename']) ? ' ('.$d['filename'].')' : ''),
            'matched' => 'Matched to '.($d['number'] ?? (($d['type'] ?? '').' #'.($d['id'] ?? ''))).(! empty($d['differences']) ? ' (differences confirmed)' : ''),
            'linked' => 'Created as '.($d['number'] ?? (($d['type'] ?? '').' #'.($d['id'] ?? ''))),
            'unmatched' => 'Unmatched from '.(PostedDocument::LABELS[$d['type'] ?? ''] ?? ($d['type'] ?? '')).' #'.($d['id'] ?? ''),
            'ignored' => 'Ignored: '.($d['reason'] ?? ''),
            'restored' => 'Back in For review',
            'party' => 'Party set (#'.($d['party_id'] ?? '').')',
            default => ucfirst($event),
        };
    }

    /** id => "name (TRN …)" of the parties, for Set supplier / customer. */
    public static function parties(): array
    {
        return DB::table('tbl_party')->orderBy('party_name')->limit(5000)->get(['id', 'party_name', 'trn'])
            ->mapWithKeys(fn ($p) => [(int) $p->id => trim((string) $p->party_name).(trim((string) $p->trn) !== '' ? ' (TRN '.trim((string) $p->trn).')' : '')])
            ->all();
    }

    // ---- links ----------------------------------------------------------------------------------

    public static function pageUrl(bool $panel = false, array $query = []): string
    {
        $query = array_filter($query, fn ($v) => $v !== null && $v !== '' && $v !== false);

        return url($panel ? '/admin/reports/received-e-invoices' : '/einvoicereceived').($query !== [] ? '?'.http_build_query($query) : '');
    }

    /** The received row on the page (its tab, its detail open). */
    public static function rowUrl(int $inboundId, bool $panel = false): string
    {
        $status = DB::table('tbl_einvoice_inbound')->where('id', $inboundId)->value('status') ?? InboundMatcher::STATUS_NEW;

        // the panel opens the row's Details slide-over from the URL (Filament's ?tableAction=&tableActionRecord=)
        return self::pageUrl($panel, $panel ? ['tab' => $status, 'tableAction' => 'details', 'tableActionRecord' => $inboundId] : ['tab' => $status, 'show' => $inboundId]);
    }

    public static function settingsUrl(bool $panel = false): string
    {
        return EInvoiceUi::settingsUrl($panel);
    }

    /**
     * The create forms a received row can become: [type, label, url] for each target type and page the user may open.
     *
     * @return list<array{type: string, label: string, url: string}>
     */
    public static function createOptions(int $inboundId, bool $panel = false): array
    {
        $prefill = InboundMatcher::prefill($inboundId);
        $out = [];
        foreach ($prefill['target_types'] ?? [] as $type) {
            [$classic, [$resource, $pages]] = self::CREATE_PAGES[$type];
            if ($panel) {
                foreach ($pages as $page => $label) {
                    if (self::panelPageAllowed($resource, $page)) {
                        $out[] = ['type' => $type, 'label' => $label, 'url' => $resource::getUrl($page, [self::PARAM => $inboundId])];
                    }
                }
            } else {
                foreach ($classic as $page => $label) {
                    if (LegacyAccess::allows($page)) {
                        $out[] = ['type' => $type, 'label' => $label, 'url' => url('/'.$page).Legacy::branchGetId().'&'.self::PARAM.'='.$inboundId];
                    }
                }
            }
        }

        return $out;
    }

    private static function panelPageAllowed(string $resource, string $page): bool
    {
        try {
            return method_exists($resource, 'canCreate') ? $resource::canCreate() : true;
        } catch (Throwable) {
            return false;
        }
    }

    // ---- the create forms -----------------------------------------------------------------------

    /**
     * The prefill of a create form of $type from the received document $inboundId (the PARAM of the request), or
     * null when there is none to use: no id, the user may not manage received e-invoices, it is not for review, or
     * it cannot become a $type. Adds banner (the text above the form) and type_fields (prefill()['fields'][$type]).
     */
    public static function prefillFor(mixed $inboundId, string $type): ?array
    {
        $id = (int) $inboundId;
        if ($id <= 0 || ! InboundMatcher::canManage()) {
            return null;
        }
        $type = PostedDocument::normalize($type);
        $row = DB::table('tbl_einvoice_inbound')->where('id', $id)->first(['status', 'doc_kind']);
        if ($row === null || $row->status !== InboundMatcher::STATUS_NEW || ! in_array($type, InboundMatcher::MATCH_TYPES[$row->doc_kind] ?? [], true)) {
            return null;
        }
        $prefill = InboundMatcher::prefill($id);
        if ($prefill === null) {
            return null;
        }

        return $prefill + ['banner' => self::bannerText($prefill), 'type_fields' => $prefill['fields'][$type] ?? []];
    }

    /** "Creating from received e-invoice INV-123 (Al Noor Gold, total 10,185.00 AED)". */
    public static function bannerText(array $prefill): string
    {
        $row = DB::table('tbl_einvoice_inbound as i')->leftJoin('tbl_party as p', 'p.id', '=', 'i.party_id')
            ->where('i.id', (int) $prefill['inbound_id'])->first(['i.seller_name', 'p.party_name']);
        $who = trim((string) ($row->party_name ?? '')) ?: trim((string) ($row->seller_name ?? '')) ?: ucfirst(InboundMatcher::partyWord($prefill['kind']));

        return 'Creating from received e-invoice '.$prefill['supplier_ref'].' ('.$who.', total '.self::money($prefill['total']).' '.$prefill['currency'].')';
    }

    /**
     * After a create form saved $docId: link it to the received document (InboundMatcher::linkOnCreate) when the form
     * came from one. Null when there was none (or it can no longer be linked to this type).
     *
     * @return array{ok: bool, message: string}|null
     */
    public static function linkAfterSave(mixed $inboundId, string $type, int $docId, ?int $userId = null): ?array
    {
        if ($docId <= 0 || self::prefillFor($inboundId, $type) === null) {
            return null;
        }

        return InboundMatcher::linkOnCreate((int) $inboundId, PostedDocument::normalize($type), $docId, $userId ?? (int) auth()->id());
    }

    // ---- our documents --------------------------------------------------------------------------

    /**
     * What a view page shows next to its e-invoice badge: the received e-invoice matched to it, or — for a purchase
     * received from the supplier (sendTarget null) dated from the start date, in the register — that it is waiting.
     *
     * @return array{state: string, label: string, tooltip: string, url: ?string, panel_url: ?string}|null
     */
    public static function receivedState(string $type, object $row): ?array
    {
        $row = method_exists($row, 'getAttributes') ? (object) $row->getAttributes() : $row;
        $type = PostedDocument::typeOfRow($type, $row);
        $id = (int) ($row->id ?? 0);
        if ($id <= 0 || $type === PostedDocument::DEBIT_NOTE) {
            return null;
        }
        $received = InboundMatcher::receivedFor($type, $id);
        $link = LegacyAccess::allows('vatreport');
        if ($received !== null) {
            $sales = InboundMatcher::isSales($received->doc_kind);

            return [
                'state' => 'received',
                'label' => ($sales ? 'Customer self-billed e-invoice ' : 'Supplier e-invoice ').$received->number.' received ✓'
                    .($received->matched_at ? ' (matched '.date('d-m-Y', strtotime($received->matched_at)).')' : ''),
                'tooltip' => self::kindLabel($received->doc_kind).' '.$received->number.' from '.($received->party_name ?: $received->seller_name)
                    .', total '.self::money($received->total).' '.$received->currency,
                'url' => $link ? self::rowUrl((int) $received->id) : null,
                'panel_url' => $link ? self::rowUrl((int) $received->id, true) : null,
            ];
        }
        if (self::isWaiting($type, $row)) {
            return [
                'state' => 'waiting',
                'label' => 'Waiting for the supplier\'s e-invoice',
                'tooltip' => 'Input VAT needs a valid tax invoice: match the supplier\'s e-invoice when it arrives (VAT Filing › Received e-invoices).',
                'url' => $link ? self::pageUrl(false, ['tab' => self::WAITING_TAB]) : null,
                'panel_url' => $link ? self::pageUrl(true, ['tab' => self::WAITING_TAB]) : null,
            ];
        }

        return null;
    }

    /** A purchase received from the supplier, in the register, dated from the start date, nothing matched to it yet. */
    public static function isWaiting(string $type, object $row): bool
    {
        if (! in_array($type, [PostedDocument::BILL, PostedDocument::EXPENSE, PostedDocument::PURCHASE_RETURN], true)) {
            return false;
        }
        $start = PostedDocument::startDate();
        $date = ClosingDate::ymd($row->date ?? null);
        if ($start === null || $date === null || $date < $start || ! empty($row->voided_at ?? null)) {
            return false;
        }
        if (PostedDocument::status($type, $row) === PostedDocument::NOT_IN_REGISTER) {
            return false;
        }

        return Readiness::sendTarget($type, $row) === null && InboundMatcher::receivedFor($type, (int) $row->id) === null;
    }

    /** The register's "Sent as" cell for "Received from supplier": "✓ received" / "waiting" / null. */
    public static function registerCell(string $type, int $id): ?string
    {
        if (! in_array($type, [PostedDocument::BILL, PostedDocument::EXPENSE, PostedDocument::PURCHASE_RETURN], true)) {
            return null;
        }
        if (InboundMatcher::receivedFor($type, $id) !== null) {
            return '✓ received';
        }
        $row = PostedDocument::row($type, $id);

        return $row !== null && self::isWaiting($type, $row) ? 'waiting' : null;
    }
}

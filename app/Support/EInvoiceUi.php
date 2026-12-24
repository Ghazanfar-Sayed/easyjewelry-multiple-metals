<?php

namespace App\Support;

use App\Filament\Resources\Bills\BillResource;
use App\Filament\Resources\Expenses\ExpenseResource;
use App\Filament\Resources\Invoices\InvoiceResource;
use App\Filament\Resources\PurchaseReturns\PurchaseReturnResource;
use App\Filament\Resources\SalesReturns\SalesReturnResource;
use App\Services\EInvoice\DocumentSender;
use App\Services\EInvoice\PostingService;
use App\Services\EInvoice\Readiness;
use ArrayObject;
use Illuminate\Database\Query\Builder;
use Illuminate\Support\Facades\DB;

/**
 * E-invoicing register B2: what the screens of both UIs share — the register page (Classic /einvoicing,
 * panel VAT Filing › E-Invoicing), the Post confirmation (single and bulk) and the status badge of the
 * document view pages. The data and the rules are B1's (PostedDocument, PostingService); this only words
 * and links them.
 *
 * The confirmation asks for a tick ("I understand this cannot be undone") AND the word POST typed in
 * capitals; confirmError() re-checks both on the server, whatever the browser did.
 */
class EInvoiceUi
{
    public const WARNING = 'Posting is permanent. Nobody, administrators included, can edit, delete, void or unpost it. Mistakes are corrected only with a credit note or debit note.';

    public const TICK = 'I understand this cannot be undone';

    /** The word the user types to confirm (case-sensitive). */
    public const WORD = 'POST';

    /** The register's Status filter: key => label (default: needs posting). */
    public const STATUS_FILTERS = [
        'needs' => 'Needs posting (drafts, due soon, overdue)',
        PostedDocument::DRAFT => 'Draft',
        PostedDocument::DUE_SOON => 'Due soon',
        PostedDocument::OVERDUE => 'OVERDUE',
        'posted' => 'Posted (on time and late)',
        'posted_month' => 'Posted this month',
        PostedDocument::POSTED_LATE => 'Posted late',
        'all' => 'All',
    ];

    public const DEFAULT_STATUS = 'needs';

    /** The register's Direction filter: sales (we are the seller) / purchases (the supplier is the seller). */
    public const DIRECTIONS = [
        'sales' => 'Sales',
        'purchases' => 'Purchases',
    ];

    /** direction => the register types in it */
    public const DIRECTION_TYPES = [
        'sales' => [PostedDocument::INVOICE, PostedDocument::DEBIT_NOTE, PostedDocument::SALES_RETURN],
        'purchases' => [PostedDocument::BILL, PostedDocument::EXPENSE, PostedDocument::PURCHASE_RETURN],
    ];

    /** The Type filter's options in a direction (all types without one). */
    public static function typeOptions(?string $direction = null): array
    {
        $types = self::DIRECTION_TYPES[(string) $direction] ?? array_keys(PostedDocument::LABELS);

        return array_intersect_key(PostedDocument::LABELS, array_flip($types));
    }

    /** Bootstrap badge class of a status (Classic). */
    public const BADGE_CLASSES = [
        PostedDocument::DRAFT => 'badge-secondary',
        PostedDocument::DUE_SOON => 'badge-warning',
        PostedDocument::OVERDUE => 'badge-danger',
        PostedDocument::POSTED => 'badge-success',
        PostedDocument::POSTED_LATE => 'badge-success',
        PostedDocument::NOT_IN_REGISTER => 'badge-light',
    ];

    /** The FTA status of a posted document as shown. */
    public const FTA_LABELS = [
        PostingService::FTA_READY => 'Ready to send',
        DocumentSender::SENDING => 'Sending',
        DocumentSender::SENT => 'In the ASP - generate it there',
        DocumentSender::FAILED => 'Not sent',
        DocumentSender::GENERATED => 'E-invoice generated',
        DocumentSender::CANCELLED => 'E-invoice cancelled',
    ];

    /** The register's button for a posted row (DocumentSender::nextStep()) => label. */
    public const ASP_STEPS = ['send' => 'Send to ASP', 'check' => 'Check status'];

    // ---- the register's filters ------------------------------------------------------------------

    /**
     * PostingService::registerQuery() filters of the page's inputs. $branch: the user's branch rules the
     * way the other reports have them (a branch user sees their branch only).
     *
     * @param  array{type?: ?string, direction?: ?string, status?: ?string, from?: ?string, to?: ?string, party?: mixed, branch?: mixed, search?: ?string}  $input
     */
    public static function filters(array $input): array
    {
        $status = (string) ($input['status'] ?? '') ?: self::DEFAULT_STATUS;
        // Direction narrows the types; a Type outside the chosen direction is ignored
        $direction = (string) ($input['direction'] ?? '');
        $type = isset(PostedDocument::TYPES[(string) ($input['type'] ?? '')]) ? (string) $input['type'] : null;
        if (isset(self::DIRECTION_TYPES[$direction]) && ($type === null || ! in_array($type, self::DIRECTION_TYPES[$direction], true))) {
            $type = self::DIRECTION_TYPES[$direction];
        }
        $filters = [
            'type' => $type,
            'status' => match ($status) {
                'needs' => [PostedDocument::DRAFT, PostedDocument::DUE_SOON, PostedDocument::OVERDUE],
                'posted', 'posted_month' => [PostedDocument::POSTED, PostedDocument::POSTED_LATE],
                PostedDocument::DRAFT, PostedDocument::DUE_SOON, PostedDocument::OVERDUE, PostedDocument::POSTED_LATE => [$status],
                default => null,
            },
            'from' => ClosingDate::ymd($input['from'] ?? null),
            'to' => ClosingDate::ymd($input['to'] ?? null),
            'party' => (int) ($input['party'] ?? 0) ?: null,
            'branch' => Legacy::branch() != 0 ? Legacy::branch() : ((int) ($input['branch'] ?? 0) ?: null),
            'search' => trim((string) ($input['search'] ?? '')) ?: null,
        ];

        return array_filter($filters, fn ($v) => $v !== null) + ['posted_month' => $status === 'posted_month'];
    }

    /** The register query of filters(): posted_month narrows to this month's posts; sorted by deadline. */
    public static function query(array $filters): Builder
    {
        $postedMonth = (bool) ($filters['posted_month'] ?? false);
        unset($filters['posted_month']);

        return PostingService::registerQuery($filters)
            ->when($postedMonth, fn ($q) => $q->where('posted_at', '>=', date('Y-m-01 00:00:00')));
    }

    /** The tiles of the register (every status, the other filters kept). */
    public static function tiles(array $filters): array
    {
        unset($filters['posted_month'], $filters['status']);

        return PostingService::tiles($filters);
    }

    /** Parties with a document in the register (for the Party filter): id => name. */
    public static function parties(array $filters): array
    {
        unset($filters['posted_month'], $filters['status'], $filters['party']);

        return DB::query()->fromSub(PostingService::registerQuery($filters), 'p')
            ->whereNotNull('party_id')->where('party_id', '>', 0)
            ->select('party_id', 'party_name')->distinct()->orderBy('party_name')
            ->pluck('party_name', 'party_id')->all();
    }

    /**
     * Lines dated in the shown range that were saved before their tax codes were stamped get them now
     * (the VAT return does the same): a document is in the register only when a line is coded SR / ZR.
     */
    public static function stampRange(?string $from = null, ?string $to = null): void
    {
        $start = PostedDocument::startDate();
        if ($start === null) {
            return;
        }
        $from = ClosingDate::ymd($from);
        $from = $from === null || $from < $start ? $start : $from;
        foreach (array_keys(TaxCodeStamper::DOCUMENTS) as $kind) {
            TaxCodeStamper::stampMissing($kind, false, null, $from, ClosingDate::ymd($to));
        }
    }

    // ---- wording -----------------------------------------------------------------------------------

    /** "5 days left" / "1 day left" / "Due today" / "3 days overdue". */
    public static function daysLeftText(?int $days): string
    {
        return match (true) {
            $days === null => '',
            $days === 0 => 'Due today',
            $days > 0 => $days.' day'.($days === 1 ? '' : 's').' left',
            default => (-$days).' day'.($days === -1 ? '' : 's').' overdue',
        };
    }

    /** A row's payment terms (registerQuery()'s terms_days): "Net 30 days", "Due on receipt", '' without a due date. */
    public static function termsText(mixed $days): string
    {
        return match (true) {
            $days === null || $days === '' => '',
            (int) $days <= 0 => 'Due on receipt',
            default => 'Net '.(int) $days.' day'.((int) $days === 1 ? '' : 's'),
        };
    }

    /** What a row's VAT is charged on (registerQuery()'s vat_base), as shown under the VAT; '' without VAT. */
    public static function vatBaseText(?string $base): string
    {
        return match ($base) {
            PostingService::VAT_ON_MAKING => 'on making',
            PostingService::VAT_ON_AMOUNT => 'on full amount',
            default => '',
        };
    }

    /** The status pill of a register row: [label, status, tooltip]. */
    public static function pill(object $row): array
    {
        $status = (string) $row->status;
        $label = PostedDocument::STATUS_LABELS[$status] ?? $status;
        $tip = null;
        if ($status === PostedDocument::POSTED_LATE) {
            $label = 'Posted · late '.(int) $row->late_days.' d';
            $tip = 'Reason: '.($row->late_reason ?: '—');
        } elseif ($status === PostedDocument::OVERDUE) {
            $tip = 'Past its deadline: posting it needs a reason';
        }

        return [$label, $status, $tip];
    }

    /**
     * The badge of a document's view page, or null when it is not in the register:
     * Draft / Due in N days / OVERDUE N days / Posted dd-mm-yyyy by X (N days late).
     *
     * @return array{label: string, status: string, tooltip: ?string}|null
     */
    public static function badge(string $type, object $row): ?array
    {
        $row = method_exists($row, 'getAttributes') ? (object) $row->getAttributes() : $row;
        $status = PostedDocument::status($type, $row);
        if ($status === PostedDocument::NOT_IN_REGISTER) {
            return null;
        }
        $days = PostedDocument::daysLeft($row->date ?? null);
        $deadline = PostedDocument::deadline($row->date ?? null);
        $by = fn () => 'Posted '.date('d-m-Y', strtotime((string) $row->posted_at)).' by '.(fetchusername($row->posted_by) ?: '#'.(int) $row->posted_by);

        if ($status === PostedDocument::POSTED || $status === PostedDocument::POSTED_LATE) {
            $einvoice = DB::table('tbl_einvoice')->where('doc_type', PostedDocument::typeOfRow($type, $row))->where('doc_id', (int) $row->id)->first();
            $late = (int) ($einvoice->late_days ?? PostedDocument::lateDays($row->date ?? null, substr((string) $row->posted_at, 0, 10)));
            $label = $by().($late > 0 ? ' ('.$late.' day'.($late === 1 ? '' : 's').' late)' : '');
            $tip = 'Posted for e-invoicing: final. Correct it with a credit note / debit note.'
                .($late > 0 && ! empty($einvoice->late_reason) ? ' Late reason: '.$einvoice->late_reason : '');

            return ['label' => $label, 'status' => $status, 'tooltip' => $tip];
        }

        $label = match ($status) {
            PostedDocument::OVERDUE => 'OVERDUE '.(-$days).' day'.($days === -1 ? '' : 's'),
            PostedDocument::DUE_SOON => $days === 0 ? 'Due today' : 'Due in '.$days.' day'.($days === 1 ? '' : 's'),
            default => 'Draft',
        };

        return ['label' => $label, 'status' => $status, 'tooltip' => 'E-invoicing: post by '.date('d/m/Y', strtotime((string) $deadline)).' ('.self::daysLeftText($days).')'];
    }

    // ---- e-invoicing W0: what is sent and whether it is ready -----------------------------------------

    /**
     * What a document goes out as ("Sent as"): its readiness target's label, or why it is not sent, and the
     * readiness messages of a DRAFT (posted documents are final: nothing to fix; empty = ready / not sent).
     * Read once per request (PostedDocument::forget() clears it).
     *
     * @return array{label: string, target: ?string, messages: list<string>, note: ?string}
     */
    public static function sending(string $type, int $id): array
    {
        $app = app();
        if (! $app->bound(self::class.'.sending')) {
            $app->instance(self::class.'.sending', new ArrayObject);
        }
        $memo = $app->make(self::class.'.sending');
        $key = $type.':'.$id;
        if (! $memo->offsetExists($key)) {
            $row = PostedDocument::row($type, $id);
            $target = $row === null ? null : Readiness::sendTarget($type, $row);
            $memo[$key] = $row === null
                ? ['label' => '', 'target' => null, 'messages' => [], 'note' => null]
                : [
                    'label' => Readiness::targetLabel($type, $row),
                    'target' => $target,
                    'messages' => PostedDocument::rowPosted($row) ? [] : Readiness::check($type, $id),
                    // how the configured provider sends it, where it differs (e.g. a debit note as an invoice)
                    'note' => Readiness::providerNote($target),
                ];
        }

        return $memo[$key];
    }

    // ---- what the document is for: the register's Description ----------------------------------------------

    /** The Description column names at most this many different items of a document, then "+ n more". */
    public const ITEMS_SHOWN = 3;

    /**
     * A document's items for the Description column: lines of the same description together, with their gross
     * weight in grams ("21K Gold Bangle", 125.5). A line without a description of its own takes its item's. An
     * expense has its memo and no weight (null).
     *
     * @return list<array{description: string, gweight: ?float}>
     */
    public static function items(string $type, int $id): array
    {
        self::loadItems([(object) ['doc_type' => $type, 'doc_id' => $id]]);

        return self::itemsMemo()[$type.':'.$id];
    }

    /** Reads the items of all these register rows at once (one query a type), for items(). */
    public static function loadItems(iterable $rows): void
    {
        $memo = self::itemsMemo();
        $ids = [];
        foreach ($rows as $row) {
            if (! $memo->offsetExists($row->doc_type.':'.(int) $row->doc_id)) {
                $ids[$row->doc_type][] = (int) $row->doc_id;
            }
        }

        foreach ($ids as $type => $all) {
            [, $lines, $key] = PostedDocument::TYPES[$type];
            foreach (array_chunk($all, 1000) as $chunk) {
                $query = DB::table($lines.' as l')->whereIn('l.'.$key, $chunk)->orderBy('l.id');
                $found = $type === PostedDocument::EXPENSE
                    ? $query->get(['l.'.$key.' as doc', 'l.memo as description', DB::raw('null as gweight')])
                    : $query->leftJoin('tbl_item as i', 'i.id', '=', 'l.item_id')->get(['l.'.$key.' as doc', 'l.gweight',
                        DB::raw("coalesce(nullif(trim(l.description), ''), nullif(trim(i.description), ''), i.item_code, '') as description")]);

                $items = array_fill_keys($chunk, []);
                foreach ($found as $line) {
                    $description = trim((string) preg_replace('/\s+/u', ' ', (string) $line->description));
                    $same = mb_strtolower($description);
                    if ($description === '' && (float) $line->gweight === 0.0) {
                        continue;
                    }
                    $items[$line->doc][$same] ??= ['description' => $description, 'gweight' => null];
                    if ($line->gweight !== null) {
                        $items[$line->doc][$same]['gweight'] += (float) $line->gweight;
                    }
                }
                foreach ($items as $doc => $list) {
                    $memo[$type.':'.$doc] = array_values($list);
                }
            }
        }
    }

    private static function itemsMemo(): ArrayObject
    {
        if (! app()->bound(self::class.'.items')) {
            app()->instance(self::class.'.items', new ArrayObject);
        }

        return app(self::class.'.items');
    }

    /**
     * items() as text, one an item: "21K Gold Bangle · 125.500 g"; with $limit the rest is "+ 2 more".
     *
     * @return list<string>
     */
    public static function itemTexts(string $type, int $id, ?int $limit = null): array
    {
        $texts = array_map(function (array $item): string {
            $weight = round((float) $item['gweight'], (int) cfg('weight_accuracy')) != 0
                ? number_format($item['gweight'], (int) cfg('weight_accuracy')).' g' : '';

            return implode(' · ', array_filter([$item['description'], $weight], fn (string $part): bool => $part !== ''));
        }, self::items($type, $id));

        return $limit === null || count($texts) <= $limit
            ? $texts
            : [...array_slice($texts, 0, $limit), '+ '.(count($texts) - $limit).' more'];
    }

    // ---- links -------------------------------------------------------------------------------------

    /** The document's view page in the Classic UI or the panel. */
    public static function viewUrl(string $type, int $id, bool $panel = false): string
    {
        if ($panel) {
            return match ($type) {
                PostedDocument::INVOICE, PostedDocument::DEBIT_NOTE => InvoiceResource::getUrl('view', ['record' => $id]),
                PostedDocument::BILL => BillResource::getUrl('view', ['record' => $id]),
                PostedDocument::EXPENSE => ExpenseResource::getUrl('view', ['record' => $id]),
                PostedDocument::SALES_RETURN => SalesReturnResource::getUrl('view', ['record' => $id]),
                PostedDocument::PURCHASE_RETURN => PurchaseReturnResource::getUrl('view', ['record' => $id]),
            };
        }

        return url(match ($type) {
            PostedDocument::INVOICE, PostedDocument::DEBIT_NOTE => '/viewinvoice',
            PostedDocument::BILL => '/viewbillwholesale',
            PostedDocument::EXPENSE => '/viewexpense',
            PostedDocument::SALES_RETURN => '/viewsalesreturn',
            PostedDocument::PURCHASE_RETURN => '/viewpurchasereturn',
        }.'?id='.$id);
    }

    /** The edit page of a draft the user may edit, or null (a debit note is never edited, FTA plan F8). */
    public static function editUrl(string $type, int $id, bool $panel = false): ?string
    {
        $page = [
            PostedDocument::INVOICE => 'editinvoice',
            PostedDocument::BILL => 'editbillwholesale',
            PostedDocument::EXPENSE => 'editexpense',
            PostedDocument::SALES_RETURN => 'editsalesreturn',
            PostedDocument::PURCHASE_RETURN => 'editpurchasereturn',
        ][$type] ?? null;
        if ($page === null || ! LegacyAccess::allows($page)) {
            return null;
        }
        if ($panel) {
            return match ($type) {
                PostedDocument::INVOICE => InvoiceResource::getUrl('edit', ['record' => $id]),
                PostedDocument::BILL => BillResource::getUrl('edit-wholesale', ['record' => $id]),
                PostedDocument::EXPENSE => ExpenseResource::getUrl('edit', ['record' => $id]),
                PostedDocument::SALES_RETURN => SalesReturnResource::getUrl('edit', ['record' => $id]),
                PostedDocument::PURCHASE_RETURN => PurchaseReturnResource::getUrl('edit', ['record' => $id]),
            };
        }

        return url('/'.$page.'?id='.$id);
    }

    /** Settings › General › Tax, where the start date is set. */
    public static function settingsUrl(bool $panel = false): string
    {
        return $panel ? url('/admin/general-settings?tab=tax') : url('/generalset#tax');
    }

    // ---- the confirmation --------------------------------------------------------------------------

    /** Is the row a draft (in the register, not posted)? */
    public static function isDraft(object $row): bool
    {
        return in_array((string) ($row->status ?? ''), [PostedDocument::DRAFT, PostedDocument::DUE_SOON, PostedDocument::OVERDUE], true);
    }

    /**
     * One document as the confirmation names it, from its register row: key "type:id", number, type,
     * party, date, VAT, total, days late, and its closed-period state (filed VAT period: refused;
     * closed: the closing-date password).
     */
    public static function confirmDoc(object $row): array
    {
        $accuracy = (int) cfg('amount_accuracy');
        $closing = ClosingDate::instance();
        $blocking = $closing->blocking(ClosingDate::at($row->issue_date, (int) $row->branch));
        $late = max(0, -(int) $row->days_left);

        return [
            'key' => $row->doc_type.':'.(int) $row->doc_id,
            'number' => (string) $row->doc_number,
            'type' => PostedDocument::LABELS[$row->doc_type] ?? $row->doc_type,
            'party' => trim((string) $row->party_name).(($row->party_trn ?? '') !== '' ? ' · TRN '.$row->party_trn : ''),
            'date' => date('d/m/Y', strtotime((string) $row->issue_date)),
            'vat' => number_format((float) $row->vat, $accuracy),
            'total' => number_format((float) $row->total, $accuracy),
            'vat_raw' => round((float) $row->vat, 4),
            'total_raw' => round((float) $row->total, 4),
            'late' => $late,
            'filed' => $blocking !== null && ! empty($blocking['filed']),
            'closed' => $blocking !== null && empty($blocking['filed']),
            'closing_message' => $blocking !== null ? $closing->message($blocking) : null,
        ];
    }

    /** The register row of one document (in the register or posted), or null. */
    public static function registerRow(string $type, int $id): ?object
    {
        $row = PostedDocument::row($type, $id);
        if ($row === null) {
            return null;
        }

        return PostingService::registerQuery(['type' => PostedDocument::typeOfRow($type, $row), 'id' => $id])->first();
    }

    /**
     * What the confirmation shows for these documents (register rows): the documents, totals, how many
     * are late (the most days), whether the closing-date password is needed, the filed-period refusals.
     */
    public static function confirmation(iterable $rows): array
    {
        $docs = [];
        foreach ($rows as $row) {
            $docs[] = self::confirmDoc($row);
        }
        $accuracy = (int) cfg('amount_accuracy');
        $late = array_values(array_filter($docs, fn ($d) => $d['late'] > 0));
        $closed = array_values(array_filter($docs, fn ($d) => $d['closed']));

        return [
            'docs' => $docs,
            'count' => count($docs),
            'vat' => number_format(array_sum(array_column($docs, 'vat_raw')), $accuracy),
            'total' => number_format(array_sum(array_column($docs, 'total_raw')), $accuracy),
            'late' => $late,
            'late_max' => $late === [] ? 0 : max(array_column($late, 'late')),
            'needs_password' => $closed !== [] && ClosingDate::instance()->passwordSet(),
            'closing_message' => $closed[0]['closing_message'] ?? null,
            'filed' => array_values(array_filter($docs, fn ($d) => $d['filed'])),
        ];
    }

    /** "This document is 5 days late" / "2 of these documents are late (up to 9 days)". */
    public static function lateText(array $confirmation): ?string
    {
        if ($confirmation['late'] === []) {
            return null;
        }
        if ($confirmation['count'] === 1) {
            $n = $confirmation['late'][0]['late'];

            return 'This document is '.$n.' day'.($n === 1 ? '' : 's').' late (past its 13-day deadline): enter the reason for posting it late.';
        }

        return count($confirmation['late']).' of these documents are late (up to '.$confirmation['late_max'].' days): one reason serves all of them.';
    }

    /**
     * The server's re-check of the confirmation: the tick, POST typed exactly (capital letters) and,
     * when $lateCount > 0, a reason. Null = confirmed.
     */
    public static function confirmError(mixed $understood, mixed $word, int $lateCount = 0, mixed $reason = null): ?string
    {
        if (! filter_var($understood, FILTER_VALIDATE_BOOLEAN)) {
            return 'Not posted: tick "'.self::TICK.'".';
        }
        if ((string) $word !== self::WORD) {
            return 'Not posted: type POST (in capital letters) to confirm.';
        }
        if ($lateCount > 0 && trim((string) $reason) === '') {
            return 'Not posted: '.($lateCount === 1 ? 'the document is' : $lateCount.' documents are').' past the 13-day deadline — enter the reason for posting late.';
        }

        return null;
    }

    /** "MSF-12 posted." / "3 posted, 1 refused." */
    public static function resultTitle(array $result): string
    {
        $posted = count($result['posted']);
        $failed = count($result['failed']);
        if ($posted + $failed === 1) {
            return $posted === 1 ? 'Posted' : 'Not posted';
        }

        return $posted.' posted, '.$failed.' refused';
    }

    /** The result as text: what was posted, then each refusal with its reason. */
    public static function resultText(array $result): string
    {
        $lines = [];
        if ($result['posted'] !== []) {
            $lines[] = implode(', ', array_map(fn ($e) => $e->doc_number, $result['posted'])).' '.(count($result['posted']) === 1 ? 'is' : 'are').' posted — final.';
        }
        foreach ($result['failed'] as $message) {
            $lines[] = $message;
        }
        foreach ($result['asp'] ?? [] as $sent) {
            $lines[] = $sent['message'];
        }

        return implode("\n", $lines);
    }
}

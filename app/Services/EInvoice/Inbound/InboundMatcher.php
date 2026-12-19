<?php

namespace App\Services\EInvoice\Inbound;

use App\Services\EInvoice\EventLog;
use App\Services\EInvoice\PostingService;
use App\Support\ClosingDate;
use App\Support\LegacyAccess;
use App\Support\Permissions;
use App\Support\PostedDocument;
use App\Support\Stones;
use Illuminate\Database\Query\Builder;
use Illuminate\Support\Facades\DB;

/**
 * E-invoicing W3: what a received supplier e-invoice is in our books (the QuickBooks bank-feed pattern: For review →
 * Match / Add / Exclude). One received document <-> one of ours (unique match_type + match_id).
 *
 *  - Invoice kinds match a purchase bill (tbl_bill) or an expense (tbl_expense_main); credit-note kinds a purchase
 *    return (tbl_purchase_return) — MATCH_TYPES. A SELF-BILLED document was issued by a customer with us as the
 *    seller: it belongs to our sales side — a self-billed invoice matches our sales invoice (tbl_invoice, not a
 *    debit note), a self-billed credit note our sales return (tbl_sales_return); isSales() / partyWord().
 *  - candidates(): our documents of that supplier (or with its number as their supplier ref) with a score and the
 *    reasons: same supplier, supplier ref = number, total within 0.01, date within 7 days; never one already
 *    matched to another received document.
 *  - match(): links; refused when ours is matched elsewhere, or when net / VAT / total / date / currency differ and
 *    the differences are not confirmed (they are returned). Allowed on a POSTED document: it only links, it changes
 *    nothing in the document. unmatch(): only while ours is not posted. ignore() / restore(); linkOnCreate() for the
 *    Create flow; prefill() the fields of the bill / expense / purchase-return create forms.
 *  - Every action is in tbl_einvoice_event and, for ours, in the document's audit log ("E-invoice matched" /
 *    "E-invoice unmatched").
 *  - Managing needs Permissions::EINVOICE_INBOUND; viewing is for VAT report users (the screens decide).
 */
class InboundMatcher
{
    public const STATUS_NEW = 'new';

    public const STATUS_MATCHED = 'matched';

    public const STATUS_IGNORED = 'ignored';

    public const STATUS_LABELS = [
        self::STATUS_NEW => 'For review',
        self::STATUS_MATCHED => 'Matched',
        self::STATUS_IGNORED => 'Ignored',
    ];

    /** received kind => our document types it can be matched to / created as (first = default) */
    public const MATCH_TYPES = [
        InboundDocument::INVOICE => [PostedDocument::BILL, PostedDocument::EXPENSE],
        InboundDocument::SELF_BILLED_INVOICE => [PostedDocument::INVOICE],
        InboundDocument::CREDIT_NOTE => [PostedDocument::PURCHASE_RETURN],
        InboundDocument::SELF_BILLED_CREDIT_NOTE => [PostedDocument::SALES_RETURN],
    ];

    /** Our sales types (a self-billed document received from a customer). */
    public const SALES_TYPES = [PostedDocument::INVOICE, PostedDocument::SALES_RETURN];

    /** Our document's column holding the other side's document number (supplier ref / customer ref). */
    public const REF_COLUMNS = [
        PostedDocument::BILL => 'billrefnumber',
        PostedDocument::EXPENSE => 'memo',
        PostedDocument::PURCHASE_RETURN => 'purchasereturnrefnumber',
        PostedDocument::INVOICE => 'invoicerefnumber',
        PostedDocument::SALES_RETURN => 'salesreturnrefnumber',
    ];

    /** Suggested reasons of Ignore (free text is kept as typed). */
    public const IGNORE_REASONS = [
        'Duplicate' => 'Duplicate — received twice',
        'Not ours' => 'Not for this shop',
        'Test' => 'Test document',
        'Cancelled' => 'Cancelled by the supplier',
    ];

    /** The audit-log actions on our document (tbl_*_audit.action, ≤ 20 characters). */
    public const AUDIT_MATCHED = 'E-invoice matched';

    public const AUDIT_UNMATCHED = 'E-invoice unmatched';

    public const AMOUNT_TOLERANCE = 0.01;

    public const DATE_DAYS = 7;

    /** "Unmatched older than" this many days (tile). */
    public const OLD_DAYS = 7;

    /** Candidates are looked for this many days around the document date. */
    public const POOL_DAYS = 90;

    public const MAX_CANDIDATES = 10;

    public const SCORES = ['party' => 30, 'ref' => 40, 'total' => 20, 'date' => 10];

    public const MAX_REASON = 255;

    /** The note of the audit row being written (InvoiceAuditService::summaryText). */
    private static ?string $auditNote = null;

    public static function auditNote(): ?string
    {
        return self::$auditNote;
    }

    /** Is a received document of this kind on our sales side (self-billed by a customer)? */
    public static function isSales(?string $kind): bool
    {
        return $kind === InboundDocument::SELF_BILLED_INVOICE || $kind === InboundDocument::SELF_BILLED_CREDIT_NOTE;
    }

    /** "supplier" or, for a self-billed document, "customer" (the party that sent it). */
    public static function partyWord(?string $kind): string
    {
        return self::isSales($kind) ? 'customer' : 'supplier';
    }

    /** May this user (id, user row / model, or the signed-in one) match / ignore / upload received e-invoices? */
    public static function canManage(int|object|null $user = null): bool
    {
        if (is_int($user)) {
            $user = DB::table('tbl_user')->where('userid', $user)->first();
            if ($user === null) {
                return false;
            }
        }

        return LegacyAccess::can(Permissions::EINVOICE_INBOUND, $user);
    }

    // ---- reading --------------------------------------------------------------------------------

    /**
     * A received document with its JSON columns decoded (lines, seller_address, raw, match_differences as arrays)
     * and party_name, or null.
     */
    public static function row(int $inboundId): ?object
    {
        $row = DB::table('tbl_einvoice_inbound as i')->leftJoin('tbl_party as p', 'p.id', '=', 'i.party_id')
            ->where('i.id', $inboundId)->select('i.*', 'p.party_name')->first();

        return $row === null ? null : self::decode($row);
    }

    public static function decode(object $row): object
    {
        foreach (['lines', 'seller_address', 'raw', 'match_differences'] as $column) {
            if (property_exists($row, $column)) {
                $decoded = is_string($row->{$column}) ? json_decode($row->{$column}, true) : $row->{$column};
                $row->{$column} = is_array($decoded) ? $decoded : [];
            }
        }

        return $row;
    }

    /**
     * The received documents for the list screen. Filters (all optional): status (new / matched / ignored, or an
     * array), kind, party (id), unknown (true: no party), old (true: new and received more than OLD_DAYS ago),
     * from / to (issue date), search (number, supplier name / TRN), provider.
     */
    public static function listQuery(array $filters = []): Builder
    {
        $q = DB::table('tbl_einvoice_inbound as i')->leftJoin('tbl_party as p', 'p.id', '=', 'i.party_id')
            ->select('i.*', 'p.party_name');
        if (! empty($filters['status'])) {
            $q->whereIn('i.status', (array) $filters['status']);
        }
        if (! empty($filters['kind'])) {
            $q->whereIn('i.doc_kind', (array) $filters['kind']);
        }
        if (! empty($filters['provider'])) {
            $q->whereIn('i.provider', (array) $filters['provider']);
        }
        if ((int) ($filters['party'] ?? 0) > 0) {
            $q->where('i.party_id', (int) $filters['party']);
        }
        if (! empty($filters['unknown'])) {
            $q->whereNull('i.party_id');
        }
        if (! empty($filters['old'])) {
            $q->where('i.status', self::STATUS_NEW)->where('i.received_at', '<', self::oldBefore());
        }
        if (($from = ClosingDate::ymd($filters['from'] ?? null)) !== null) {
            $q->where('i.issue_date', '>=', $from);
        }
        if (($to = ClosingDate::ymd($filters['to'] ?? null)) !== null) {
            $q->where('i.issue_date', '<=', $to);
        }
        if (($search = trim((string) ($filters['search'] ?? ''))) !== '') {
            $like = '%'.str_replace(['\\', '%', '_'], ['\\\\', '\\%', '\\_'], $search).'%';
            $q->where(fn ($w) => $w->where('i.number', 'like', $like)->orWhere('i.seller_name', 'like', $like)
                ->orWhere('i.seller_trn', 'like', $like)->orWhere('p.party_name', 'like', $like));
        }

        return $q;
    }

    /**
     * The screen's tiles.
     *
     * @return array{for_review: int, matched: int, ignored: int, unmatched_old: int, unknown_suppliers: int, without_received: int}
     */
    public static function tiles(): array
    {
        $counts = DB::table('tbl_einvoice_inbound')->selectRaw('status, count(*) as n')->groupBy('status')->pluck('n', 'status')->all();

        return [
            'for_review' => (int) ($counts[self::STATUS_NEW] ?? 0),
            'matched' => (int) ($counts[self::STATUS_MATCHED] ?? 0),
            'ignored' => (int) ($counts[self::STATUS_IGNORED] ?? 0),
            'unmatched_old' => DB::table('tbl_einvoice_inbound')->where('status', self::STATUS_NEW)->where('received_at', '<', self::oldBefore())->count(),
            'unknown_suppliers' => DB::table('tbl_einvoice_inbound')->where('status', self::STATUS_NEW)->whereNull('party_id')->count(),
            'without_received' => DB::query()->fromSub(self::withoutReceivedQuery(), 'w')->count(),
        ];
    }

    /** The matched received document of one of ours (decoded row), or null. */
    public static function receivedFor(string $type, int $id): ?object
    {
        $type = PostedDocument::normalize($type);
        $row = DB::table('tbl_einvoice_inbound as i')->leftJoin('tbl_party as p', 'p.id', '=', 'i.party_id')
            ->where('i.status', self::STATUS_MATCHED)->where('i.match_type', self::storedType($type))->where('i.match_id', $id)
            ->select('i.*', 'p.party_name')->first();

        return $row === null ? null : self::decode($row);
    }

    /**
     * "Purchases without a received e-invoice": bills, expenses and purchase returns in the e-invoicing register
     * (dated from the start date, with VAT; PostingService::registerQuery) that are received from the supplier — its
     * party has no self-billing agreement covering the date (Readiness::sendTarget() null) — and that no received
     * document is matched to. Input VAT needs a valid tax invoice. Filters as registerQuery (from, to, party, branch,
     * search, status). Rows: the register's fields (doc_type, doc_id, doc_number, issue_date, party_id, party_name,
     * party_trn, net, vat, total (AED), status …).
     */
    public static function withoutReceivedQuery(array $filters = []): Builder
    {
        $start = PostedDocument::startDate();
        $filters['type'] = [PostedDocument::BILL, PostedDocument::EXPENSE, PostedDocument::PURCHASE_RETURN];
        $query = PostingService::registerQuery($filters)
            ->leftJoin('tbl_party as sb', 'sb.id', '=', 'reg.party_id')
            ->select('reg.*');
        if ($start === null) {
            return $query->whereRaw('1 = 0');
        }

        return $query->where('reg.issue_date', '>=', $start)
            ->whereNot(fn ($q) => $q->whereRaw("trim(coalesce(sb.self_billing_ref, '')) <> ''")
                ->whereNotNull('sb.self_billing_from')->whereColumn('sb.self_billing_from', '<=', 'reg.issue_date')
                ->where(fn ($to) => $to->whereNull('sb.self_billing_to')->orWhereColumn('sb.self_billing_to', '>=', 'reg.issue_date')))
            ->whereNotExists(fn ($q) => $q->selectRaw('1')->from('tbl_einvoice_inbound as ri')
                ->where('ri.status', self::STATUS_MATCHED)->whereColumn('ri.match_type', 'reg.doc_type')->whereColumn('ri.match_id', 'reg.doc_id'));
    }

    // ---- candidates -----------------------------------------------------------------------------

    /**
     * Our documents this received one may be, best first (at most MAX_CANDIDATES).
     *
     * @return list<array{type: string, type_label: string, id: int, number: string, date: ?string, party_id: int,
     *                    party_name: ?string, ref: ?string, currency: string, net: float, vat: float, total: float,
     *                    posted: bool, status: string, score: int, reasons: list<string>, differences: list<array>}>
     */
    public static function candidates(int $inboundId): array
    {
        $inbound = self::row($inboundId);
        if ($inbound === null) {
            return [];
        }
        $out = [];
        foreach (self::MATCH_TYPES[$inbound->doc_kind] ?? [] as $type) {
            foreach (self::pool($inbound, $type) as $ours) {
                $out[] = self::score($inbound, $ours);
            }
        }
        usort($out, fn ($a, $b) => [$b['score'], abs(self::days($a['date'], $inbound->issue_date))] <=> [$a['score'], abs(self::days($b['date'], $inbound->issue_date))]);

        return array_slice($out, 0, self::MAX_CANDIDATES);
    }

    /** One of our documents as the matcher sees it (amounts in its own currency), or null. */
    public static function ours(string $type, int $id): ?array
    {
        $type = PostedDocument::normalize($type);
        $rows = self::oursQuery($type)->where('h.id', $id)->get();

        return $rows->isEmpty() ? null : self::oursRow($type, $rows->first());
    }

    /**
     * The differences between a received document and one of ours: net / VAT / total (beyond 0.01), date, currency.
     * Same currency: compared in it; different currencies: compared in AED (received × its rate, ours × its rate)
     * with a "currency" entry.
     *
     * @return list<array{field: string, label: string, received: mixed, ours: mixed, difference: float|int|null}>
     */
    public static function differences(object $inbound, array $ours): array
    {
        $diff = [];
        $sameCurrency = strtoupper((string) $inbound->currency) === strtoupper($ours['currency']);
        $rateIn = $sameCurrency ? 1.0 : max(0.000001, (float) $inbound->fx_rate);
        $rateOurs = $sameCurrency ? 1.0 : max(0.000001, $ours['exchangerate']);
        if (! $sameCurrency) {
            $diff[] = ['field' => 'currency', 'label' => 'Currency', 'received' => $inbound->currency, 'ours' => $ours['currency'], 'difference' => null];
        }
        foreach (['net' => 'Net', 'vat' => 'VAT', 'total' => 'Total'] as $field => $label) {
            $received = round((float) $inbound->{$field} * $rateIn, 2);
            $mine = round($ours[$field] * $rateOurs, 2);
            if (abs($received - $mine) > self::AMOUNT_TOLERANCE) {
                $diff[] = ['field' => $field, 'label' => $label.($sameCurrency ? '' : ' (AED)'), 'received' => $received, 'ours' => $mine, 'difference' => round($received - $mine, 2)];
            }
        }
        if ($inbound->issue_date !== null && $ours['date'] !== null && $inbound->issue_date !== $ours['date']) {
            $diff[] = ['field' => 'date', 'label' => 'Date', 'received' => $inbound->issue_date, 'ours' => $ours['date'], 'difference' => self::days($ours['date'], $inbound->issue_date)];
        }

        return $diff;
    }

    // ---- actions --------------------------------------------------------------------------------

    /**
     * Link a received document to one of ours.
     *
     * @return array{ok: bool, message: string, needs_confirmation: bool, differences: list<array>}
     */
    public static function match(int $inboundId, string $type, int $id, int $userId, bool $confirmDifferences = false): array
    {
        return self::link($inboundId, $type, $id, $userId, $confirmDifferences, EventLog::MATCHED);
    }

    /**
     * The Create flow: the user made the bill / expense / purchase return from the received document (prefill());
     * link it on save. Differences are taken as confirmed (the user typed the document).
     *
     * @return array{ok: bool, message: string, needs_confirmation: bool, differences: list<array>}
     */
    public static function linkOnCreate(int $inboundId, string $type, int $id, ?int $userId = null): array
    {
        return self::link($inboundId, $type, $id, $userId ?? (int) auth()->id(), true, EventLog::LINKED);
    }

    /** @return array{ok: bool, message: string} */
    public static function unmatch(int $inboundId, int $userId): array
    {
        if (! self::canManage($userId)) {
            return self::fail('You are not allowed to manage received e-invoices.');
        }

        return DB::transaction(function () use ($inboundId, $userId) {
            $inbound = DB::table('tbl_einvoice_inbound')->where('id', $inboundId)->lockForUpdate()->first();
            if ($inbound === null) {
                return self::fail('The received e-invoice does not exist.');
            }
            if ($inbound->status !== self::STATUS_MATCHED || $inbound->match_type === null) {
                return self::fail('The received e-invoice '.$inbound->number.' is not matched.');
            }
            $type = PostedDocument::normalize($inbound->match_type);
            $id = (int) $inbound->match_id;
            $row = PostedDocument::row($type, $id);
            if ($row !== null && PostedDocument::rowPosted($row)) {
                return self::fail(PostedDocument::number($type, $row).' is posted for e-invoicing: its match to the supplier\'s e-invoice '.$inbound->number.' can no longer be undone.');
            }
            DB::table('tbl_einvoice_inbound')->where('id', $inboundId)->update([
                'status' => self::STATUS_NEW, 'match_type' => null, 'match_id' => null, 'match_differences' => null,
                'matched_by' => null, 'matched_at' => null, 'updated_at' => date('Y-m-d H:i:s'),
            ]);
            EventLog::action(EventLog::UNMATCHED, $inboundId, $userId, ['type' => $type, 'id' => $id], $inbound->provider);
            if ($row !== null) {
                self::audit($type, $id, self::AUDIT_UNMATCHED, $userId, $inbound->number.' ('.($inbound->seller_name ?? 'supplier').')');
            }

            return ['ok' => true, 'message' => 'The supplier\'s e-invoice '.$inbound->number.' is back in For review.'];
        });
    }

    /** @return array{ok: bool, message: string} */
    public static function ignore(int $inboundId, string $reason, int $userId): array
    {
        if (! self::canManage($userId)) {
            return self::fail('You are not allowed to manage received e-invoices.');
        }
        $reason = trim($reason);
        if ($reason === '') {
            return self::fail('Enter why the received e-invoice is ignored (duplicate, not ours, test …).');
        }
        $reason = mb_substr($reason, 0, self::MAX_REASON);

        return DB::transaction(function () use ($inboundId, $reason, $userId) {
            $inbound = DB::table('tbl_einvoice_inbound')->where('id', $inboundId)->lockForUpdate()->first();
            if ($inbound === null) {
                return self::fail('The received e-invoice does not exist.');
            }
            if ($inbound->status === self::STATUS_MATCHED) {
                return self::fail('The received e-invoice '.$inbound->number.' is matched: unmatch it first.');
            }
            if ($inbound->status === self::STATUS_IGNORED) {
                return self::fail('The received e-invoice '.$inbound->number.' is ignored already.');
            }
            DB::table('tbl_einvoice_inbound')->where('id', $inboundId)->update([
                'status' => self::STATUS_IGNORED, 'ignore_reason' => $reason, 'ignored_by' => $userId,
                'ignored_at' => date('Y-m-d H:i:s'), 'updated_at' => date('Y-m-d H:i:s'),
            ]);
            EventLog::action(EventLog::IGNORED, $inboundId, $userId, ['reason' => $reason], $inbound->provider);

            return ['ok' => true, 'message' => 'The received e-invoice '.$inbound->number.' is ignored.'];
        });
    }

    /** @return array{ok: bool, message: string} */
    public static function restore(int $inboundId, int $userId): array
    {
        if (! self::canManage($userId)) {
            return self::fail('You are not allowed to manage received e-invoices.');
        }

        return DB::transaction(function () use ($inboundId, $userId) {
            $inbound = DB::table('tbl_einvoice_inbound')->where('id', $inboundId)->lockForUpdate()->first();
            if ($inbound === null) {
                return self::fail('The received e-invoice does not exist.');
            }
            if ($inbound->status !== self::STATUS_IGNORED) {
                return self::fail('The received e-invoice '.$inbound->number.' is not ignored.');
            }
            DB::table('tbl_einvoice_inbound')->where('id', $inboundId)->update([
                'status' => self::STATUS_NEW, 'ignore_reason' => null, 'ignored_by' => null, 'ignored_at' => null, 'updated_at' => date('Y-m-d H:i:s'),
            ]);
            EventLog::action(EventLog::RESTORED, $inboundId, $userId, ['reason' => $inbound->ignore_reason], $inbound->provider);

            return ['ok' => true, 'message' => 'The received e-invoice '.$inbound->number.' is back in For review.'];
        });
    }

    /**
     * Set the supplier party of a received document (after "New supplier" created it, or the user chose another).
     * Only while it is for review.
     *
     * @return array{ok: bool, message: string}
     */
    public static function setParty(int $inboundId, int $partyId, int $userId): array
    {
        if (! self::canManage($userId)) {
            return self::fail('You are not allowed to manage received e-invoices.');
        }
        $inbound = DB::table('tbl_einvoice_inbound')->where('id', $inboundId)->first();
        if ($inbound === null) {
            return self::fail('The received e-invoice does not exist.');
        }
        if ($inbound->status !== self::STATUS_NEW) {
            return self::fail('The supplier can only be changed while the e-invoice is for review.');
        }
        $party = DB::table('tbl_party')->where('id', $partyId)->first();
        if ($party === null) {
            return self::fail('The party does not exist.');
        }
        DB::table('tbl_einvoice_inbound')->where('id', $inboundId)->update(['party_id' => $partyId, 'updated_at' => date('Y-m-d H:i:s')]);
        EventLog::action(EventLog::PARTY, $inboundId, $userId, ['party_id' => $partyId, 'previous' => $inbound->party_id], $inbound->provider);

        return ['ok' => true, 'message' => 'Supplier set to '.trim((string) $party->party_name).'.'];
    }

    // ---- create from a received document --------------------------------------------------------

    /**
     * What the Create forms start with. Keys:
     *  inbound_id, kind, target_types (our types, first = default), party_id (null = unknown) and new_party (the
     *  party fields to create it with: party_name, trn, address, city, emirate, country, type = 2 Business,
     *  vat_registered = 1 — null when the party is known), date, due_date, supplier_ref (the document number),
     *  previous_number, currency (code), currency_id (tbl_currency id or null), exchangerate, net, vat, total, lines,
     *  notes (the received lines as text), original_bill_id (credit notes: the bill it credits, or null), and fields:
     *  type => [form field => value] for each target type —
     *    bill:           party, date, billrefnumber, currency, exchangerate
     *    expense:        party, date, memo, currency, exchangerate
     *    purchasereturn: party, date, purchasereturnrefnumber, original_bill_id, reason_details, currency, exchangerate
     *    invoice:        party, date, invoicerefnumber, due_date, memo, currency, exchangerate   (self-billed invoice)
     *    salesreturn:    party, date, salesreturnrefnumber, original_invoice_id, reason_details, currency, exchangerate
     *  plus original_invoice_id (self-billed credit notes) and sales (true for the self-billed kinds: our sales side).
     */
    public static function prefill(int $inboundId): ?array
    {
        $in = self::row($inboundId);
        if ($in === null) {
            return null;
        }
        $types = self::MATCH_TYPES[$in->doc_kind] ?? [PostedDocument::BILL];
        $currencyId = DB::table('tbl_currency')->where('currency_abbreviation', $in->currency)->value('id');
        $primary = (int) DB::table('tbl_currency')->where('primary_currency', 1)->value('id');
        $rate = $currencyId !== null && (int) $currencyId !== $primary ? (float) $in->fx_rate : 1.0;
        $partyId = $in->party_id !== null ? (int) $in->party_id : null;
        $address = $in->seller_address;

        $notes = self::notes($in);
        $originalBill = null;
        $originalInvoice = null;
        if (in_array(PostedDocument::PURCHASE_RETURN, $types, true) && $in->previous_number !== null) {
            $originalBill = self::originalBill($in);
        }
        if (in_array(PostedDocument::SALES_RETURN, $types, true) && $in->previous_number !== null) {
            $originalInvoice = self::originalInvoice($in);
        }
        $common = ['party' => $partyId, 'date' => $in->issue_date, 'currency' => $currencyId !== null ? (int) $currencyId : null, 'exchangerate' => $rate];
        $fields = [];
        foreach ($types as $type) {
            $fields[$type] = match ($type) {
                PostedDocument::BILL => $common + ['billrefnumber' => mb_substr((string) $in->number, 0, 200)],
                PostedDocument::EXPENSE => $common + ['memo' => mb_substr('Supplier e-invoice '.$in->number.($in->seller_name ? ' — '.$in->seller_name : ''), 0, 500)],
                PostedDocument::PURCHASE_RETURN => $common + ['purchasereturnrefnumber' => mb_substr((string) $in->number, 0, 200),
                    'original_bill_id' => $originalBill, 'reason_details' => mb_substr($notes, 0, 500)],
                PostedDocument::INVOICE => $common + ['invoicerefnumber' => mb_substr((string) $in->number, 0, 200), 'due_date' => $in->due_date,
                    'memo' => mb_substr('Self-billed invoice '.$in->number.($in->seller_name ? ' from '.$in->seller_name : ''), 0, 500)],
                PostedDocument::SALES_RETURN => $common + ['salesreturnrefnumber' => mb_substr((string) $in->number, 0, 200),
                    'original_invoice_id' => $originalInvoice, 'reason_details' => mb_substr($notes, 0, 500)],
            };
        }

        return [
            'inbound_id' => (int) $in->id,
            'kind' => $in->doc_kind,
            'target_types' => $types,
            'party_id' => $partyId,
            'new_party' => $partyId !== null ? null : [
                'party_name' => (string) $in->seller_name, 'trn' => (string) $in->seller_trn,
                'address' => (string) ($address['street'] ?? ''), 'city' => (string) ($address['city'] ?? ''),
                'emirate' => (string) ($address['emirate'] ?? ''), 'country' => (string) ($address['country'] ?? 'AE') ?: 'AE',
                'type' => 2, 'vat_registered' => $in->seller_trn !== null ? 1 : 0,
            ],
            'date' => $in->issue_date,
            'due_date' => $in->due_date,
            'supplier_ref' => $in->number,
            'previous_number' => $in->previous_number,
            'currency' => $in->currency,
            'currency_id' => $currencyId !== null ? (int) $currencyId : null,
            'exchangerate' => $rate,
            'net' => (float) $in->net,
            'vat' => (float) $in->vat,
            'total' => (float) $in->total,
            'lines' => $in->lines,
            'notes' => $notes,
            'original_bill_id' => $originalBill,
            'original_invoice_id' => $originalInvoice,
            'sales' => self::isSales($in->doc_kind),
            'fields' => $fields,
        ];
    }

    // ---- internals ------------------------------------------------------------------------------

    private static function link(int $inboundId, string $type, int $id, int $userId, bool $confirm, string $event): array
    {
        if (! self::canManage($userId)) {
            return self::fail('You are not allowed to manage received e-invoices.');
        }
        try {
            $type = PostedDocument::normalize($type);
        } catch (\InvalidArgumentException) {
            return self::fail('Not a document type a received e-invoice can be matched to.');
        }

        return DB::transaction(function () use ($inboundId, $type, $id, $userId, $confirm, $event) {
            $inbound = DB::table('tbl_einvoice_inbound')->where('id', $inboundId)->lockForUpdate()->first();
            if ($inbound === null) {
                return self::fail('The received e-invoice does not exist.');
            }
            if (! in_array($type, self::MATCH_TYPES[$inbound->doc_kind] ?? [], true)) {
                return self::fail('A received '.strtolower(InboundDocument::KINDS[$inbound->doc_kind] ?? 'document').' cannot be matched to a '.strtolower(PostedDocument::LABELS[$type]).'.');
            }
            if ($inbound->status === self::STATUS_IGNORED) {
                return self::fail('The received e-invoice '.$inbound->number.' is ignored: restore it first.');
            }
            if ($inbound->status === self::STATUS_MATCHED) {
                return $inbound->match_type === $type && (int) $inbound->match_id === $id
                    ? ['ok' => true, 'message' => 'Already matched.', 'needs_confirmation' => false, 'differences' => []]
                    : self::fail('The received e-invoice '.$inbound->number.' is matched to another document: unmatch it first.');
            }
            DB::table(PostedDocument::table($type))->where('id', $id)->lockForUpdate()->first();
            $ours = self::ours($type, $id);
            if ($ours === null) {
                return self::fail('The '.strtolower(PostedDocument::LABELS[$type]).' does not exist.');
            }
            if ($ours['voided']) {
                return self::fail($ours['number'].' is voided.');
            }
            $other = DB::table('tbl_einvoice_inbound')->where('match_type', $type)->where('match_id', $id)->where('id', '<>', $inboundId)->first();
            if ($other !== null) {
                return self::fail($ours['number'].' is already matched to the supplier\'s e-invoice '.$other->number.'.');
            }
            $differences = self::differences(self::decode($inbound), $ours);
            if ($differences !== [] && ! $confirm) {
                return ['ok' => false, 'message' => 'The received e-invoice and '.$ours['number'].' differ: confirm the differences to match them.',
                    'needs_confirmation' => true, 'differences' => $differences];
            }

            $now = date('Y-m-d H:i:s');
            DB::table('tbl_einvoice_inbound')->where('id', $inboundId)->update([
                'status' => self::STATUS_MATCHED, 'match_type' => $type, 'match_id' => $id,
                'match_differences' => $differences !== [] ? json_encode($differences) : null,
                'matched_by' => $userId, 'matched_at' => $now,
                'party_id' => $inbound->party_id ?? ($ours['party_id'] > 0 ? $ours['party_id'] : null),
                'updated_at' => $now,
            ]);
            EventLog::action($event, $inboundId, $userId, ['type' => $type, 'id' => $id, 'number' => $ours['number'], 'differences' => $differences], $inbound->provider);
            $note = $inbound->number.' ('.($inbound->seller_name ?? 'supplier').')';
            if ($differences !== []) {
                $note .= ', differences confirmed: '.implode(', ', array_map(fn ($d) => strtolower($d['label']).' '.$d['received'].' vs '.$d['ours'], $differences));
            }
            self::audit($type, $id, self::AUDIT_MATCHED, $userId, $note);

            return ['ok' => true, 'message' => 'The supplier\'s e-invoice '.$inbound->number.' is matched to '.$ours['number'].'.',
                'needs_confirmation' => false, 'differences' => $differences];
        });
    }

    private static function audit(string $type, int $id, string $action, int $userId, string $note): void
    {
        $audit = PostedDocument::TYPES[$type][3];
        self::$auditNote = $note;
        try {
            $audit::record($id, $action, $userId);
        } finally {
            self::$auditNote = null;
        }
    }

    /** tbl_einvoice_inbound.match_type of a type ('debitnote' never happens: a self-billed invoice matches a sales invoice). */
    private static function storedType(string $type): string
    {
        return PostedDocument::normalize($type);
    }

    /** Header rows of one type with the amounts in their own currency. */
    private static function oursQuery(string $type): Builder
    {
        [$table, , , , , , $fixColumn, $taxColumn] = PostedDocument::TYPES[$type];
        $q = DB::table($table.' as h')->leftJoin('tbl_currency as c', 'c.id', '=', 'h.currency')->leftJoin('tbl_party as p', 'p.id', '=', 'h.party')
            ->select('h.*', 'c.currency_abbreviation', 'p.party_name');
        if ($type === PostedDocument::EXPENSE) {
            $q->selectRaw('h.subtotal as m_net, h.total - h.subtotal as m_vat, h.total as m_total, h.memo as m_ref');
        } else {
            // Unfix: the VAT on the making, never the stones (App\Support\Stones)
            $vat = "(case when h.{$taxColumn} = 1 then (case when h.{$fixColumn} = 2 then h.total - h.subtotal + h.roundoff else ".Stones::makingVatSql('h').' end) else 0 end)';
            $ref = 'h.'.self::REF_COLUMNS[$type];
            // Fix: its total; Unfix: its total making (a hedged one's metal value is in its fixing: App\Support\HedgeFixing)
            $total = "(case when h.{$fixColumn} = 2 then h.total else h.totalmaking end)";
            $q->selectRaw("{$total} - {$vat} as m_net, {$vat} as m_vat, {$total} as m_total, {$ref} as m_ref");
        }
        if ($type === PostedDocument::INVOICE) {
            $q->where(fn ($w) => $w->whereNull('h.debit_note_of')->orWhere('h.debit_note_of', 0)); // not a debit note
        }

        return $q;
    }

    private static function oursRow(string $type, object $h): array
    {
        $party = (int) ($h->party ?? 0);
        if ($party <= 0 && $type === PostedDocument::EXPENSE) {
            $party = (int) DB::table('tbl_expense')->where('expense_id', (int) $h->id)->where('party', '>', 0)->orderBy('id')->value('party');
        }

        return [
            'type' => $type,
            'type_label' => PostedDocument::LABELS[$type],
            'id' => (int) $h->id,
            'number' => PostedDocument::number($type, $h),
            'date' => ClosingDate::ymd($h->date ?? null),
            'party_id' => $party,
            'party_name' => $h->party_name ?? null,
            'ref' => trim((string) ($h->m_ref ?? '')) ?: null,
            'currency' => strtoupper((string) ($h->currency_abbreviation ?? 'AED')),
            'exchangerate' => (float) ($h->exchangerate ?? 1) ?: 1.0,
            'net' => round((float) $h->m_net, 2),
            'vat' => round((float) $h->m_vat, 2),
            'total' => round((float) $h->m_total, 2),
            'posted' => PostedDocument::rowPosted($h),
            'voided' => ! empty($h->voided_at ?? null),
            'status' => PostedDocument::status($type, $h),
        ];
    }

    /** Our documents of the type that could be this received one: same supplier around its date, or its number as their ref. */
    private static function pool(object $inbound, string $type): array
    {
        $q = self::oursQuery($type);
        $party = $inbound->party_id !== null ? (int) $inbound->party_id : 0;
        $date = $inbound->issue_date;
        $ref = self::normalRef($inbound->number);
        $refSql = 'h.'.self::REF_COLUMNS[$type];

        $q->where(function ($w) use ($party, $date, $ref, $refSql, $type) {
            if ($party > 0) {
                $w->orWhere(function ($p) use ($party, $date, $type) {
                    $p->where(function ($pp) use ($party, $type) {
                        $pp->where('h.party', $party);
                        if ($type === PostedDocument::EXPENSE) {
                            $pp->orWhereExists(fn ($e) => $e->selectRaw('1')->from('tbl_expense as l')->whereColumn('l.expense_id', 'h.id')->where('l.party', $party));
                        }
                    });
                    if ($date !== null) {
                        $p->whereBetween('h.date', [date('Y-m-d', strtotime($date.' -'.self::POOL_DAYS.' days')), date('Y-m-d', strtotime($date.' +'.self::POOL_DAYS.' days'))]);
                    }
                });
            }
            if ($ref !== '') {
                $clean = "upper(replace(replace(replace(coalesce({$refSql}, ''), ' ', ''), '-', ''), '/', ''))";
                $type === PostedDocument::EXPENSE
                    ? $w->orWhereRaw("{$clean} like ?", ['%'.$ref.'%'])
                    : $w->orWhereRaw("{$clean} = ?", [$ref]);
            }
            if ($party <= 0 && $ref === '') {
                $w->whereRaw('1 = 0');
            }
        });
        if ($type !== PostedDocument::EXPENSE) {
            $q->whereNull('h.voided_at');
        }
        $q->whereNotExists(fn ($e) => $e->selectRaw('1')->from('tbl_einvoice_inbound as o')
            ->where('o.match_type', $type)->whereColumn('o.match_id', 'h.id')->where('o.id', '<>', (int) $inbound->id));

        return $q->orderByDesc('h.date')->limit(200)->get()->map(fn ($h) => self::oursRow($type, $h))->all();
    }

    private static function score(object $inbound, array $ours): array
    {
        $score = 0;
        $reasons = [];
        if ($inbound->party_id !== null && (int) $inbound->party_id === $ours['party_id']) {
            $score += self::SCORES['party'];
            $reasons[] = 'Same '.self::partyWord($inbound->doc_kind);
        }
        $ref = self::normalRef($inbound->number);
        $oursRef = self::normalRef($ours['ref']);
        if ($ref !== '' && $oursRef !== '' && ($oursRef === $ref || ($ours['type'] === PostedDocument::EXPENSE && str_contains($oursRef, $ref)))) {
            $score += self::SCORES['ref'];
            $reasons[] = $ours['type'] === PostedDocument::EXPENSE ? 'Memo mentions '.$inbound->number : ucfirst(self::partyWord($inbound->doc_kind)).' ref '.$ours['ref'].' = '.$inbound->number;
        }
        $differences = self::differences($inbound, $ours);
        $fields = array_column($differences, 'field');
        if (! in_array('total', $fields, true)) {
            $score += self::SCORES['total'];
            $reasons[] = in_array('currency', $fields, true) ? 'Total matches (in AED; different currency)' : 'Total matches';
        }
        $days = abs(self::days($ours['date'], $inbound->issue_date));
        if ($ours['date'] !== null && $inbound->issue_date !== null && $days <= self::DATE_DAYS) {
            $score += self::SCORES['date'];
            $reasons[] = $days === 0 ? 'Same date' : 'Date within '.self::DATE_DAYS.' days ('.$days.' day'.($days === 1 ? '' : 's').' apart)';
        }

        return $ours + ['score' => $score, 'reasons' => $reasons, 'differences' => $differences];
    }

    /** The bill a received credit note credits: our bill matched to its preceding invoice, else the party's bill with that ref. */
    private static function originalBill(object $in): ?int
    {
        $matched = DB::table('tbl_einvoice_inbound')->where('status', self::STATUS_MATCHED)->where('match_type', PostedDocument::BILL)
            ->where('number', $in->previous_number)->when($in->seller_trn !== null, fn ($q) => $q->where('seller_trn', $in->seller_trn))->value('match_id');
        if ($matched !== null) {
            return (int) $matched;
        }
        $ref = self::normalRef($in->previous_number);
        if ($ref === '' || $in->party_id === null) {
            return null;
        }
        $id = DB::table('tbl_bill')->where('party', (int) $in->party_id)
            ->whereRaw("upper(replace(replace(replace(coalesce(billrefnumber, ''), ' ', ''), '-', ''), '/', '')) = ?", [$ref])
            ->orderByDesc('date')->value('id');

        return $id !== null ? (int) $id : null;
    }

    /** The sales invoice a received self-billed credit note credits: ours matched to its preceding self-billed invoice, else the party's invoice with that ref. */
    private static function originalInvoice(object $in): ?int
    {
        $matched = DB::table('tbl_einvoice_inbound')->where('status', self::STATUS_MATCHED)->where('match_type', PostedDocument::INVOICE)
            ->where('number', $in->previous_number)->when($in->seller_trn !== null, fn ($q) => $q->where('seller_trn', $in->seller_trn))->value('match_id');
        if ($matched !== null) {
            return (int) $matched;
        }
        $ref = self::normalRef($in->previous_number);
        if ($ref === '' || $in->party_id === null) {
            return null;
        }
        $id = DB::table('tbl_invoice')->where('party', (int) $in->party_id)->where(fn ($w) => $w->whereNull('debit_note_of')->orWhere('debit_note_of', 0))
            ->whereRaw("upper(replace(replace(replace(coalesce(invoicerefnumber, ''), ' ', ''), '-', ''), '/', '')) = ?", [$ref])
            ->orderByDesc('date')->value('id');

        return $id !== null ? (int) $id : null;
    }

    /** The received lines as text for the notes of a new document. */
    private static function notes(object $in): string
    {
        $n = fn ($v) => number_format((float) $v, 2);
        $out = ['Supplier e-invoice '.$in->number.($in->issue_date ? ' dated '.date('d/m/Y', strtotime($in->issue_date)) : '').($in->seller_name ? ' from '.$in->seller_name : '')];
        foreach (array_values($in->lines) as $i => $line) {
            $out[] = ($i + 1).'. '.($line['description'] ?? '').' — '.rtrim(rtrim(number_format((float) ($line['quantity'] ?? 0), 3, '.', ''), '0'), '.')
                .' '.($line['unit_code'] ?? '').' × '.$n($line['unit_price'] ?? 0).' = '.$n($line['net'] ?? 0)
                .' ('.($line['vat_category'] ?? '').' '.rtrim(rtrim(number_format((float) ($line['vat_rate'] ?? 0), 2, '.', ''), '0'), '.').'%: VAT '.$n($line['vat'] ?? 0).')';
        }
        $out[] = 'Net '.$n($in->net).', VAT '.$n($in->vat).', total '.$n($in->total).' '.$in->currency;

        return implode("\n", $out);
    }

    private static function normalRef(?string $ref): string
    {
        return strtoupper(str_replace([' ', '-', '/'], '', trim((string) $ref)));
    }

    private static function days(?string $a, ?string $b): int
    {
        if ($a === null || $b === null) {
            return 9999;
        }

        return (int) round((strtotime($b) - strtotime($a)) / 86400);
    }

    private static function oldBefore(): string
    {
        return date('Y-m-d H:i:s', strtotime('-'.self::OLD_DAYS.' days'));
    }

    private static function fail(string $message): array
    {
        return ['ok' => false, 'message' => $message, 'needs_confirmation' => false, 'differences' => []];
    }
}

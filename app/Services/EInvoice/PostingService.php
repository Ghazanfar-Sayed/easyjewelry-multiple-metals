<?php

namespace App\Services\EInvoice;

use App\Exceptions\ClosedPeriodException;
use App\Exceptions\PostedDocumentException;
use App\Support\ClosingDate;
use App\Support\DebitNote;
use App\Support\EInvoiceSettings;
use App\Support\HedgeFixing;
use App\Support\LegacyAccess;
use App\Support\Permissions;
use App\Support\PostedDocument;
use App\Support\Stones;
use App\Support\VoidRegister;
use Illuminate\Database\Query\Builder;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;

/**
 * E-invoicing register (B1): posts a tax document — final for everyone — and lists the register
 * (drafts and posted documents of the six types) for the register page.
 *
 * post() re-checks everything on the server inside one transaction with the header row locked (SELECT …
 * FOR UPDATE): the permission (Permissions::EINVOICE_POST; role 1 has it), the document is in the
 * register (PostedDocument::inScope), not voided, not posted already, its date is in an open period
 * (ClosingDate: closing date — the closing-date password unlocks it — and a filed VAT return, which
 * nothing unlocks), and a reason when it is past its deadline. Then it writes posted_at / posted_by on
 * the header, the tbl_einvoice row (the document as posted, snapshot JSON + sha256, a v4 uuid for the
 * PINT-AE invoice UUID later, fta_status 'ready') and an audit row "Posted".
 *
 * There is no unpost: nothing in the application clears posted_at or deletes a tbl_einvoice row.
 */
class PostingService
{
    public const MAX_REASON = 255;

    /** The register's vat_base: the VAT is on the making charges only (gold VAT-free) … */
    public const VAT_ON_MAKING = 'making';

    /** … or on the whole amount, metal included (a Fix document W/O Hedge, an expense). */
    public const VAT_ON_AMOUNT = 'amount';

    public const FTA_READY = 'ready';

    /** The late reason / note of the post being recorded (InvoiceAuditService::summaryText). */
    private static ?string $auditNote = null;

    public static function auditNote(): ?string
    {
        return self::$auditNote;
    }

    /** May this user (default: the signed-in one) post tax documents? */
    public static function canPost(mixed $user = null): bool
    {
        return LegacyAccess::can(Permissions::EINVOICE_POST, $user);
    }

    /**
     * Why this document cannot be posted now (null: it can) — for the Post button and the confirm box.
     * $lateReason is not asked for here: needsReason() says whether one is required.
     */
    public function postError(string $type, int $id, mixed $user = null): ?string
    {
        if (! self::canPost($user)) {
            return 'You are not allowed to post tax documents.';
        }
        $type = PostedDocument::normalize($type);
        $row = DB::table(PostedDocument::table($type))->where('id', $id)->first();

        return $row === null ? 'The document does not exist.' : $this->documentError($type, $row);
    }

    /** Is the document past its deadline, so that posting it needs a reason? */
    public static function needsReason(string $type, int $id): bool
    {
        $row = PostedDocument::row($type, $id);

        return $row !== null && PostedDocument::lateDays($row->date ?? null) > 0;
    }

    /**
     * Post one document. Returns its tbl_einvoice row.
     *
     * @throws PostedDocumentException when it cannot be posted (the message says why)
     * @throws ClosedPeriodException when its date is in a closed period (not unlocked) or a filed VAT period
     */
    public function post(string $type, int $id, int $userId, ?string $lateReason = null, ?string $closingPassword = null): object
    {
        $type = PostedDocument::normalize($type);
        $user = DB::table('tbl_user')->where('userid', $userId)->first();
        if ($user === null || ! self::canPost($user)) {
            throw new PostedDocumentException('You are not allowed to post tax documents.');
        }
        $lateReason = trim((string) $lateReason);
        $lateReason = $lateReason === '' ? null : mb_substr($lateReason, 0, self::MAX_REASON);

        try {
            $einvoice = DB::transaction(function () use ($type, $id, $userId, $lateReason, $closingPassword) {
                $table = PostedDocument::table($type);
                $row = DB::table($table)->where('id', $id)->lockForUpdate()->first();
                if ($row === null) {
                    throw new PostedDocumentException('The document does not exist.');
                }
                $type = PostedDocument::typeOfRow($type, $row);
                if (($error = $this->documentError($type, $row)) !== null) {
                    throw new PostedDocumentException($error);
                }

                $closing = ClosingDate::instance();
                $closing->guard($closing->documentChecks(self::closingKind($type), $id), $closingPassword);

                $today = date('Y-m-d');
                $number = PostedDocument::number($type, $row);
                $lateDays = PostedDocument::lateDays($row->date, $today);
                if ($lateDays > 0 && $lateReason === null) {
                    throw new PostedDocumentException(sprintf(
                        '%s is %d day%s past its deadline (%s): enter the reason for posting it late.',
                        $number, $lateDays, $lateDays === 1 ? '' : 's', date('d/m/Y', strtotime(PostedDocument::deadline($row->date))),
                    ));
                }

                $now = date('Y-m-d H:i:s');
                DB::table($table)->where('id', $id)->update(['posted_at' => $now, 'posted_by' => $userId]);
                PostedDocument::forget();

                // the document as it was posted: the header and its lines, exactly as stored
                [, $linesTable, $key, $audit] = PostedDocument::TYPES[$type];
                $header = (array) DB::table($table)->where('id', $id)->first();
                $snapshot = json_encode([
                    'doc_type' => $type,
                    'doc_number' => $number,
                    'header' => $header,
                    'lines' => DB::table($linesTable)->where($key, $id)->orderBy('id')->get()->map(fn ($line) => (array) $line)->all(),
                ], JSON_UNESCAPED_UNICODE | JSON_PRESERVE_ZERO_FRACTION | JSON_THROW_ON_ERROR);

                $register = self::registerQuery(['type' => $type, 'id' => $id])->first();

                $einvoice = [
                    'doc_type' => $type,
                    'doc_id' => $id,
                    'doc_number' => $number,
                    'party' => (int) ($row->party ?? 0),
                    'party_name' => $register->party_name ?? null,
                    'party_trn' => ($register->party_trn ?? '') !== '' ? $register->party_trn : null,
                    'issue_date' => ClosingDate::ymd($row->date),
                    'deadline' => PostedDocument::deadline($row->date),
                    'net' => (float) ($register->net ?? 0),
                    'vat' => (float) ($register->vat ?? 0),
                    'total' => (float) ($register->total ?? 0),
                    'branch' => (int) ($row->branch ?? 0),
                    'posted_at' => $now,
                    'posted_by' => $userId,
                    'late_days' => $lateDays,
                    'late_reason' => $lateDays > 0 ? $lateReason : null,
                    'uuid' => (string) Str::uuid(),
                    'fta_status' => self::FTA_READY,
                    'snapshot' => $snapshot,
                    'snapshot_hash' => hash('sha256', $snapshot),
                    'created_at' => $now,
                    'updated_at' => $now,
                ];
                $einvoice['id'] = DB::table('tbl_einvoice')->insertGetId($einvoice);

                self::$auditNote = $lateDays > 0
                    ? $lateDays.' day'.($lateDays === 1 ? '' : 's').' late: '.$lateReason
                    : null;
                try {
                    // inside the transaction: a post that cannot be logged is not kept (FTA plan F17)
                    $audit::record($id, 'Posted', $userId);
                } finally {
                    self::$auditNote = null;
                }

                return (object) $einvoice;
            });
        } finally {
            PostedDocument::forget();
        }

        return $einvoice;
    }

    /**
     * Post several documents, each in its own transaction (one refused does not stop the others). One
     * late reason serves every late one. $documents: [['type' => 'invoice', 'id' => 12], ...] or
     * ["invoice:12", ...].
     *
     * With an ASP connected that takes documents, each posted one is sent to it at once (DocumentSender); 'asp' has
     * what happened. A document that did not get through stays posted and is sent again from the register.
     *
     * @return array{posted: array<string, object>, failed: array<string, string>, asp?: list<array{ok: bool, message: string}>} keyed "type:id"
     */
    public function postMany(array $documents, int $userId, ?string $lateReason = null, ?string $closingPassword = null): array
    {
        $result = ['posted' => [], 'failed' => []];
        foreach ($documents as $document) {
            [$type, $id] = is_array($document)
                ? [(string) ($document['type'] ?? ''), (int) ($document['id'] ?? 0)]
                : array_pad(explode(':', (string) $document, 2), 2, 0);
            $key = $type.':'.(int) $id;
            try {
                $result['posted'][$key] = $this->post((string) $type, (int) $id, $userId, $lateReason, $closingPassword);
            } catch (PostedDocumentException|ClosedPeriodException|\InvalidArgumentException $e) {
                $result['failed'][$key] = $e->getMessage();
            }
        }
        foreach ($result['posted'] as $einvoice) {
            $header = PostedDocument::row($einvoice->doc_type, $einvoice->doc_id);
            if ($header === null || ! DocumentSender::sends($einvoice->doc_type, $header)) {
                continue;
            }
            $sent = app(DocumentSender::class)->send((int) $einvoice->id, $userId);
            $result['asp'][] = ['ok' => $sent['ok'], 'message' => $sent['message']];
            if ($sent['stop']) {
                break; // the ASP is not answering: the rest is sent from the register later
            }
        }

        return $result;
    }

    /** Why this (locked) row cannot be posted, or null. */
    private function documentError(string $type, object $row): ?string
    {
        $type = PostedDocument::typeOfRow($type, $row);
        $number = PostedDocument::number($type, $row);
        if (PostedDocument::rowPosted($row)) {
            return $number.' is posted already.';
        }
        if (! empty($row->voided_at ?? null)) {
            return $number.' is voided: a voided document is not posted.';
        }
        if (! PostedDocument::enabled()) {
            return 'E-invoicing is off: set the e-invoicing start date in Settings › General › Tax first.';
        }
        if (! PostedDocument::inScope($type, $row)) {
            return ClosingDate::ymd($row->date ?? null) < PostedDocument::startDate()
                ? $number.' is dated before the e-invoicing start date ('.date('d/m/Y', strtotime(PostedDocument::startDate())).'): it is not in the register.'
                : $number.' carries no VAT (no standard- or zero-rated line): it is not in the e-invoicing register.';
        }
        // posting is final, so what the ASP would refuse is said while the document can still be corrected
        if (DocumentSender::sends($type, $row) && ($missing = Readiness::check($type, (int) $row->id)) !== []) {
            return $number.' is not ready to be sent to the ASP: '.implode(' ', $missing);
        }

        return null;
    }

    /** The ClosingDate::DOCUMENTS kind of a type. */
    private static function closingKind(string $type): string
    {
        return match ($type) {
            PostedDocument::INVOICE, PostedDocument::DEBIT_NOTE => 'invoice',
            PostedDocument::BILL => 'bill',
            PostedDocument::EXPENSE => 'expense',
            PostedDocument::SALES_RETURN => 'sales_return',
            PostedDocument::PURCHASE_RETURN => 'purchase_return',
        };
    }

    // ---- the register ---------------------------------------------------------------------------

    /**
     * The e-invoicing register: one row per document of the six types that is in the register (in
     * scope, see PostedDocument) or posted, drafts and posted alike. A query builder (wrap it with
     * Model::query()->fromSub(..., 'reg') for a Filament table; App\Models\EInvoiceRegisterRow does).
     *
     * Filters (all optional):
     *   type     string|array  PostedDocument types (invoice, debitnote, bill, expense, salesreturn, purchasereturn)
     *   status   string|array  draft / due_soon / overdue / posted / posted_late
     *   from, to string        issue date range (Y-m-d or dd/mm/yyyy)
     *   party    int           party id
     *   branch   int|array     branch id(s); empty / 0 / 'branch' = every branch
     *   search   string        part of the number or the party name / TRN
     *   id       int           one document (with type)
     *   today    string        the day the days left are counted from (default today)
     *
     * Row fields: reg_key ("invoice-12"), doc_type, doc_id, doc_number, issue_date, deadline, days_left
     * (negative = overdue), party_id, party_name, party_trn, branch, currency, net, vat, total, making (base
     * currency at the document's rate; making = the part of net that is making charges, null on an expense),
     * vat_base (what the VAT is charged on: 'making' / 'amount', null without VAT), status, posted_at, posted_by, posted_by_name, late_days,
     * late_reason, fta_status, asp_error, uuid, einvoice_id, created_at.
     */
    public static function registerQuery(array $filters = []): Builder
    {
        $today = ClosingDate::ymd($filters['today'] ?? null) ?? date('Y-m-d');
        $types = array_map([PostedDocument::class, 'normalize'], (array) ($filters['type'] ?? array_keys(PostedDocument::TYPES)));

        $union = null;
        foreach ($types as $type) {
            $part = self::typeQuery($type, $filters);
            $union = $union === null ? $part : $union->unionAll($part);
        }

        $days = PostedDocument::DEADLINE_DAYS;
        $register = DB::query()->fromSub($union, 'r')
            ->leftJoin('tbl_einvoice as e', function ($join) {
                $join->on('e.doc_type', '=', 'r.doc_type')->on('e.doc_id', '=', 'r.doc_id');
            })
            ->leftJoin('tbl_party as p', 'p.id', '=', 'r.party_id')
            ->leftJoin('tbl_user as u', 'u.userid', '=', 'r.posted_by')
            ->selectRaw("concat(r.doc_type, '-', r.doc_id) as reg_key")
            ->leftJoin('tbl_salesman as sm', 'sm.id', '=', 'r.salesman_id')
            ->addSelect(['r.doc_type', 'r.doc_id', 'r.issue_date', 'r.party_id', 'r.branch', 'r.currency', 'r.created_at', 'r.posted_at', 'r.posted_by'])
            // when the customer pays (the e-invoice's due date), the payment terms in days it gives, and who sold it
            ->addSelect(['r.due_date', 'sm.name as salesman_name'])
            ->selectRaw('datediff(r.due_date, r.issue_date) as terms_days')
            ->selectRaw('coalesce(e.doc_number, r.doc_number) as doc_number')
            ->selectRaw("date_add(r.issue_date, interval {$days} day) as deadline")
            ->selectRaw("datediff(date_add(r.issue_date, interval {$days} day), ?) as days_left", [$today])
            ->selectRaw("coalesce(e.party_name, trim(concat(coalesce(p.party_name, ''), ' ', coalesce(p.contact_number, '')))) as party_name")
            ->selectRaw("coalesce(e.party_trn, p.trn, '') as party_trn")
            ->selectRaw('coalesce(e.net, r.net) as net, coalesce(e.vat, r.vat) as vat, coalesce(e.total, r.total) as total')
            ->selectRaw('r.making, case when abs(coalesce(e.vat, r.vat)) < 0.005 then null when r.on_amount = 1 then ? else ? end as vat_base', [self::VAT_ON_AMOUNT, self::VAT_ON_MAKING])
            ->addSelect(['u.username as posted_by_name', 'e.late_days', 'e.late_reason', 'e.fta_status', 'e.uuid', 'e.id as einvoice_id', 'e.asp_error'])
            ->selectRaw(
                'case when r.posted_at is not null and (coalesce(e.late_days, 0) > 0 or date(r.posted_at) > date_add(r.issue_date, interval '.$days.' day)) then ?'
                .' when r.posted_at is not null then ?'
                .' when datediff(date_add(r.issue_date, interval '.$days.' day), ?) < 0 then ?'
                .' when datediff(date_add(r.issue_date, interval '.$days.' day), ?) <= ? then ?'
                .' else ? end as status',
                [PostedDocument::POSTED_LATE, PostedDocument::POSTED, $today, PostedDocument::OVERDUE, $today, PostedDocument::DUE_SOON_DAYS, PostedDocument::DUE_SOON, PostedDocument::DRAFT],
            );

        $query = DB::query()->fromSub($register, 'reg');

        if (! empty($filters['status'])) {
            $query->whereIn('reg.status', (array) $filters['status']);
        }
        if (($from = ClosingDate::ymd($filters['from'] ?? null)) !== null) {
            $query->where('reg.issue_date', '>=', $from);
        }
        if (($to = ClosingDate::ymd($filters['to'] ?? null)) !== null) {
            $query->where('reg.issue_date', '<=', $to);
        }
        if ((int) ($filters['party'] ?? 0) > 0) {
            $query->where('reg.party_id', (int) $filters['party']);
        }
        $branches = array_filter(array_map('intval', (array) ($filters['branch'] ?? [])));
        if ($branches !== []) {
            $query->whereIn('reg.branch', $branches);
        }
        if (($search = trim((string) ($filters['search'] ?? ''))) !== '') {
            $like = '%'.str_replace(['\\', '%', '_'], ['\\\\', '\\%', '\\_'], $search).'%';
            $query->where(fn ($q) => $q->where('reg.doc_number', 'like', $like)->orWhere('reg.party_name', 'like', $like)->orWhere('reg.party_trn', 'like', $like));
        }

        return $query;
    }

    /**
     * The register's tiles: drafts (not yet due soon), due soon, overdue, posted this month (by posted_at).
     *
     * @return array{draft: int, due_soon: int, overdue: int, posted_this_month: int}
     */
    public static function tiles(array $filters = []): array
    {
        unset($filters['status']);
        $counts = DB::query()->fromSub(self::registerQuery($filters), 't')
            ->selectRaw('status, count(*) as n')->groupBy('status')->pluck('n', 'status')->all();
        $month = date('Y-m-01 00:00:00');
        $posted = DB::query()->fromSub(self::registerQuery($filters), 't')
            ->whereIn('status', [PostedDocument::POSTED, PostedDocument::POSTED_LATE])
            ->where('posted_at', '>=', $month)->count();

        return [
            'draft' => (int) ($counts[PostedDocument::DRAFT] ?? 0),
            'due_soon' => (int) ($counts[PostedDocument::DUE_SOON] ?? 0),
            'overdue' => (int) ($counts[PostedDocument::OVERDUE] ?? 0),
            'posted_this_month' => $posted,
        ];
    }

    /** One type's rows of the register: in scope or posted. */
    private static function typeQuery(string $type, array $filters): Builder
    {
        [$table, $lines, $key, , , , $fixColumn, $taxColumn] = PostedDocument::TYPES[$type];
        $start = PostedDocument::startDate();

        $query = DB::table($table.' as h')
            ->selectRaw('? as doc_type', [$type])
            ->addSelect(['h.id as doc_id', 'h.date as issue_date', 'h.party as party_id', 'h.branch', 'h.currency', 'h.created_at', 'h.posted_at', 'h.posted_by'])
            ->selectRaw(self::numberSql($type).' as doc_number');

        // the payment due date the e-invoice carries (Readiness::dueDate()): an invoice / debit note its own, blank =
        // its date + the default payment terms (Settings › Tax › E-invoicing), a bill its date + those terms; an
        // expense is paid when it is entered and a return pays nothing, so they have none. The salesman: invoices only
        $terms = EInvoiceSettings::paymentTerms();
        if ($table === 'tbl_invoice') {
            $query->selectRaw("coalesce(h.due_date, date_add(h.date, interval {$terms} day)) as due_date")
                ->selectRaw('nullif(h.salesman, 0) as salesman_id');
        } elseif ($type === PostedDocument::BILL) {
            $query->selectRaw("date_add(h.date, interval {$terms} day) as due_date")->selectRaw('null as salesman_id');
        } else {
            $query->selectRaw('cast(null as date) as due_date')->selectRaw('null as salesman_id');
        }

        if ($type === PostedDocument::EXPENSE) {
            // VatRegisterService::cheques(): the VAT of a cheque is total − subtotal
            $query->selectRaw('(h.total - h.subtotal) * h.exchangerate as vat, h.subtotal * h.exchangerate as net, h.total * h.exchangerate as total')
                ->selectRaw('null as making, 1 as on_amount');
        } else {
            // VatRegisterService::documentVat(): Fix total − subtotal + roundoff, Unfix totalmaking − subtotalmaking −
            // totalstonevalue (the untaxed stones, App\Support\Stones), taxable documents only
            $vat = "(case when h.{$taxColumn} = 1 then (case when h.{$fixColumn} = 2 then h.total - h.subtotal + h.roundoff else ".Stones::makingVatSql('h').' end) else 0 end) * h.exchangerate';
            // the money of the document: Fix its total, Unfix its total making (making + VAT; a hedged one's
            // metal value is in its VAT-free fixing, not in the document: App\Support\HedgeFixing). A hedged Fix
            // document is its total too (the Tax Bill's "Total Bill Amount"); its VAT, total − subtotal, is the VAT
            // on its making since 2026-11-29, so its net holds the metal value untaxed
            $total = "(case when h.{$fixColumn} = 2 then h.total else h.totalmaking end) * h.exchangerate";
            $query->selectRaw("{$vat} as vat, {$total} - {$vat} as net, {$total} as total");
            // the making charges, and whether the VAT is on them or on the whole amount: only a Fix document W/O
            // Hedge that prices metal is taxed on more than its making (App\Support\HedgeFixing)
            $query->selectRaw('coalesce(h.subtotalmaking, 0) * h.exchangerate as making')
                ->selectRaw('case when '.HedgeFixing::taxedOnSubtotalSql('h', $fixColumn, HedgeFixing::COLUMNS[$table] ?? null)
                    .' and abs('.Stones::headerMetalSql('h').') >= 0.005 then 1 else 0 end as on_amount');
        }

        if ($type === PostedDocument::INVOICE) {
            $query->whereRaw('coalesce(h.debit_note_of, 0) = 0');
        } elseif ($type === PostedDocument::DEBIT_NOTE) {
            $query->where('h.debit_note_of', '>', 0);
        }
        if ((int) ($filters['id'] ?? 0) > 0) {
            $query->where('h.id', (int) $filters['id']);
        }

        // in the register: in scope (from the start date, not voided, involves VAT), or posted
        $query->where(function ($q) use ($type, $start, $lines, $key) {
            $q->whereNotNull('h.posted_at');
            if ($start === null) {
                return;
            }
            $q->orWhere(function ($s) use ($type, $start, $lines, $key) {
                $s->where('h.date', '>=', $start);
                if ($type === PostedDocument::EXPENSE) {
                    $s->whereRaw('h.total - h.subtotal <> 0');
                } else {
                    $s->whereNull('h.voided_at')
                        ->whereExists(fn ($e) => $e->selectRaw('1')->from($lines.' as l')
                            ->whereColumn('l.'.$key, 'h.id')->whereIn('l.vat_code', PostedDocument::IN_SCOPE_CODES));
                }
            });
        });

        return $query;
    }

    /**
     * The printed number of a type's rows in SQL, from the same prefixes PostedDocument::number() uses
     * (VoidRegister::AUDITS, DebitNote::PREFIX).
     */
    private static function numberSql(string $type): string
    {
        [, , , $audit, , , $fixColumn] = PostedDocument::TYPES[$type];

        return match ($type) {
            PostedDocument::EXPENSE => "concat('Cheque #', h.id)",
            PostedDocument::DEBIT_NOTE => "concat('".DebitNote::PREFIX."-', h.id)",
            default => (function () use ($audit, $fixColumn) {
                [, , $fix, $unfix] = VoidRegister::AUDITS[$audit];

                return "concat(case when h.{$fixColumn} = 2 then '{$fix}' else '{$unfix}' end, '-', h.id)";
            })(),
        };
    }
}

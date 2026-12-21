<?php

namespace App\Support;

use App\Exceptions\PostedDocumentException;
use App\Services\BillAuditService;
use App\Services\ChequeAuditService;
use App\Services\Deletion\LegacyDeleter;
use App\Services\InvoiceAuditService;
use App\Services\PurchaseReturnAuditService;
use App\Services\SalesReturnAuditService;
use ArrayObject;
use Illuminate\Support\Facades\DB;

/**
 * E-invoicing register (B1): a tax document is a DRAFT until it is POSTED, and posting is final for
 * everyone, administrators included — no edit, delete, void or unpost (there is no unpost code path at
 * all). A mistake on a posted document is corrected with a credit note / debit note.
 *
 * A draft counts in stock, the ledgers and the VAT return exactly as before; "draft" only means it can
 * still be changed. A document is IN THE REGISTER when
 *   - Settings › General › Tax "E-invoicing start date" (tbl_config.einvoice_start_date) is set and the
 *     document is dated on or after it (empty = the feature is off: nothing is in scope, nothing locks
 *     except what was posted already),
 *   - it is not voided, and
 *   - it involves VAT: an invoice / debit note / bill / sales return / purchase return with at least one
 *     line stamped SR or ZR (App\Support\TaxCodeStamper), an expense cheque whose VAT (total − subtotal)
 *     is not zero.
 * Its deadline is its date + 13 days; after it a draft is still editable and postable, but OVERDUE, and
 * posting it needs a reason (App\Services\EInvoice\PostingService).
 *
 * The lock itself is posted_at on the header row (rowPosted() for list buttons, editError() / guard()
 * for every write path), next to the void lock of App\Support\VoidedDocument.
 */
class PostedDocument
{
    public const INVOICE = 'invoice';

    public const DEBIT_NOTE = 'debitnote';

    public const BILL = 'bill';

    public const EXPENSE = 'expense';

    public const SALES_RETURN = 'salesreturn';

    public const PURCHASE_RETURN = 'purchasereturn';

    /**
     * type => [header table, lines table, lines key, audit service, noun, LegacyDeleter / ajaxdelete type,
     *          Fix/Unfix column (null: none), tax column]
     */
    public const TYPES = [
        self::INVOICE => ['tbl_invoice', 'tbl_invoice_details', 'invoice_id', InvoiceAuditService::class, 'sales invoice', LegacyDeleter::INVOICE, 'invoicetype', 'invoicetax'],
        self::DEBIT_NOTE => ['tbl_invoice', 'tbl_invoice_details', 'invoice_id', InvoiceAuditService::class, 'debit note', LegacyDeleter::INVOICE, 'invoicetype', 'invoicetax'],
        self::BILL => ['tbl_bill', 'tbl_bill_details', 'bill_id', BillAuditService::class, 'bill', LegacyDeleter::BILL, 'billtype', 'billtax'],
        self::EXPENSE => ['tbl_expense_main', 'tbl_expense', 'expense_id', ChequeAuditService::class, 'expense', LegacyDeleter::EXPENSE, null, 'taxtype'],
        self::SALES_RETURN => ['tbl_sales_return', 'tbl_sales_return_details', 'salesreturn_id', SalesReturnAuditService::class, 'credit note (sales return)', LegacyDeleter::SALES_RETURN, 'salesreturntype', 'salesreturntax'],
        self::PURCHASE_RETURN => ['tbl_purchase_return', 'tbl_purchase_return_details', 'purchasereturn_id', PurchaseReturnAuditService::class, 'debit note (purchase return)', LegacyDeleter::PURCHASE_RETURN, 'purchasereturntype', 'purchasereturntax'],
    ];

    /** type => label (the register's Type column and filter) */
    public const LABELS = [
        self::INVOICE => 'Sales invoice',
        self::DEBIT_NOTE => 'Sales debit note',
        self::BILL => 'Purchase bill',
        self::EXPENSE => 'Expense',
        self::SALES_RETURN => 'Credit note',
        self::PURCHASE_RETURN => 'Debit note',
    ];

    /** Other names the codebase uses for the same documents => type. */
    public const ALIASES = [
        'sales_return' => self::SALES_RETURN,
        'purchase_return' => self::PURCHASE_RETURN,
        'cheque' => self::EXPENSE,
        'debit_note' => self::DEBIT_NOTE,
    ];

    // ---- statuses -------------------------------------------------------------------------------

    public const DRAFT = 'draft';

    public const DUE_SOON = 'due_soon';

    public const OVERDUE = 'overdue';

    public const POSTED = 'posted';

    public const POSTED_LATE = 'posted_late';

    public const NOT_IN_REGISTER = 'not_in_register';

    public const STATUS_LABELS = [
        self::DRAFT => 'Draft',
        self::DUE_SOON => 'Due soon',
        self::OVERDUE => 'OVERDUE',
        self::POSTED => 'Posted',
        self::POSTED_LATE => 'Posted late',
        self::NOT_IN_REGISTER => 'Not in register',
    ];

    /** Filament / Bootstrap colour of a status badge. */
    public const STATUS_COLORS = [
        self::DRAFT => 'gray',
        self::DUE_SOON => 'warning',
        self::OVERDUE => 'danger',
        self::POSTED => 'success',
        self::POSTED_LATE => 'success',
        self::NOT_IN_REGISTER => 'gray',
    ];

    /** A document must be posted within this many days of its date. */
    public const DEADLINE_DAYS = 13;

    /** "Due soon" when at most this many days are left. */
    public const DUE_SOON_DAYS = 3;

    /** The line tax codes that put a document in the register. */
    public const IN_SCOPE_CODES = ['SR', 'ZR'];

    // ---- types ----------------------------------------------------------------------------------

    /** The type of a type name or alias ('sales_return', 'cheque' ...); throws for anything else. */
    public static function normalize(string $type): string
    {
        $type = self::ALIASES[$type] ?? $type;
        if (! isset(self::TYPES[$type])) {
            throw new \InvalidArgumentException('Not an e-invoicing document type: '.$type);
        }

        return $type;
    }

    public static function table(string $type): string
    {
        return self::TYPES[self::normalize($type)][0];
    }

    /** The PostedDocument type of a LegacyDeleter / ajaxdelete / ajaxvoid type (9, 15, 16, 21, 22), or null. */
    public static function typeOfLegacy(int $legacyType): ?string
    {
        foreach (self::TYPES as $type => $spec) {
            if ($spec[5] === $legacyType) {
                return $type; // INVOICE comes before DEBIT_NOTE: both are tbl_invoice
            }
        }

        return null;
    }

    /** The real type of a header row: an invoice row with debit_note_of > 0 is a debit note. */
    public static function typeOfRow(string $type, object $row): string
    {
        $type = self::normalize($type);
        if (self::TYPES[$type][0] === 'tbl_invoice') {
            return DebitNote::isDebitNote($row) ? self::DEBIT_NOTE : self::INVOICE;
        }

        return $type;
    }

    // ---- rows (memoized per request) ------------------------------------------------------------

    /** The header row of a document, read once per request (forget() after a write). */
    public static function row(string $type, int|string|null $id): ?object
    {
        $table = self::table($type);
        $id = (int) $id;
        if ($id <= 0) {
            return null;
        }
        $memo = self::memo();
        $key = $table.':'.$id;
        if (! $memo->offsetExists($key)) {
            $memo[$key] = DB::table($table)->where('id', $id)->first();
        }

        return $memo[$key];
    }

    /** Forget the memoized rows (PostingService after a post; tests after changing a row). */
    public static function forget(): void
    {
        app()->instance(self::class.'.rows', new ArrayObject);
        app()->instance(EInvoiceUi::class.'.sending', new ArrayObject); // e-invoicing W0: "Sent as" / readiness
        app()->instance(EInvoiceUi::class.'.items', new ArrayObject); // the register's Description
    }

    private static function memo(): ArrayObject
    {
        $app = app();
        if (! $app->bound(self::class.'.rows')) {
            $app->instance(self::class.'.rows', new ArrayObject);
        }

        return $app->make(self::class.'.rows');
    }

    /** @param  int|string|object|null  $idOrRow */
    private static function resolve(string $type, mixed $idOrRow): ?object
    {
        if (is_object($idOrRow)) {
            return method_exists($idOrRow, 'getAttributes') ? (object) $idOrRow->getAttributes() : $idOrRow;
        }

        return self::row($type, $idOrRow);
    }

    // ---- the setting ----------------------------------------------------------------------------

    /** Settings › General › Tax "E-invoicing start date" (Y-m-d), or null when the feature is off. */
    public static function startDate(): ?string
    {
        return ClosingDate::ymd(cfg('einvoice_start_date'));
    }

    public static function enabled(): bool
    {
        return self::startDate() !== null;
    }

    /**
     * The start date a settings form sent: [Y-m-d|null, error|null]. Empty turns the feature off; a date
     * is taken as Y-m-d or any legacy format (dd/mm/yyyy).
     *
     * @return array{0: ?string, 1: ?string}
     */
    public static function startDateFromInput(mixed $value): array
    {
        $value = trim((string) $value);
        if ($value === '') {
            return [null, null];
        }
        $ymd = ClosingDate::ymd($value);
        if ($ymd === null || ! checkdate((int) substr($ymd, 5, 2), (int) substr($ymd, 8, 2), (int) substr($ymd, 0, 4))) {
            return [null, 'The e-invoicing start date is not a valid date.'];
        }

        return [$ymd, null];
    }

    // ---- scope, deadline, status ----------------------------------------------------------------

    /** Is the document in the e-invoicing register (see the class comment)? */
    public static function inScope(string $type, mixed $idOrRow): bool
    {
        $type = self::normalize($type);
        $row = self::resolve($type, $idOrRow);
        $start = self::startDate();
        if ($row === null || $start === null) {
            return false;
        }
        $type = self::typeOfRow($type, $row);
        $date = ClosingDate::ymd($row->date ?? null);
        if ($date === null || $date < $start || ! empty($row->voided_at ?? null)) {
            return false;
        }
        if ($type === self::EXPENSE) {
            return round((float) ($row->total ?? 0) - (float) ($row->subtotal ?? 0), 4) != 0;
        }
        [, $lines, $key] = self::TYPES[$type];

        return DB::table($lines)->where($key, (int) $row->id)->whereIn('vat_code', self::IN_SCOPE_CODES)->exists();
    }

    /** The posting deadline of a document dated $date: date + 13 days (Y-m-d). */
    public static function deadline(mixed $date): ?string
    {
        $date = ClosingDate::ymd($date);

        return $date === null ? null : date('Y-m-d', strtotime($date.' +'.self::DEADLINE_DAYS.' days'));
    }

    /** Days left until the deadline (0 = the deadline is today, negative = overdue by that many days). */
    public static function daysLeft(mixed $date, ?string $today = null): ?int
    {
        $deadline = self::deadline($date);
        if ($deadline === null) {
            return null;
        }
        $today = ClosingDate::ymd($today ?? date('Y-m-d'));

        return (int) round((strtotime($deadline) - strtotime($today)) / 86400);
    }

    /** How many days after its deadline a document is posted on $day (0 = on time). */
    public static function lateDays(mixed $date, ?string $day = null): int
    {
        $left = self::daysLeft($date, $day);

        return $left === null ? 0 : max(0, -$left);
    }

    /**
     * draft / due_soon (≤ 3 days left) / overdue / posted / posted_late / not_in_register.
     *
     * @param  int|string|object|null  $idOrRow
     */
    public static function status(string $type, mixed $idOrRow, ?string $today = null): string
    {
        $type = self::normalize($type);
        $row = self::resolve($type, $idOrRow);
        if ($row === null) {
            return self::NOT_IN_REGISTER;
        }
        if (self::rowPosted($row)) {
            return self::lateDays($row->date ?? null, substr((string) $row->posted_at, 0, 10)) > 0 ? self::POSTED_LATE : self::POSTED;
        }
        if (! self::inScope($type, $row)) {
            return self::NOT_IN_REGISTER;
        }

        return self::draftStatus(self::daysLeft($row->date ?? null, $today));
    }

    /** The status of an unposted document in the register with this many days left. */
    public static function draftStatus(?int $daysLeft): string
    {
        return match (true) {
            $daysLeft !== null && $daysLeft < 0 => self::OVERDUE,
            $daysLeft !== null && $daysLeft <= self::DUE_SOON_DAYS => self::DUE_SOON,
            default => self::DRAFT,
        };
    }

    // ---- the lock -------------------------------------------------------------------------------

    /** Is this (Eloquent or query) header row posted? Rows of other tables never are. */
    public static function rowPosted(mixed $row): bool
    {
        return $row !== null && ! empty(is_array($row) ? ($row['posted_at'] ?? null) : ($row->posted_at ?? null));
    }

    public static function isPosted(string $type, int|string|null $id): bool
    {
        return self::rowPosted(self::row($type, $id));
    }

    /** The printed number of a document: MSF-12, MSDN-7, MPU-3, MSRF-4, MPRU-2, Cheque #9. */
    public static function number(string $type, object $row): string
    {
        return match (self::typeOfRow($type, $row)) {
            self::INVOICE, self::DEBIT_NOTE => ReturnNote::invoiceNumber($row),
            self::BILL => ReturnNote::billNumber($row),
            self::EXPENSE => 'Cheque #'.$row->id,
            self::SALES_RETURN => self::prefix(SalesReturnAuditService::class, (int) $row->salesreturntype).'-'.$row->id,
            self::PURCHASE_RETURN => self::prefix(PurchaseReturnAuditService::class, (int) $row->purchasereturntype).'-'.$row->id,
        };
    }

    /** The Fix / Unfix prefix of a series (VoidRegister::AUDITS): type 2 = Fix. */
    public static function prefix(string $auditClass, int $fixType): string
    {
        [, , $fix, $unfix] = VoidRegister::AUDITS[$auditClass];

        return $fixType === 2 ? $fix : $unfix;
    }

    /** Why the document cannot be changed, deleted or voided (it is posted), or null. */
    public static function editError(string $type, int|string|null $id): ?string
    {
        $row = self::row($type, $id);

        return self::rowPosted($row) ? self::message($type, $row) : null;
    }

    /** editError() for a LegacyDeleter / ajaxdelete / ajaxvoid type; null for the other types. */
    public static function legacyTypeError(int $legacyType, int|string|null $id): ?string
    {
        $type = self::typeOfLegacy($legacyType);

        return $type === null ? null : self::editError($type, $id);
    }

    /** "MSF-12 is posted for e-invoicing and can no longer be changed, deleted or voided. Correct it with …" */
    public static function message(string $type, object $row): string
    {
        $type = self::typeOfRow($type, $row);

        return self::number($type, $row).' is posted for e-invoicing and can no longer be changed, deleted or voided. '
            .($type === self::EXPENSE ? 'Correct it with a new entry.' : 'Correct it with a credit note / debit note.');
    }

    /** @throws PostedDocumentException when the document is posted */
    public static function guard(string $type, int|string|null $id): void
    {
        if (($error = self::editError($type, $id)) !== null) {
            throw new PostedDocumentException($error);
        }
    }

    /** @throws PostedDocumentException for a posted document of a LegacyDeleter type */
    public static function guardLegacy(int $legacyType, int|string|null $id): void
    {
        if (($error = self::legacyTypeError($legacyType, $id)) !== null) {
            throw new PostedDocumentException($error);
        }
    }
}

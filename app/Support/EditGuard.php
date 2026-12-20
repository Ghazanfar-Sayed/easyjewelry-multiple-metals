<?php

namespace App\Support;

use App\Exceptions\EditConflictException;
use App\Services\AccountOpeningAuditService;
use App\Services\BankTransferAuditService;
use App\Services\BillAuditService;
use App\Services\ChequeAuditService;
use App\Services\ExchangeMetalAuditService;
use App\Services\FixMetalAuditService;
use App\Services\IncomeAuditService;
use App\Services\InvoiceAuditService;
use App\Services\ItemAuditService;
use App\Services\JournalAuditService;
use App\Services\MetalRevaluationAuditService;
use App\Services\OpeningAuditService;
use App\Services\PartyOpeningAuditService;
use App\Services\PurchaseReturnAuditService;
use App\Services\SalesReturnAuditService;
use App\Services\TransactionCurrencyAuditService;
use App\Services\TransactionMetalAuditService;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\Schema;
use Illuminate\Support\Str;
use Throwable;

/**
 * Concurrent edit protection, shared by the classic UI (App\Http\Middleware\EnsureFreshEdit +
 * <x-edit-guard>) and Filament (App\Filament\Support\GuardsEditConflict).
 *
 * An edit form carries a token "<doc>:<id>:<opened unix time>:<fingerprint>" taken when it opened. The
 * fingerprint is a hash of the stored rows of the document (DOCS: the head row plus the lines, linked
 * payments and fixings a save rewrites), so every save of it — and every other write the edit would
 * overwrite — changes it. guard() refuses a save whose token no longer matches, under a per-document
 * MySQL lock so two saves at the same moment cannot both pass the check.
 *
 * Edit lock (tbl_edit_presence): opening an edit form saves a row — which document, which id, which
 * user, when (claim()). Closing the tab or going to another page removes it (leave(), sent by the page).
 * Opening a document another user's row is on gives a read-only page ("This invoice is opened by Ali")
 * and its save / delete is refused; the read-only user reloads the page to check again.
 *
 * While the form stays open the page renews its row every HEARTBEAT seconds (touch(), seen_at). A row not
 * renewed for config('legacy.edit_lock_minutes') minutes — a crashed browser, a closed laptop, a goodbye
 * that never arrived — no longer holds the document (holder() skips it, the next claim() removes it), so a
 * forgotten row cannot lock a document for ever. A save is still checked against the token's fingerprint.
 */
class EditGuard
{
    /** The hidden field / request input carrying the token. */
    public const FIELD = '_edit_token';

    /** How long a save waits for another save of the same document. */
    public const LOCK_WAIT = 15;

    /** Seconds between two renewals (touch()) of an open edit form's claim. */
    public const HEARTBEAT = 300;

    /**
     * Document => table, key (default id), noun, ref column, the columns that make up its state
     * (default every column; master records list what their edit forms write so unrelated writes —
     * a sale flagging a barcode, a login touching a user — do not count), the child tables
     * [table => fk | [fk, fk]] and the audit service that names the last editor.
     * The document names follow ClosingDate::DOCUMENTS.
     */
    public const DOCS = [
        'invoice' => ['table' => 'tbl_invoice', 'noun' => 'Invoice', 'ref' => 'invoicerefnumber', 'audit' => InvoiceAuditService::class,
            'children' => ['tbl_invoice_details' => 'invoice_id', 'tbl_transaction_currency' => ['invoiceidpaid', 'invoiceidpaidvat'], 'tbl_fix_metal' => 'invoice_id']],
        'bill' => ['table' => 'tbl_bill', 'noun' => 'Bill', 'ref' => 'billrefnumber', 'audit' => BillAuditService::class,
            'children' => ['tbl_bill_details' => 'bill_id', 'tbl_transaction_currency' => ['billidpaid', 'billidpaidvat'], 'tbl_fix_metal' => 'bill_id']],
        'sales_return' => ['table' => 'tbl_sales_return', 'noun' => 'Sales return', 'ref' => 'salesreturnrefnumber', 'audit' => SalesReturnAuditService::class,
            'children' => ['tbl_sales_return_details' => 'salesreturn_id']],
        'purchase_return' => ['table' => 'tbl_purchase_return', 'noun' => 'Purchase return', 'ref' => 'purchasereturnrefnumber', 'audit' => PurchaseReturnAuditService::class,
            'children' => ['tbl_purchase_return_details' => 'purchasereturn_id', 'tbl_transaction_currency' => ['purchasereturnidpaid', 'purchasereturnidpaidvat']]],
        'exchange_metal' => ['table' => 'tbl_exchange_metal', 'noun' => 'Exchange', 'audit' => ExchangeMetalAuditService::class,
            'children' => ['tbl_exchange_metal_details' => 'exchange_metal_id']],
        'metal_revaluation' => ['table' => 'tbl_metal_revaluation', 'noun' => 'Revaluation', 'ref' => 'reference', 'audit' => MetalRevaluationAuditService::class,
            'children' => ['tbl_metal_revaluation_details' => 'revaluation_id']],
        'fix_metal' => ['table' => 'tbl_fix_metal', 'noun' => 'Fixing', 'ref' => 'fixingrefnumber', 'audit' => FixMetalAuditService::class],
        'transaction_currency' => ['table' => 'tbl_transaction_currency', 'noun' => 'Transaction', 'ref' => 'transactionrefnumber', 'audit' => TransactionCurrencyAuditService::class],
        'transaction_metal' => ['table' => 'tbl_transaction_metal_main', 'noun' => 'Metal transaction', 'ref' => 'transactionrefnumber', 'audit' => TransactionMetalAuditService::class,
            'children' => ['tbl_transaction_metal' => 'transaction_metal_id']],
        'bank_transfer' => ['table' => 'tbl_bank_transfer', 'noun' => 'Bank transfer', 'audit' => BankTransferAuditService::class],
        'expense' => ['table' => 'tbl_expense_main', 'noun' => 'Cheque', 'audit' => ChequeAuditService::class,
            'children' => ['tbl_expense' => 'expense_id']],
        'expense_line' => ['table' => 'tbl_expense', 'noun' => 'Cheque line'],
        'income' => ['table' => 'tbl_income_main', 'noun' => 'Income document', 'audit' => IncomeAuditService::class,
            'children' => ['tbl_income' => 'income_id']],
        // id = the entry key (JournalEntryService): the other rows of a multi-line entry carry entry_no = it
        'journal' => ['table' => 'tbl_journal', 'noun' => 'Journal', 'audit' => JournalAuditService::class,
            'children' => ['tbl_journal' => 'entry_no']],
        'opening' => ['table' => 'tbl_opening', 'noun' => 'Metal opening', 'audit' => OpeningAuditService::class,
            'children' => ['tbl_opening_details' => 'opening_id', 'tbl_fix_metal' => 'opening_id']],
        'order' => ['table' => 'tbl_order', 'noun' => 'Order'],
        'metal_stocktaking' => ['table' => 'tbl_metal_stocktaking', 'noun' => 'Stocktaking'],
        'loan' => ['table' => 'tbl_loan', 'noun' => 'Loan', 'ref' => 'loanrefnumber'],
        'role' => ['table' => 'tbl_role', 'noun' => 'Role', 'ref' => 'name', 'children' => ['tbl_role_permission' => 'role_id']],

        // master data
        'party' => ['table' => 'tbl_party', 'noun' => 'Party', 'ref' => 'party_name', 'columns' => ['party_name', 'type', 'description', 'contact_number', 'email', 'trn',
            'currency', 'branch', 'placeofbirth', 'birthday', 'pid', 'nationality', 'resedentialstatus', 'address', 'sourceoffund', 'politicalconnection',
            'employmentstatus', 'employmentdetails']],
        'party_opening' => ['table' => 'tbl_party', 'noun' => 'Party opening', 'ref' => 'party_name', 'audit' => PartyOpeningAuditService::class,
            'columns' => ['opening_edit_date', 'opening_editor', 'metal_opening_balance', 'currency_opening_balance', 'currency', 'currency_opening_creditdebit',
                'metal_opening_creditdebit', 'metal_opening_metal_type_id', 'opening_from_party']],
        'account' => ['table' => 'tbl_account', 'noun' => 'Account', 'ref' => 'name', 'columns' => ['name', 'type', 'description', 'currency', 'branch', 'parentcategory']],
        'account_opening' => ['table' => 'tbl_account', 'noun' => 'Account opening', 'ref' => 'name', 'audit' => AccountOpeningAuditService::class,
            'columns' => ['opening_edit_date', 'opening_editor', 'currency_opening_balance', 'currency', 'opening_from_party']],
        'sub_account' => ['table' => 'tbl_subaccount', 'noun' => 'Sub account', 'ref' => 'name'],
        'item' => ['table' => 'tbl_item', 'noun' => 'Item', 'ref' => 'item_code', 'audit' => ItemAuditService::class],
        'barcode' => ['table' => 'tbl_item_barcode', 'noun' => 'Barcode', 'ref' => 'barcode',
            'columns' => ['item_id', 'barcode', 'description', 'purity', 'gweight', 'gweighttag', 'remarks', 'pweight', 'unitmaking', 'location']],
        'branch' => ['table' => 'tbl_branch', 'noun' => 'Branch', 'ref' => 'name'],
        'currency' => ['table' => 'tbl_currency', 'noun' => 'Currency', 'ref' => 'currency_abbreviation'],
        'field' => ['table' => 'tbl_field', 'noun' => 'Field', 'ref' => 'name'],
        'item_category' => ['table' => 'tbl_item_category', 'noun' => 'Item category', 'ref' => 'name'],
        'location' => ['table' => 'tbl_location', 'noun' => 'Location', 'ref' => 'code'],
        'party_type' => ['table' => 'tbl_party_type', 'noun' => 'Party type', 'ref' => 'name'],
        'reminder' => ['table' => 'tbl_reminder', 'noun' => 'Reminder'],
        'salesman' => ['table' => 'tbl_salesman', 'noun' => 'Salesman', 'ref' => 'name'],
        'user' => ['table' => 'tbl_user', 'key' => 'userid', 'noun' => 'User', 'ref' => 'username',
            'columns' => ['username', 'useremail', 'branch', 'role', 'info', 'notes', 'color', 'deleted']],
        'vat_code' => ['table' => 'tbl_vat_code', 'noun' => 'VAT code', 'ref' => 'code'],
        'metal_type' => ['table' => 'tbl_metal_type', 'noun' => 'Metal type', 'ref' => 'name'],
    ];

    /** @var array<string, int> lock name => times taken in this request */
    protected static array $locks = [];

    protected static bool $releaseRegistered = false;

    /** @var array<string, bool> "table.column" => exists */
    protected static array $columns = [];

    public static function has(string $doc): bool
    {
        return isset(self::DOCS[$doc]);
    }

    /** The document a table's edit form edits (the first DOCS entry on it: tbl_party → party). */
    public static function docForTable(string $table): ?string
    {
        foreach (self::DOCS as $doc => $spec) {
            if ($spec['table'] === $table) {
                return $doc;
            }
        }

        return null;
    }

    public static function noun(string $doc): string
    {
        return self::DOCS[$doc]['noun'] ?? 'Document';
    }

    /** The token for an edit form of the document opened now, or null when it does not exist. */
    public static function token(string $doc, int|string $id): ?string
    {
        $hash = self::fingerprint($doc, (int) $id);

        return $hash === null ? null : $doc.':'.(int) $id.':'.time().':'.$hash;
    }

    /**
     * @return array{doc: string, id: int, opened: int, hash: string}|null
     */
    public static function parse(?string $token): ?array
    {
        $parts = explode(':', (string) $token);
        if (count($parts) !== 4 || ! self::has($parts[0]) || ! ctype_digit($parts[1]) || ! ctype_digit($parts[2]) || $parts[3] === '') {
            return null;
        }

        return ['doc' => $parts[0], 'id' => (int) $parts[1], 'opened' => (int) $parts[2], 'hash' => $parts[3]];
    }

    /**
     * Refuse the save of $doc $id while another user holds its edit lock, or when it changed since
     * $token was taken. Takes the document's database lock first (held until the request ends), so
     * call it right before the save writes anything. A missing token (an old cached form, a form not
     * wired yet) or one of another record skips the change check and is logged.
     *
     * @throws EditConflictException
     */
    public static function guard(string $doc, int|string $id, ?string $token, ?int $userId = null): void
    {
        $id = (int) $id;
        if (! self::has($doc) || $id <= 0) {
            return;
        }
        $userId ??= Legacy::userId();
        $noun = self::noun($doc);

        if (! self::lock($doc, $id)) {
            throw new EditConflictException("Someone else is saving this {$noun} right now. Your changes were not saved — please try again in a moment.");
        }

        self::guardLock($doc, $id, $userId, 'Your changes were not saved.');

        $parsed = self::parse($token);
        if ($parsed === null || $parsed['doc'] !== $doc || $parsed['id'] !== $id) {
            Log::warning("EditGuard: {$doc} #{$id} saved without a matching edit token", ['token' => $token, 'user' => $userId, 'url' => request()->fullUrl()]);

            return;
        }

        $current = self::fingerprint($doc, $id, true);
        if ($current === $parsed['hash']) {
            return;
        }

        $label = self::label($doc, $id, $current !== null);
        if ($current === null) {
            throw new EditConflictException("{$label} was deleted".self::byWhom($doc, $id, $userId, $parsed['opened'], 'Deleted')
                .' after you opened it. Your changes were not saved.');
        }

        throw new EditConflictException("{$label} was changed".self::byWhom($doc, $id, $userId, $parsed['opened'], 'Edited')
            .' after you opened it. Your changes were not saved — reload to see the latest version, then make your changes again.');
    }

    /**
     * Hash of the stored state of the document, null when its head row does not exist. $locking reads
     * with FOR UPDATE so a save inside a transaction (Filament) sees the latest committed rows, not
     * the snapshot its transaction started with.
     */
    public static function fingerprint(string $doc, int $id, bool $locking = false): ?string
    {
        $spec = self::DOCS[$doc] ?? null;
        if ($spec === null || $id <= 0) {
            return null;
        }

        $head = DB::table($spec['table'])->where($spec['key'] ?? 'id', $id);
        if (isset($spec['columns'])) {
            // only the listed columns this database has: party_opening names metal_opening_metal_type_id,
            // which only feature/metal-types adds, and a missing one made every party edit modal fail to fill
            $head->select(array_values(array_filter($spec['columns'], fn ($c) => self::columnExists($spec['table'], $c))));
        }
        $row = ($locking ? $head->lockForUpdate() : $head)->first();
        if (! $row) {
            return null;
        }

        $state = ['head' => (array) $row];
        foreach ($spec['children'] ?? [] as $table => $fks) {
            foreach ((array) $fks as $fk) {
                if (! self::columnExists($table, $fk)) {
                    continue;
                }
                $rows = DB::table($table)->where($fk, $id)->orderBy('id');
                $state[$table.'.'.$fk] = ($locking ? $rows->lockForUpdate() : $rows)->get()->map(fn ($r) => (array) $r)->all();
            }
        }

        return sha1(json_encode($state));
    }

    /**
     * Refuse a write (save / delete) of $doc $id while another user holds its edit lock.
     *
     * @throws EditConflictException
     */
    public static function guardLock(string $doc, int|string $id, ?int $userId = null, string $outcome = 'Nothing was changed.'): void
    {
        if ($by = self::lockedBy($doc, $id, $userId)) {
            throw new EditConflictException(self::label($doc, (int) $id, true).' is opened by '.$by['name'].' (since '.self::when($by['opened_at']).').'
                ." {$outcome} Reload the page once they have closed it.");
        }
    }

    // ---- edit lock ------------------------------------------------------------------------------

    /**
     * $userId opens the edit form: they claim the document when nobody holds it (or keep it when they
     * already do), otherwise they get it read-only. Returns the form's status plus the claim code its
     * goodbye (leave()) must quote.
     *
     * @return array{locked: bool, text: ?string, claim: ?string}
     */
    public static function claim(string $doc, int|string $id, ?int $userId = null): array
    {
        $userId ??= Legacy::userId();
        if (! self::has($doc) || (int) $id <= 0 || $userId <= 0) {
            return ['locked' => false, 'text' => null, 'claim' => null];
        }

        try {
            $key = ['doc' => $doc, 'doc_id' => (int) $id, 'user_id' => $userId];
            $code = Str::random(32);
            $now = now()->format('Y-m-d H:i:s');

            // rows nobody renewed any more go first: a stale row of this user counts as a new claim,
            // after whoever claimed the document in the meantime
            DB::table('tbl_edit_presence')->where('doc', $doc)->where('doc_id', (int) $id)->where('seen_at', '<', self::staleBefore())->delete();

            if (DB::table('tbl_edit_presence')->where($key)->exists()) {
                DB::table('tbl_edit_presence')->where($key)->update(['claim' => $code, 'seen_at' => $now]);
            } elseif (self::holder($doc, $id) === null) {
                DB::table('tbl_edit_presence')->insertOrIgnore($key + ['opened_at' => $now, 'seen_at' => $now, 'claim' => $code]);
            }

            if (self::lockedBy($doc, $id, $userId) !== null) {
                // somebody else holds it (or opened it at the same moment and was first): no claim for this form
                DB::table('tbl_edit_presence')->where($key)->delete();

                return self::status($doc, $id, $userId) + ['claim' => null];
            }

            return ['locked' => false, 'text' => null, 'claim' => $code];
        } catch (Throwable $e) {
            Log::warning('EditGuard lock failed: '.$e->getMessage());

            return ['locked' => false, 'text' => null, 'claim' => null];
        }
    }

    /**
     * The user holding the edit lock (the first claim), null when nobody has the form open.
     *
     * @return array{user_id: int, name: string, opened_at: string}|null
     */
    public static function holder(string $doc, int|string $id): ?array
    {
        try {
            $row = DB::table('tbl_edit_presence')->where('doc', $doc)->where('doc_id', (int) $id)
                ->where('seen_at', '>=', self::staleBefore())->orderBy('opened_at')->orderBy('id')->first();
        } catch (Throwable $e) {
            Log::warning('EditGuard lock failed: '.$e->getMessage());

            return null;
        }

        return $row ? ['user_id' => (int) $row->user_id, 'name' => InvoiceAuditService::userName($row->user_id), 'opened_at' => (string) $row->opened_at] : null;
    }

    /** The claim code $userId holds the document with, null when they do not hold it. */
    public static function claimCode(string $doc, int|string $id, ?int $userId = null): ?string
    {
        $userId ??= Legacy::userId();

        return DB::table('tbl_edit_presence')->where(['doc' => $doc, 'doc_id' => (int) $id, 'user_id' => $userId])->value('claim');
    }

    /** The holder of the edit lock when it is somebody other than $userId. */
    public static function lockedBy(string $doc, int|string $id, ?int $userId = null): ?array
    {
        $userId ??= Legacy::userId();
        $holder = self::holder($doc, $id);

        return ($holder !== null && $holder['user_id'] !== $userId) ? $holder : null;
    }

    /**
     * What the edit form of $userId shows: read-only, with who is editing it, while somebody else holds it.
     *
     * @return array{locked: bool, text: ?string}
     */
    public static function status(string $doc, int|string $id, ?int $userId = null): array
    {
        if (! ($by = self::lockedBy($doc, $id, $userId))) {
            return ['locked' => false, 'text' => null];
        }

        return ['locked' => true, 'text' => 'This '.mb_strtolower(self::noun($doc)).' is opened by '.$by['name'].' (since '.self::when($by['opened_at']).'). '
            .'It is read-only for you: reload the page once they have closed it.'];
    }

    /**
     * The open form of $userId is still there: renew its claim ($claim = that page's code). Only a claim
     * that has not gone stale is renewed — once stale, somebody else may have claimed the document since.
     * Returns whether the claim was renewed.
     */
    public static function touch(string $doc, int|string $id, ?int $userId = null, ?string $claim = null): bool
    {
        $userId ??= Legacy::userId();
        if (! self::has($doc) || (int) $id <= 0 || $userId <= 0 || $claim === null || $claim === '') {
            return false;
        }

        try {
            $row = fn () => DB::table('tbl_edit_presence')->where(['doc' => $doc, 'doc_id' => (int) $id, 'user_id' => $userId, 'claim' => $claim])
                ->where('seen_at', '>=', self::staleBefore());

            // MySQL counts only changed rows: a renewal in the same second as the claim changes nothing
            return $row()->update(['seen_at' => now()->format('Y-m-d H:i:s')]) > 0 || $row()->exists();
        } catch (Throwable $e) {
            Log::warning('EditGuard lock failed: '.$e->getMessage());

            return false;
        }
    }

    /** Minutes an edit form's claim holds without being renewed (config legacy.edit_lock_minutes, at least 2 heartbeats). */
    public static function ttlMinutes(): int
    {
        return max((int) ceil(2 * self::HEARTBEAT / 60), (int) config('legacy.edit_lock_minutes', 30));
    }

    /** A claim last seen before this moment has gone stale. */
    public static function staleBefore(): string
    {
        return now()->subMinutes(self::ttlMinutes())->format('Y-m-d H:i:s');
    }

    /**
     * $userId closed the form (saved it or left the page). With $claim only that page's claim goes —
     * the goodbye of a page being reloaded must not drop the claim the reloaded page has just made.
     */
    public static function leave(string $doc, int|string $id, ?int $userId = null, ?string $claim = null): void
    {
        $userId ??= Legacy::userId();
        try {
            DB::table('tbl_edit_presence')->where(['doc' => $doc, 'doc_id' => (int) $id, 'user_id' => $userId])
                ->when($claim !== null, fn ($q) => $q->where('claim', $claim))
                ->delete();
        } catch (Throwable $e) {
            Log::warning('EditGuard lock failed: '.$e->getMessage());
        }
    }

    // ---- internals ------------------------------------------------------------------------------

    protected static function lock(string $doc, int $id): bool
    {
        if (DB::connection()->getDriverName() !== 'mysql') {
            return true;
        }
        $name = 'ej_edit:'.$doc.':'.$id;
        if (! isset(self::$locks[$name])) {
            $got = (int) (DB::selectOne('SELECT GET_LOCK(?, ?) AS l', [$name, self::LOCK_WAIT])->l ?? 0);
            if ($got !== 1) {
                return false;
            }
            self::$locks[$name] = 1;
        }

        if (! self::$releaseRegistered) {
            self::$releaseRegistered = true;
            app()->terminating(fn () => self::releaseLocks());
        }

        return true;
    }

    /** Release the document locks taken in this request (MySQL also frees them when the connection closes). */
    public static function releaseLocks(): void
    {
        foreach (array_keys(self::$locks) as $name) {
            try {
                DB::select('SELECT RELEASE_LOCK(?)', [$name]);
            } catch (Throwable) {
                // the connection is gone, and with it the lock
            }
        }
        self::$locks = [];
    }

    protected static function columnExists(string $table, string $column): bool
    {
        return self::$columns[$table.'.'.$column] ??= Schema::hasColumn($table, $column);
    }

    protected static function label(string $doc, int $id, bool $exists): string
    {
        $spec = self::DOCS[$doc];
        $ref = '';
        if ($exists && isset($spec['ref'])) {
            $ref = (string) DB::table($spec['table'])->where($spec['key'] ?? 'id', $id)->value($spec['ref']);
        }

        return $spec['noun'].' '.($ref !== '' ? $ref : '#'.$id);
    }

    /** " by Ali at 10:47" / " by you at 10:47" / " (Ali also had it open)" / "" when nobody can be named. */
    protected static function byWhom(string $doc, int $id, int $userId, int $opened, string $action): string
    {
        $audit = self::DOCS[$doc]['audit'] ?? null;
        if ($audit !== null) {
            try {
                $event = DB::table($audit::AUDIT_TABLE)
                    ->where($audit::DOC_ID_COLUMN, $id)->where('action', $action)
                    ->where('event_at', '>=', date('Y-m-d H:i:s', $opened))
                    ->orderByDesc('id')->first();
                if ($event) {
                    return ' by '.self::who((int) $event->user_id, $userId).' at '.self::when($event->event_at);
                }
            } catch (Throwable $e) {
                Log::warning('EditGuard audit lookup failed: '.$e->getMessage());
            }
        }

        // no audit trail: whoever holds the form now
        $holder = self::lockedBy($doc, $id, $userId);

        return $holder ? ' ('.$holder['name'].' has it open)' : '';
    }

    protected static function who(int $eventUser, int $userId): string
    {
        return $eventUser === $userId ? 'you' : InvoiceAuditService::userName($eventUser);
    }

    protected static function when(string $datetime): string
    {
        $ts = strtotime($datetime);

        return date('Y-m-d', $ts) === date('Y-m-d') ? date('H:i', $ts) : date('d M Y H:i', $ts);
    }
}

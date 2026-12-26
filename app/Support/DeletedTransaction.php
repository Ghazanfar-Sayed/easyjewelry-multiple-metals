<?php

namespace App\Support;

use App\Models\PurchaseFixing;
use App\Services\BankTransferAuditService;
use App\Services\ChequeAuditService;
use App\Services\Deletion\LegacyDeleter;
use App\Services\ExchangeMetalAuditService;
use App\Services\FixMetalAuditService;
use App\Services\IncomeAuditService;
use App\Services\JournalAuditService;
use App\Services\MetalRevaluationAuditService;
use App\Services\OpeningAuditService;
use App\Services\OpeningBalances;
use App\Services\PurchaseFixingAuditService;
use App\Services\TransactionCurrencyAuditService;
use App\Services\TransactionMetalAuditService;
use App\Services\TransferMetalAuditService;
use Closure;
use Illuminate\Support\Facades\DB;

/**
 * Every transaction that is deleted needs a reason (user request, 2026-12-26). The numbered documents
 * (invoice, returns, bill) had this already (VoidRegister); this adds every other transaction: the delete
 * windows of both UIs ask for the reason, the server refuses a delete without one, and the register
 * (tbl_voided_document, QuickBooks' "Voided/Deleted Transactions" report) keeps a row of it beside the
 * audit log, whose summary carries the reason too. Master lists (parties, items, accounts...) are not here.
 */
class DeletedTransaction
{
    /**
     * ajaxdelete / LegacyDeleter type => [kind, label, Permissions::RESOURCES subject, table, source of the
     * figures: the audit service whose snapshot has them, or the amount column of a transaction without an
     * audit log (null = it has no amount)].
     */
    public const TYPES = [
        LegacyDeleter::TRANSACTION_CURRENCY => ['transaction_currency', 'Currency transaction', 'transaction_currency', 'tbl_transaction_currency', TransactionCurrencyAuditService::class],
        LegacyDeleter::TRANSACTION_METAL => ['transaction_metal', 'Metal transaction', 'transaction_metal', 'tbl_transaction_metal_main', TransactionMetalAuditService::class],
        LegacyDeleter::TRANSFER_METAL => ['transfer_metal', 'Contra', 'transfer_metal', 'tbl_transfer_metal', TransferMetalAuditService::class],
        LegacyDeleter::OPENING => ['opening', 'Metal opening', 'opening', 'tbl_opening', OpeningAuditService::class],
        LegacyDeleter::EXPENSE => ['cheque', 'Cheque', 'cheque', 'tbl_expense_main', ChequeAuditService::class],
        LegacyDeleter::EXCHANGE_METAL => ['exchange_metal', 'Metal exchange', 'exchange_metal', 'tbl_exchange_metal', ExchangeMetalAuditService::class],
        LegacyDeleter::BANK_TRANSFER => ['bank_transfer', 'Bank transfer', 'bank_transfer', 'tbl_bank_transfer', BankTransferAuditService::class],
        LegacyDeleter::FIX_METAL => ['fix_metal', 'Metal fixing', 'fix_metal', 'tbl_fix_metal', FixMetalAuditService::class],
        LegacyDeleter::METAL_STOCKTAKING => ['metal_stocktaking', 'Metal stocktaking', 'metal_stocktaking', 'tbl_metal_stocktaking', null],
        LegacyDeleter::ORDER => ['order', 'Order', 'order', 'tbl_order', null],
        self::SCHEME_PAYMENT => ['transaction_currency', 'Currency transaction', 'transaction_currency', 'tbl_transaction_currency', TransactionCurrencyAuditService::class],
        LegacyDeleter::SCHEME_PARTICIPANT_REOPEN => ['scheme_payout', 'Scheme closing payout', 'scheme', 'tbl_transaction_currency', TransactionCurrencyAuditService::class],
        LegacyDeleter::SCHEME => ['scheme', 'Scheme', 'scheme', 'tbl_scheme', 'amount'],
        LegacyDeleter::SCHEME_PARTICIPANT => ['scheme_participant', 'Scheme participant', 'scheme', 'tbl_scheme_details', null],
        LegacyDeleter::LAYAWAY => ['layaway', 'Layaway', 'layaway', 'tbl_layaway', 'price'],
        LegacyDeleter::LOAN => ['loan', 'Loan', 'loan', 'tbl_loan', 'amount'],
        LegacyDeleter::LOAN_REPAYMENT => ['loan_repayment', 'Loan repayment', 'loan', 'tbl_loan_repayment', 'amount'],
        LegacyDeleter::POSITION => ['position', 'Position', 'position', 'tbl_position', 'total'],
        LegacyDeleter::CLOSED_POSITION => ['closed_position', 'Closed position', 'position', 'tbl_closed_position', null],
        LegacyDeleter::SOLD_METAL_FIXING => ['sold_metal_fixing', 'Sales fixing', 'sold_metal_fixing', 'tbl_sold_metal_fixing', 'amount'],
        LegacyDeleter::JOURNAL => ['journal', 'Journal', 'journal', 'tbl_journal', JournalAuditService::class],
        LegacyDeleter::METAL_REVALUATION => ['metal_revaluation', 'Metal revaluation (draft)', 'metal_revaluation', 'tbl_metal_revaluation', MetalRevaluationAuditService::class],
        LegacyDeleter::PURCHASE_FIXING => ['purchase_fixing', 'Fixing & Premium', 'purchase_fixing', 'tbl_purchase_fixing', PurchaseFixingAuditService::class],
        self::INCOME => ['income', 'Income Debit / Credit', 'income', IncomeDocument::MAIN_TABLE, IncomeAuditService::class],
    ];

    /** ajaxdelete type of a scheme participant's payment (the panel deletes it as a currency transaction). */
    public const SCHEME_PAYMENT = 24;

    /** ajaxdelete type of an Income Debit / Credit document (App\Support\IncomeDocument). */
    public const INCOME = 46;

    /** Kinds whose figure is a weight, not money. */
    private const WEIGHTS = ['transaction_metal', 'transfer_metal', 'opening', 'exchange_metal'];

    /** Unit kept in the register's currency column for a weight. */
    public const GRAMS = 'g';

    /**
     * Run a delete ($delete does the work, inside the caller's transaction) and keep the transaction in the
     * register with the reason given (VoidRegister::reason()). Nothing is kept when the delete left it where
     * it was (a locked opening, a posted revaluation), nor for the numbered documents: their audit record
     * keeps those (VoidRegister::record()).
     */
    public static function during(int $type, int $id, int $userId, Closure $delete): void
    {
        $row = self::capture($type, $id);
        $delete();

        if ($row === null || DB::table(self::TYPES[$type][3])->where('id', $row['id'])->exists()) {
            return;
        }
        DB::table('tbl_voided_document')->updateOrInsert(['kind' => self::TYPES[$type][0], 'document_id' => $row['key']], [
            'number' => mb_substr($row['number'], 0, 50),
            'document_date' => $row['date'],
            'party_name' => $row['party'] !== '' ? mb_substr($row['party'], 0, 255) : null,
            'branch' => $row['branch'],
            'currency' => mb_substr($row['currency'], 0, 10) ?: null,
            'total' => $row['total'],
            'vat' => $row['vat'],
            'reason' => (string) VoidRegister::reason(),
            'voided_by' => $userId,
            'voided_at' => date('Y-m-d H:i:s'),
            'snapshot_json' => json_encode($row['state']),
        ]);
    }

    /**
     * What the register keeps of a transaction, read before it is deleted; null when there is none.
     *
     * @return array{id: int, key: int, number: string, date: ?string, party: string, branch: int, currency: string, total: float, vat: float, state: array<string, mixed>}|null
     */
    private static function capture(int $type, int $id): ?array
    {
        if (! isset(self::TYPES[$type]) || $id <= 0) {
            return null;
        }
        [$kind, , , $table, $source] = self::TYPES[$type];

        // reopening a scheme participant deletes the payout its closing made
        $row = $type === LegacyDeleter::SCHEME_PARTICIPANT_REOPEN
            ? DB::table($table)->where('closeschemedetailsidpaid', $id)->first()
            : DB::table($table)->where('id', $id)->first();
        if ($row === null) {
            return null;
        }

        // a journal is its whole entry: one row of the register, under the entry's number
        $key = $kind === 'journal' ? (int) ($row->entry_no ?: $row->id) : (int) $row->id;
        $audited = $source !== null && class_exists($source);
        $state = $audited ? ($source::captureState($key) ?? []) : (array) $row;
        $figures = $audited ? $state : self::figures($kind, $row, $source);

        return [
            'id' => (int) $row->id,
            'key' => $key,
            'number' => self::number($kind, $row, $key),
            'date' => substr((string) ($figures['date'] ?? ''), 0, 10) ?: null,
            'party' => (string) ($figures['party_name'] ?? ''),
            'branch' => (int) ($figures['branch_id'] ?? 0),
            'currency' => in_array($kind, self::WEIGHTS, true) ? self::GRAMS : (string) ($figures['currency'] ?? ''),
            'total' => (float) ($figures['total'] ?? 0),
            'vat' => is_numeric($figures['vat'] ?? null) ? (float) $figures['vat'] : 0.0,
            'state' => $state,
        ];
    }

    /**
     * The figures of a transaction that has no audit log, under the keys of an audit snapshot.
     *
     * @return array<string, mixed>
     */
    private static function figures(string $kind, object $row, ?string $amount): array
    {
        // a repayment, a closed position and a participant name their loan, position or scheme
        $owner = match ($kind) {
            'loan_repayment' => DB::table('tbl_loan')->where('id', (int) $row->loan_id)->first(),
            'closed_position' => DB::table('tbl_position')->where('id', (int) $row->positionid)->first(),
            'scheme_participant' => DB::table('tbl_scheme')->where('id', (int) $row->scheme_id)->first(),
            default => null,
        };
        $party = (int) ($row->party ?? $owner->party ?? 0);

        return [
            'date' => $row->date ?? $owner->date ?? null,
            'party_name' => $party > 0 ? (string) DB::table('tbl_party')->where('id', $party)->value('party_name') : (string) ($row->name ?? ''),
            'branch_id' => $row->branch ?? $owner->branch ?? 0,
            'currency' => $amount !== null ? (string) fetchcurrencyabb(1) : '',
            'total' => $amount !== null ? (float) $row->{$amount} : 0,
        ];
    }

    /** The number people know it by: its own series, else its id and the reference typed on it. */
    private static function number(string $kind, object $row, int $key): string
    {
        $reference = trim((string) ($row->transactionrefnumber ?? $row->fixingrefnumber ?? $row->loanrefnumber ?? $row->reference ?? ''));

        return match ($kind) {
            'income' => IncomeDocument::number($key),
            'purchase_fixing' => PurchaseFixing::numberOf($row),
            'opening' => OpeningBalances::reference(OpeningBalances::METAL, $key),
            default => $key.($reference !== '' ? ' · '.$reference : ''),
        };
    }

    /** @return array<string, string> kind => label */
    public static function labels(): array
    {
        return array_column(self::TYPES, 1, 0);
    }

    /**
     * The kinds the signed-in user may see in the register: those whose lists their role opens.
     *
     * @return list<string>
     */
    public static function visibleKinds(): array
    {
        $kinds = [];
        foreach (self::TYPES as [$kind, , $subject]) {
            // (Sales Fixing is switched off: no subject, no rows)
            if (isset(Permissions::RESOURCES[$subject]) && LegacyAccess::can($subject.'.view')) {
                $kinds[] = $kind;
            }
        }

        return array_values(array_unique($kinds));
    }
}

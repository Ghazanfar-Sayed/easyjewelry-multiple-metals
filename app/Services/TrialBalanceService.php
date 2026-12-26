<?php

namespace App\Services;

use App\Models\Account;
use App\Models\PartyType;
use App\Support\AccountCodes;
use App\Support\ChequePayment;
use App\Support\IncomeDocument;
use App\Support\Metal;
use App\Support\OpeningPricing;
use App\Support\PaymentRate;
use App\Support\PostDatedCheque;
use App\Support\PurityDifference;
use App\Support\Stones;
use Illuminate\Database\Query\Builder;
use Illuminate\Support\Facades\DB;

/**
 * "Reports > Trial Balance" — every balance of the books on one date, Debit against Credit, the
 * way QuickBooks prints it.
 *
 * The app keeps no general ledger: an account balance (fetchaccountbals()) and a party balance
 * (fetchpartbals()) are each added up from the documents on their own, and a sales invoice only
 * ever moves the party. This report therefore builds the ledger the documents stand for: every
 * row is turned into the postings it implies, both sides of it, in the base currency — so the two
 * columns always agree. A positive figure is a Debit, a negative one a Credit, the same sign both
 * helpers already use (an account or a party with a positive balance has money in / owes us).
 *
 *   Sales invoice      Dr party            Cr Sales — Metal (Fix only), Sales — Making, Sales — Stones,
 *                                                         VAT, Round Off
 *   Purchase return    Dr party            Cr Purchase Returns — Metal / Making, VAT, Round Off
 *   Bill               Cr party            Dr Purchases — Metal (Fix only) / Making / Stones, Purity Difference
 *                                                         (Fix only), VAT, Round Off
 *   Sales return       Cr party            Dr Sales Returns — Metal / Making, VAT, Round Off
 *   Metal fixing       sell: Dr party      Cr Metal Fixing — Sell     (buy: the other way round)
 *   Position           buy: Cr party       Dr Gold Positions          (sell and closing reverse it)
 *   Payment            Dr party            Cr bank      (no party: Dr VAT Payable — a VAT payment)
 *   Receipt            Dr bank             Cr party     (a scheme instalment whose scheme detail is
 *                                                         not status 1 yet: Cr Scheme Deposits)
 *   Cheque / expense   Dr expense account  Dr VAT       Cr bank   (VAT marked "not recoverable": all on
 *                                                                    the expense account, FTA plan R1.2)
 *   Post dated cheque  the two above, Cr Post Dated Cheques Issued on the document's date; on the cheque date
 *   issued             Dr Post Dated Cheques Issued   Cr bank   (App\Support\PostDatedCheque)
 *   Income Debit       Dr party            Cr each line's income account (its subtotal), VAT Payable
 *   Income Credit      Cr party            Dr each line's income account (its subtotal), VAT Payable
 *                      (App\Support\IncomeDocument: income charged to / given back to a party)
 *   Bank transfer      Dr to-bank          Cr from-bank (a cross-currency difference: Exchange Difference)
 *   Journal            Dr to side          Cr from side (an account or a party each)
 *   Loan               Dr Loans to Customers           Cr bank
 *   Loan repayment     Dr bank             Cr Loans to Customers (type 2, interest: Loan Interest Income)
 *   Opening balance    Dr/Cr the account or party      the other side to the shareholder in its "From",
 *                                                      with none to Opening Balance Equity
 *   Metal opening      Dr Metal Stock Making           Cr the shareholder in its "From"
 *                      (Fix: also Dr Metal Stock with the metal value — App\Support\OpeningPricing; a
 *                       hedged Unfix opening's fixings post as any Metal Fixing, buy)
 *
 * The partner parties show as one Shareholders line, the balance of the branch's Shareholders
 * account (App\Models\Account), which posts nothing itself; $partyDetail lists them one by one.
 *
 * Gold and making are split exactly like App\Services\TradingProfitService (Fix: gold =
 * subtotal − subtotalmaking − totalstonevalue, making = subtotalmaking; Unfix: making only), so the Sales lines
 * are the figures of the Profit & Loss Statement for the same period. The Purchases lines are not:
 * the statement's purchase side is priced gold only, while the books also carry the Unfix
 * purchases and the making paid. VAT is the
 * figure the VAT reports use (Fix: total − subtotal + roundoff, Unfix: totalmaking −
 * subtotalmaking − totalstonevalue, cheques: their vat column), so the expense accounts are VAT-free here.
 *
 * Stones (App\Support\Stones): the stone value of a bill / invoice (totalstonevalue, Fix or Unfix) is
 * its own line, Purchases — Stones / Sales — Stones, apart from the metal and the making, never taxed.
 * The header totalmaking already carries it, so the party moves exactly as before.
 *
 * Purity Difference (App\Support\PurityDifference): the metal of a Fix bill bought at another purity than the
 * item's standard one. What the difference cost (totalpuritydiffvalue) leaves Purchases — Metal for its own
 * line, a Debit when the metal was finer than the standard, a Credit when it was not; a purchase return takes
 * it back out of Purchase Returns — Metal. The party, the VAT and the totals do not change.
 *
 * Amounts convert to the base currency with the document's own exchangerate where it has one
 * (invoices, bills, returns, fixings, cheques, income documents, journals) and with today's rate of the currency
 * otherwise (loans, positions, openings). A currency payment / receipt keeps its own
 * rate on the party side (App\Support\PaymentRate): allocated to an invoice / bill it settles at
 * that document's rate, unallocated at the payment's stored rate — the bank side always takes
 * today's rate, and what the two disagree on is Exchange Difference (a payment saved before the
 * rate was kept, NULL, stays entirely at today's rate; nothing is backfilled). A bank transfer
 * to / from the base currency keeps its own rate too (tbl_bank_transfer.exchangerate): both legs
 * post the base side's amount, the true home value, so no Exchange Difference arises. A transfer
 * between two foreign currencies, or one saved before the rate was kept (0), still converts both
 * legs at today's rate — what the two amounts, typed separately, do not agree on is Exchange
 * Difference.
 * Metal (grams) is not part of a trial balance: the unfixed weight of a party and the metal
 * stock stay on the metal reports.
 *
 * Metal types: there is still ONE account per kind — Sales — Metal (4000), Sales Returns — Metal
 * (4020), Purchases — Metal (5000), Purchase Returns — Metal (5020); keys and numbers unchanged. The
 * metal is a dimension, like a QuickBooks class: with $metals, a branch trading more than one metal
 * gets an "of which Gold / Silver …" breakdown of those four (metalShares()), never a line of its own.
 *
 * The period, as in QuickBooks: balance-sheet lines are the balance as of the To date, income
 * and expense lines the movement from the From date to the To date, and everything income and
 * expense did before the From date is Retained Earnings. Without a From date the income and
 * expense lines run from the beginning and Retained Earnings is empty.
 *
 * Branch: a posting belongs to the branch of its document (tbl_expense_main.branch for a cheque, tbl_income_main.branch for an income document),
 * an opening to the branch of its account / party, a position to its party's branch and a loan to
 * its bank account's branch, so a single branch balances on its own too.
 */
class TrialBalanceService
{
    /** Earliest date the balance helpers read (they use BETWEEN '1970-01-01' AND the to-date). */
    private const EPOCH = '1970-01-01';

    /** USD per troy ounce → AED per gram, as fetchpartbals() prices a position. */
    private const POSITION_FACTOR = 3.674;

    /** tbl_account.type => [sort order, income / expense line?] */
    private const ACCOUNT_TYPES = [
        Account::BANK => [10, false],
        Account::CASH => [11, false],
        6 => [30, false],   // Current Asset
        7 => [40, false],   // Fix/Deposit Asset
        5 => [50, false],   // Liability
        8 => [60, false],   // Long Term Liability
        9 => [65, false],   // Loan
        10 => [71, false],  // Opening Balance Equities
        3 => [85, true],    // Sales Income
        2 => [100, true],   // Expense
        4 => [110, true],   // Other Income
    ];

    /** Sort order of an account whose type is none of the above. */
    private const OTHER_ACCOUNT_ORDER = 66;

    private const PARTIES_ORDER = 20;

    private const PARTNERS_ORDER = 70;

    /** The lines no table holds: key => [label, sort order, income / expense line?] (their numbers: App\Support\AccountCodes) */
    public const SYSTEM = [
        'loans' => ['Loans to Customers', 31, false],
        'stock_making' => ['Metal Stock Making (Metal Openings)', 32, false],
        'stock_metal' => ['Metal Stock (Fix Metal Openings)', 33, false],
        'vat' => ['VAT Payable', 51, false],
        'scheme_deposits' => ['Scheme Deposits', 52, false],
        'pdc_issued' => ['Post Dated Cheques Issued', 53, false],
        'opening_equity' => ['Opening Balance Equity', 72, false],
        'retained_earnings' => ['Retained Earnings', 73, false],
        'sales_gold' => ['Sales — Metal', 80, true],
        'sales_making' => ['Sales — Making', 81, true],
        // same order as the making line: the label puts it right after it ("Making" < "Stones")
        'sales_stone' => ['Sales — Stones', 81, true],
        'sales_return_gold' => ['Sales Returns — Metal', 82, true],
        'sales_return_making' => ['Sales Returns — Making', 83, true],
        'fixing_sell' => ['Metal Fixing — Sell', 84, true],
        'purchase_gold' => ['Purchases — Metal', 90, true],
        'purchase_making' => ['Purchases — Making', 91, true],
        'purchase_stone' => ['Purchases — Stones', 91, true],
        'purchase_return_gold' => ['Purchase Returns — Metal', 92, true],
        'purchase_return_making' => ['Purchase Returns — Making', 93, true],
        'fixing_buy' => ['Metal Fixing — Buy', 94, true],
        // same order as the fixings: the label puts it right after them ("Metal" < "Purity")
        PurityDifference::KEY => [PurityDifference::LABEL, 94, true],
        'positions' => ['Gold Positions', 95, true],
        'loan_interest' => ['Loan Interest Income', 111, true],
        'round_off' => ['Round Off', 120, true],
        'exchange_difference' => ['Exchange Difference', 121, true],
        'suspense' => ['Suspense (entries with a missing account)', 130, false],
    ];

    /**
     * The four party documents: table => [type column, party sign, gold line, making line, stone line].
     * The sign is +1 where the document debits the party (fetchpartbals() adds it). The returns carry
     * no stones yet (their totalstonevalue stays 0): no stone line of their own, so should one ever
     * carry a stone value it posts with the making (untaxed, the party still balances).
     */
    private const DOCUMENTS = [
        'tbl_invoice' => ['invoicetype', 1, 'sales_gold', 'sales_making', 'sales_stone'],
        'tbl_purchase_return' => ['purchasereturntype', 1, 'purchase_return_gold', 'purchase_return_making', null],
        'tbl_bill' => ['billtype', -1, 'purchase_gold', 'purchase_making', 'purchase_stone'],
        'tbl_sales_return' => ['salesreturntype', -1, 'sales_return_gold', 'sales_return_making', null],
    ];

    /** FTA plan F14: the party documents in the ledger: table => [source type (FAF), label, id column]. */
    private const SOURCES = [
        'tbl_invoice' => ['AR', 'Invoice', 'id'],
        'tbl_purchase_return' => ['AP - Cancel', 'Debit Note', 'id'],
        'tbl_bill' => ['AP', 'Bill', 'id'],
        'tbl_sales_return' => ['AR - Cancel', 'Credit Note', 'id'],
    ];

    /**
     * The metal as a dimension (QuickBooks "classes", added with the metal types): the lines of the
     * four party documents, table => [lines table, the lines' header id column]. The four metal
     * accounts stay one account each (Sales — Metal 4000 …); only the breakdown is per metal.
     */
    private const DETAILS = [
        'tbl_invoice' => ['tbl_invoice_details', 'invoice_id'],
        'tbl_purchase_return' => ['tbl_purchase_return_details', 'purchasereturn_id'],
        'tbl_bill' => ['tbl_bill_details', 'bill_id'],
        'tbl_sales_return' => ['tbl_sales_return_details', 'salesreturn_id'],
    ];

    /** The four accounts the metal value of a Fix document posts to (their keys never change). */
    public const METAL_LINES = ['sales_gold', 'sales_return_gold', 'purchase_gold', 'purchase_return_gold'];

    private string $from;

    private string $to;

    /** Metal breakdown asked for and the branch trades more than one metal (build() / ledger() $metals). */
    private bool $metals = false;

    /** @var array<string, array<int, array{0: float, 1: float}>> metal line key => non-gold metal id => [before, period] */
    private array $metalOthers = [];

    /** @var array<string, array<int, array<int, array{0: float, 1: float}>>> table => document id => non-gold metal id => [before, period] (unsigned) */
    private array $docMetals = [];

    private int|string|null $branch;

    /** @var array<string, array{0: float, 1: float}> line key => [before the From date, in the period] */
    private array $lines = [];

    /** @var array<int, object>|null */
    private ?array $accounts = null;

    /**
     * @var array<int, array{0: float, 1: float}> account id => what was posted to it in the account's
     *                                            own currency [before, period] (revalue())
     */
    private array $foreign = [];

    /** @var array<int, float>|null currency id => today's exchange rate */
    private ?array $rates = null;

    /** FTA plan F14: ledger mode — every posting of the period is kept as a line (ledger()). */
    private bool $ledger = false;

    /** @var array{type: string, label: string, id: int, date: ?string}|null the document being posted */
    private ?array $context = null;

    /** @var list<array<string, mixed>> the posting lines of the period (ledger mode) */
    private array $postings = [];

    /**
     * @param  string|null  $fromdate  any legacy date format, empty = from the beginning
     * @param  string|null  $todate  any legacy date format, empty = today
     * @param  int|string|null  $branch  branch id, or 'branch' / 0 / null for every branch
     * @param  bool  $partyDetail  every party on its own line instead of one line per party type
     * @param  bool  $showZero  keep the lines whose balance is zero
     * @param  bool  $metals  the four metal accounts (METAL_LINES) also carry 'metals': their
     *                        "of which Gold / Silver …" breakdown (metalBreakdown()) — only when more
     *                        than one metal actually has an amount in the rows (the result's 'metals');
     *                        it never changes a total
     */
    public function build(?string $fromdate, ?string $todate, int|string|null $branch = null, bool $partyDetail = false, bool $showZero = false, bool $metals = false): array
    {
        $this->from = todbdate($fromdate, self::EPOCH);
        $this->to = todbdate($todate, date('Y-m-d'));
        $this->branch = $branch;
        $this->lines = [];
        $this->foreign = [];
        $this->metals = $metals && self::multiMetal($branch);
        $this->metalOthers = [];
        $this->docMetals = [];

        if ($this->metals) {
            $this->metalShares();
        }

        $this->documents();
        $this->fixings();
        $this->positions();
        $this->currencyTransactions();
        $this->expenses();
        $this->incomes();
        $this->bankTransfers();
        $this->journals();
        $this->loans();
        $this->openings();
        $this->metalOpenings();
        $this->revalue();

        $accuracy = (int) cfg('amount_accuracy');
        $rows = $this->rows($partyDetail, $showZero, $accuracy);

        // the breakdown only says something when more than one metal actually has an amount in the
        // rows shown: with Gold amounts alone the report is exactly as without metal types
        $shown = $this->metals && self::metalCount(array_merge(...array_map(
            fn (array $row) => array_column($row['metals'] ?? [], 'metal'),
            $rows,
        ) ?: [[]])) > 1;
        if ($this->metals && ! $shown) {
            foreach ($rows as &$row) {
                unset($row['metals']);
            }
            unset($row);
        }

        $debit = 0.0;
        $credit = 0.0;
        foreach ($rows as $row) {
            $debit += $row['debit'] ?? 0.0;
            $credit += $row['credit'] ?? 0.0;
        }

        return [
            'from' => $this->from === self::EPOCH ? null : $this->from,
            'to' => $this->to,
            'branch' => $this->branchLabel(),
            'rows' => $rows,
            'debit' => $debit,
            'credit' => $credit,
            'difference' => $debit - $credit,
            'balanced' => round($debit - $credit, $accuracy) == 0,
            'metals' => $shown,
        ];
    }

    /** How many different metals a list of metal ids / names holds. */
    private static function metalCount(array $metals): int
    {
        return count(array_unique(array_map('strval', $metals)));
    }

    /**
     * The branch trades more than one metal (every branch: more than one metal type exists), so the
     * four metal accounts can be split by metal. A single-metal branch shows the report as before.
     */
    public static function multiMetal(int|string|null $branch): bool
    {
        return count(Metal::options($branch)) > 1;
    }

    /**
     * The General Ledger (FTA plan F14): the same postings as build(), line by line — every account
     * with its balance at the From date, each posting of the period (date, document, debit / credit,
     * running balance) and its closing balance. Parties post to one control account per party type
     * (the partner parties to Shareholders), the way build() shows them, with the party as the line's
     * name; an income / expense account starts at zero, what it did before the From date being in
     * Retained Earnings. The debits equal the credits.
     *
     * Account IDs (FTA plan R1.4): a chart account's number (tbl_account.code) when it has one, else
     * ACC-<id>; the control account of the parties of a type, the Shareholders line and every line no
     * table holds (VAT Payable, Sales — Metal …) their fixed numbers (App\Support\AccountCodes:
     * 1201…, 3100, 2200, 4000 …, which an administrator may change). Before R1.4 these were
     * PTY-<type>, SHAREHOLDERS and SYS-<order>.
     *
     * $metals (added with the metal types): when more than one metal actually has an amount on the
     * lines shown, a line of the four metal accounts (METAL_LINES) also carries 'metals' — metal name =>
     * its part of the line, in the line's direction (Gold takes what the document's other-metal lines do
     * not); the result's 'metals' says whether the breakdown is on. Amounts and totals are the same either way.
     *
     * @return array{from: ?string, to: string, branch: string, accounts: list<array<string, mixed>>, debit: float, credit: float, balanced: bool, metals: bool}
     */
    public function ledger(?string $fromdate, ?string $todate, int|string|null $branch = null, bool $metals = false): array
    {
        $this->ledger = true;
        $this->postings = [];
        try {
            $trial = $this->build($fromdate, $todate, $branch, true, true, $metals);
        } finally {
            $this->ledger = false;
            $this->context = null;
        }

        $accountRows = $this->accounts();
        $parties = $this->parties(array_map(
            fn (string $key) => (int) substr($key, 6),
            array_filter(array_keys($this->lines), fn (string $key) => str_starts_with($key, 'party:')),
        ));
        $partners = array_flip(PartyType::partnerIds());

        // line key => [account id, account name, sort order, income / expense?]
        $codes = $this->systemCodes();
        $accountOf = function (string $key) use ($accountRows, $parties, $partners, &$codes): array {
            [$kind, $id] = array_pad(explode(':', $key, 2), 2, null);
            if ($kind === 'account') {
                $account = $accountRows[(int) $id] ?? null;
                [$order, $pnl] = self::ACCOUNT_TYPES[(int) ($account->type ?? 0)] ?? [self::OTHER_ACCOUNT_ORDER, false];

                return [AccountCodes::normalize($account->code ?? null) ?? 'ACC-'.(int) $id, $account ? Account::fullName($id) : 'Account #'.(int) $id.' (deleted)', $order, $pnl];
            }
            if ($kind === 'party') {
                $type = (int) ($parties[(int) $id]->type ?? 0);

                return isset($partners[$type])
                    ? [$codes['shareholders'], Account::shareholdersLabel($this->branch), self::PARTNERS_ORDER, false]
                    : [$codes['party:'.$type] ??= AccountCodes::party($type), 'Parties — '.PartyType::name($type), self::PARTIES_ORDER, false];
            }
            [$label, $order, $pnl] = self::SYSTEM[$key];

            return [$codes[$key] ?? 'SYS-'.$order, $label, $order, $pnl];
        };

        $ledger = [];
        $open = function (string $key) use (&$ledger, $accountOf): string {
            [$id, $name, $order, $pnl] = $accountOf($key);
            $ledger[$id] ??= ['id' => $id, 'name' => $name, 'order' => $order, 'pnl' => $pnl, 'opening' => 0.0, 'lines' => []];

            return $id;
        };

        // the balance at the From date (income / expense: in Retained Earnings)
        $retained = 0.0;
        foreach ($this->lines as $key => [$before]) {
            $id = $open($key);
            if ($ledger[$id]['pnl']) {
                $retained += $before;
            } else {
                $ledger[$id]['opening'] += $before;
            }
        }
        if (abs($retained) >= 0.0000001) {
            $ledger[$open('retained_earnings')]['opening'] += $retained;
        }

        // the party of each document names all its lines
        $partyOfDocument = [];
        foreach ($this->postings as $posting) {
            if (str_starts_with($posting['key'], 'party:')) {
                $partyOfDocument[$posting['type'].$posting['label'].$posting['id']] ??= (int) substr($posting['key'], 6);
            }
        }

        foreach ($this->postings as $posting) {
            $id = $open($posting['key']);
            $party = $partyOfDocument[$posting['type'].$posting['label'].$posting['id']] ?? null;
            $ledger[$id]['lines'][] = [
                'date' => $posting['date'],
                'transaction_id' => strtoupper((string) preg_replace('/[^A-Za-z]/', '', $posting['label'])).'-'.$posting['id'],
                'source_document' => $posting['label'].' '.$posting['id'],
                'source_type' => $posting['type'],
                'description' => $posting['label'].' #'.$posting['id'],
                'name' => $party !== null ? trim((string) ($parties[$party]->party_name ?? '')) : '',
                'debit' => $posting['amount'] > 0 ? $posting['amount'] : 0.0,
                'credit' => $posting['amount'] < 0 ? -$posting['amount'] : 0.0,
            ] + (isset($posting['metals']) ? ['metals' => $this->metalNames($posting['metals'], $posting['amount'] < 0 ? -1 : 1)] : []);
        }

        // the Metal column only when more than one metal actually has an amount on the lines shown
        $metalNames = [];
        foreach ($ledger as $account) {
            foreach ($account['lines'] as $line) {
                foreach ($line['metals'] ?? [] as $name => $part) {
                    if (round($part, (int) cfg('amount_accuracy')) != 0) {
                        $metalNames[] = $name;
                    }
                }
            }
        }
        $metalColumn = self::metalCount($metalNames) > 1;
        if (! $metalColumn) {
            foreach ($ledger as &$account) {
                foreach ($account['lines'] as &$line) {
                    unset($line['metals']);
                }
                unset($line);
            }
            unset($account);
        }

        $debit = 0.0;
        $credit = 0.0;
        $accounts = [];
        foreach ($ledger as $account) {
            usort($account['lines'], fn (array $a, array $b) => [(string) $a['date'], $a['transaction_id']] <=> [(string) $b['date'], $b['transaction_id']]);
            $balance = $account['opening'];
            foreach ($account['lines'] as &$line) {
                $balance += $line['debit'] - $line['credit'];
                $line['balance'] = $balance;
                $debit += $line['debit'];
                $credit += $line['credit'];
            }
            unset($line);
            if ($account['lines'] === [] && abs($account['opening']) < 0.005) {
                continue;
            }
            $account['debit'] = array_sum(array_column($account['lines'], 'debit'));
            $account['credit'] = array_sum(array_column($account['lines'], 'credit'));
            $account['closing'] = $balance;
            unset($account['pnl']);
            $accounts[] = $account;
        }
        usort($accounts, fn (array $a, array $b) => [$a['order'], mb_strtolower($a['name'])] <=> [$b['order'], mb_strtolower($b['name'])]);

        return [
            'from' => $trial['from'],
            'to' => $trial['to'],
            'branch' => $trial['branch'],
            'accounts' => $accounts,
            'debit' => $debit,
            'credit' => $credit,
            'balanced' => round($debit - $credit, (int) cfg('amount_accuracy')) == 0,
            'metals' => $metalColumn,
        ];
    }

    // ------------------------------------------------------------------ sources

    /** Invoices, bills and both returns: the party against sales / purchases, VAT and round off. */
    private function documents(): void
    {
        foreach (self::DOCUMENTS as $table => [$type, $sign, $goldLine, $makingLine, $stoneLine]) {
            $rate = 'coalesce(exchangerate, 1)';
            $fix = "{$type} = 2";
            $unfix = "{$type} = 1";
            // purchases and their returns: the part of the metal that is a difference of purity (Fix only)
            $purity = PurityDifference::on($table) ? 'coalesce(totalpuritydiffvalue, 0)' : '0';

            $rows = $this->split(
                branch_scope(DB::table($table), 'branch', $this->branch),
                'date',
                [
                    // what fetchpartbals() moves the party by: the total of a Fix document, the
                    // making of an Unfix one
                    'party' => "(case when {$fix} then coalesce(total, 0) when {$unfix} then coalesce(totalmaking, 0) else 0 end) * {$rate}",
                    // the metal: the subtotal less the making, the stones (App\Support\Stones) and the difference of purity
                    'gold' => "(case when {$fix} then coalesce(subtotal, 0) - coalesce(subtotalmaking, 0) - coalesce(totalstonevalue, 0) - {$purity} else 0 end) * {$rate}",
                    'purity' => "(case when {$fix} then {$purity} else 0 end) * {$rate}",
                    'making' => "(case when {$fix} or {$unfix} then coalesce(subtotalmaking, 0) else 0 end) * {$rate}",
                    'stone' => "(case when {$fix} or {$unfix} then coalesce(totalstonevalue, 0) else 0 end) * {$rate}",
                    // an Unfix header's totalmaking = making + its VAT + the (untaxed) stones
                    'vat' => "(case when {$fix} then coalesce(total, 0) - coalesce(subtotal, 0) + coalesce(roundoff, 0)"
                        ." when {$unfix} then coalesce(totalmaking, 0) - coalesce(subtotalmaking, 0) - coalesce(totalstonevalue, 0) else 0 end) * {$rate}",
                    'roundoff' => "(case when {$fix} then coalesce(roundoff, 0) else 0 end) * {$rate}",
                ],
                ['party' => 'party'],
                self::SOURCES[$table],
            );

            // party = gold + purity + making + stone + vat − roundoff, so the contra lines take exactly what
            // the party was moved by
            foreach ($rows as $row) {
                $this->post('party:'.(int) $row['party'], $row['v']['party'], $sign);
                // ledger mode with the metal breakdown: the document's other-metal part of the line
                $metals = $this->metals && $this->ledger && isset($row['_id']) ? ($this->docMetals[$table][(int) $row['_id']] ?? []) : null;
                $this->post($goldLine, $row['v']['gold'], -$sign, 1, $metals);
                $this->postIfAny(PurityDifference::KEY, $row['v']['purity'], -$sign);
                $this->post($makingLine, $row['v']['making'], -$sign);
                $this->post($stoneLine ?? $makingLine, $row['v']['stone'], -$sign);
                $this->post('vat', $row['v']['vat'], -$sign);
                $this->post('round_off', $row['v']['roundoff'], $sign);
            }
        }
    }

    /** Metal fixings: type 1 sells metal to the party for money, type 0 buys it. */
    private function fixings(): void
    {
        $rows = $this->split(
            branch_scope(DB::table('tbl_fix_metal'), 'branch', $this->branch),
            'date',
            [
                'sell' => '(case when type = 1 then coalesce(amount, 0) else 0 end) * coalesce(exchangerate, 1)',
                'buy' => '(case when type = 0 then coalesce(amount, 0) else 0 end) * coalesce(exchangerate, 1)',
            ],
            ['party' => 'party'],
            ['Metal Fixing', 'Fixing', 'id'],
        );

        foreach ($rows as $row) {
            $party = 'party:'.(int) $row['party'];
            $this->post($party, $row['v']['sell']);
            $this->post('fixing_sell', $row['v']['sell'], -1);
            $this->post($party, $row['v']['buy'], -1);
            $this->post('fixing_buy', $row['v']['buy']);
        }
    }

    /**
     * Positions, priced the way fetchpartbals() prices them (quantity × oz rate × 3.674): an open
     * buy credits the party and closing it debits the party back; a sell the other way round.
     */
    private function positions(): void
    {
        $value = 'coalesce(%s.quantity, 0) * coalesce(%s.metalozrate, 0) * '.self::POSITION_FACTOR;

        $open = $this->split(
            branch_scope(DB::table('tbl_position as o')->join('tbl_party as p', 'p.id', '=', 'o.party'), 'p.branch', $this->branch),
            'o.date',
            [
                'buy' => '(case when o.type = 1 then '.sprintf($value, 'o', 'o').' else 0 end)',
                'sell' => '(case when o.type = 2 then '.sprintf($value, 'o', 'o').' else 0 end)',
            ],
            ['party' => 'o.party', 'currency' => 'p.currency'],
            ['Position', 'Position', 'o.id'],
        );

        $closed = $this->split(
            branch_scope(
                DB::table('tbl_closed_position as c')
                    ->join('tbl_position as o', 'o.id', '=', 'c.positionid')
                    ->join('tbl_party as p', 'p.id', '=', 'o.party'),
                'p.branch',
                $this->branch
            ),
            'c.date',
            [
                'buy' => '(case when o.type = 1 then '.sprintf($value, 'c', 'c').' else 0 end)',
                'sell' => '(case when o.type = 2 then '.sprintf($value, 'c', 'c').' else 0 end)',
            ],
            ['party' => 'o.party', 'currency' => 'p.currency'],
            ['Position', 'Position Close', 'c.id'],
        );

        foreach ([[$open, 1], [$closed, -1]] as [$rows, $sign]) {
            foreach ($rows as $row) {
                $rate = $this->rate($row['currency']);
                $party = 'party:'.(int) $row['party'];
                $this->post($party, $row['v']['buy'], -$sign, $rate);
                $this->post('positions', $row['v']['buy'], $sign, $rate);
                $this->post($party, $row['v']['sell'], $sign, $rate);
                $this->post('positions', $row['v']['sell'], -$sign, $rate);
            }
        }
    }

    /**
     * Currency payments (type 1) and receipts (type 2) between a bank account and a party. A
     * scheme instalment only reaches the party once its tbl_scheme_details row is status 1
     * (fetchpartbals()); until then it is a deposit the company holds. No party: a VAT payment
     * or refund, the way every VAT report reads it.
     *
     * FTA plan R1.5 (F11): the bank side is valued at today's rate, as every currency balance here,
     * but a VAT payment / refund settles VAT at the payment's own rate (tbl_transaction_currency.
     * exchangerate, taken when it was saved; App\Services\VatRegisterService::payments() reads the
     * same), so VAT Payable equals the VAT Report. The difference between the two rates is an
     * exchange difference. A payment saved before the rate was kept (NULL) uses today's rate.
     *
     * A payment / receipt with a party settles at its own rate too (App\Support\PaymentRate):
     * allocated to an invoice / bill (invoiceidpaid / billidpaid — the *vat columns settle the VAT
     * part and do not count) at the settled document's rate, falling back to the payment's rate
     * when the document is gone; unallocated at the payment's own rate. What the bank side's
     * today's rate leaves over is Exchange Difference: the unrealized part (today's rate against
     * the payment's) always, the realized part (the payment's rate against the document's) when
     * allocated — so a fully settled party clears to exactly 0, a gain a Credit, a loss a Debit.
     */
    private function currencyTransactions(): void
    {
        $rows = $this->split(
            branch_scope(
                DB::table('tbl_transaction_currency as tc')->leftJoin('tbl_scheme_details as sd', 'sd.id', '=', 'tc.schemedetailsidpaid')
                    ->leftJoin('tbl_invoice as inv', 'inv.id', '=', 'tc.invoiceidpaid')
                    ->leftJoin('tbl_bill as b', 'b.id', '=', 'tc.billidpaid')
                    ->where('tc.to_party', 0),
                'tc.branch',
                $this->branch
            ),
            'tc.date',
            [
                'pay' => '(case when tc.type = 1 then coalesce(tc.amount, 0) else 0 end)',
                // the post dated cheques of pay: the bank pays them on their cheque date (postDatedCheques())
                'postdated' => '(case when '.PostDatedCheque::paymentSql('tc').' then coalesce(tc.amount, 0) else 0 end)',
                'receive' => '(case when tc.type = 2 then coalesce(tc.amount, 0) else 0 end)',
                'receive_party' => '(case when tc.type = 2 and (tc.schemedetailsidpaid = 0 or sd.status = 1) then coalesce(tc.amount, 0) else 0 end)',
            ],
            [
                'bank' => 'tc.bank_account', 'party' => 'tc.party', 'currency' => 'tc.currency', 'payrate' => 'tc.exchangerate',
                // the rate of the invoice / bill the payment settles (NULL when unallocated or the
                // document is gone) — the invoice's wins where both columns are set
                'invoicerate' => 'inv.exchangerate', 'billrate' => 'b.exchangerate',
            ],
            ['Cash Book', 'Payment / Receipt', 'tc.id'],
        );

        foreach ($rows as $row) {
            $rate = $this->rate($row['currency']);
            $v = $row['v'];

            $this->post($this->accountKey($row['bank']), $v['receive'], 1, $rate);
            $paid = self::minus($v['pay'], $v['postdated']);
            $this->post($this->accountKey($row['bank']), $paid, -1, $rate);
            $this->foreign($row['bank'], self::minus($v['receive'], $paid));
            $this->postIfAny('pdc_issued', $v['postdated'], -1, $rate);

            if ((int) $row['party'] === 0) {
                $vatRate = PaymentRate::of($row['payrate'], $rate);
                $this->post('vat', $v['pay'], 1, $vatRate);
                $this->post('vat', $v['receive'], -1, $vatRate);
                $this->post('exchange_difference', $v['pay'], 1, $rate - $vatRate);
                $this->post('exchange_difference', $v['receive'], -1, $rate - $vatRate);

                continue;
            }

            $paymentRate = PaymentRate::of($row['payrate'], $rate);
            $documentRate = (float) ($row['invoicerate'] ?? 0) > 0 ? (float) $row['invoicerate']
                : ((float) ($row['billrate'] ?? 0) > 0 ? (float) $row['billrate'] : null);
            $partyRate = $documentRate ?? $paymentRate;

            $party = 'party:'.(int) $row['party'];
            $this->post($party, $v['pay'], 1, $partyRate);
            $this->post($party, $v['receive_party'], -1, $partyRate);
            $this->post('scheme_deposits', self::minus($v['receive'], $v['receive_party']), -1, $rate);

            // the balancing figure: the unrealized part (today against the payment's own rate) on
            // every payment, and when allocated the realized part (the payment's rate against the
            // settled document's); both zero for a NULL legacy payment, which keeps today's rate
            $this->post('exchange_difference', $v['pay'], 1, $rate - $paymentRate);
            $this->post('exchange_difference', $v['receive_party'], -1, $rate - $paymentRate);
            if ($documentRate !== null) {
                $this->post('exchange_difference', $v['pay'], 1, $paymentRate - $documentRate);
                $this->post('exchange_difference', $v['receive_party'], -1, $paymentRate - $documentRate);
            }
        }

        $cleared = $this->split(
            branch_scope(DB::table('tbl_transaction_currency as tc')->whereRaw(PostDatedCheque::paymentSql('tc')), 'tc.branch', $this->branch),
            'tc.chequedate',
            ['amount' => 'coalesce(tc.amount, 0)'],
            ['bank' => 'tc.bank_account', 'currency' => 'tc.currency'],
            ['Cash Book', 'Post Dated Payment', 'tc.id'],
        );
        foreach ($cleared as $row) {
            $this->clearPostDated($row['bank'], $row['v']['amount'], $row['v']['amount'], $this->rate($row['currency']));
        }

        $this->p2pCurrencyTransactions();
    }

    /**
     * The cheque date of a post dated cheque (App\Support\PostDatedCheque): what was owed since the document's date
     * now leaves the bank, at the rate it was owed at.
     *
     * @param  array{0: float, 1: float}  $amount  at $rate, in the base currency
     * @param  array{0: float, 1: float}  $raw  in the bank's own currency
     */
    private function clearPostDated(mixed $bank, array $amount, array $raw, float $rate = 1): void
    {
        $this->post('pdc_issued', $amount, 1, $rate);
        $this->post($this->accountKey($bank), $amount, -1, $rate);
        $this->foreign($bank, $raw, -1);
    }

    /** post(), without a zero line in the report when there is nothing to post. */
    private function postIfAny(string $key, array $amount, float $sign = 1, float $rate = 1): void
    {
        if ($amount[0] != 0.0 || $amount[1] != 0.0) {
            $this->post($key, $amount, $sign, $rate);
        }
    }

    /**
     * P2P currency transactions (App\Support\CurrencyTransactionKind): the From party gives money to
     * the To party on the company's behalf, no bank or cash account. Stored as type 2: the From party
     * (`party`) is credited `amount` at its own rate (tbl_transaction_currency.exchangerate, today's
     * rate of its currency when the row has none), the To party (`to_party`) debited `to_amount` at
     * the To party's currency's rate; what the two differ in the base currency is an
     * exchange difference, as a cross-currency bank transfer. A type 1 row (none are saved today) is
     * the mirror.
     */
    private function p2pCurrencyTransactions(): void
    {
        $rows = $this->split(
            branch_scope(
                DB::table('tbl_transaction_currency as tc')->leftJoin('tbl_party as tp', 'tp.id', '=', 'tc.to_party')
                    ->where('tc.to_party', '<>', 0),
                'tc.branch',
                $this->branch
            ),
            'tc.date',
            [
                'amount' => 'coalesce(tc.amount, 0)',
                'to_amount' => 'coalesce(tc.to_amount, tc.amount, 0)',
            ],
            ['type' => 'tc.type', 'party' => 'tc.party', 'to_party' => 'tc.to_party', 'currency' => 'tc.currency', 'to_currency' => 'tp.currency', 'payrate' => 'tc.exchangerate'],
            ['Cash Book', 'P2P Payment', 'tc.id'],
        );

        foreach ($rows as $row) {
            $sign = (int) $row['type'] === 1 ? -1 : 1;
            $from = self::scale($row['v']['amount'], PaymentRate::of($row['payrate'], $this->rate($row['currency'])));
            $to = self::scale($row['v']['to_amount'], $this->rate($row['to_currency'] ?: 1));

            $this->post('party:'.(int) $row['party'], $from, -$sign);
            $this->post('party:'.(int) $row['to_party'], $to, $sign);
            $this->post('exchange_difference', self::minus($from, $to), $sign);
        }
    }

    /**
     * Cheques / expenses. tbl_expense names its two columns the opposite way round to what they
     * hold: `expense_account` is the BANK the cheque is drawn on, `bank_account` the expense
     * account charged (see TradingProfitService::accountMovement()).
     *
     * A cheque is paid from that bank, a post dated one on its cheque date (App\Support\PostDatedCheque); one paid from
     * a party (App\Support\ChequePayment) has no bank and is owed to that party instead, as a bill is (accounts
     * payable). A line charges its account, or the party in `line_party`.
     */
    private function expenses(): void
    {
        $lines = fn () => branch_scope(DB::table('tbl_expense as e')->leftJoin('tbl_expense_main as m', 'm.id', '=', 'e.expense_id'), 'm.branch', $this->branch);
        $exprs = [
            'total' => 'coalesce(e.total, 0) * coalesce(e.exchangerate, 1)',
            // FTA plan R1.2: VAT marked "not recoverable" is a cost — it stays on the expense account
            'vat' => 'case when coalesce(e.vat_recoverable, 1) = 0 then 0 else coalesce(e.vat, 0) end * coalesce(e.exchangerate, 1)',
            // the same two in the cheque's own currency (revalue())
            'raw_total' => 'coalesce(e.total, 0)',
            'raw_vat' => 'case when coalesce(e.vat_recoverable, 1) = 0 then 0 else coalesce(e.vat, 0) end',
        ];

        $charged = fn (array $row): string => (int) $row['line_party'] > 0 ? $this->sideKey($row['line_party'], 1) : $this->accountKey($row['account']);

        $postdated = PostDatedCheque::expenseSql('e');
        $paid = $this->split(
            $lines()->whereRaw('not '.ChequePayment::fromPartySql('e')),
            'e.date',
            $exprs + [
                'postdated' => "case when {$postdated} then coalesce(e.total, 0) * coalesce(e.exchangerate, 1) else 0 end",
                'raw_postdated' => "case when {$postdated} then coalesce(e.total, 0) else 0 end",
            ],
            ['bank' => 'e.expense_account', 'account' => 'e.bank_account', 'line_party' => 'e.line_party'],
            ['Cash Disbursement', 'Cheque', 'e.expense_id'],
        );

        foreach ($paid as $row) {
            $this->post($this->accountKey($row['bank']), self::minus($row['v']['total'], $row['v']['postdated']), -1);
            $this->postIfAny('pdc_issued', $row['v']['postdated'], -1);
            $this->post($charged($row), self::minus($row['v']['total'], $row['v']['vat']));
            $this->post('vat', $row['v']['vat']);
            $this->foreign($row['bank'], self::minus($row['v']['raw_total'], $row['v']['raw_postdated']), -1);
            $this->foreign($row['account'], self::minus($row['v']['raw_total'], $row['v']['raw_vat']));
        }

        $cleared = $this->split(
            $lines()->whereRaw($postdated),
            'e.chequedate',
            ['total' => $exprs['total'], 'raw_total' => $exprs['raw_total']],
            ['bank' => 'e.expense_account'],
            ['Cash Disbursement', 'Post Dated Cheque', 'e.expense_id'],
        );
        foreach ($cleared as $row) {
            $this->clearPostDated($row['bank'], $row['v']['total'], $row['v']['raw_total']);
        }

        $credited = $this->split(
            $lines()->whereRaw(ChequePayment::fromPartySql('e')),
            'e.date',
            $exprs,
            ['party' => 'e.party', 'account' => 'e.bank_account', 'line_party' => 'e.line_party'],
            ['AP', 'Cheque', 'e.expense_id'],
        );

        foreach ($credited as $row) {
            $this->post($this->sideKey($row['party'], 1), $row['v']['total'], -1);
            $this->post($charged($row), self::minus($row['v']['total'], $row['v']['vat']));
            $this->post('vat', $row['v']['vat']);
            $this->foreign($row['account'], self::minus($row['v']['raw_total'], $row['v']['raw_vat']));
        }
    }

    /**
     * Income Debit / Credit documents (App\Support\IncomeDocument, tbl_income_main + its lines tbl_income),
     * at the document's own exchangerate. Debit party: the party owes the total, as on a sales invoice
     * (source AR); Credit party: income given back, the party is owed it, as on a sales return (AR - Cancel).
     * Each line takes its subtotal to its income account and its VAT to VAT Payable; the party takes
     * subtotal + VAT of the same lines, so the document always balances. Branch: tbl_income_main.branch.
     */
    private function incomes(): void
    {
        $documents = [
            IncomeDocument::DEBIT_PARTY => ['AR', 'Income'],
            IncomeDocument::CREDIT_PARTY => ['AR - Cancel', 'Income'],
        ];

        foreach ($documents as $direction => $source) {
            $lines = branch_scope(DB::table('tbl_income as l')->join('tbl_income_main as m', 'm.id', '=', 'l.income_id'), 'm.branch', $this->branch);
            // a stored direction other than Credit party is a Debit party one (IncomeDocument::direction())
            $direction === IncomeDocument::CREDIT_PARTY
                ? $lines->where('m.direction', IncomeDocument::CREDIT_PARTY)
                : $lines->where('m.direction', '<>', IncomeDocument::CREDIT_PARTY);

            $rows = $this->split(
                $lines,
                'm.date',
                [
                    'total' => '(coalesce(l.subtotal, 0) + coalesce(l.vat, 0)) * coalesce(m.exchangerate, 1)',
                    'vat' => 'coalesce(l.vat, 0) * coalesce(m.exchangerate, 1)',
                    // the income in the document's own currency (revalue())
                    'raw_subtotal' => 'coalesce(l.subtotal, 0)',
                ],
                ['party' => 'm.party', 'account' => 'l.account'],
                [$source[0], $source[1], 'm.id'],
            );

            // +1: the party is debited (Debit party), -1: credited (Credit party)
            $sign = IncomeDocument::partySign($direction);
            foreach ($rows as $row) {
                $this->post($this->sideKey($row['party'], 1), $row['v']['total'], $sign);
                $this->post($this->accountKey($row['account']), self::minus($row['v']['total'], $row['v']['vat']), -$sign);
                $this->post('vat', $row['v']['vat'], -$sign);
                $this->foreign($row['account'], $row['v']['raw_subtotal'], -$sign);
            }
        }
    }

    /**
     * Bank transfers: `amount` leaves the from-account, `to_amount` reaches the to-account.
     *
     * A transfer to / from the base currency keeps its own rate (exchangerate, stored when it was
     * saved; to_amount = amount × exchangerate): both legs post the base side's amount, the true
     * home value (the General Ledger shows what the foreign money cost). A transfer between two
     * foreign currencies, or one saved before the rate was kept (0), converts both legs at today's
     * rate as before, the gap Exchange Difference. Either way the foreign account is then brought to
     * today's value by revalue(), the gain or loss on the currency held a "Currency Revaluation" line.
     */
    private function bankTransfers(): void
    {
        $rows = $this->split(
            branch_scope(DB::table('tbl_bank_transfer'), 'branch', $this->branch),
            'date',
            [
                'out' => 'coalesce(amount, 0)',
                'in' => 'coalesce(to_amount, 0)',
            ],
            ['from_account' => 'from_bank_account', 'to_account' => 'to_bank_account', 'stored_rate' => 'exchangerate'],
            ['Bank Transfer', 'Bank Transfer', 'id'],
        );

        foreach ($rows as $row) {
            $this->foreign($row['from_account'], $row['v']['out'], -1);
            $this->foreign($row['to_account'], $row['v']['in']);

            $fromBase = PaymentRate::isBase($this->accounts()[(int) $row['from_account']]->currency ?? 1);
            $toBase = PaymentRate::isBase($this->accounts()[(int) $row['to_account']]->currency ?? 1);

            if ((float) $row['stored_rate'] > 0 && $fromBase !== $toBase) {
                // exactly one side is the base currency: its amount is the home value of both legs
                $home = $fromBase ? $row['v']['out'] : $row['v']['in'];
                $this->post($this->accountKey($row['from_account']), $home, -1);
                $this->post($this->accountKey($row['to_account']), $home);

                continue;
            }

            $out = self::scale($row['v']['out'], $this->accountRate($row['from_account']));
            $in = self::scale($row['v']['in'], $this->accountRate($row['to_account']));

            $this->post($this->accountKey($row['from_account']), $out, -1);
            $this->post($this->accountKey($row['to_account']), $in);
            $this->post('exchange_difference', self::minus($out, $in));
        }
    }

    /** Journals: the from side is credited, the to side debited, each an account or a party. */
    private function journals(): void
    {
        $rows = $this->split(
            branch_scope(DB::table('tbl_journal'), 'branch', $this->branch),
            'date',
            ['amount' => 'coalesce(amount, 0) * coalesce(exchangerate, 1)', 'raw' => 'coalesce(amount, 0)'],
            ['from_id' => 'from_account', 'from_party' => 'from_party', 'to_id' => 'to_account', 'to_party' => 'to_party'],
            ['General Journal', 'Journal', 'id'],
        );

        foreach ($rows as $row) {
            $this->post($this->sideKey($row['from_id'], $row['from_party']), $row['v']['amount'], -1);
            $this->post($this->sideKey($row['to_id'], $row['to_party']), $row['v']['amount']);
            if ((int) $row['from_party'] !== 1) {
                $this->foreign($row['from_id'], $row['v']['raw'], -1);
            }
            if ((int) $row['to_party'] !== 1) {
                $this->foreign($row['to_id'], $row['v']['raw']);
            }
        }
    }

    /** Loans paid out of a bank account, and their repayments (type 2 is the interest). */
    private function loans(): void
    {
        $loans = $this->split(
            branch_scope(DB::table('tbl_loan as l')->leftJoin('tbl_account as a', 'a.id', '=', 'l.bank'), 'a.branch', $this->branch),
            'l.date',
            ['amount' => 'coalesce(l.amount, 0)'],
            ['bank' => 'l.bank'],
            ['Loan', 'Loan', 'l.id'],
        );

        foreach ($loans as $row) {
            $amount = self::scale($row['v']['amount'], $this->accountRate($row['bank']));
            $this->post($this->accountKey($row['bank']), $amount, -1);
            $this->post('loans', $amount);
            $this->foreign($row['bank'], $row['v']['amount'], -1);
        }

        $repayments = $this->split(
            branch_scope(DB::table('tbl_loan_repayment as r')->leftJoin('tbl_account as a', 'a.id', '=', 'r.bank'), 'a.branch', $this->branch),
            'r.date',
            [
                'principal' => '(case when r.type = 2 then 0 else coalesce(r.amount, 0) end)',
                'interest' => '(case when r.type = 2 then coalesce(r.amount, 0) else 0 end)',
            ],
            ['bank' => 'r.bank'],
            ['Loan', 'Loan Repayment', 'r.id'],
        );

        foreach ($repayments as $row) {
            $rate = $this->accountRate($row['bank']);
            $this->post($this->accountKey($row['bank']), $row['v']['principal'], 1, $rate);
            $this->post('loans', $row['v']['principal'], -1, $rate);
            $this->post($this->accountKey($row['bank']), $row['v']['interest'], 1, $rate);
            $this->post('loan_interest', $row['v']['interest'], -1, $rate);
            $this->foreign($row['bank'], $row['v']['principal']);
            $this->foreign($row['bank'], $row['v']['interest']);
        }
    }

    /**
     * Opening balances of accounts and parties (the currency side only), against the shareholder
     * in their "From" or, with none, Opening Balance Equity. They carry no date, so they sit before
     * any period: with a From date an income / expense account's opening is part of Retained Earnings.
     */
    private function openings(): void
    {
        $bucket = fn (float $amount): array => $this->from === self::EPOCH ? [0.0, $amount] : [$amount, 0.0];
        $otherSide = fn (object $row): string => (int) $row->opening_from_party !== 0 ? 'party:'.(int) $row->opening_from_party : 'opening_equity';

        $accounts = branch_scope(DB::table('tbl_account'), 'branch', $this->branch)
            ->where('currency_opening_balance', '!=', 0)
            ->get(['id', 'currency', 'currency_opening_balance', 'opening_from_party']);

        foreach ($accounts as $account) {
            $this->context = $this->ledger ? ['type' => 'Opening', 'label' => 'Account Opening', 'id' => (int) $account->id, 'date' => null] : null;
            $amount = $bucket((float) $account->currency_opening_balance * $this->rate($account->currency));
            $this->post('account:'.(int) $account->id, $amount);
            $this->post($otherSide($account), $amount, -1);
            $this->foreign($account->id, $bucket((float) $account->currency_opening_balance));
        }

        $parties = branch_scope(DB::table('tbl_party'), 'branch', $this->branch)
            ->where('currency_opening_balance', '!=', 0)
            ->get(['id', 'currency', 'currency_opening_balance', 'currency_opening_creditdebit', 'opening_from_party']);

        foreach ($parties as $party) {
            $this->context = $this->ledger ? ['type' => 'Opening', 'label' => 'Party Opening', 'id' => (int) $party->id, 'date' => null] : null;
            // fetchpartbals(): creditdebit 0 is a credit opening
            $sign = (int) $party->currency_opening_creditdebit === 0 ? -1 : 1;
            $amount = $bucket($sign * (float) $party->currency_opening_balance * $this->rate($party->currency));
            $this->post('party:'.(int) $party->id, $amount);
            $this->post($otherSide($party), $amount, -1);
        }
        $this->context = null;
    }

    /**
     * A metal opening with a shareholder in its "From": the making of the stock against that
     * shareholder, exactly what fetchpartbals() credits (the weight stays on the metal reports).
     * A Fix opening (App\Support\OpeningPricing) also owes the shareholder its metal value, the stock
     * being a balance-sheet asset like the making: Dr Metal Stock / Cr the shareholder (an Unfix
     * opening's metal is owed in grams and stays on the metal reports). An opening without a
     * shareholder moves no party and has no money side here.
     */
    private function metalOpenings(): void
    {
        $rows = $this->split(
            branch_scope(
                DB::table('tbl_opening_details as d')
                    ->join('tbl_opening as o', 'o.id', '=', 'd.opening_id')
                    ->join('tbl_party as p', 'p.id', '=', 'o.from_party'),
                'o.branch',
                $this->branch
            ),
            'o.date',
            ['making' => 'coalesce(d.totalmaking, 0)', 'metal' => OpeningPricing::fixValueSql('o', 'd')],
            ['party' => 'o.from_party', 'currency' => 'p.currency'],
            ['Opening', 'Metal Opening', 'o.id'],
        );

        foreach ($rows as $row) {
            $rate = $this->rate($row['currency']);
            $this->post('party:'.(int) $row['party'], $row['v']['making'], -1, $rate);
            $this->post('stock_making', $row['v']['making'], 1, $rate);
            // a Fix opening: the metal is owed in money, at the same rate as the making (no line at all
            // while every opening is Unfix)
            if ($row['v']['metal'][0] != 0.0 || $row['v']['metal'][1] != 0.0) {
                $this->post('party:'.(int) $row['party'], $row['v']['metal'], -1, $rate);
                $this->post('stock_metal', $row['v']['metal'], 1, $rate);
            }
        }
    }

    /**
     * Currency revaluation (QuickBooks "home currency adjustment"): every balance-sheet account kept
     * in a foreign currency is shown at its balance in that currency × today's rate — the value the
     * Account Statement, Account Balances and the Balance Sheet give it. The sources post such an
     * account at different rates (a bank transfer and a cheque at their own stored rate, a payment and
     * a loan at today's), so what they leave on it in AED is set right here, the difference going to
     * Exchange Difference (unrealized gain: Credit, loss: Debit). An account whose currency money has
     * all gone is then 0 AED, never a remainder of old rates.
     *
     * Income / expense accounts and Shareholders are not revalued: they keep the rates they were posted at.
     * Both halves are revalued — at the From date and in the period — at today's rate, the only rate
     * the app keeps per currency.
     */
    private function revalue(): void
    {
        $accounts = $this->accounts();

        foreach ($this->foreign as $id => $foreign) {
            $account = $accounts[$id] ?? null;
            if ($account === null || PaymentRate::isBase($account->currency) || (int) $account->type === Account::SHAREHOLDERS) {
                continue;
            }
            [, $pnl] = self::ACCOUNT_TYPES[(int) $account->type] ?? [self::OTHER_ACCOUNT_ORDER, false];
            if ($pnl) {
                continue;
            }

            $booked = $this->lines['account:'.$id] ?? [0.0, 0.0];
            $difference = self::minus(self::scale($foreign, $this->rate($account->currency)), $booked);
            if (abs($difference[0]) < 0.0000001 && abs($difference[1]) < 0.0000001) {
                continue;
            }

            $this->context = $this->ledger ? ['type' => 'Revaluation', 'label' => 'Currency Revaluation', 'id' => $id, 'date' => $this->to] : null;
            $this->post('account:'.$id, $difference);
            $this->post('exchange_difference', $difference, -1);
        }
        $this->context = null;
    }

    /**
     * Keep what a source posts to an account in the account's own currency (revalue()); a party or a
     * missing account keeps nothing.
     *
     * @param  array{0: float, 1: float}  $amount
     */
    private function foreign(mixed $accountId, array $amount, float $sign = 1): void
    {
        $id = (int) $accountId;
        if ($id <= 0) {
            return;
        }
        $this->foreign[$id] ??= [0.0, 0.0];
        $this->foreign[$id][0] += $sign * $amount[0];
        $this->foreign[$id][1] += $sign * $amount[1];
    }

    // ------------------------------------------------------------------ rows

    /** @return array<int, array<string, mixed>> */
    private function rows(bool $partyDetail, bool $showZero, int $accuracy): array
    {
        $accounts = $this->accounts();
        $multiBranch = ($this->branch === null || $this->branch === '' || ! is_numeric($this->branch) || (int) $this->branch === 0)
            && DB::table('tbl_branch')->count() > 1;

        $lines = [];
        $retained = 0.0;

        $add = function (string $key, array $meta, float $amount) use (&$lines) {
            $lines[$key] ??= $meta + ['amount' => 0.0];
            $lines[$key]['amount'] += $amount;
        };

        // what is known even at zero, for "Show zero balances"
        if ($showZero) {
            foreach (self::SYSTEM as $key => $_) {
                $this->lines[$key] ??= [0.0, 0.0];
            }
            foreach (branch_scope(DB::table('tbl_account')->where('type', '<>', Account::SHAREHOLDERS), 'branch', $this->branch)->pluck('id') as $id) {
                $this->lines['account:'.(int) $id] ??= [0.0, 0.0];
            }
            foreach (branch_scope(DB::table('tbl_party')->whereIn('type', PartyType::partnerIds()), 'branch', $this->branch)->pluck('id') as $id) {
                $this->lines['party:'.(int) $id] ??= [0.0, 0.0];
            }
        }

        $parties = $this->parties(array_map(
            fn (string $key) => (int) substr($key, 6),
            array_filter(array_keys($this->lines), fn (string $key) => str_starts_with($key, 'party:')),
        ));
        $partners = array_flip(PartyType::partnerIds());
        $codes = $this->systemCodes();

        foreach ($this->lines as $key => [$before, $period]) {
            [$kind, $id] = array_pad(explode(':', $key, 2), 2, null);

            if ($kind === 'account') {
                $account = $accounts[(int) $id] ?? null;
                [$order, $pnl] = self::ACCOUNT_TYPES[(int) ($account->type ?? 0)] ?? [self::OTHER_ACCOUNT_ORDER, false];
                $note = array_filter([
                    $multiBranch && $account ? fetchbranchname($account->branch) : null,
                    $account && (int) $account->currency !== 1 ? fetchcurrencyabb($account->currency) : null,
                ]);
                $meta = [
                    // QuickBooks full name: a sub-account reads "Parent:Child"
                    'label' => $account ? Account::fullName($id) : 'Account #'.(int) $id.' (deleted)',
                    'code' => AccountCodes::normalize($account->code ?? null),
                    'note' => implode(' · ', $note),
                    'order' => $order,
                    'pnl' => $pnl,
                    'link' => ['account', (int) $id, $pnl],
                ];
            } elseif ($kind === 'party') {
                $party = $parties[(int) $id] ?? null;
                $partner = $party && isset($partners[(int) $party->type]);

                if ($partner && ! $partyDetail) {
                    // one line: the Shareholders account is the total of the partner parties
                    $key = 'shareholders';
                    $meta = [
                        'label' => Account::shareholdersLabel($this->branch),
                        'code' => $codes['shareholders'],
                        'note' => '',
                        'order' => self::PARTNERS_ORDER,
                        'pnl' => false,
                        'link' => ['shareholders', null, false],
                    ];
                } elseif ($partner || $partyDetail) {
                    $note = array_filter([
                        $partner ? null : PartyType::name($party->type ?? 0),
                        $multiBranch && $party ? fetchbranchname($party->branch) : null,
                        $party && (int) $party->currency !== 1 ? fetchcurrencyabb($party->currency) : null,
                    ]);
                    $meta = [
                        'label' => $party ? (string) $party->party_name : 'Party #'.(int) $id.' (deleted)',
                        'code' => null,
                        'note' => implode(' · ', $note),
                        'order' => $partner ? self::PARTNERS_ORDER : self::PARTIES_ORDER,
                        'pnl' => false,
                        'link' => ['party', (int) $id, false],
                    ];
                } else {
                    // one line per party type, the way QuickBooks has one Accounts Receivable
                    $type = (int) ($party->type ?? 0);
                    $key = 'parties:'.$type;
                    $meta = [
                        'label' => 'Parties — '.PartyType::name($type),
                        'code' => $codes['party:'.$type] ??= AccountCodes::party($type),
                        'note' => '',
                        'order' => self::PARTIES_ORDER,
                        'pnl' => false,
                        'link' => ['parties', $type, false],
                    ];
                }
            } else {
                [$label, $order, $pnl] = self::SYSTEM[$key];
                $meta = ['label' => $label, 'code' => $codes[$key] ?? null, 'note' => '', 'order' => $order, 'pnl' => $pnl, 'link' => [$key, null, $pnl]];
            }

            if ($meta['pnl']) {
                $retained += $before;
                $add($key, $meta, $period);
            } else {
                $add($key, $meta, $before + $period);
            }
        }

        if ($retained != 0.0 || $showZero) {
            [$label, $order] = self::SYSTEM['retained_earnings'];
            $add('retained_earnings', ['label' => $label, 'code' => $codes['retained_earnings'] ?? null, 'note' => '', 'order' => $order, 'pnl' => false, 'link' => ['retained_earnings', null, false]], $retained);
        }

        $rows = [];
        foreach ($lines as $key => $line) {
            $amount = $line['amount'];

            if (! $showZero && round($amount, $accuracy) == 0) {
                continue;
            }

            $row = [
                'key' => $key,
                'label' => $line['label'],
                'code' => $line['code'] ?? null,
                'note' => $line['note'],
                'order' => $line['order'],
                'pnl' => $line['pnl'],
                'link' => $line['link'],
                'debit' => $amount > 0 ? $amount : null,
                'credit' => $amount < 0 ? -$amount : null,
            ];
            // the metal as a dimension: "of which Gold / Silver …", not a line of its own
            if ($this->metals && in_array($key, self::METAL_LINES, true)) {
                $row['metals'] = $this->metalBreakdown($amount, $this->metalOthers[$key] ?? [], $line['pnl'], $accuracy);
            }
            $rows[] = $row;
        }

        usort($rows, fn (array $a, array $b) => [$a['order'], mb_strtolower($a['label'])] <=> [$b['order'], mb_strtolower($b['label'])]);

        return $rows;
    }

    // ------------------------------------------------------------------ helpers

    /**
     * sum() of every expression, split into what is dated before the From date and what falls
     * in the period, grouped by the given columns; nothing after the To date is read.
     *
     * In ledger mode (FTA plan F14) the rows are also split per document — $document = [source type,
     * document label, id column] — and while a row is handed out its postings are attributed to that
     * document (the totals do not change: the same sums, cut finer).
     *
     * @param  array<string, string>  $exprs  alias => SQL expression
     * @param  array<string, string>  $groups  alias => column
     * @param  array{0: string, 1: string, 2: string}|null  $document  [source type, label, id column]
     * @return iterable<int, array<string, mixed>> each row: the group aliases + 'v' => [alias => [before, period]]
     */
    private function split(Builder $query, string $date, array $exprs, array $groups, ?array $document = null): iterable
    {
        $select = [];
        $bindings = [];

        if ($this->ledger && $document !== null) {
            $groups += ['_id' => $document[2], '_date' => $date];
        }

        foreach ($groups as $alias => $column) {
            $select[] = $column.' as '.$alias;
        }
        foreach ($exprs as $alias => $expr) {
            $select[] = "coalesce(sum(case when {$date} < ? then {$expr} else 0 end), 0) as b_{$alias}";
            $select[] = "coalesce(sum(case when {$date} >= ? then {$expr} else 0 end), 0) as p_{$alias}";
            array_push($bindings, $this->from, $this->from);
        }

        $rows = $query->whereBetween($date, [self::EPOCH, $this->to])
            ->selectRaw(implode(', ', $select), $bindings)
            ->groupBy(array_values($groups))
            ->get();

        $out = [];
        foreach ($rows as $row) {
            $item = [];
            foreach ($groups as $alias => $_) {
                $item[$alias] = $row->{$alias};
            }
            foreach ($exprs as $alias => $_) {
                $item['v'][$alias] = [(float) $row->{'b_'.$alias}, (float) $row->{'p_'.$alias}];
            }
            $out[] = $item;
        }

        return $this->ledger && $document !== null ? $this->attributed($out, $document) : $out;
    }

    /**
     * Ledger mode: hand the rows out one by one, each document the context of the postings made
     * while it is out.
     *
     * @param  array<int, array<string, mixed>>  $rows
     * @param  array{0: string, 1: string, 2: string}  $document
     */
    private function attributed(array $rows, array $document): \Generator
    {
        foreach ($rows as $row) {
            $this->context = ['type' => $document[0], 'label' => $document[1], 'id' => (int) $row['_id'], 'date' => $row['_date'] !== null ? substr((string) $row['_date'], 0, 10) : null];
            yield $row;
        }
        $this->context = null;
    }

    /**
     * @param  array{0: float, 1: float}  $amount
     * @param  array<int, array{0: float, 1: float}>|null  $metals  ledger mode, a metal line: the document's
     *                                                              non-gold parts of $amount (unsigned), Gold the rest
     */
    private function post(string $key, array $amount, float $sign = 1, float $rate = 1, ?array $metals = null): void
    {
        $this->lines[$key] ??= [0.0, 0.0];
        $this->lines[$key][0] += $sign * $rate * $amount[0];
        $this->lines[$key][1] += $sign * $rate * $amount[1];

        // ledger mode: the period's part of the posting, as a line of its document
        $period = $sign * $rate * $amount[1];
        if ($this->ledger && $this->context !== null && abs($period) >= 0.0000001) {
            $posting = $this->context + ['key' => $key, 'amount' => $period];
            if ($metals !== null) {
                $parts = [];
                foreach ($metals as $metal => [, $part]) {
                    $parts[$metal] = $sign * $rate * $part;
                }
                $posting['metals'] = [Metal::GOLD => $period - array_sum($parts)] + $parts;
            }
            $this->postings[] = $posting;
        }
    }

    /**
     * The metal breakdown (build() / ledger() $metals): the value of every Fix document's lines whose
     * item is of a metal other than Gold — line subtotal − line making − line stones (− line purity
     * difference on a purchase), at the document's rate, the same split as the header's gold — per
     * document and per account.
     * Gold is what is left of the account (or the line), so it also takes the header-only money (a
     * header discount, lines without an item) as App\Services\TradeReportMetal does, and the parts
     * always add up to the account exactly.
     */
    private function metalShares(): void
    {
        $others = array_values(array_diff(array_map('intval', array_keys(Metal::all())), [Metal::GOLD]));
        if ($others === []) {
            return;
        }

        foreach (self::DOCUMENTS as $table => [$type, $sign, $goldLine]) {
            [$details, $header] = self::DETAILS[$table];
            $value = (PurityDifference::on($table) ? PurityDifference::lineMetalSql('d') : Stones::lineMetalSql('d')).' * coalesce(h.exchangerate, 1)';

            $rows = branch_scope(
                DB::table($table.' as h')
                    ->join($details.' as d', 'd.'.$header, '=', 'h.id')
                    ->join('tbl_item as i', 'i.id', '=', 'd.item_id'),
                'h.branch',
                $this->branch
            )
                ->where('h.'.$type, 2)
                ->whereIn('i.metal_type_id', $others)
                ->whereBetween('h.date', [self::EPOCH, $this->to])
                ->groupBy('h.id', 'i.metal_type_id')
                ->selectRaw(
                    "h.id as doc, i.metal_type_id as metal, coalesce(sum(case when h.date < ? then {$value} else 0 end), 0) as b, coalesce(sum(case when h.date >= ? then {$value} else 0 end), 0) as p",
                    [$this->from, $this->from]
                )
                ->get();

            foreach ($rows as $row) {
                $metal = (int) $row->metal;
                $part = [(float) $row->b, (float) $row->p];
                $this->docMetals[$table][(int) $row->doc][$metal] = $part;
                $this->metalOthers[$goldLine][$metal] ??= [0.0, 0.0];
                $this->metalOthers[$goldLine][$metal][0] += -$sign * $part[0];
                $this->metalOthers[$goldLine][$metal][1] += -$sign * $part[1];
            }
        }
    }

    /**
     * "of which Gold / Silver …" of a metal account's balance $amount (debit +, credit −): Gold first,
     * then the other metals by name, each with its Debit / Credit; the zero ones are left out.
     *
     * @param  array<int, array{0: float, 1: float}>  $others  non-gold metal id => [before, period]
     * @return list<array{metal: int, label: string, debit: ?float, credit: ?float}>
     */
    private function metalBreakdown(float $amount, array $others, bool $pnl, int $accuracy): array
    {
        $parts = [];
        foreach ($others as $metal => [$before, $period]) {
            $parts[$metal] = $pnl ? $period : $before + $period;
        }
        $parts = [Metal::GOLD => $amount - array_sum($parts)] + $parts;

        $out = [];
        foreach (array_keys(Metal::all()) as $metal) {
            $part = $parts[(int) $metal] ?? 0.0;
            if (round($part, $accuracy) == 0) {
                continue;
            }
            $out[] = [
                'metal' => (int) $metal,
                'label' => (string) Metal::all()[$metal]->name,
                'debit' => $part > 0 ? $part : null,
                'credit' => $part < 0 ? -$part : null,
            ];
        }

        return $out;
    }

    /**
     * A ledger line's metal parts by metal name, in the line's direction ($direction −1 for a credit
     * line, so a credit of 700 Gold + 300 Silver reads Gold 700, Silver 300). Zero parts are left out.
     *
     * @param  array<int, float>  $parts  metal id => signed part
     * @return array<string, float>
     */
    private function metalNames(array $parts, int $direction): array
    {
        $out = [];
        foreach (Metal::all() as $metal => $row) {
            $part = ($parts[(int) $metal] ?? 0.0) * $direction;
            if (abs($part) >= 0.0000001) {
                $out[(string) $row->name] = $part;
            }
        }

        return $out;
    }

    /** @return array{0: float, 1: float} */
    private static function minus(array $a, array $b): array
    {
        return [$a[0] - $b[0], $a[1] - $b[1]];
    }

    /** @return array{0: float, 1: float} */
    private static function scale(array $a, float $rate): array
    {
        return [$a[0] * $rate, $a[1] * $rate];
    }

    /** An account id, or the suspense line when the document has none. */
    private function accountKey(mixed $id): string
    {
        return (int) $id > 0 ? 'account:'.(int) $id : 'suspense';
    }

    /** One side of a journal: a party when its *_party flag is 1, an account otherwise. */
    private function sideKey(mixed $id, mixed $isParty): string
    {
        if ((int) $id <= 0) {
            return 'suspense';
        }

        return (int) $isParty === 1 ? 'party:'.(int) $id : 'account:'.(int) $id;
    }

    /** @return array<int, object> every account by id (a document may post to another branch's) */
    private function accounts(): array
    {
        return $this->accounts ??= DB::table('tbl_account')->get(['id', 'code', 'name', 'type', 'currency', 'branch'])->keyBy('id')->all();
    }

    /** @return array<string, string> system key ('vat', 'shareholders', 'party:<type>' …) => its number (AccountCodes) */
    private function systemCodes(): array
    {
        return array_map(fn (array $row) => $row['code'], AccountCodes::systemAccounts());
    }

    /**
     * @param  array<int>  $ids
     * @return array<int, object>
     */
    private function parties(array $ids): array
    {
        $parties = [];
        foreach (array_chunk($ids, 1000) as $chunk) {
            foreach (DB::table('tbl_party')->whereIn('id', $chunk)->get(['id', 'party_name', 'type', 'currency', 'branch']) as $party) {
                $parties[(int) $party->id] = $party;
            }
        }

        return $parties;
    }

    /** Today's rate of a currency; 1 for an unknown one, so its amount is shown rather than lost. */
    private function rate(mixed $currency): float
    {
        $this->rates ??= DB::table('tbl_currency')->pluck('exchange_rate', 'id')->map(fn ($r) => (float) $r)->all();

        return $this->rates[(int) $currency] ?? 1.0;
    }

    private function accountRate(mixed $accountId): float
    {
        return $this->rate($this->accounts()[(int) $accountId]->currency ?? 1);
    }

    private function branchLabel(): string
    {
        $branch = $this->branch;

        if ($branch === null || $branch === '' || ! is_numeric($branch) || (int) $branch === 0) {
            return 'All branches';
        }

        return (string) fetchbranchname((int) $branch);
    }
}

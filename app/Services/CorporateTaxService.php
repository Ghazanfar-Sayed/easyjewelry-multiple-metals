<?php

namespace App\Services;

use App\Exceptions\ClosedPeriodException;
use App\Filament\Pages\Reports\CorporateTax;
use App\Filament\Resources\Expenses\ExpenseResource;
use App\Support\ClosingDate;
use Filament\Actions\Action;
use Filament\Notifications\Notification;
use Illuminate\Support\Facades\DB;
use RuntimeException;

/**
 * UAE Corporate Tax (Federal Decree-Law 47 of 2022) — the computation of one tax year, company-wide
 * (every branch), shared by the classic page /corporatetax and the panel's Corporate Tax page:
 *
 *   Revenue                       the income lines of the Trial Balance for the period (sales metal,
 *                                 every metal, + making − sales returns, metal fixing sell, loan interest, and the
 *                                 Sales Income / Other Income accounts, types 3 and 4)
 *   Net profit per accounts       TradingProfitService::summary()['net_profit'], all branches
 *   + CT expense add-back         the net debit to "Corporate Tax Expense" in the period: corporate tax
 *                                 is not deductible, so posting the provision never changes the figure
 *   + add-backs  − deductions     hand-entered lines (non-deductible entertainment, fines, exempt income …)
 *   − loss relief                 min(losses brought forward, 75% of the taxable income before losses)
 *   = Taxable income
 *   CT due                        9% of what is above the 0% band of AED 375,000
 *
 * Small Business Relief: revenue at or below AED 3,000,000 in a tax period ending on or before
 * 31/12/2026 may be elected, and then the taxable income is nil.
 *
 * The tax year is the year the period ENDS in; it starts in Settings > General "Corporate Tax year
 * starts in" (tbl_config.ct_year_start_month). One tbl_corporate_tax row per year holds the
 * adjustments (draft) and, once posted, the figures of the provision journal
 * (Dr Corporate Tax Expense, Cr Corporate Tax Payable, dated the last day of the period).
 */
class CorporateTaxService
{
    public const RATE = 0.09;

    public const ZERO_BAND = 375000.0;

    public const LOSS_CAP = 0.75;

    public const SBR_REVENUE_LIMIT = 3000000.0;

    /** Small Business Relief is available for tax periods ending on or before this day. */
    public const SBR_LAST_PERIOD_END = '2026-12-31';

    public const SBR_NOT_AVAILABLE = 'SBR not available for this period';

    public const EXPENSE_ACCOUNT = 'Corporate Tax Expense';

    public const PAYABLE_ACCOUNT = 'Corporate Tax Payable';

    /** tbl_account.type of the two accounts (accounttypename(): 2 Expense, 5 Liability). */
    public const EXPENSE_TYPE = 2;

    public const PAYABLE_TYPE = 5;

    /** The Trial Balance lines no account holds that are revenue (credit = revenue, debit reduces it). */
    private const REVENUE_LINES = ['sales_gold', 'sales_making', 'sales_stone', 'sales_return_gold', 'sales_return_making', 'fixing_sell', 'loan_interest'];

    /** tbl_account.type of the income accounts: Sales Income, Other Income. */
    private const INCOME_TYPES = [3, 4];

    /** @var array<string, array{revenue: float, profit: float, ct_expense: float, revenue_metals: array<string, float>}> ledger figures per period, for the request */
    private array $ledger = [];

    /** @return array<int, string> 1 => January … 12 => December */
    public static function monthOptions(): array
    {
        $months = [];
        foreach (range(1, 12) as $m) {
            $months[$m] = date('F', mktime(0, 0, 0, $m, 1, 2024));
        }

        return $months;
    }

    public function startMonth(): int
    {
        return min(12, max(1, (int) (cfg('ct_year_start_month') ?: 1)));
    }

    /**
     * The tax period of a year (the year it ends in): 1 Jan – 31 Dec with a January start, otherwise
     * from the start month of $year − 1 to the day before that month in $year.
     *
     * @return array{0: string, 1: string} [from, to] (Y-m-d)
     */
    public function period(int $year, ?int $startMonth = null): array
    {
        $month = min(12, max(1, $startMonth ?? $this->startMonth()));
        if ($month === 1) {
            return [sprintf('%04d-01-01', $year), sprintf('%04d-12-31', $year)];
        }
        $from = sprintf('%04d-%02d-01', $year - 1, $month);

        return [$from, date('Y-m-d', strtotime(sprintf('%04d-%02d-01', $year, $month).' -1 day'))];
    }

    /** The tax year today's date falls in. */
    public function currentYear(): int
    {
        $year = (int) date('Y');

        return date('Y-m-d') > $this->period($year)[1] ? $year + 1 : $year;
    }

    /** A tax year asked for (?year=) when it is plausible, else the current one. */
    public function yearOrCurrent(int $year): int
    {
        return $year >= 2023 && $year <= 2100 ? $year : $this->currentYear();
    }

    /**
     * The view data of the printed computation (pages.corporatetaxprint: Classic /corporatetaxprint,
     * panel /admin/print/corporate-tax).
     *
     * @return array{year: int, saved: ?object, ct: array}
     */
    public function printData(int $year): array
    {
        $year = $this->yearOrCurrent($year);

        return ['year' => $year, 'saved' => $this->find($year), 'ct' => $this->compute($year)];
    }

    public function find(int $year): ?object
    {
        return DB::table('tbl_corporate_tax')->where('year', $year)->first();
    }

    /**
     * The saved adjustments of a year (empty ones when nothing is saved).
     *
     * @return array{addbacks: list<array{description: string, amount: float}>, deductions: list<array{description: string, amount: float}>, losses_bf: float, sbr_elected: bool}
     */
    public function adjustments(int $year): array
    {
        $row = $this->find($year);

        return self::normalizeAdjustments([
            'addbacks' => $row ? (json_decode((string) $row->addbacks, true) ?: []) : [],
            'deductions' => $row ? (json_decode((string) $row->deductions, true) ?: []) : [],
            'losses_bf' => $row->losses_bf ?? 0,
            'sbr_elected' => (bool) ($row->sbr_elected ?? false),
        ]);
    }

    /** Clean adjustments from a form: lines without a description and an amount are dropped. */
    public static function normalizeAdjustments(array $input): array
    {
        $lines = function (mixed $lines): array {
            $out = [];
            foreach ((array) $lines as $line) {
                $description = trim((string) ($line['description'] ?? ''));
                $amount = round(self::number($line['amount'] ?? 0), 2);
                if ($description === '' && $amount == 0.0) {
                    continue;
                }
                $out[] = ['description' => mb_substr($description, 0, 200), 'amount' => $amount];
            }

            return $out;
        };

        return [
            'addbacks' => $lines($input['addbacks'] ?? []),
            'deductions' => $lines($input['deductions'] ?? []),
            'losses_bf' => max(0.0, round(self::number($input['losses_bf'] ?? 0), 2)),
            'sbr_elected' => filter_var($input['sbr_elected'] ?? false, FILTER_VALIDATE_BOOLEAN),
        ];
    }

    /**
     * The computation of a year: the ledger figures of its period with the given adjustments (default:
     * the saved ones). Every line the page, the print view and the save use.
     */
    public function compute(int $year, ?array $adjustments = null): array
    {
        [$from, $to] = $this->period($year);
        $ledger = $this->ledgerFigures($from, $to);
        $adjustments = $adjustments === null ? $this->adjustments($year) : self::normalizeAdjustments($adjustments);

        return self::calculate([
            'year' => $year,
            'period_from' => $from,
            'period_to' => $to,
            'revenue' => $ledger['revenue'],
            'accounting_profit' => $ledger['profit'],
            'ct_expense_addback' => $ledger['ct_expense'],
        ] + $adjustments) + ['revenue_metals' => $ledger['revenue_metals'] ?? []];
    }

    /**
     * The maths, without the database.
     *
     * @param  array{year?: int, period_from?: string, period_to: string, revenue: float, accounting_profit: float, ct_expense_addback?: float, addbacks?: array, deductions?: array, losses_bf?: float, sbr_elected?: bool}  $in
     */
    public static function calculate(array $in): array
    {
        $adjust = self::normalizeAdjustments($in);
        $revenue = round((float) ($in['revenue'] ?? 0), 2);
        $profit = round((float) ($in['accounting_profit'] ?? 0), 2);
        $ctAddback = round((float) ($in['ct_expense_addback'] ?? 0), 2);
        $addbacksTotal = round(array_sum(array_column($adjust['addbacks'], 'amount')), 2);
        $deductionsTotal = round(array_sum(array_column($adjust['deductions'], 'amount')), 2);
        $periodTo = (string) ($in['period_to'] ?? '');

        $beforeLosses = round($profit + $ctAddback + $addbacksTotal - $deductionsTotal, 2);

        // Small Business Relief (Ministerial Decision 73 of 2023)
        $sbrAvailable = $periodTo !== '' && $periodTo <= self::SBR_LAST_PERIOD_END;
        $sbrEligible = $sbrAvailable && $revenue <= self::SBR_REVENUE_LIMIT;
        $sbrApplied = $sbrEligible && $adjust['sbr_elected'];
        $sbrReason = match (true) {
            ! $sbrAvailable => self::SBR_NOT_AVAILABLE.': Small Business Relief only applies to tax periods ending on or before 31/12/2026.',
            ! $sbrEligible => 'Revenue of AED '.number_format($revenue, 2).' is above the AED 3,000,000 limit: Small Business Relief cannot be elected.',
            $sbrApplied => 'Small Business Relief elected: the taxable income is treated as nil. Losses of the period cannot be carried forward.',
            default => 'Revenue is within the AED 3,000,000 limit: the company may elect Small Business Relief.',
        };

        $lossRelief = $sbrApplied ? 0.0 : round(min($adjust['losses_bf'], self::LOSS_CAP * max(0.0, $beforeLosses)), 2);
        $taxable = $sbrApplied ? 0.0 : round($beforeLosses - $lossRelief, 2);
        $ctDue = $sbrApplied ? 0.0 : round(self::RATE * max(0.0, $taxable - self::ZERO_BAND), 2);
        $lossesCf = $sbrApplied ? $adjust['losses_bf'] : round($adjust['losses_bf'] - $lossRelief + max(0.0, -$beforeLosses), 2);

        return [
            'year' => $in['year'] ?? (int) substr($periodTo, 0, 4),
            'period_from' => $in['period_from'] ?? null,
            'period_to' => $periodTo,
            'revenue' => $revenue,
            'accounting_profit' => $profit,
            'ct_expense_addback' => $ctAddback,
            'addbacks' => $adjust['addbacks'],
            'addbacks_total' => $addbacksTotal,
            'deductions' => $adjust['deductions'],
            'deductions_total' => $deductionsTotal,
            'taxable_before_losses' => $beforeLosses,
            'losses_bf' => $adjust['losses_bf'],
            'loss_relief' => $lossRelief,
            'losses_cf' => $lossesCf,
            'taxable_income' => $taxable,
            'zero_band' => self::ZERO_BAND,
            'taxable_above_band' => $sbrApplied ? 0.0 : round(max(0.0, $taxable - self::ZERO_BAND), 2),
            'rate' => self::RATE,
            'ct_due' => $ctDue,
            'sbr_limit' => self::SBR_REVENUE_LIMIT,
            'sbr_available_for_period' => $sbrAvailable,
            'sbr_eligible' => $sbrEligible,
            'sbr_elected' => $adjust['sbr_elected'],
            'sbr_applied' => $sbrApplied,
            'sbr_reason' => $sbrReason,
        ];
    }

    /**
     * Revenue, net profit and the Corporate Tax Expense debit of a period, all branches.
     *
     * 'revenue_metals' (metal types): the metal sales less metal sales returns of the revenue, by metal
     * name — empty unless more than one metal actually has metal revenue in the period. A breakdown
     * only: revenue counts every metal.
     *
     * @return array{revenue: float, profit: float, ct_expense: float, revenue_metals: array<string, float>}
     */
    public function ledgerFigures(string $from, string $to): array
    {
        $key = $from.'|'.$to;
        if (isset($this->ledger[$key])) {
            return $this->ledger[$key];
        }

        $trial = app(TrialBalanceService::class)->build($from, $to, null, false, false, true);
        $incomeAccounts = DB::table('tbl_account')->whereIn('type', self::INCOME_TYPES)->pluck('id')->map(fn ($id) => 'account:'.(int) $id)->all();
        $revenueKeys = array_flip([...self::REVENUE_LINES, ...$incomeAccounts]);
        $expenseKey = ($id = $this->accountId(self::EXPENSE_ACCOUNT, self::EXPENSE_TYPE)) ? 'account:'.$id : null;

        $revenue = 0.0;
        $ctExpense = 0.0;
        $metals = [];
        foreach ($trial['rows'] as $row) {
            $net = (float) ($row['debit'] ?? 0) - (float) ($row['credit'] ?? 0);
            if (isset($revenueKeys[$row['key']])) {
                $revenue -= $net;
            }
            // metal types: Sales — Metal less Sales Returns — Metal by metal (a breakdown only)
            foreach ($row['metals'] ?? [] as $part) {
                if (isset($revenueKeys[$row['key']])) {
                    $metals[$part['label']] = ($metals[$part['label']] ?? 0.0) - ((float) ($part['debit'] ?? 0) - (float) ($part['credit'] ?? 0));
                }
            }
            if ($expenseKey !== null && $row['key'] === $expenseKey) {
                $ctExpense += $net;
            }
        }

        // the "of which" lines only when more than one metal actually has metal revenue
        $accuracy = (int) cfg('amount_accuracy');
        $metals = array_filter($metals, fn (float $amount) => round($amount, $accuracy) != 0);
        if (count($metals) < 2) {
            $metals = [];
        }

        $profit = (float) app(TradingProfitService::class)->summary($from, $to, null)['net_profit'];

        return $this->ledger[$key] = ['revenue' => $revenue, 'profit' => $profit, 'ct_expense' => $ctExpense, 'revenue_metals' => $metals];
    }

    /** Forget the ledger figures worked out in this request (after a posting). */
    public function forget(): void
    {
        $this->ledger = [];
        self::forgetLocks();
    }

    // ---- the locked provision journal -----------------------------------------------------------
    //
    // A posted year's provision is a tbl_journal row whose id is tbl_corporate_tax.journal_id. Only
    // post() changes or removes it: every other screen (classic editjournal / ajaxdelete 37, the panel's
    // Journals resource, LegacyDeleter) asks lockedJournal() and refuses. The guard sits in those paths,
    // not in the database, so post() keeps working.

    /** The container key of the request's map journal id => CT year. */
    private const LOCKS = 'corporate-tax.locked-journals';

    /** The container key of the request's map account id => CT year (the accounts of those journals). */
    private const LOCKED_ACCOUNTS = 'corporate-tax.locked-accounts';

    /** @return array<int, int> journal id => CT year of every posted provision (once per request) */
    public static function lockedJournals(): array
    {
        if (! app()->bound(self::LOCKS)) {
            $map = [];
            foreach (DB::table('tbl_corporate_tax')->where('journal_id', '>', 0)->get(['year', 'journal_id']) as $row) {
                $map[(int) $row->journal_id] = (int) $row->year;
            }
            app()->instance(self::LOCKS, $map);
        }

        return app(self::LOCKS);
    }

    /** The CT year whose provision this journal is, or null when it is an ordinary journal. */
    public static function lockedJournal(int|string|null $journalId): ?int
    {
        $id = (int) $journalId;

        return $id > 0 ? (self::lockedJournals()[$id] ?? null) : null;
    }

    /** The CT year of a provision journal that debits or credits this account, or null. */
    public static function lockedAccount(int|string|null $accountId): ?int
    {
        if (! app()->bound(self::LOCKED_ACCOUNTS)) {
            $map = [];
            $journals = self::lockedJournals();
            if ($journals !== []) {
                foreach (DB::table('tbl_journal')->whereIn('id', array_keys($journals))->orderBy('id')->get() as $j) {
                    foreach (['from', 'to'] as $side) {
                        if ((int) $j->{$side.'_party'} === 0) {
                            $map[(int) $j->{$side.'_account'}] ??= $journals[(int) $j->id];
                        }
                    }
                }
            }
            app()->instance(self::LOCKED_ACCOUNTS, $map);
        }

        return app(self::LOCKED_ACCOUNTS)[(int) $accountId] ?? null;
    }

    /** Drop the request's maps (after post() wrote journal_id). */
    public static function forgetLocks(): void
    {
        app()->forgetInstance(self::LOCKS);
        app()->forgetInstance(self::LOCKED_ACCOUNTS);
    }

    public static function lockMessage(int $year): string
    {
        return 'This journal is the Corporate Tax provision for FY '.$year.'. Change it from the Corporate Tax page.';
    }

    public static function lockBadge(int $year): string
    {
        return 'Locked: Corporate Tax FY '.$year;
    }

    /** The classic Corporate Tax page of the year. */
    public static function lockUrl(int $year): string
    {
        return url('/corporatetax?year='.$year);
    }

    /** The panel's refusal: a persistent notification with a link to the panel's Corporate Tax page. */
    public static function notifyLocked(int $year, string $title = 'Locked journal'): void
    {
        Notification::make()->danger()->title($title)->body(self::lockMessage($year))->persistent()
            ->actions([
                Action::make('corporateTax')->label('Open Corporate Tax')->button()
                    ->url(CorporateTax::getUrl(['year' => $year])),
            ])
            ->send();
    }

    // ---- saving ---------------------------------------------------------------------------------

    /** Save the adjustments of a year as a draft; the figures are refreshed too. */
    public function saveDraft(int $year, array $adjustments, int $userId): object
    {
        $computation = $this->compute($year, $adjustments);
        $this->store($computation, $userId);

        return $this->find($year);
    }

    /**
     * Post (or re-post) the provision of a year: one tbl_journal row dated the last day of the period,
     * Dr Corporate Tax Expense, Cr Corporate Tax Payable, for the CT due. A posted year's journal is
     * updated, never doubled; a CT due of nil deletes it. Administrators only (checked by the callers).
     *
     * @return array{action: string, journal_id: ?int, computation: array}
     *
     * @throws ClosedPeriodException when the period's last day is closed
     */
    public function post(int $year, int $userId, ?array $adjustments = null): array
    {
        $computation = $this->compute($year, $adjustments);
        $amount = (float) $computation['ct_due'];
        $date = (string) $computation['period_to'];

        $saved = $this->find($year);
        $journalId = $saved && $saved->journal_id && DB::table('tbl_journal')->where('id', $saved->journal_id)->exists()
            ? (int) $saved->journal_id : null;

        $closing = ClosingDate::instance();
        $branch = $this->accountBranch();
        $checks = ClosingDate::at($date, $branch);
        if ($journalId !== null) {
            array_push($checks, ...$closing->documentChecks('journal', $journalId));
        }
        $closing->guard($checks);

        if ($journalId === null && $amount <= 0) {
            $this->store($computation, $userId, ['journal_id' => null, 'posted_by' => $userId, 'posted_at' => now()->format('Y-m-d H:i:s')]);
            self::forgetLocks();

            return ['action' => 'none', 'journal_id' => null, 'computation' => $computation];
        }

        $newId = null;
        $action = DB::transaction(function () use ($computation, $amount, $date, $year, $userId, $journalId, $branch, &$newId): string {
            $expense = $this->ensureAccount(self::EXPENSE_ACCOUNT, self::EXPENSE_TYPE, 'Corporate Tax provision (Dr), not deductible for Corporate Tax.');
            $payable = $this->ensureAccount(self::PAYABLE_ACCOUNT, self::PAYABLE_TYPE, 'Corporate Tax owed to the FTA (Cr).');

            $values = [
                'date' => $date,
                'from_account' => $payable,  // credited
                'to_account' => $expense,    // debited
                'from_party' => 0,
                'to_party' => 0,
                'currency' => 1,
                'exchangerate' => ExpenseResource::exchangeRate(1),
                'memo' => 'Corporate Tax provision FY '.$year,
                'amount' => $amount,
                'branch' => $branch,
            ];

            if ($journalId === null) {
                $newId = (int) DB::table('tbl_journal')->insertGetId($values + [
                    'creator' => $userId,
                    'created_at' => date('Y-m-d H:i:s'),
                ]);
                recordJournalAudit($newId, 'Added', $userId);
                $action = 'created';
            } elseif ($amount <= 0) {
                $before = captureJournalState($journalId);
                DB::table('tbl_journal')->where('id', $journalId)->delete();
                recordJournalAudit($journalId, 'Deleted', $userId, $before);
                $newId = null;
                $action = 'deleted';
            } else {
                $before = captureJournalState($journalId);
                DB::table('tbl_journal')->where('id', $journalId)->update($values);
                recordJournalAudit($journalId, 'Edited', $userId, $before);
                $newId = $journalId;
                $action = 'updated';
            }

            $this->store($computation, $userId, [
                'journal_id' => $newId,
                'posted_by' => $userId,
                'posted_at' => date('Y-m-d H:i:s'),
            ]);

            return $action;
        });

        $this->forget();

        return ['action' => $action, 'journal_id' => $newId, 'computation' => $computation];
    }

    /** Write the computation (and the extra columns) to the year's row. */
    private function store(array $c, int $userId, array $extra = []): void
    {
        $values = [
            'period_from' => $c['period_from'],
            'period_to' => $c['period_to'],
            'revenue' => $c['revenue'],
            'accounting_profit' => $c['accounting_profit'],
            'ct_expense_addback' => $c['ct_expense_addback'],
            'addbacks_total' => $c['addbacks_total'],
            'deductions_total' => $c['deductions_total'],
            'losses_bf' => $c['losses_bf'],
            'taxable_income' => $c['taxable_income'],
            'ct_due' => $c['ct_due'],
            'addbacks' => json_encode($c['addbacks']),
            'deductions' => json_encode($c['deductions']),
            'sbr_elected' => $c['sbr_elected'] ? 1 : 0,
            'updated_by' => $userId,
            'updated_at' => date('Y-m-d H:i:s'),
        ] + $extra;

        if (DB::table('tbl_corporate_tax')->where('year', $c['year'])->exists()) {
            DB::table('tbl_corporate_tax')->where('year', $c['year'])->update($values);
        } else {
            DB::table('tbl_corporate_tax')->insert($values + [
                'year' => $c['year'],
                'created_by' => $userId,
                'created_at' => date('Y-m-d H:i:s'),
            ]);
        }
    }

    // ---- accounts -------------------------------------------------------------------------------

    /**
     * The branch the two accounts (and the provision journal) belong to. Corporate Tax is
     * company-wide, so there is one pair: like Account::ensureShareholders() it takes the branches in
     * id order, but only the first one (the head office). An existing account keeps its own branch.
     */
    public function accountBranch(): int
    {
        $branch = DB::table('tbl_account')->where('name', self::EXPENSE_ACCOUNT)->where('type', self::EXPENSE_TYPE)->orderBy('id')->value('branch');

        return (int) ($branch ?: DB::table('tbl_branch')->orderBy('id')->value('id'));
    }

    /** The id of a company-wide account (any branch), or null. */
    public function accountId(string $name, int $type): ?int
    {
        $id = DB::table('tbl_account')->where('name', $name)->where('type', $type)->orderBy('id')->value('id');

        return $id ? (int) $id : null;
    }

    /** Find or create a company-wide account (tbl_account, base currency, the head-office branch). */
    public function ensureAccount(string $name, int $type, string $description = ''): int
    {
        if (($id = $this->accountId($name, $type)) !== null) {
            return $id;
        }
        $branch = (int) DB::table('tbl_branch')->orderBy('id')->value('id');
        if ($branch === 0) {
            throw new RuntimeException('Add a branch first: the Corporate Tax accounts belong to the first branch.');
        }

        return (int) DB::table('tbl_account')->insertGetId([
            'name' => $name,
            'type' => $type,
            'parentcategory' => 0,
            'description' => $description,
            'currency' => 1,
            'branch' => $branch,
            'opening_edit_date' => date('Y-m-d'),
            'opening_editor' => 0,
            'currency_opening_balance' => 0,
        ]);
    }

    /** The user who posted / saved, for the status line. */
    public static function userName(mixed $userId): string
    {
        return (string) (fetchusername($userId) ?? '');
    }

    private static function number(mixed $value): float
    {
        return is_numeric($value) ? (float) $value : (float) str_replace([',', ' '], '', (string) $value);
    }
}

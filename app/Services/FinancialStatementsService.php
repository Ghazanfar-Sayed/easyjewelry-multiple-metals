<?php

namespace App\Services;

use App\Models\Account;
use App\Models\PartyType;
use App\Support\ClosingDate;
use Illuminate\Support\Facades\DB;

/**
 * "Reports > Financial Statements" — the QuickBooks statement pack for any period: Profit & Loss,
 * Balance Sheet, Statement of Cash Flows (indirect method) and Statement of Changes in Equity, with
 * an optional comparison column (previous period / same period last year) and "% of Income".
 *
 * Nothing is worked out twice. Every figure is the Trial Balance (TrialBalanceService::build()):
 *
 *   - P&L and Balance Sheet: the trial balance From..To regrouped exactly as the Year-End Statement
 *     does it (YearEndStatementService::profitAndLoss() / balanceSheet(), shared, not copied): its
 *     income / expense lines are the period's movement, every other line the balance at To, and the
 *     profit of everything before From is its Retained Earnings line.
 *   - Cash flows: the app keeps no cash book, so the statement is the indirect method QuickBooks uses —
 *     net profit, then the change of every other balance-sheet line between the day before From
 *     (TrialBalanceService::build(null, From − 1): no From date, so no Retained Earnings line, the
 *     income / expense lines hold all history) and To. A line that grew as an asset used cash, one that
 *     grew as a liability / equity brought cash in: cash effect = −(change of its debit balance). Cash
 *     is the Bank and Cash accounts (Account::MONEY_TYPES). Because both trial balances balance, the changes of
 *     every non-cash line add up to the net profit minus the change in cash — so the statement always
 *     reconciles to the cash and bank balances (`reconciled`), and an out-of-balance one is a bug, not a figure.
 *       Operating   net profit + parties (receivable / payable), Current Assets (type 6), any other
 *                   account type, Loans to Customers, Metal Stock (making / metal), VAT Payable,
 *                   Scheme Deposits, Liabilities (type 5), Suspense
 *       Investing   Fix/Deposit Assets (type 7)
 *       Financing   Long Term Liabilities (8), Loans (9), Opening Balance Equities (10) and Opening
 *                   Balance Equity, Shareholders (the partner parties)
 *   - Changes in equity: Shareholders (the partner parties), Opening Balance Equity (type-10 accounts
 *     + the system line) and Retained Earnings (everything before From + the period's profit), from
 *     the balance the day before From to the balance at To — its closing total is the Balance Sheet's
 *     equity total (`checks.equity`).
 *
 * The financial year (default From) ends on the closing day, as on the Year-End Statement
 * (YearEndStatementService::yearEnd()): with 31/12 and To = 03/12/2026, From = 01/01/2026.
 *
 * Returned shape (every "line" below is
 *   ['key' => string, 'label' => string, 'note' => string, 'link' => ?array (TrialBalanceService link:
 *    [kind, id, pnl]), 'amount' => float, 'compare' => ?float, 'change' => ?float, 'change_pct' => ?float]
 * — compare / change / change_pct are null without a comparison, change_pct also when compare is 0;
 * P&L lines also carry 'pct' and 'compare_pct' (% of total income, null unless $percentOfIncome or when
 * income is 0)):
 *
 *   from, to (Y-m-d), branch_id (?int), branch (label), compare ('none' | 'previous_period' |
 *   'previous_year'), compare_label, percent_of_income (bool), company, currency, generated_at,
 *   period          ['from', 'to', 'label' => '01/01/2026 – 03/12/2026']
 *   compare_period  same, or null
 *   trial_balance   ['debit', 'credit', 'balanced']
 *   pnl             ['sections' => [income|cost|expenses|other => ['label', 'rows' => line[], 'total' => line]],
 *                    'gross_profit' => line, 'net_profit' => line]
 *   balance         ['groups' => [assets|liabilities|equity => ['label', 'rows' => line[], 'total' => line]],
 *                    'net_assets' => line, 'liabilities_and_equity' => line, 'difference' => float,
 *                    'balanced' => bool]   (equity rows end with key 'net_profit' "Profit for the period")
 *   cash_flow       ['sections' => [
 *                      'operating' => ['label', 'net_profit' => line, 'adjustments_label',
 *                                      'rows' => line[] (the adjustments), 'adjustments_total' => line,
 *                                      'total' => line],
 *                      'investing' | 'financing' => ['label', 'rows' => line[], 'total' => line]],
 *                    'net_change' => line, 'cash_start' => line, 'cash_end' => line,
 *                    'cash_end_per_books' => line, 'difference' => float, 'reconciled' => bool,
 *                    'cash_accounts' => [['key', 'label', 'link', 'start', 'end']]]
 *   equity          ['columns' => [shareholders|opening_equity|retained|total => label],
 *                    'rows' => [line + ['shareholders', 'opening_equity', 'retained', 'total']]]
 *                    row keys: start, profit, contributions, other, end ('amount' = the row's total)
 *   checks          ['trial_balance', 'balance_sheet', 'cash_flow', 'equity', 'all'] (bools)
 *   comparison      null, or ['period', 'trial_balance', 'checks', 'pnl', 'balance', 'cash_flow',
 *                    'equity'] of the other period, same shape (its own compare columns null)
 *
 * With a comparison the rows of both periods are matched by key: a line that exists in one period only
 * shows with 0 in the other (appended after the current period's lines).
 */
class FinancialStatementsService
{
    public const COMPARE = [
        'none' => 'No comparison',
        'previous_period' => 'Previous period',
        'previous_year' => 'Same period last year',
    ];

    /** tbl_account.type */
    private const FIXED_ASSET = 7;

    /** Account types whose change is a financing activity: Long Term Liability, Loan, Opening Balance Equities. */
    private const FINANCING_TYPES = [8, 9, 10, Account::SHAREHOLDERS];

    /** Trial balance orders (TrialBalanceService) of the equity lines. */
    private const PARTNERS_ORDER = 70;

    private const RETAINED_ORDER = 73;

    private int $accuracy = 2;

    /** @return array<string, string> the comparison choices for the UIs */
    public static function compareOptions(): array
    {
        return self::COMPARE;
    }

    /**
     * @param  string|null  $from  any legacy date format; empty = the first day of the financial year To is in
     * @param  string|null  $to  any legacy date format; empty = today
     * @param  int|string|null  $branch  branch id, or 'branch' / 0 / null for every branch
     * @param  string  $compare  a key of COMPARE
     * @param  bool  $percentOfIncome  P&L lines also carry their % of total income
     */
    public function build(?string $from, ?string $to, int|string|null $branch = null, string $compare = 'none', bool $percentOfIncome = false): array
    {
        $branchId = is_numeric($branch) && (int) $branch > 0 ? (int) $branch : null;
        $this->accuracy = (int) cfg('amount_accuracy');

        $to = todbdate($to, date('Y-m-d'));
        $from = todbdate($from) ?? self::yearStart($to, $branchId);
        if ($from > $to) {
            [$from, $to] = [$to, $from];
        }
        $compare = isset(self::COMPARE[$compare]) ? $compare : 'none';

        $current = $this->period($from, $to, $branchId);
        $range = self::comparisonRange($from, $to, $compare);
        $other = $range ? $this->period($range[0], $range[1], $branchId) : null;

        return [
            'from' => $from,
            'to' => $to,
            'branch_id' => $branchId,
            'branch' => $current['branch'],
            'compare' => $compare,
            'compare_label' => self::COMPARE[$compare],
            'percent_of_income' => $percentOfIncome,
            'company' => (string) cfg('company_name'),
            'currency' => (string) fetchcurrencyabb(1),
            'generated_at' => date('Y-m-d H:i:s'),
            'period' => $current['period'],
            'compare_period' => $other['period'] ?? null,
            'trial_balance' => $current['trial_balance'],
        ] + $this->merge($current, $other, $percentOfIncome) + [
            'checks' => $current['checks'],
            'comparison' => $other === null ? null : [
                'period' => $other['period'],
                'trial_balance' => $other['trial_balance'],
                'checks' => $other['checks'],
            ] + $this->merge($other, null, $percentOfIncome),
        ];
    }

    /** The first day of the financial year $to falls in (the day after the last closing day before it). */
    public static function yearStart(string $to, ?int $branch = null): string
    {
        $yearEnd = YearEndStatementService::yearEnd($branch);

        return self::shift(ClosingDate::lastPassed($yearEnd, $to), 1);
    }

    /**
     * The other period of a comparison: the same number of days just before From, or the same dates a
     * year earlier (29/02 becomes 28/02).
     *
     * @return array{0: string, 1: string}|null
     */
    public static function comparisonRange(string $from, string $to, string $compare): ?array
    {
        if ($compare === 'previous_period') {
            $days = (int) round((strtotime($to) - strtotime($from)) / 86400);
            $prevTo = self::shift($from, -1);

            return [self::shift($prevTo, -$days), $prevTo];
        }
        if ($compare === 'previous_year') {
            $back = fn (string $date): string => ClosingDate::inYear(substr($date, 5), (int) substr($date, 0, 4) - 1);

            return [$back($from), $back($to)];
        }

        return null;
    }

    /** "01/01/2026 – 03/12/2026" */
    public static function periodLabel(string $from, string $to): string
    {
        return date('d/m/Y', strtotime($from)).' – '.date('d/m/Y', strtotime($to));
    }

    // ------------------------------------------------------------------ one period

    /** The four statements of one period, amounts only (merge() adds the comparison columns). */
    private function period(string $from, string $to, ?int $branch): array
    {
        $tb = app(TrialBalanceService::class);
        // zero lines kept so the cash flow sees every cent; the statements drop what rounds to zero
        $closing = $tb->build($from, $to, $branch, false, true);
        $opening = $tb->build(null, self::shift($from, -1), $branch, false, true);

        $rows = array_values(array_filter($closing['rows'], fn (array $row) => round($this->balance($row), $this->accuracy) != 0));

        $ye = app(YearEndStatementService::class);
        $pnl = $this->pnl($ye->profitAndLoss($rows));
        $netProfit = $pnl['net_profit']['amount'];
        $balance = $this->balanceSheet($ye->balanceSheet($rows, $netProfit, $this->accuracy));

        $types = $this->accountTypes(array_merge($closing['rows'], $opening['rows']));
        $cashFlow = $this->cashFlow($opening['rows'], $closing['rows'], $netProfit, $types);
        $equity = $this->equity($opening['rows'], $closing['rows'], $netProfit, $from, $to, $branch);

        $equityAgrees = round($equity['rows'][4]['total'] - $balance['groups']['equity']['total']['amount'], $this->accuracy) == 0;
        $checks = [
            'trial_balance' => $closing['balanced'] && $opening['balanced'],
            'balance_sheet' => $balance['balanced'],
            'cash_flow' => $cashFlow['reconciled'],
            'equity' => $equityAgrees,
        ];
        $checks['all'] = ! in_array(false, $checks, true);

        return [
            'branch' => $closing['branch'],
            'period' => ['from' => $from, 'to' => $to, 'label' => self::periodLabel($from, $to)],
            'trial_balance' => ['debit' => $closing['debit'], 'credit' => $closing['credit'], 'balanced' => $closing['balanced']],
            'pnl' => $pnl,
            'balance' => $balance,
            'cash_flow' => $cashFlow,
            'equity' => $equity,
            'checks' => $checks,
        ];
    }

    /** YearEndStatementService::profitAndLoss() with its totals as lines. */
    private function pnl(array $ye): array
    {
        $sections = [];
        foreach ($ye['sections'] as $key => $section) {
            $sections[$key] = [
                'label' => $section['label'],
                'rows' => $section['rows'],
                'total' => self::line('total_'.$key, 'Total '.$section['label'], $section['total']),
            ];
        }

        return [
            'sections' => $sections,
            'gross_profit' => self::line('gross_profit', 'Gross Profit', $ye['gross_profit']),
            'net_profit' => self::line('net_profit', 'Net Profit', $ye['net_profit']),
        ];
    }

    /** YearEndStatementService::balanceSheet() with its totals as lines and the profit "for the period". */
    private function balanceSheet(array $ye): array
    {
        $groups = [];
        foreach ($ye['groups'] as $key => $group) {
            $rows = array_map(function (array $row) {
                if ($row['key'] === 'net_profit') {
                    $row['label'] = $row['amount'] >= 0 ? 'Profit for the period' : 'Loss for the period';
                }

                return $row;
            }, $group['rows']);

            $groups[$key] = [
                'label' => $group['label'],
                'rows' => $rows,
                'total' => self::line('total_'.$key, 'Total '.$group['label'], $group['total']),
            ];
        }

        return [
            'groups' => $groups,
            'net_assets' => self::line('net_assets', 'Net Assets', $ye['net_assets']),
            'liabilities_and_equity' => self::line('liabilities_and_equity', 'Total Liabilities and Equity', $ye['groups']['liabilities']['total'] + $ye['groups']['equity']['total']),
            'difference' => $ye['difference'],
            'balanced' => $ye['balanced'],
        ];
    }

    /**
     * Statement of Cash Flows, indirect method: net profit, then −(change of the debit balance) of
     * every balance-sheet line other than the bank / cash accounts and Retained Earnings, from the day before
     * From to To.
     *
     * @param  array<int, int>  $types  account id => tbl_account.type
     */
    private function cashFlow(array $openingRows, array $closingRows, float $netProfit, array $types): array
    {
        $open = $this->balances($openingRows);
        $close = $this->balances($closingRows);

        $sections = [
            'operating' => ['label' => 'Operating Activities', 'rows' => [], 'sum' => 0.0],
            'investing' => ['label' => 'Investing Activities', 'rows' => [], 'sum' => 0.0],
            'financing' => ['label' => 'Financing Activities', 'rows' => [], 'sum' => 0.0],
        ];
        $cashAccounts = [];
        $cashStart = 0.0;
        $cashEnd = 0.0;

        // the closing lines in trial-balance order, then those that only existed the day before From
        foreach ($close + $open as $key => $item) {
            $row = $item['row'];
            if ($row['pnl'] || $key === 'retained_earnings') {
                continue;
            }
            $start = $open[$key]['balance'] ?? 0.0;
            $end = $close[$key]['balance'] ?? 0.0;
            $type = str_starts_with($key, 'account:') ? ($types[(int) substr($key, 8)] ?? null) : null;

            if (in_array($type, Account::MONEY_TYPES, true)) {
                $cashStart += $start;
                $cashEnd += $end;
                if (round($start, $this->accuracy) != 0 || round($end, $this->accuracy) != 0) {
                    $cashAccounts[] = ['key' => $key, 'label' => $row['label'], 'link' => $row['link'], 'start' => $start, 'end' => $end];
                }

                continue;
            }

            $effect = -($end - $start);
            $section = $this->activity($key, $row, $type);
            $sections[$section]['sum'] += $effect;

            if (round($effect, $this->accuracy) == 0) {
                continue;
            }

            $label = $row['label'];
            if (str_starts_with($key, 'parties:')) {
                $sign = round($end, $this->accuracy) != 0 ? $end : $start;
                $label = ($sign >= 0 ? 'Receivable — ' : 'Payable — ').PartyType::name((int) substr($key, 8));
            }
            $sections[$section]['rows'][] = self::line($key, $label, $effect, $row['link'], (string) ($row['note'] ?? ''));
        }

        $adjustments = $sections['operating']['sum'];
        $operating = $netProfit + $adjustments;
        $netChange = $operating + $sections['investing']['sum'] + $sections['financing']['sum'];
        $cashEndCalc = $cashStart + $netChange;
        $difference = $cashEndCalc - $cashEnd;

        return [
            'sections' => [
                'operating' => [
                    'label' => $sections['operating']['label'],
                    'net_profit' => self::line('net_profit', 'Net Profit', $netProfit),
                    'adjustments_label' => 'Adjustments to reconcile Net Profit to Net Cash provided by operations',
                    'rows' => $sections['operating']['rows'],
                    'adjustments_total' => self::line('total_adjustments', 'Total Adjustments to reconcile Net Profit to Net Cash provided by operations', $adjustments),
                    'total' => self::line('total_operating', 'Net cash provided by operating activities', $operating),
                ],
                'investing' => [
                    'label' => $sections['investing']['label'],
                    'rows' => $sections['investing']['rows'],
                    'total' => self::line('total_investing', 'Net cash provided by investing activities', $sections['investing']['sum']),
                ],
                'financing' => [
                    'label' => $sections['financing']['label'],
                    'rows' => $sections['financing']['rows'],
                    'total' => self::line('total_financing', 'Net cash provided by financing activities', $sections['financing']['sum']),
                ],
            ],
            'net_change' => self::line('net_change', 'Net cash increase for period', $netChange),
            'cash_start' => self::line('cash_start', 'Cash at beginning of period', $cashStart),
            'cash_end' => self::line('cash_end', 'Cash at end of period', $cashEndCalc),
            'cash_end_per_books' => self::line('cash_end_per_books', 'Cash at end of period (cash and bank balances)', $cashEnd),
            'difference' => $difference,
            'reconciled' => round($difference, $this->accuracy) == 0,
            'cash_accounts' => $cashAccounts,
        ];
    }

    /** operating / investing / financing for a non-cash balance-sheet line of the trial balance. */
    private function activity(string $key, array $row, ?int $type): string
    {
        if (str_starts_with($key, 'party:')) {
            return (int) $row['order'] === self::PARTNERS_ORDER ? 'financing' : 'operating';
        }
        if ($key === 'shareholders' || $key === 'opening_equity') {
            return 'financing';
        }
        if (str_starts_with($key, 'account:')) {
            return match (true) {
                $type === self::FIXED_ASSET => 'investing',
                in_array($type, self::FINANCING_TYPES, true) => 'financing',
                default => 'operating', // Current Asset, Liability, any other type, a deleted account
            };
        }

        // parties:TYPE, loans, stock_making, stock_metal, vat, scheme_deposits, pdc_issued, suspense
        return 'operating';
    }

    /**
     * Statement of Changes in Equity: Shareholders, Opening Balance Equity and Retained Earnings from
     * the day before From to To. Retained Earnings at the start is the profit of everything before
     * From — the period trial balance's Retained Earnings line.
     */
    private function equity(array $openingRows, array $closingRows, float $netProfit, string $from, string $to, ?int $branch): array
    {
        $start = $this->equityColumns($openingRows);
        $end = $this->equityColumns($closingRows);
        $start['retained'] = $end['retained'];
        $end['retained'] += $netProfit;

        $row = function (string $key, string $label, float $shareholders, float $openingEquity, float $retained, string $note = ''): array {
            $total = $shareholders + $openingEquity + $retained;

            return self::line($key, $label, $total, null, $note) + [
                'shareholders' => $shareholders,
                'opening_equity' => $openingEquity,
                'retained' => $retained,
                'total' => $total,
            ];
        };

        return [
            'columns' => [
                'shareholders' => Account::shareholdersLabel($branch),
                'opening_equity' => 'Opening Balance Equity',
                'retained' => 'Retained Earnings',
                'total' => 'Total Equity',
            ],
            'rows' => [
                $row('start', 'Balance at '.date('d/m/Y', strtotime($from)), $start['shareholders'], $start['opening_equity'], $start['retained'], 'beginning of period'),
                $row('profit', $netProfit >= 0 ? 'Profit for the period' : 'Loss for the period', 0.0, 0.0, $netProfit),
                $row('contributions', 'Contributions / (drawings)', $end['shareholders'] - $start['shareholders'], 0.0, 0.0),
                $row('other', 'Other movements', 0.0, $end['opening_equity'] - $start['opening_equity'], 0.0),
                $row('end', 'Balance at '.date('d/m/Y', strtotime($to)), $end['shareholders'], $end['opening_equity'], $end['retained'], 'end of period'),
            ],
        ];
    }

    /**
     * The equity lines of a trial balance (order 70–79, as YearEndStatementService::balanceSheet()
     * groups them), credit-positive: partners 70, Retained Earnings 73, the rest Opening Balance Equity.
     *
     * @return array{shareholders: float, opening_equity: float, retained: float}
     */
    private function equityColumns(array $rows): array
    {
        $out = ['shareholders' => 0.0, 'opening_equity' => 0.0, 'retained' => 0.0];
        foreach ($rows as $row) {
            $order = (int) $row['order'];
            if ($row['pnl'] || $order < 70 || $order >= 80) {
                continue;
            }
            $column = match ($order) {
                self::PARTNERS_ORDER => 'shareholders',
                self::RETAINED_ORDER => 'retained',
                default => 'opening_equity',
            };
            $out[$column] -= $this->balance($row);
        }

        return $out;
    }

    // ------------------------------------------------------------------ comparison

    /** The statements of $p with the comparison columns of $o (null: none) and the % of income. */
    private function merge(array $p, ?array $o, bool $percentOfIncome): array
    {
        $comparing = $o !== null;

        $pnl = ['sections' => []];
        foreach ($p['pnl']['sections'] as $key => $section) {
            $other = $o['pnl']['sections'][$key] ?? null;
            $pnl['sections'][$key] = [
                'label' => $section['label'],
                'rows' => $this->mergeRows($section['rows'], $comparing ? ($other['rows'] ?? []) : null),
                'total' => $this->mergeLine($section['total'], $other['total'] ?? null, $comparing),
            ];
        }
        foreach (['gross_profit', 'net_profit'] as $key) {
            $pnl[$key] = $this->mergeLine($p['pnl'][$key], $o['pnl'][$key] ?? null, $comparing);
        }
        $this->percentOfIncome($pnl, $percentOfIncome);

        $balance = ['groups' => []];
        foreach ($p['balance']['groups'] as $key => $group) {
            $other = $o['balance']['groups'][$key] ?? null;
            $balance['groups'][$key] = [
                'label' => $group['label'],
                'rows' => $this->mergeRows($group['rows'], $comparing ? ($other['rows'] ?? []) : null),
                'total' => $this->mergeLine($group['total'], $other['total'] ?? null, $comparing),
            ];
        }
        foreach (['net_assets', 'liabilities_and_equity'] as $key) {
            $balance[$key] = $this->mergeLine($p['balance'][$key], $o['balance'][$key] ?? null, $comparing);
        }
        $balance['difference'] = $p['balance']['difference'];
        $balance['balanced'] = $p['balance']['balanced'];

        $cash = $p['cash_flow'];
        $ocash = $o['cash_flow'] ?? null;
        foreach ($cash['sections'] as $key => $section) {
            $other = $ocash['sections'][$key] ?? null;
            $section['rows'] = $this->mergeRows($section['rows'], $comparing ? ($other['rows'] ?? []) : null);
            foreach (['net_profit', 'adjustments_total', 'total'] as $lineKey) {
                if (isset($section[$lineKey])) {
                    $section[$lineKey] = $this->mergeLine($section[$lineKey], $other[$lineKey] ?? null, $comparing);
                }
            }
            $cash['sections'][$key] = $section;
        }
        foreach (['net_change', 'cash_start', 'cash_end', 'cash_end_per_books'] as $key) {
            $cash[$key] = $this->mergeLine($cash[$key], $ocash[$key] ?? null, $comparing);
        }

        $equity = $p['equity'];
        $equity['rows'] = $this->mergeRows($equity['rows'], $comparing ? $o['equity']['rows'] : null);

        return ['pnl' => $pnl, 'balance' => $balance, 'cash_flow' => $cash, 'equity' => $equity];
    }

    /**
     * Rows matched by key: the current period's rows with the other period's amount, then the rows
     * only the other period has, at 0.
     *
     * @param  list<array>|null  $others  null: no comparison
     */
    private function mergeRows(array $rows, ?array $others): array
    {
        if ($others === null) {
            return array_map(fn (array $row) => $this->mergeLine($row, null, false), $rows);
        }

        $byKey = [];
        foreach ($others as $other) {
            $byKey[$other['key']] = $other;
        }

        $out = [];
        foreach ($rows as $row) {
            $out[] = $this->mergeLine($row, $byKey[$row['key']] ?? null, true);
            unset($byKey[$row['key']]);
        }
        foreach ($byKey as $other) {
            $only = ['amount' => 0.0] + $other;
            // equity rows: their columns are 0 in this period too
            foreach (['shareholders', 'opening_equity', 'retained', 'total'] as $column) {
                if (array_key_exists($column, $only)) {
                    $only[$column] = 0.0;
                }
            }
            $only['amount'] = 0.0;
            $out[] = $this->mergeLine($only, $other, true);
        }

        return $out;
    }

    /** A line with compare / change / change_pct (null without a comparison, change_pct also when compare is 0). */
    private function mergeLine(array $line, ?array $other, bool $comparing): array
    {
        $compare = $comparing ? (float) ($other['amount'] ?? 0.0) : null;
        $change = $compare === null ? null : $line['amount'] - $compare;

        return array_merge($line, [
            'compare' => $compare,
            'change' => $change,
            'change_pct' => $compare === null || round($compare, $this->accuracy) == 0 ? null : $change / abs($compare) * 100,
        ]);
    }

    /** 'pct' / 'compare_pct' on every P&L line: the amount as a % of total income (null when off or income is 0). */
    private function percentOfIncome(array &$pnl, bool $on): void
    {
        $income = $pnl['sections']['income']['total']['amount'];
        $compareIncome = $pnl['sections']['income']['total']['compare'];

        $pct = function (array $line) use ($on, $income, $compareIncome): array {
            $line['pct'] = $on && round($income, $this->accuracy) != 0 ? $line['amount'] / $income * 100 : null;
            $line['compare_pct'] = $on && $line['compare'] !== null && $compareIncome !== null && round($compareIncome, $this->accuracy) != 0
                ? $line['compare'] / $compareIncome * 100
                : null;

            return $line;
        };

        foreach ($pnl['sections'] as $key => $section) {
            $pnl['sections'][$key]['rows'] = array_map($pct, $section['rows']);
            $pnl['sections'][$key]['total'] = $pct($section['total']);
        }
        $pnl['gross_profit'] = $pct($pnl['gross_profit']);
        $pnl['net_profit'] = $pct($pnl['net_profit']);
    }

    // ------------------------------------------------------------------ helpers

    private static function line(string $key, string $label, float $amount, ?array $link = null, string $note = ''): array
    {
        return ['key' => $key, 'label' => $label, 'note' => $note, 'link' => $link, 'amount' => $amount];
    }

    /** A trial balance row's debit balance (debit positive). */
    private function balance(array $row): float
    {
        return (float) ($row['debit'] ?? 0) - (float) ($row['credit'] ?? 0);
    }

    /** @return array<string, array{row: array, balance: float}> key => the row and its debit balance */
    private function balances(array $rows): array
    {
        $out = [];
        foreach ($rows as $row) {
            $out[$row['key']] = ['row' => $row, 'balance' => $this->balance($row)];
        }

        return $out;
    }

    /** @return array<int, int> account id => tbl_account.type, for the 'account:ID' lines */
    private function accountTypes(array $rows): array
    {
        $ids = [];
        foreach ($rows as $row) {
            if (str_starts_with($row['key'], 'account:')) {
                $ids[(int) substr($row['key'], 8)] = true;
            }
        }
        if ($ids === []) {
            return [];
        }

        return DB::table('tbl_account')->whereIn('id', array_keys($ids))->pluck('type', 'id')
            ->map(fn ($type) => (int) $type)->all();
    }

    private static function shift(string $date, int $days): string
    {
        return date('Y-m-d', strtotime($date.' '.($days >= 0 ? '+' : '').$days.' day'));
    }
}

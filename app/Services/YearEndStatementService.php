<?php

namespace App\Services;

use App\Models\PartyType;
use App\Support\ClosingDate;
use App\Support\Metal;
use App\Support\MetalTabs;
use Illuminate\Support\Facades\DB;

/**
 * "Reports > Year-End Statement" — the year's final figures on one printable report, the pack an
 * accountant asks for when a financial year is closed:
 *
 *   1. Profit & Loss for the year   income − cost of sales = gross profit, − expenses + other
 *                                   income = net profit
 *   2. Balance Sheet at year end    assets = liabilities + equity (+ the year's net profit)
 *   3. Trading summary              gold and making margins (TradingProfitService), side by side,
 *                                   never added together
 *   4. Gold                         physical gold and the parties' gold account in pure grams,
 *                                   brought forward, in, out and at year end (MetalLedgerService)
 *
 * With the metal types, 3 and 4 are worked out per metal (`metals`, one entry per metal the branch
 * trades, Metal::options()): the metal's own physical / parties' sheet (MetalLedgerService::build($metal))
 * and the trading summary of its lines only (TradingProfitService::summary(…, $metal)). Grams of
 * different metals are never added. `trading` stays the summary of every metal (the money totals of
 * before); `gold` is the Gold entry's sheet, as before. The pages show "All metals" (1, 2 and the
 * trading money by metal) and a tab per metal (its 3 and 4); a branch with one metal gets the whole
 * statement as before (partials/year-end-statement).
 *
 * Nothing is worked out twice: 1 and 2 are the Trial Balance (TrialBalanceService) of the year —
 * From = the first day of the year, To = the year end — regrouped: its income / expense lines
 * (pnl) are the year's movement, every other line the balance at the year end, and the profit of
 * every earlier year is its Retained Earnings line. Because the trial balance always balances,
 * assets − liabilities − equity is exactly the year's net profit.
 *
 * The financial year ends on the closing day (Settings > General "Closing date", or the branch's
 * own one when a single branch is shown), 31/12 when none is set: with 31/03 the year 2026 runs
 * 01/04/2025 – 31/03/2026. The status line says whether the closing date already locks the year.
 */
class YearEndStatementService
{
    /** Year end when no closing date is set. */
    public const DEFAULT_YEAR_END = '12-31';

    /** Trial balance order ranges (TrialBalanceService::ACCOUNT_TYPES / SYSTEM) => P&L section. */
    private const PNL_SECTIONS = [
        'income' => [80, 89, 'Income', 1],
        'cost' => [90, 99, 'Cost of Sales', -1],
        'expenses' => [100, 109, 'Expenses', -1],
        'other' => [110, 999, 'Other Income & Adjustments', 1],
    ];

    /** Order of the trial balance's party lines (one per party type). */
    private const PARTIES_ORDER = 20;

    /**
     * @param  int|null  $year  the calendar year the financial year ends in; null = the last one that ended
     * @param  int|string|null  $branch  branch id, or 'branch' / 0 / null for every branch
     * @param  list<int>|null  $metals  the metals to work out (`metals`); null = every metal the branch trades
     * @param  bool  $sheets  false: the metals' trading only, without their gram sheet (the "All metals" tab)
     */
    public function build(?int $year, int|string|null $branch = null, ?array $metals = null, bool $sheets = true): array
    {
        $branchId = is_numeric($branch) && (int) $branch > 0 ? (int) $branch : null;
        $yearEnd = self::yearEnd($branchId);
        $year ??= self::lastEndedYear($yearEnd);

        $to = ClosingDate::inYear($yearEnd, $year);
        $from = date('Y-m-d', strtotime(ClosingDate::inYear($yearEnd, $year - 1).' +1 day'));

        $tb = app(TrialBalanceService::class)->build($from, $to, $branchId);
        $accuracy = (int) cfg('amount_accuracy');

        $pnl = $this->profitAndLoss($tb['rows']);
        $balance = $this->balanceSheet($tb['rows'], $pnl['net_profit'], $accuracy);

        return [
            'year' => $year,
            'from' => $from,
            'to' => $to,
            'year_end' => $yearEnd,
            'branch' => $tb['branch'],
            'status' => $this->status($to, $branchId),
            'pnl' => $pnl,
            'balance' => $balance,
            'trial_balance' => [
                'debit' => $tb['debit'],
                'credit' => $tb['credit'],
                'balanced' => $tb['balanced'],
            ],
            'trading' => $trading = $this->trading($from, $to, $branchId),
            'metals' => $perMetal = $this->metals($metals, $trading, $from, $to, $branchId, $sheets),
            'gold' => $perMetal[Metal::GOLD]['sheet'] ?? null,
        ];
    }

    /**
     * The statement of a metal tab (App\Support\MetalTabs, "All metals" first) with what the page shows
     * of it in `parts` (partials/year-end-statement):
     *   - one metal (no tab bar): [null], the whole statement as before;
     *   - "All metals": ['all'], the money (the metals' trading only, no gram sheets);
     *   - a metal: [id], that metal's trading and grams only;
     *   - $full (the full print): 'all' and then every metal, one after another.
     */
    public function forTab(?int $year, ?int $branch, MetalTabs $tabs, bool $full = false): array
    {
        if (! $tabs->show()) {
            return $this->build($year, $branch) + ['parts' => [null]];
        }

        if ($full) {
            $ye = $this->build($year, $branch);

            return $ye + ['parts' => array_merge(['all'], array_keys($ye['metals']))];
        }

        if ($tabs->isAll()) {
            return $this->build($year, $branch, null, false) + ['parts' => ['all']];
        }

        $metal = (int) $tabs->metal();

        return $this->build($year, $branch, [$metal]) + ['parts' => [$metal]];
    }

    /**
     * The metals traded at $branch (id => name, Gold first): the statement's metal tabs.
     *
     * @return array<int, string>
     */
    public static function metalOptions(?int $branch): array
    {
        return Metal::options($branch);
    }

    /**
     * Per metal: its name, its trading summary and (with $sheets) its gram sheet. A branch with one
     * metal takes the summary of every line for it (the same figures, one query less).
     *
     * @param  list<int>|null  $metals
     * @return array<int, array{id: int, name: string, trading: array, sheet: ?array}>
     */
    private function metals(?array $metals, array $all, string $from, string $to, ?int $branch, bool $sheets): array
    {
        $options = self::metalOptions($branch);
        $metals ??= array_keys($options);
        $single = count($options) <= 1;

        $out = [];
        foreach ($metals as $metal) {
            $metal = (int) $metal;
            $name = $options[$metal] ?? Metal::label($metal, Metal::options());
            $out[$metal] = [
                'id' => $metal,
                'name' => $name,
                'trading' => $single ? $all : $this->trading($from, $to, $branch, $metal),
                'sheet' => $sheets ? $this->sheet($metal, $name, $from, $to, $branch) : null,
            ];
        }

        return $out;
    }

    /** The closing day ('MM-DD') that ends the financial year: the branch's own, the global one, or 31/12. */
    public static function yearEnd(?int $branch = null): string
    {
        $closing = ClosingDate::instance();

        return $closing->branchDay($branch) ?? $closing->globalDay() ?? self::DEFAULT_YEAR_END;
    }

    /** The year the last financial year that is over ended in (31/12: 2025 all through 2026). */
    public static function lastEndedYear(string $yearEnd, ?string $today = null): int
    {
        return (int) substr(ClosingDate::lastPassed($yearEnd, $today), 0, 4);
    }

    /**
     * The years the picker offers, newest first: the year in progress, then back to the year of
     * the first invoice or bill.
     *
     * @return array<int, string> year => label
     */
    public static function years(string $yearEnd, ?string $today = null): array
    {
        $current = self::lastEndedYear($yearEnd, $today) + 1;

        $first = collect(['tbl_invoice', 'tbl_bill'])
            ->map(fn (string $table) => DB::table($table)->where('date', '>', '1970-01-01')->min('date'))
            ->filter()
            ->min();
        $firstYear = $first ? (int) substr((string) $first, 0, 4) : $current - 1;
        // a year that ends early in the calendar year (31/03) can start a year before its first document
        $firstYear = max(min($firstYear, $current - 1), $current - 50);

        $years = [];
        for ($y = $current; $y >= $firstYear; $y--) {
            $label = self::label($yearEnd, $y);
            $years[$y] = $y === $current ? $label.' (in progress)' : $label;
        }

        return $years;
    }

    /** "2025" for a calendar year, "2025/26" for one that ends on another day. */
    public static function label(string $yearEnd, int $year): string
    {
        return $yearEnd === self::DEFAULT_YEAR_END ? (string) $year : ($year - 1).'/'.substr((string) $year, -2);
    }

    // ------------------------------------------------------------------ sections

    /**
     * The trial balance's income and expense lines, in the four P&L sections. Public so the
     * Financial Statements (FinancialStatementsService) regroup a trial balance exactly the same way.
     */
    public function profitAndLoss(array $rows): array
    {
        $sections = [];
        foreach (self::PNL_SECTIONS as $key => [$min, $max, $label, $sign]) {
            $sections[$key] = ['label' => $label, 'rows' => [], 'total' => 0.0];
        }

        foreach ($rows as $row) {
            if (! $row['pnl']) {
                continue;
            }
            foreach (self::PNL_SECTIONS as $key => [$min, $max, $label, $sign]) {
                if ($row['order'] >= $min && $row['order'] <= $max) {
                    // income sections show credit − debit, cost / expense sections debit − credit
                    $amount = $sign * ($this->credit($row) - $this->debit($row));
                    $sections[$key]['rows'][] = $this->line($row, $amount);
                    $sections[$key]['total'] += $amount;
                    break;
                }
            }
        }

        $gross = $sections['income']['total'] - $sections['cost']['total'];
        $net = $gross - $sections['expenses']['total'] + $sections['other']['total'];

        return [
            'sections' => $sections,
            'gross_profit' => $gross,
            'net_profit' => $net,
        ];
    }

    /**
     * Every other line of the trial balance at the year end: assets below order 50, liabilities
     * 50–69, equity 70–79 (with the year's net profit). A party-type line is a receivable when the
     * parties owe the company and a payable when it owes them; Suspense goes by its sign too.
     * Public for FinancialStatementsService, like profitAndLoss().
     */
    public function balanceSheet(array $rows, float $netProfit, int $accuracy): array
    {
        $groups = [
            'assets' => ['label' => 'Assets', 'rows' => [], 'total' => 0.0],
            'liabilities' => ['label' => 'Liabilities', 'rows' => [], 'total' => 0.0],
            'equity' => ['label' => 'Equity', 'rows' => [], 'total' => 0.0],
        ];

        foreach ($rows as $row) {
            if ($row['pnl']) {
                continue;
            }

            $debitBalance = $this->debit($row) - $this->credit($row);
            $byOrder = match (true) {
                $row['order'] < 50 => 'assets',
                $row['order'] < 70 => 'liabilities',
                $row['order'] < 80 => 'equity',
                default => null,
            };

            $group = ($row['order'] === self::PARTIES_ORDER || $byOrder === null)
                ? ($debitBalance >= 0 ? 'assets' : 'liabilities')
                : $byOrder;

            $amount = $group === 'assets' ? $debitBalance : -$debitBalance;
            $line = $this->line($row, $amount);

            if ($row['order'] === self::PARTIES_ORDER && str_starts_with($row['key'], 'parties:')) {
                $type = PartyType::name((int) substr($row['key'], 8));
                $line['label'] = ($group === 'assets' ? 'Receivable — ' : 'Payable — ').$type;
            }

            $groups[$group]['rows'][] = $line;
            $groups[$group]['total'] += $amount;
        }

        $groups['equity']['rows'][] = [
            'key' => 'net_profit',
            'label' => $netProfit >= 0 ? 'Profit for the year' : 'Loss for the year',
            'note' => '',
            'amount' => $netProfit,
            'link' => null,
        ];
        $groups['equity']['total'] += $netProfit;

        $difference = $groups['assets']['total'] - $groups['liabilities']['total'] - $groups['equity']['total'];

        return [
            'groups' => $groups,
            'net_assets' => $groups['assets']['total'] - $groups['liabilities']['total'],
            'difference' => $difference,
            'balanced' => round($difference, $accuracy) == 0,
        ];
    }

    /**
     * The trading margins of the year: metal priced in against metal priced out, and the making —
     * of every metal, or of $metal's lines only.
     */
    private function trading(string $from, string $to, ?int $branch, ?int $metal = null): array
    {
        $summary = app(TradingProfitService::class)->summary($from, $to, $branch, $metal);

        return [
            'gold' => $summary['gold_summary'],
            'making' => $summary['making_summary'],
            'position' => $summary['position'],
            'metal_exchange' => $summary['metal_exchange']['making'] ?? 0.0,
            'revaluation' => $summary['revaluation']['making'] ?? 0.0,
            'purity_difference' => $summary['purity_difference']['amount'] ?? 0.0,
        ];
    }

    /**
     * A metal of the year in pure grams, on both sides of its sheet of the Trial Balance: brought
     * forward, in, out and at the year end. The party openings (undated) are part of what is brought
     * forward. Gold: "Physical gold (stock)" / "Parties' gold account"; Silver: "… silver …".
     */
    private function sheet(int $metal, string $name, string $from, string $to, ?int $branch): array
    {
        $ledger = app(MetalLedgerService::class)->build($metal, $from, $to, $branch);
        $lower = mb_strtolower($name);

        $sides = [];
        foreach (['physical' => 'Physical '.$lower.' (stock)', 'party' => 'Parties\' '.$lower.' account'] as $side => $label) {
            $in = 0.0;
            $out = 0.0;
            foreach ($ledger['rows'] as $row) {
                if ($row['kind'] === 'opening') {
                    continue;
                }
                $in += (float) ($row[$side.'_in'] ?? 0);
                $out += (float) ($row[$side.'_out'] ?? 0);
            }

            $sides[$side] = [
                'label' => $label,
                'opening' => (float) ($ledger['brought_forward_balance'][$side] ?? 0),
                'in' => $in,
                'out' => $out,
                'closing' => (float) $ledger['closing'][$side],
            ];
        }

        return [
            'sides' => $sides,
            // the parties' account is positive when the company holds their metal: what is left is its own
            'own' => $sides['physical']['closing'] - $sides['party']['closing'],
        ];
    }

    /** Is the year locked by the closing date? */
    private function status(string $to, ?int $branch): array
    {
        $closing = ClosingDate::instance();
        $closedUpTo = $closing->effectiveDate($branch);

        return [
            'in_progress' => $to >= date('Y-m-d'),
            'closed' => $closing->isClosed($to, $branch),
            'closed_up_to' => $closedUpTo,
            'password_set' => $closing->passwordSet(),
        ];
    }

    // ------------------------------------------------------------------ helpers

    private function line(array $row, float $amount): array
    {
        return [
            'key' => $row['key'],
            'label' => $row['label'],
            'note' => $row['note'],
            'amount' => $amount,
            'link' => $row['link'],
        ];
    }

    private function debit(array $row): float
    {
        return (float) ($row['debit'] ?? 0);
    }

    private function credit(array $row): float
    {
        return (float) ($row['credit'] ?? 0);
    }
}

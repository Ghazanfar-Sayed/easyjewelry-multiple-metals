<?php

namespace App\Services;

use App\Models\MetalRevaluation;
use Illuminate\Support\Facades\DB;

/**
 * "Profit & Loss Statement" — the trading profit of a period the way the business sheet
 * defines it: everything that took metal **out** of the company on one side, everything that
 * brought metal **in** on the other, each split into the gold value and the making charge.
 *
 *   SELL side      Sales (Fix / Unfix)
 *                  Purchase Return (Fix / Unfix)
 *                  Metal Fixing — Sell Position     (tbl_fix_metal.type = 1)
 *
 *   BUY side       Purchase (Fix / Unfix)
 *                  Sales Return (Fix / Unfix)
 *                  Metal Fixing — Buy Position      (tbl_fix_metal.type = 0)
 *
 *   Gross profit = sell total − buy total
 *   Net profit   = gross profit + metal exchange gain + revaluation gain − expenses + other income
 *
 * Two more results of the period sit outside those two sides, because neither of them is a trade
 * with a party — both are stock the company re-weighed on its own books:
 *
 *   Metal Exchange gain & loss   tbl_exchange_metal: metal in (type 2) − metal out (type 1)
 *   Revaluation gain & loss      tbl_metal_revaluation: posted documents only (status 2)
 *
 * The rules that make the sheet work:
 *
 *  - **Fix** (invoicetype / billtype / salesreturntype / purchasereturntype = 2): the metal
 *    price was agreed on the document, so the document contributes its gold value AND its
 *    making, and its pure weight counts towards "Total Pure Fix".
 *  - **Unfix** (= 1): only the making is earned; the metal is still an open position with the
 *    party, so the gold column is 0 and the pure weight is shown but NOT counted — exactly the
 *    red figures on the guidance sheet. This is the same split tbl_party balances use
 *    (`fetchpartbals()`: unfix documents move `totalpweight` on the metal side and only
 *    `totalmaking` on the currency side).
 *  - A **Metal Fixing** is the moment an unfixed position gets a price: type 1 sells metal for
 *    currency (sell side), type 0 buys metal with currency (buy side). It has no making.
 *  - Every amount is VAT-free (`subtotal` / `subtotalmaking`, never `total` / `totalmaking`)
 *    and converted to the base currency with the document's own `exchangerate`.
 *  - "Total Pure Fix" must be the same on both sides. When it is not, the difference is metal
 *    that was priced on one side only, so part of the gross profit is an open position rather
 *    than a realised result — `position` reports it.
 *  - The sell side also shows the **making cost** of what it took out of stock (`makingCost()`),
 *    next to the making charged for it. It is for reading only and never enters a total: the
 *    making the company paid is already on the buy side, so taking it off again would count it
 *    twice.
 *
 * Expenses are the period's movement on the Expense accounts (tbl_account.type = 2), other
 * income the movement on Sales Income / Other Income (types 3 and 4), from the cheque lines
 * (tbl_expense) and the journals (tbl_journal) that post to them.
 */
class TradingProfitService
{
    /** tbl_account.type of the accounts behind the "Expenses" line. */
    private const EXPENSE_TYPES = [2];

    /** tbl_account.type of the accounts behind the "Other income" line. */
    private const INCOME_TYPES = [3, 4];

    /** Detail table and parent key of the sell-side documents, whose lines take stock out. */
    private const OUT_DETAILS = [
        'tbl_invoice' => ['tbl_invoice_details', 'invoice_id'],
        'tbl_purchase_return' => ['tbl_purchase_return_details', 'purchasereturn_id'],
    ];

    /**
     * @param  string|null  $fromdate  any legacy date format, empty = from the beginning
     * @param  string|null  $todate  any legacy date format, empty = today
     * @param  int|string|null  $branch  branch id, or 'branch' / 0 / null for every branch
     */
    public function summary(?string $fromdate, ?string $todate, int|string|null $branch = null): array
    {
        $from = todbdate($fromdate, '1970-01-01');
        $to = todbdate($todate, date('Y-m-d'));
        $range = [$from, $to];

        $sell = [
            $this->document('Sales', 'Fix', 'tbl_invoice', 'invoicetype', 2, $range, $branch),
            $this->document('Sales', 'Unfix', 'tbl_invoice', 'invoicetype', 1, $range, $branch),
            $this->document('Purchase Return', 'Fix', 'tbl_purchase_return', 'purchasereturntype', 2, $range, $branch),
            $this->document('Purchase Return', 'Unfix', 'tbl_purchase_return', 'purchasereturntype', 1, $range, $branch),
            $this->fixing('Sell Position', 1, $range, $branch),
        ];

        $buy = [
            $this->document('Purchase', 'Fix', 'tbl_bill', 'billtype', 2, $range, $branch),
            $this->document('Purchase', 'Unfix', 'tbl_bill', 'billtype', 1, $range, $branch),
            $this->document('Sales Return', 'Fix', 'tbl_sales_return', 'salesreturntype', 2, $range, $branch),
            $this->document('Sales Return', 'Unfix', 'tbl_sales_return', 'salesreturntype', 1, $range, $branch),
            $this->fixing('Buy Position', 0, $range, $branch),
        ];

        $sellTotals = $this->totals($sell);
        $buyTotals = $this->totals($buy);

        $grossProfit = $sellTotals['total'] - $buyTotals['total'];
        $expenses = $this->accountMovement(self::EXPENSE_TYPES, $range, $branch);
        $otherIncome = -1 * $this->accountMovement(self::INCOME_TYPES, $range, $branch);
        $exchange = $this->metalExchange($range, $branch);
        $revaluation = $this->revaluation($range, $branch);

        $netProfit = $grossProfit + $exchange['making'] + $revaluation['making'] - $expenses + $otherIncome;
        $makingPnl = $sellTotals['making'] - $sellTotals['making_cost'];

        return [
            'from' => $from,
            'to' => $to,
            'branch' => $this->branchLabel($branch),
            'sell' => ['rows' => $sell, 'totals' => $sellTotals],
            'buy' => ['rows' => $buy, 'totals' => $buyTotals],
            'metal_margin' => $sellTotals['gold'] - $buyTotals['gold'],
            'making_margin' => $sellTotals['making'] - $buyTotals['making'],
            'gross_profit' => $grossProfit,
            'expenses' => $expenses,
            'other_income' => $otherIncome,
            'metal_exchange' => $exchange,
            'revaluation' => $revaluation,
            'net_profit' => $netProfit,
            // the small grid under the two sides: each side's Total Pure Fix and total, the making
            // sold against its making cost, and on the last line purchase − sales on the grams and
            // sales − purchase on the amount (the metal still held and what it was paid for)
            'sides_summary' => [
                'sales' => [
                    'pure' => $sellTotals['pure'],
                    'amount' => $sellTotals['total'],
                    'making' => $sellTotals['making'],
                    'making_cost' => $sellTotals['making_cost'],
                    'pnl' => $makingPnl,
                ],
                'purchase' => ['pure' => $buyTotals['pure'], 'amount' => $buyTotals['total']],
                'difference' => [
                    'pure' => $buyTotals['pure'] - $sellTotals['pure'],
                    'amount' => $grossProfit,
                    'pnl' => $makingPnl,
                ],
            ],
            'summary' => [
                'rows' => $this->summaryRows($sellTotals, $buyTotals, $exchange, $revaluation, $expenses, $otherIncome),
                'net_profit' => $netProfit,
            ],
            'position' => [
                'sell_pure' => $sellTotals['pure'],
                'buy_pure' => $buyTotals['pure'],
                'difference' => $sellTotals['pure'] - $buyTotals['pure'],
                'balanced' => abs($sellTotals['pure'] - $buyTotals['pure']) < 1e-6,
            ],
        ];
    }

    /**
     * One Fix or Unfix line of an invoice / bill / return table.
     *
     * Fix:   gold = subtotal − subtotalmaking, making = subtotalmaking, pure counted.
     * Unfix: gold = 0, making = subtotalmaking, pure shown but not counted (the metal is still
     *        an open position, its price has not been agreed yet).
     */
    private function document(string $label, string $type, string $table, string $typeColumn, int $typeValue, array $range, int|string|null $branch): array
    {
        $fix = $typeValue === 2;

        $row = branch_scope(
            DB::table($table)->whereBetween('date', $range)->where($typeColumn, $typeValue),
            'branch',
            $branch
        )->selectRaw(
            'count(*) as documents,'
            .' coalesce(sum(totalpweight), 0) as pure,'
            .' coalesce(sum((subtotal - subtotalmaking) * exchangerate), 0) as gold,'
            .' coalesce(sum(subtotalmaking * exchangerate), 0) as making'
        )->first();

        $gold = $fix ? (float) $row->gold : 0.0;
        $making = (float) $row->making;

        return [
            'label' => $label,
            'type' => $type,
            'source' => $table,
            'documents' => (int) $row->documents,
            'pure' => (float) $row->pure,
            'pure_counted' => $fix,
            'gold' => $gold,
            'making' => $making,
            // null on the buy side: the making of a purchase IS its cost
            'making_cost' => isset(self::OUT_DETAILS[$table])
                ? $this->makingCost($table, $typeColumn, $typeValue, $range, $branch)
                : null,
            'total' => $gold + $making,
        ];
    }

    /**
     * Making cost of the lines a Sales / Purchase Return document took out of stock: the making
     * the company carried on that metal, as opposed to the making charged to the party.
     *
     *   barcoded      tbl_item_barcode.unitmaking × its gweight (as makingpnlbybarcode.php)
     *   non-barcoded  the item + branch stock rate (fetchnonbarcodemakingrate()) × the line gweight
     *
     * Stock never records the rate a non-barcoded line left at, so that one is today's
     * weighted-average rate. Stock rates are kept as they were entered, the way "Metal Stock
     * Making" on the balance sheet reads them, so no exchange rate applies.
     */
    private function makingCost(string $table, string $typeColumn, int $typeValue, array $range, int|string|null $branch): float
    {
        [$details, $parent] = self::OUT_DETAILS[$table];

        // the aggregate fetchnonbarcodemakingrate() reads, for every item + branch at once
        $rates = DB::table('tbl_item_nonbarcode')
            ->groupBy('item_id', 'branch')
            ->selectRaw('item_id, branch,'
                .' case when sum(rem_gweight) > 0 then greatest(0, sum(unitmaking * rem_gweight) / sum(rem_gweight)) else 0 end as rate');

        $query = DB::table($details.' as d')
            ->join($table.' as h', 'h.id', '=', 'd.'.$parent)
            ->join('tbl_item as i', 'i.id', '=', 'd.item_id')
            ->leftJoin('tbl_item_barcode as b', 'b.id', '=', 'd.item_details_id')
            ->leftJoinSub($rates, 'n', fn ($join) => $join->on('n.item_id', '=', 'd.item_id')->on('n.branch', '=', 'd.branch'))
            ->whereBetween('h.date', $range)
            ->where('h.'.$typeColumn, $typeValue);

        return (float) branch_scope($query, 'h.branch', $branch)->sum(DB::raw(
            'case when i.barcodeable = 1 then coalesce(b.unitmaking * b.gweight, 0)'
            .' else coalesce(n.rate, 0) * d.gweight end'
        ));
    }

    /** A Metal Fixing line: pure weight and the agreed amount, never a making charge. */
    private function fixing(string $type, int $typeValue, array $range, int|string|null $branch): array
    {
        $row = branch_scope(
            DB::table('tbl_fix_metal')->whereBetween('date', $range)->where('type', $typeValue),
            'branch',
            $branch
        )->selectRaw(
            'count(*) as documents,'
            .' coalesce(sum(pweight), 0) as pure,'
            .' coalesce(sum(amount * exchangerate), 0) as gold'
        )->first();

        $gold = (float) $row->gold;

        return [
            'label' => 'Metal Fixing',
            'type' => $type,
            'source' => 'tbl_fix_metal',
            'documents' => (int) $row->documents,
            'pure' => (float) $row->pure,
            'pure_counted' => true,
            'gold' => $gold,
            'making' => 0.0,
            'making_cost' => 0.0,
            'total' => $gold,
        ];
    }

    /** "Total Pure Fix" of a side: the unfixed pure weights are deliberately left out. */
    private function totals(array $rows): array
    {
        $totals = ['pure' => 0.0, 'pure_unfixed' => 0.0, 'gold' => 0.0, 'making' => 0.0, 'making_cost' => 0.0, 'total' => 0.0];

        foreach ($rows as $row) {
            $totals[$row['pure_counted'] ? 'pure' : 'pure_unfixed'] += $row['pure'];
            $totals['gold'] += $row['gold'];
            $totals['making'] += $row['making'];
            $totals['making_cost'] += $row['making_cost'] ?? 0.0;
            $totals['total'] += $row['total'];
        }

        return $totals;
    }

    /**
     * Metal Exchange gain & loss.
     *
     * An exchange re-weighs stock the company already owns into other pieces, so no metal leaves
     * the business and no price is agreed with anybody: what it produces is the difference
     * between the metal that came back in (tbl_exchange_metal_details.type = 2) and the metal
     * that went out of stock (type 1), and the same difference on the making. The gold column of
     * this line is therefore deliberately empty — an exchange has no gold value of its own, only
     * a weight and a making.
     */
    private function metalExchange(array $range, int|string|null $branch): array
    {
        $query = DB::table('tbl_exchange_metal_details as d')
            ->join('tbl_exchange_metal as m', 'm.id', '=', 'd.exchange_metal_id')
            ->whereBetween('m.date', $range);

        // scoped on the document's branch, the way every other line of this report reads one
        $row = branch_scope($query, 'm.branch', $branch)->selectRaw(
            'count(distinct m.id) as documents,'
            .' coalesce(sum(case when d.type = 2 then d.pweight else 0 end), 0) as pure_in,'
            .' coalesce(sum(case when d.type = 1 then d.pweight else 0 end), 0) as pure_out,'
            .' coalesce(sum(case when d.type = 2 then d.totalmaking else 0 end), 0) as making_in,'
            .' coalesce(sum(case when d.type = 1 then d.totalmaking else 0 end), 0) as making_out'
        )->first();

        return [
            'documents' => (int) $row->documents,
            'pure_in' => (float) $row->pure_in,
            'pure_out' => (float) $row->pure_out,
            'making_in' => (float) $row->making_in,
            'making_out' => (float) $row->making_out,
            'pure' => (float) $row->pure_in - (float) $row->pure_out,
            'making' => (float) $row->making_in - (float) $row->making_out,
        ];
    }

    /**
     * Revaluation gain & loss.
     *
     * A posted Metal Revaluation (status 2) re-weighs stock that is already on the books and
     * re-states its making, so the document IS the gain or the loss: the signed difference
     * between its new figures and its old ones. A draft (status 1) has touched no stock —
     * App\Services\MetalRevaluationWriter only writes on "Approve & Post" — so it stays out.
     */
    private function revaluation(array $range, int|string|null $branch): array
    {
        $row = branch_scope(
            DB::table('tbl_metal_revaluation')
                ->whereBetween('date', $range)
                ->where('status', MetalRevaluation::STATUS_POSTED),
            'branch',
            $branch
        )->selectRaw(
            'count(*) as documents,'
            .' coalesce(sum(new_pweight - old_pweight), 0) as pure,'
            .' coalesce(sum(new_gweight - old_gweight), 0) as gross,'
            .' coalesce(sum(amount_difference), 0) as making'
        )->first();

        return [
            'documents' => (int) $row->documents,
            'pure' => (float) $row->pure,
            'gross' => (float) $row->gross,
            'making' => (float) $row->making,
        ];
    }

    /**
     * The "Summary Report — Profit & Loss" grid at the foot of the page: one line per figure of
     * the business guidance sheet, each with a metal weight, a gold amount and a making / money
     * amount.
     *
     * The two amount columns of the lines marked `counted` add up to exactly the net profit,
     * which is what "sum all" means on the sheet: Sales and Purchase are the inputs of Gross
     * Profit, not addends of their own, so they are shown but never summed.
     *
     * A null cell is a figure that does not exist for that line and the sheet leaves it blank:
     * an exchange and a revaluation have no gold value, and an expense or an income has no
     * weight at all (tbl_expense and tbl_journal are money only).
     *
     * The metal column of Gross Profit is purchase − sales, the other way round from the two
     * amount columns: what the company is left with is the metal it bought and did not sell.
     */
    private function summaryRows(array $sell, array $buy, array $exchange, array $revaluation, float $expenses, float $otherIncome): array
    {
        $rows = [
            [
                'label' => 'Sales',
                'note' => 'metal and making that left the company',
                'metal' => $sell['pure'],
                'gold' => $sell['gold'],
                'amount' => $sell['making'],
                'counted' => false,
            ],
            [
                'label' => 'Purchase',
                'note' => 'metal and making that came in',
                'metal' => $buy['pure'],
                'gold' => $buy['gold'],
                'amount' => $buy['making'],
                'counted' => false,
            ],
            [
                'label' => 'Gross Profit',
                'note' => 'metal: purchase − sales · gold and making: sales − purchase',
                'metal' => $buy['pure'] - $sell['pure'],
                'gold' => $sell['gold'] - $buy['gold'],
                'amount' => $sell['making'] - $buy['making'],
                'counted' => true,
            ],
            [
                'label' => 'Metal Exchange Gain & Loss',
                'note' => 'metal in − metal out on the exchanges of the period',
                'metal' => $exchange['pure'],
                'gold' => null,
                'amount' => $exchange['making'],
                'counted' => true,
            ],
            [
                'label' => 'Revaluation Gain & Loss',
                'note' => 'posted metal revaluations: the new weight and making less the old',
                'metal' => $revaluation['pure'],
                'gold' => null,
                'amount' => $revaluation['making'],
                'counted' => true,
            ],
            [
                'label' => 'All Expenses',
                'note' => 'cheques and journals on Expense accounts, VAT free',
                'metal' => null,
                'gold' => null,
                'amount' => -1 * $expenses,
                'counted' => true,
            ],
        ];

        // the sheet has no Other Income line; it only appears when the period has one, because
        // leaving it out would stop the amount columns adding up to the net profit below them
        if (abs($otherIncome) > 0) {
            $rows[] = [
                'label' => 'Other Income',
                'note' => 'Sales Income / Other Income accounts',
                'metal' => null,
                'gold' => null,
                'amount' => $otherIncome,
                'counted' => true,
            ];
        }

        return $rows;
    }

    /**
     * Net movement on the accounts of the given tbl_account.type in the period, in the base
     * currency and VAT-free: cheque lines booked on the account (tbl_expense.expense_account)
     * plus journals into it, minus journals out of it — the same sources fetchaccountbals()
     * uses for an account balance.
     */
    private function accountMovement(array $accountTypes, array $range, int|string|null $branch): float
    {
        // Accounts are matched on type only, never on their own branch: a cheque belongs to the
        // branch of its document (tbl_expense_main.branch), which is how the daily report and the
        // VAT report read it, and a branch may well post to an account set up in another one.
        $ids = DB::table('tbl_account')->whereIn('type', $accountTypes)->pluck('id')->all();

        if ($ids === []) {
            return 0.0;
        }

        // The two columns of tbl_expense are named the opposite way round to what they hold:
        // `expense_account` is the BANK the cheque is drawn on (enterexpense.php fills it from
        // fetchselectaccount($branch, 1) and fetchaccountbals() subtracts the total from it),
        // while `bank_account` is the expense / income account being charged (filled from
        // fetchselectaccount($branch, 2), and added to). The cost of the period is therefore on
        // `bank_account`.
        $cheques = DB::table('tbl_expense as e')
            ->join('tbl_expense_main as m', 'm.id', '=', 'e.expense_id')
            ->whereBetween('e.date', $range)
            ->whereIn('e.bank_account', $ids);

        $cheques = (float) branch_scope($cheques, 'm.branch', $branch)->sum(DB::raw('e.subtotal * e.exchangerate'));

        $journalIn = $this->journals('to_account', 'to_party', $ids, $range, $branch);
        $journalOut = $this->journals('from_account', 'from_party', $ids, $range, $branch);

        return $cheques + $journalIn - $journalOut;
    }

    private function journals(string $accountColumn, string $partyColumn, array $ids, array $range, int|string|null $branch): float
    {
        $query = DB::table('tbl_journal')
            ->whereBetween('date', $range)
            ->where($partyColumn, 0)
            ->whereIn($accountColumn, $ids);

        return (float) branch_scope($query, 'branch', $branch)->sum(DB::raw('amount * exchangerate'));
    }

    private function branchLabel(int|string|null $branch): string
    {
        if ($branch === null || $branch === '' || ! is_numeric($branch) || (int) $branch === 0) {
            return 'All branches';
        }

        return (string) fetchbranchname((int) $branch);
    }
}

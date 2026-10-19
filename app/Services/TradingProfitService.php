<?php

namespace App\Services;

use Illuminate\Support\Facades\DB;

/**
 * "Profit & Loss Calculation" — the trading profit of a period the way the business sheet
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
 *   Net profit   = gross profit − expenses + other income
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
            'net_profit' => $grossProfit - $expenses + $otherIncome,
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
            'total' => $gold + $making,
        ];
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
            'total' => $gold,
        ];
    }

    /** "Total Pure Fix" of a side: the unfixed pure weights are deliberately left out. */
    private function totals(array $rows): array
    {
        $totals = ['pure' => 0.0, 'pure_unfixed' => 0.0, 'gold' => 0.0, 'making' => 0.0, 'total' => 0.0];

        foreach ($rows as $row) {
            $totals[$row['pure_counted'] ? 'pure' : 'pure_unfixed'] += $row['pure'];
            $totals['gold'] += $row['gold'];
            $totals['making'] += $row['making'];
            $totals['total'] += $row['total'];
        }

        return $totals;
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

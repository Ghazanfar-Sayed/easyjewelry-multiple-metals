<?php

namespace App\Services;

use App\Models\MetalRevaluation;
use App\Support\IncomeDocument;
use App\Support\Metal;
use App\Support\PurityDifference;
use App\Support\VoidedDocument;
use Illuminate\Database\Query\Builder;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * "Profit & Loss Statement" — the trading profit of a period the way the business sheet
 * defines it: everything that took metal **out** of the company on one side, everything that
 * brought metal **in** on the other, each split into the gold value and the making charge.
 *
 *   SELL side      Sales (Fix / Unfix)
 *                  Purchase Return (Fix / Unfix)
 *                  Metal Fixing — Sell Position     (tbl_fix_metal.type = 1)
 *
 *   BUY side       Purchase (Fix)                   gold value only, no making
 *                  Sales Return (Fix)
 *                  Metal Fixing — Buy Position      (tbl_fix_metal.type = 0)
 *
 *   Gross profit = sell total − buy total
 *   Net profit   = gross profit + metal exchange gain + revaluation gain + purity difference
 *                  − expenses + other income
 *
 * Three more results of the period sit outside those two sides, because none of them is a trade
 * with a party — the first two are stock the company re-weighed on its own books, the third metal
 * it bought at another purity than the item's standard one:
 *
 *   Metal Exchange gain & loss   tbl_exchange_metal: metal in (type 2) − metal out (type 1)
 *   Revaluation gain & loss      tbl_metal_revaluation: posted documents only (status 2)
 *   Purity Difference            purchases less their returns, Fix and Unfix in grams, Fix in money
 *                                (App\Support\PurityDifference); the purchase lines themselves carry
 *                                the metal at the standard purity, as the stock does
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
 *  - The **buy side is priced gold only** (`goldOnly()`): Unfix purchases and sales returns are
 *    left out, since they move an open weight and a making but pay no price for metal, and the
 *    making on the Fix lines is not counted, so every buy line's total is its gold value.
 *  - The sell side also shows the **making cost** of what it took out of stock (`makingCost()`),
 *    next to the making charged for it. It never enters a side's total; `making_summary` sets
 *    it against the making charged.
 *  - **Stones** (App\Support\Stones): a document's stone value (`totalstonevalue`, Fix or Unfix)
 *    is neither metal nor making: gold = subtotal − subtotalmaking − totalstonevalue, and the
 *    sell side earns the stones as their own figure (`stones`, part of the side's total, like the
 *    making). The buy side, priced metal only, leaves them out like the making.
 *
 * Expenses are the period's movement on the Expense accounts (tbl_account.type = 2), other
 * income the movement on Sales Income / Other Income (types 3 and 4), from the cheque lines
 * (tbl_expense), the Income Debit / Credit lines (tbl_income) and the journals (tbl_journal) that
 * post to them.
 *
 * Metal types (summary()'s $metal; null = every metal, the report exactly as it always was): a metal
 * tab counts only that metal's part of every document, so grams of different metals are never added.
 *
 *  - invoices, bills, returns and metal revaluations are split by their LINES (tbl_item.metal_type_id):
 *    a metal other than Gold takes the pure weight, subtotal and making of its own lines; Gold takes
 *    the document's figures less the lines of the other metals (headers()) — the Trial Balance rule
 *    for weight (MetalLedgerService::share()), here also for the VAT-free subtotal and making, which
 *    are the sums of the lines anyway. So Gold-only data reads exactly as before on the Gold tab, and
 *    the metal tabs add up to "All metals";
 *  - a Metal Fixing by its own tbl_fix_metal.metal_type_id, a Metal Exchange and the Making Cost by
 *    the item of each line;
 *  - goldOnly() keeps its meaning per metal: the buy side is the PRICED metal that came in — Fix
 *    purchases and Fix sales returns of that metal at the price on their lines (subtotal − making),
 *    and the buy fixings of that metal — never their making and never an Unfix document;
 *  - expenses and other income belong to no metal: they are on "All metals" only (0 on a metal tab,
 *    `overheads_on_all`), as are round off and VAT, which this report never reads.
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

    /** Lines table and parent key of every document a metal tab splits by its lines (headers()). */
    private const LINES = [
        'tbl_invoice' => ['tbl_invoice_details', 'invoice_id'],
        'tbl_bill' => ['tbl_bill_details', 'bill_id'],
        'tbl_sales_return' => ['tbl_sales_return_details', 'salesreturn_id'],
        'tbl_purchase_return' => ['tbl_purchase_return_details', 'purchasereturn_id'],
        'tbl_metal_revaluation' => ['tbl_metal_revaluation_details', 'revaluation_id'],
    ];

    /** Header column => the line column it is the sum of, on the trade documents. */
    private const DOCUMENT_SPLIT = ['totalpweight' => 'pweight', 'subtotal' => 'subtotal', 'subtotalmaking' => 'totalmaking', 'totalstonevalue' => 'stone_value'];

    /** The two more a purchase and its return have (App\Support\PurityDifference). */
    private const PURITY_SPLIT = ['totalpuritydiff' => 'purity_diff', 'totalpuritydiffvalue' => 'purity_diff_value'];

    /** The same on a metal revaluation (its lines carry the header's own column names). */
    private const REVALUATION_SPLIT = [
        'old_pweight' => 'old_pweight', 'new_pweight' => 'new_pweight',
        'old_gweight' => 'old_gweight', 'new_gweight' => 'new_gweight',
        'amount_difference' => 'amount_difference',
    ];

    /** @var array<string, list<string>> */
    private static array $columns = [];

    /**
     * @param  string|null  $fromdate  any legacy date format, empty = from the beginning
     * @param  string|null  $todate  any legacy date format, empty = today
     * @param  int|string|null  $branch  branch id, or 'branch' / 0 / null for every branch
     * @param  int|null  $metal  a metal type (App\Support\Metal): count only that metal's part of every
     *                           document; null = every metal (see the class comment)
     */
    public function summary(?string $fromdate, ?string $todate, int|string|null $branch = null, ?int $metal = null): array
    {
        $from = todbdate($fromdate, '1970-01-01');
        $to = todbdate($todate, date('Y-m-d'));
        $range = [$from, $to];

        $sell = [
            $this->document('Sales', 'Fix', 'tbl_invoice', 'invoicetype', 2, $range, $branch, $metal),
            $this->document('Sales', 'Unfix', 'tbl_invoice', 'invoicetype', 1, $range, $branch, $metal),
            $this->document('Purchase Return', 'Fix', 'tbl_purchase_return', 'purchasereturntype', 2, $range, $branch, $metal),
            $this->document('Purchase Return', 'Unfix', 'tbl_purchase_return', 'purchasereturntype', 1, $range, $branch, $metal),
            $this->fixing('Sell Position', 1, $range, $branch, $metal),
        ];

        $buy = array_map($this->goldOnly(...), [
            $this->document('Purchase', 'Fix', 'tbl_bill', 'billtype', 2, $range, $branch, $metal),
            $this->document('Sales Return', 'Fix', 'tbl_sales_return', 'salesreturntype', 2, $range, $branch, $metal),
            $this->fixing('Buy Position', 0, $range, $branch, $metal),
        ]);

        $sellTotals = $this->totals($sell);
        $buyTotals = $this->totals($buy);

        // expenses and other income belong to no metal: "All metals" only
        $overheadsOnAll = $metal !== null;

        $grossProfit = $sellTotals['total'] - $buyTotals['total'];
        $expenses = $overheadsOnAll ? 0.0 : $this->accountMovement(self::EXPENSE_TYPES, $range, $branch);
        $otherIncome = $overheadsOnAll ? 0.0 : -1 * $this->accountMovement(self::INCOME_TYPES, $range, $branch);
        $exchange = $this->metalExchange($range, $branch, $metal);
        $revaluation = $this->revaluation($range, $branch, $metal);
        $purity = $this->purityDifference($range, $branch, $metal);

        $netProfit = $grossProfit + $exchange['making'] + $revaluation['making'] + $purity['amount'] - $expenses + $otherIncome;

        return [
            'from' => $from,
            'to' => $to,
            'branch' => $this->branchLabel($branch),
            // the metal counted (null = every metal) and its name
            'metal' => $metal,
            'metal_label' => $metal === null ? null : Metal::label($metal, Metal::options()),
            // true on a metal: expenses and other income are 0 here, they are on "All metals" only
            'overheads_on_all' => $overheadsOnAll,
            'sell' => ['rows' => $sell, 'totals' => $sellTotals],
            'buy' => ['rows' => $buy, 'totals' => $buyTotals],
            'metal_margin' => $sellTotals['gold'] - $buyTotals['gold'],
            'making_margin' => $sellTotals['making'] - $buyTotals['making'],
            'gross_profit' => $grossProfit,
            'expenses' => $expenses,
            'other_income' => $otherIncome,
            'metal_exchange' => $exchange,
            'revaluation' => $revaluation,
            'purity_difference' => $purity,
            'net_profit' => $netProfit,
            // a metal tab carries no expenses / other income, so its bottom line is not a net profit
            'net_profit_label' => $overheadsOnAll ? 'Profit before expenses' : 'Net Profit',
            // "Gold Summary" under the two sides: each side's Total Pure Fix and gold value, and on
            // the last line purchase − sales on the grams and sales − purchase on the amount (the
            // metal still held and what it was paid for); the making has its own summary below
            'gold_summary' => [
                'sales' => ['pure' => $sellTotals['pure'], 'amount' => $sellTotals['gold']],
                'purchase' => ['pure' => $buyTotals['pure'], 'amount' => $buyTotals['gold']],
                'difference' => [
                    'pure' => $buyTotals['pure'] - $sellTotals['pure'],
                    'amount' => $sellTotals['gold'] - $buyTotals['gold'],
                ],
            ],
            // "Making Summary": the making charged on what went out against the making the
            // company carried on it (the sell side's Making Cost)
            'making_summary' => [
                'cost' => $sellTotals['making_cost'],
                'sell' => $sellTotals['making'],
                'pnl' => $sellTotals['making'] - $sellTotals['making_cost'],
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
     * Fix:   gold = subtotal − subtotalmaking − totalstonevalue, making = subtotalmaking, pure counted.
     * Unfix: gold = 0, making = subtotalmaking, pure shown but not counted (the metal is still
     *        an open position, its price has not been agreed yet).
     * Both:  stones = totalstonevalue (App\Support\Stones), part of the total.
     * A purchase and its return: pure and gold at the standard purity, the difference with the actual one is
     * purityDifference()'s.
     */
    private function document(string $label, string $type, string $table, string $typeColumn, int $typeValue, array $range, int|string|null $branch, ?int $metal = null): array
    {
        $fix = $typeValue === 2;
        $purity = PurityDifference::on($table);
        [$grams, $value] = $purity ? ['totalpuritydiff', 'totalpuritydiffvalue'] : ['0', '0'];

        $row = branch_scope(
            VoidedDocument::notVoided($this->headers($table, $metal, $range, self::DOCUMENT_SPLIT + ($purity ? self::PURITY_SPLIT : [])))->whereBetween('date', $range)->where($typeColumn, $typeValue),
            'branch',
            $branch
        )->selectRaw(
            'count(*) as documents,'
            ." coalesce(sum(totalpweight - {$grams}), 0) as pure,"
            ." coalesce(sum((subtotal - subtotalmaking - coalesce(totalstonevalue, 0) - {$value}) * exchangerate), 0) as gold,"
            .' coalesce(sum(subtotalmaking * exchangerate), 0) as making,'
            .' coalesce(sum(coalesce(totalstonevalue, 0) * exchangerate), 0) as stones'
        )->first();

        $gold = $fix ? (float) $row->gold : 0.0;
        $making = (float) $row->making;
        $stones = (float) $row->stones;

        return [
            'label' => $label,
            'type' => $type,
            'source' => $table,
            'documents' => (int) $row->documents,
            'pure' => (float) $row->pure,
            'pure_counted' => $fix,
            'gold' => $gold,
            'making' => $making,
            'stones' => $stones,
            // null on the buy side, which carries no making
            'making_cost' => isset(self::OUT_DETAILS[$table])
                ? $this->makingCost($table, $typeColumn, $typeValue, $range, $branch, $metal)
                : null,
            'total' => $gold + $making + $stones,
        ];
    }

    /** What the pieces on the invoices of a period cost in making, Fix and Unfix together (see makingCost()). */
    public function salesMakingCost(array $range, int|string|null $branch = null, ?int $metal = null): float
    {
        return $this->makingCost('tbl_invoice', 'invoicetype', 1, $range, $branch, $metal)
            + $this->makingCost('tbl_invoice', 'invoicetype', 2, $range, $branch, $metal);
    }

    /**
     * Making cost of the lines a Sales / Purchase Return document took out of stock: the making
     * the company carried on that metal, as opposed to the making charged to the party.
     *
     *   barcoded      tbl_item_barcode.unitmaking × its gweight (as the legacy makingpnlbybarcode.php)
     *   non-barcoded  the item + branch stock rate (fetchnonbarcodemakingrate()) × the line gweight
     *
     * Stock never records the rate a non-barcoded line left at, so that one is today's
     * weighted-average rate. Once the item + branch is sold out that average is 0 / 0, so the
     * rate its stock rows still carry is used instead: a stock OUT leaves the rate alone, so that
     * is the rate the last of it left at (until new stock arrives and blends a new one). Stock
     * rates are kept as they were entered, the way "Metal Stock Making" on the balance sheet
     * reads them, so no exchange rate applies.
     */
    private function makingCost(string $table, string $typeColumn, int $typeValue, array $range, int|string|null $branch, ?int $metal = null): float
    {
        [$details, $parent] = self::OUT_DETAILS[$table];

        // the aggregate fetchnonbarcodemakingrate() reads, for every item + branch at once, except
        // that nothing on hand falls back to the rate left on the rows instead of 0 (that helper
        // keeps its 0: the stock writers depend on it)
        $rates = DB::table('tbl_item_nonbarcode')
            ->groupBy('item_id', 'branch')
            ->selectRaw('item_id, branch,'
                .' case when sum(rem_gweight) > 0 then greatest(0, sum(unitmaking * rem_gweight) / sum(rem_gweight))'
                .' else greatest(0, avg(unitmaking)) end as rate');

        $query = DB::table($details.' as d')
            ->join($table.' as h', fn ($join) => VoidedDocument::notVoided($join->on('h.id', '=', 'd.'.$parent), 'h'))
            ->join('tbl_item as i', 'i.id', '=', 'd.item_id')
            ->leftJoin('tbl_item_barcode as b', 'b.id', '=', 'd.item_details_id')
            ->leftJoinSub($rates, 'n', fn ($join) => $join->on('n.item_id', '=', 'd.item_id')->on('n.branch', '=', 'd.branch'))
            ->whereBetween('h.date', $range)
            ->where('h.'.$typeColumn, $typeValue);

        // a metal tab: the lines of that metal's items only
        Metal::whereItemMetal($query, $metal, 'd.item_id');

        return (float) branch_scope($query, 'h.branch', $branch)->sum(DB::raw(
            'case when i.barcodeable = 1 then coalesce(b.unitmaking * b.gweight, 0)'
            .' else coalesce(n.rate, 0) * d.gweight end'
        ));
    }

    /**
     * A buy-side line: the price paid for the metal, its making and stones left out. On a metal tab the line
     * already holds only that metal's Fix lines (or fixings), so the rule reads the same per metal.
     */
    private function goldOnly(array $row): array
    {
        return array_merge($row, ['making' => 0.0, 'stones' => 0.0, 'total' => $row['gold']]);
    }

    /** A Metal Fixing line: pure weight and the agreed amount, never a making charge. */
    private function fixing(string $type, int $typeValue, array $range, int|string|null $branch, ?int $metal = null): array
    {
        $row = branch_scope(
            Metal::whereMetal(DB::table('tbl_fix_metal'), $metal)->whereBetween('date', $range)->where('type', $typeValue),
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
            'stones' => 0.0,
            'making_cost' => 0.0,
            'total' => $gold,
        ];
    }

    /** "Total Pure Fix" of a side: the unfixed pure weights are deliberately left out. */
    private function totals(array $rows): array
    {
        $totals = ['pure' => 0.0, 'pure_unfixed' => 0.0, 'gold' => 0.0, 'making' => 0.0, 'stones' => 0.0, 'making_cost' => 0.0, 'total' => 0.0];

        foreach ($rows as $row) {
            $totals[$row['pure_counted'] ? 'pure' : 'pure_unfixed'] += $row['pure'];
            $totals['gold'] += $row['gold'];
            $totals['making'] += $row['making'];
            $totals['stones'] += $row['stones'] ?? 0.0;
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
    private function metalExchange(array $range, int|string|null $branch, ?int $metal = null): array
    {
        $query = DB::table('tbl_exchange_metal_details as d')
            ->join('tbl_exchange_metal as m', 'm.id', '=', 'd.exchange_metal_id')
            ->whereBetween('m.date', $range);

        // a metal tab: the lines of that metal's items only
        Metal::whereItemMetal($query, $metal, 'd.item_id');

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
     *
     * These are the header totals as drafted: post() leaves them alone and does not record the
     * locked or stale lines it skips, so a partly applied document counts here in full.
     */
    private function revaluation(array $range, int|string|null $branch, ?int $metal = null): array
    {
        $row = branch_scope(
            $this->headers('tbl_metal_revaluation', $metal, $range, self::REVALUATION_SPLIT)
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
     * Purity Difference gain & loss (App\Support\PurityDifference): the metal bought at a purity above the item's
     * standard one is a loss (grams and money below zero), below it a gain; a purchase return takes its part back.
     * Every purchase counts in grams, only a Fix one in money: the grams of an Unfix purchase have no price yet.
     *
     * @return array{documents: int, pure: float, amount: float}
     */
    private function purityDifference(array $range, int|string|null $branch, ?int $metal = null): array
    {
        $out = ['documents' => 0, 'pure' => 0.0, 'amount' => 0.0];
        foreach (['tbl_bill' => -1, 'tbl_purchase_return' => 1] as $table => $sign) {
            $row = branch_scope(
                VoidedDocument::notVoided($this->headers($table, $metal, $range, self::DOCUMENT_SPLIT + self::PURITY_SPLIT))
                    ->whereBetween('date', $range)
                    ->where(fn ($q) => $q->where('totalpuritydiff', '<>', 0)->orWhere('totalpuritydiffvalue', '<>', 0)),
                'branch',
                $branch
            )->selectRaw(
                'count(*) as documents,'
                .' coalesce(sum(totalpuritydiff), 0) as pure,'
                .' coalesce(sum(totalpuritydiffvalue * exchangerate), 0) as amount'
            )->first();

            $out['documents'] += (int) $row->documents;
            $out['pure'] += $sign * (float) $row->pure;
            $out['amount'] += $sign * (float) $row->amount;
        }

        return $out;
    }

    /**
     * Net movement on the accounts of the given tbl_account.type in the period, in the base
     * currency and VAT-free: cheque lines booked on the account (tbl_expense.expense_account)
     * and Income Debit / Credit lines (tbl_income, credit-negative) plus journals into it, minus journals out of it — the same sources fetchaccountbals()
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

        // FTA plan R1.2: VAT marked "not recoverable" is part of the cost
        $cheques = (float) branch_scope($cheques, 'm.branch', $branch)->sum(DB::raw('(e.subtotal + case when coalesce(e.vat_recoverable, 1) = 0 then e.total - e.subtotal else 0 end) * e.exchangerate'));

        // Income Debit / Credit lines (App\Support\IncomeDocument), VAT-free, at the document's rate, in the
        // branch of the document: Debit party credits the income account (a negative movement, more income),
        // Credit party gives the income back and debits it
        $incomes = DB::table('tbl_income as l')
            ->join('tbl_income_main as m', 'm.id', '=', 'l.income_id')
            ->whereBetween('m.date', $range)
            ->whereIn('l.account', $ids);
        $incomes = (float) branch_scope($incomes, 'm.branch', $branch)->sum(DB::raw(
            '(case when m.direction = '.IncomeDocument::CREDIT_PARTY.' then l.subtotal else -l.subtotal end) * coalesce(m.exchangerate, 1)'
        ));

        $journalIn = $this->journals('to_account', 'to_party', $ids, $range, $branch);
        $journalOut = $this->journals('from_account', 'from_party', $ids, $range, $branch);

        return $cheques + $incomes + $journalIn - $journalOut;
    }

    private function journals(string $accountColumn, string $partyColumn, array $ids, array $range, int|string|null $branch): float
    {
        $query = DB::table('tbl_journal')
            ->whereBetween('date', $range)
            ->where($partyColumn, 0)
            ->whereIn($accountColumn, $ids);

        return (float) branch_scope($query, 'branch', $branch)->sum(DB::raw('amount * exchangerate'));
    }

    /**
     * The header table, or on a metal tab its per-metal copy under the same name: the columns of
     * $split (header column => line column) replaced by that metal's share, every other column as it
     * is. Another metal: the sums of its own lines, only the documents with such a line. Gold: the
     * header less the lines of the other metals (so a line without a known item, and any figure no line
     * carries, stay on Gold), every document but one made only of other metals' lines.
     *
     * @param  array<string, string>  $split
     */
    private function headers(string $table, ?int $metal, array $range, array $split): Builder
    {
        if ($metal === null) {
            return DB::table($table);
        }

        [$details, $key] = self::LINES[$table];

        $mine = TradeReportMetal::sql('i.metal_type_id', $metal);
        $others = array_values(array_diff(array_keys(Metal::all()), [Metal::GOLD]));
        $othersSql = $others === [] ? '1=0' : '(i.metal_type_id is not null and i.metal_type_id in ('.implode(', ', array_map('intval', $others)).'))';

        $sums = [
            "coalesce(sum(case when {$mine} then 1 else 0 end), 0) as mine_n",
            "coalesce(sum(case when {$othersSql} then 1 else 0 end), 0) as others_n",
        ];
        foreach (array_unique($split) as $line) {
            $sums[] = "coalesce(sum(case when {$mine} then coalesce(d.{$line}, 0) else 0 end), 0) as `mine_{$line}`";
            $sums[] = "coalesce(sum(case when {$othersSql} then coalesce(d.{$line}, 0) else 0 end), 0) as `others_{$line}`";
        }

        // only the lines of the documents of the period
        $lines = DB::table($details.' as d')
            ->join($table.' as p', 'p.id', '=', 'd.'.$key)
            ->leftJoin('tbl_item as i', 'i.id', '=', 'd.item_id')
            ->whereBetween('p.date', $range)
            ->groupBy('d.'.$key)
            ->select('d.'.$key.' as doc')
            ->selectRaw(implode(', ', $sums));

        $gold = $metal === Metal::GOLD;
        $query = DB::table($table.' as h')->leftJoinSub($lines, 's', 's.doc', '=', 'h.id')->whereBetween('h.date', $range);
        $leftover = [];

        foreach (self::$columns[$table] ??= Schema::getColumnListing($table) as $column) {
            if (! isset($split[$column])) {
                $query->addSelect('h.'.$column);

                continue;
            }

            $line = $split[$column];
            $value = $gold ? "coalesce(h.{$column}, 0) - coalesce(s.`others_{$line}`, 0)" : "coalesce(s.`mine_{$line}`, 0)";
            $query->selectRaw($value.' as `'.$column.'`');
            $leftover[] = "({$value}) <> 0";
        }

        $query->whereRaw($gold
            ? '(coalesce(s.mine_n, 0) > 0 or coalesce(s.others_n, 0) = 0 or '.implode(' or ', $leftover).')'
            : 'coalesce(s.mine_n, 0) > 0');

        return DB::query()->fromSub($query, $table);
    }

    private function branchLabel(int|string|null $branch): string
    {
        if ($branch === null || $branch === '' || ! is_numeric($branch) || (int) $branch === 0) {
            return 'All branches';
        }

        return (string) fetchbranchname((int) $branch);
    }
}

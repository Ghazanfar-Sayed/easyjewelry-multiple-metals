<?php

namespace App\Services;

use App\Support\IncomeDocument;
use Illuminate\Support\Facades\DB;

/**
 * "How the Difference is made up" under the Balance Sheet (Classic balancesheet1, Filament
 * Reports\BalanceSheet): from what the sales brought in, tax included, down to the sheet's Difference.
 *
 * Selling gold does not leave the Difference at the amount received: the sheet keeps gold in grams, so
 * the grams go down and the money goes up, the VAT in that money is owed (the VAT Liability row), and the
 * making of the pieces sold has left Metal Stock Making. Expenses leave the bank for an account that
 * is not on the sheet (a post dated cheque: owed on the sheet until the bank pays it, the same amount), and an Income Debit / Credit charges a party for income that is not on it either. Everything else that moves the Difference (gold bought for money, returns,
 * fixings, exchanges, an opening that does not balance, rounding) is the last line, worked out as what is left, so
 * the lines always add up to the Difference.
 */
class BalanceSheetDifference
{
    public const TITLE = 'How the Difference is made up';

    public function __construct(private TradingProfitService $trading) {}

    /**
     * @param  float  $difference  the sheet's Difference, base currency
     * @param  float  $vatLiability  the sheet's VAT Liability row (VAT owed is negative)
     * @param  string|null  $todate  the sheet's To date, empty = today
     * @return array<int, array{label: string, amount: float}>
     */
    public function lines(float $difference, float $vatLiability, ?string $todate = null): array
    {
        $range = ['1970-01-01', todbdate($todate, date('Y-m-d'))];

        // what the party is charged: an Unfix invoice leaves its gold owed in grams, so only its making
        $sales = (float) DB::table('tbl_invoice')->whereBetween('date', $range)
            ->sum(DB::raw('case when invoicetype = 2 then total else totalmaking end * exchangerate'));

        $received = (float) DB::table('tbl_transaction_currency as t')
            ->join('tbl_currency as c', 'c.id', '=', 't.currency')
            ->where('t.type', 2)
            ->where(fn ($query) => $query->where('t.invoiceidpaid', '<>', 0)->orWhere('t.invoiceidpaidvat', '<>', 0))
            ->whereBetween('t.date', $range)
            ->sum(DB::raw('t.amount * c.exchange_rate'));

        $making = -$this->trading->salesMakingCost($range);

        // tbl_expense names its columns backwards: bank_account is the account charged. With its VAT, as
        // the sales are: the bank paid all of it, and $vatLiability takes the VAT back out
        $expenses = -(float) DB::table('tbl_expense as e')
            ->join('tbl_expense_main as m', 'm.id', '=', 'e.expense_id')
            ->join('tbl_account as a', 'a.id', '=', 'e.bank_account')
            ->where('a.type', 2)
            ->whereBetween('m.date', $range)
            ->sum(DB::raw('e.total * m.exchangerate'));

        // Income Debit / Credit (App\Support\IncomeDocument): the party owes the total (Credit party: is owed
        // it back), tax included like the sales; the income account is not on the sheet
        $incomes = (float) DB::table('tbl_income_main')
            ->whereBetween('date', $range)
            ->sum(DB::raw('(case when direction = '.IncomeDocument::CREDIT_PARTY.' then -total else total end) * exchangerate'));

        $lines = [
            ['label' => 'Received on sales, including tax', 'amount' => $received],
            ['label' => 'Sold on credit, not yet received', 'amount' => $sales - $received],
            ['label' => $vatLiability > 0 ? 'VAT to reclaim' : 'VAT owed', 'amount' => $vatLiability],
            ['label' => 'Making cost of pieces sold', 'amount' => $making],
            ['label' => 'Expenses', 'amount' => $expenses],
            ['label' => 'Other income charged (Income Debit / Credit), including tax', 'amount' => $incomes],
            ['label' => 'Other: gold bought, returns, fixings, rounding', 'amount' => $difference - $sales - $vatLiability - $making - $expenses - $incomes],
        ];

        $accuracy = (int) cfg('amount_accuracy');

        return array_values(array_filter(
            $lines,
            fn (array $line, int $index) => $index === 0 || round($line['amount'], $accuracy) != 0,
            ARRAY_FILTER_USE_BOTH
        ));
    }
}

<?php

namespace App\Services;

/**
 * One VAT engine for every report (FTA plan F11): the VAT Report and its detail pages, Assets &
 * Liabilities, the Balance Sheet, the Company Balance Sheet and the Chart of Accounts all take their
 * VAT figures from here, built on the VAT registers (App\Services\VatRegisterService), so the same
 * period gives the same VAT everywhere.
 *
 * VAT due = VAT on sales − VAT on sales returns − VAT on purchases + VAT on purchase returns
 *           − VAT on expenses − VAT paid to the FTA + VAT refunded by the FTA
 *
 * - a document's VAT is the registers' figure (Fix: total − subtotal + roundoff, Unfix: totalmaking −
 *   subtotalmaking − totalstonevalue) of the documents switched to Tax, at the document's own exchange rate;
 *   stones are never taxed (App\Support\Stones): they are in the zero-rated sales, never in a net;
 * - the net (taxable) amounts are the amounts of the lines that carry VAT, not VAT ÷ 5 %;
 * - zero-rated sales are every line without VAT (the whole of a tax-free document), sales returns
 *   negative;
 * - a VAT payment / refund is a currency transaction without a party. FTA plan R1.5: one in another
 *   currency counts at the payment's own rate (tbl_transaction_currency.exchangerate, taken when it was
 *   saved, App\Support\PaymentRate), so the VAT it settled does not move with a later rate; a payment
 *   saved before that rate was kept counts at its currency's current rate, as before. Only VAT Paid /
 *   Received and so the balance use it: the VAT on documents (and every VAT return box) stays at the
 *   document's rate, the rate of the date of supply (Federal Decree-Law No. 8 of 2017, Art. 69).
 */
class VatLedger
{
    /** register key => the figures it adds up */
    private const PARTS = [
        'sales' => ['standard', 'vat'],
        'salesreturns' => ['standard', 'vat'],
        'purchases' => ['standard', 'vat'],
        'purchasereturns' => ['standard', 'vat'],
        'expenses' => ['net', 'vat'],
    ];

    public function __construct(private VatRegisterService $registers) {}

    /**
     * Every figure of the period, in AED.
     *
     * @param  string|null  $fromdate  any legacy date format; empty = from the beginning
     * @param  string|null  $todate  any legacy date format; empty = today
     * @param  int|string|null  $branch  a branch id, or 'branch' / 0 / null for every branch
     * @return array{sales: array{net: float, vat: float}, zero_rated: float, salesreturns: array{net: float, vat: float}, purchases: array{net: float, vat: float}, purchasereturns: array{net: float, vat: float}, expenses: array{net: float, vat: float}, paid: float, received: float, balance: float}
     */
    public function summary(?string $fromdate, ?string $todate, int|string|null $branch = null): array
    {
        $summary = [];
        foreach (self::PARTS as $register => [$net, $vat]) {
            $totals = $this->registers->report($register, $fromdate, $todate, $branch)['totals']['net'];
            $summary[$register] = ['net' => (float) $totals[$net], 'vat' => (float) $totals[$vat]];
        }

        $summary['zero_rated'] = (float) $this->registers->report('zerorated', $fromdate, $todate, $branch)['totals']['net']['zero'];
        $summary['paid'] = (float) $this->registers->report('paid', $fromdate, $todate, $branch)['totals']['net']['amount'];
        $summary['received'] = (float) $this->registers->report('received', $fromdate, $todate, $branch)['totals']['net']['amount'];

        $summary['balance'] = $summary['sales']['vat'] - $summary['salesreturns']['vat']
            - $summary['purchases']['vat'] + $summary['purchasereturns']['vat']
            - $summary['expenses']['vat'] - $summary['paid'] + $summary['received'];

        return $summary;
    }

    /** The VAT due to the FTA for the period (negative: refundable), in AED. */
    public function balance(?string $fromdate, ?string $todate, int|string|null $branch = null): float
    {
        return $this->summary($fromdate, $todate, $branch)['balance'];
    }
}

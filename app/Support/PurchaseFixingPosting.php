<?php

namespace App\Support;

/**
 * How a Purchase Fixing voucher reaches the books, shared by the Classic pages, the panel writer
 * and every report that reads tbl_purchase_fixing (the PurchaseFixingMath / PurchaseFixingHedge
 * precedent: one shared class, both UIs).
 *
 * What posts where:
 *
 *   Normal  a fixed purchase, like a Fix purchase bill (billtype = 2): the supplier is owed the
 *           net amount in the voucher's currency (documentAmount(); PartyBalanceService subtracts
 *           it in the fix balance like a bill's `total`), and the Trial Balance credits the party
 *           net, debits purchase_gold gross_amount and purchase_making additional_charges, with
 *           rounding − discount on round_off — balanced by construction. The voucher's grams do
 *           NOT touch the supplier's metal account (a Fix bill never moves it either).
 *   Hedge   nothing of the above: the voucher's tbl_fix_metal row (App\Support\PurchaseFixingHedge,
 *           the SELL direction) posts instead — grams to the supplier's metal account and the money
 *           settlement — exactly once. A Hedge voucher is excluded from every Normal source here,
 *           so nothing is double-posted.
 */
final class PurchaseFixingPosting
{
    /**
     * The voucher's net amount in the voucher's own currency, the way a bill's `total` is stored in
     * the document currency: net_amount is the base-currency figure, exchangerate converts the
     * document currency to it (1 USD = 3.674 AED → net ÷ 3.674). A missing rate leaves it as is.
     */
    public static function documentAmount(mixed $netAmount, mixed $exchangeRate): float
    {
        $net = self::num($netAmount);
        $exch = self::num($exchangeRate);

        return $exch > 0 ? $net / $exch : $net;
    }

    /**
     * documentAmount() as a SQL expression on a tbl_purchase_fixing row: net in the voucher's
     * currency. The Trial Balance multiplies its document lines by coalesce(exchangerate, 1), so
     * this expression × that rate is net_amount exactly — the same round trip tbl_bill.total makes.
     */
    public const DOCUMENT_AMOUNT_SQL = 'coalesce(net_amount, 0) / coalesce(nullif(exchangerate, 0), 1)';

    /** Row filter for the services that read the voucher: only a Normal one posts itself. */
    public const NORMAL_TYPE_SQL = 'fixing_type = 1';

    private static function num(mixed $value): float
    {
        if (is_numeric($value)) {
            return (float) $value;
        }

        return (float) str_replace(',', '', (string) $value);
    }
}

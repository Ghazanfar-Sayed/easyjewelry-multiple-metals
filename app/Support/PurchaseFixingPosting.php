<?php

namespace App\Support;

/**
 * The amounts a Purchase Fixing voucher posts at, shared by the Classic pages, the panel writer and
 * the fixing the voucher raises (the PurchaseFixingMath / PurchaseFixingHedge precedent: one shared
 * class, both UIs).
 *
 * Fixing is only dealing — no effect on stock at all (the owner's rule): a voucher never brings
 * metal in or out, it agrees the price and turns grams on the supplier's metal account into money
 * on their money account. It never touches stock tables, the stock ledger or Purchases — Metal
 * (purchase_gold). The whole posting is the one tbl_fix_metal row the voucher raises
 * (App\Support\PurchaseFixingHedge): the voucher itself posts nothing directly.
 */
final class PurchaseFixingPosting
{
    /**
     * The voucher's net amount in the voucher's own currency, the way a fixing's `amount` is stored
     * in the fixing's currency: net_amount is the base-currency figure, exchangerate converts the
     * document currency to it (1 USD = 3.674 AED → net ÷ 3.674). A missing rate leaves it as is.
     */
    public static function documentAmount(mixed $netAmount, mixed $exchangeRate): float
    {
        $net = self::num($netAmount);
        $exch = self::num($exchangeRate);

        return $exch > 0 ? $net / $exch : $net;
    }

    private static function num(mixed $value): float
    {
        if (is_numeric($value)) {
            return (float) $value;
        }

        return (float) str_replace(',', '', (string) $value);
    }
}

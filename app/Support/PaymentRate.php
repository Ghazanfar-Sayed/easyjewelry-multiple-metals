<?php

namespace App\Support;

use Illuminate\Support\Facades\DB;

/**
 * The exchange rate of a currency payment / receipt (tbl_transaction_currency.exchangerate, FTA plan
 * R1.5 / F11), QuickBooks style: a foreign-currency payment keeps the rate it was made at.
 *
 * It is taken when the payment is saved: the payment currency's rate that day (tbl_currency), 1 for
 * the base currency. An edit keeps the rate while the currency stays the same. It matters for a VAT
 * payment to / refund from the FTA (a payment without a party): the VAT it settles is converted at
 * this rate on the VAT Paid / Received registers, in the VAT balance (App\Services\VatLedger) and on
 * VAT Payable of the Trial Balance / General Ledger. A row saved before the column existed has none
 * (NULL) and keeps the old behaviour, the currency's current rate.
 *
 * The VAT return boxes are not affected: they convert each document at the document's own rate,
 * the rate of the date of supply (App\Services\VatRegisterService::documents()).
 */
class PaymentRate
{
    /** The stored rate, or $fallback when the payment has none. */
    public static function of(mixed $stored, float $fallback): float
    {
        return $stored !== null && $stored !== '' && (float) $stored > 0 ? (float) $stored : $fallback;
    }

    /** Today's rate of a currency; 1 for the base currency and for an unknown one. */
    public static function current(int|string|null $currency): float
    {
        if ((int) $currency <= 1) {
            return 1.0;
        }
        $rate = (float) DB::table('tbl_currency')->where('id', (int) $currency)->value('exchange_rate');

        return $rate > 0 ? $rate : 1.0;
    }

    /**
     * The rate to save with a payment in $currency: on an edit ($id) the payment's own rate while
     * its currency did not change, else the currency's rate now.
     */
    public static function forSave(int|string|null $currency, int|string|null $id = null): float
    {
        if ($id) {
            $row = DB::table('tbl_transaction_currency')->where('id', (int) $id)->first(['currency', 'exchangerate']);
            if ($row && (int) $row->currency === (int) $currency && $row->exchangerate !== null && (float) $row->exchangerate > 0) {
                return (float) $row->exchangerate;
            }
        }

        return self::current($currency);
    }
}

<?php

namespace App\Support;

use App\Filament\Support\InvoiceMath;
use Illuminate\Support\Facades\DB;

/**
 * The exchange rate of a currency payment / receipt (tbl_transaction_currency.exchangerate, FTA plan
 * R1.5 / F11), QuickBooks style: a foreign-currency payment keeps the rate it was made at.
 *
 * The Enter / Edit Transaction (currency) forms of both UIs show it as an "Exchange Rate" field
 * (user decision 2026-11-18): prefilled with the payment currency's rate (tbl_currency) and refilled
 * when the currency changes, editable, read-only 1 for the base currency (id 1, AED); the edit form
 * shows the stored rate. The rate typed there is the one saved (forSave()'s $posted), rounded to the
 * exchange-rate accuracy and refused when it is not above 0 (error()). A caller that posts no rate
 * (older code, the AI Assistant's tools) gets the rate of the day: the currency's rate now, or on an
 * edit the payment's own rate while its currency did not change.
 *
 * It matters for a VAT payment to / refund from the FTA (a payment without a party, in the currency of
 * the bank used: since 2026-11-18 any currency, chosen on the form, TransactionMath::isFta()): the VAT it
 * settles is converted at this rate on the VAT Paid / Received registers, in the VAT balance
 * (App\Services\VatLedger) and on VAT Payable of the Trial Balance / General Ledger. A row saved
 * before the column existed has none (NULL) and keeps the old behaviour, the currency's current rate.
 *
 * The VAT return boxes are not affected: they convert each document at the document's own rate,
 * the rate of the date of supply (App\Services\VatRegisterService::documents()).
 */
class PaymentRate
{
    /** The rate field of the forms (Classic post name and Filament state path). */
    public const FIELD = 'exchangerate';

    /** The stored rate, or $fallback when the payment has none. */
    public static function of(mixed $stored, float $fallback): float
    {
        return $stored !== null && $stored !== '' && (float) $stored > 0 ? (float) $stored : $fallback;
    }

    /** The base currency (AED, id 1) — its rate is always 1. An unknown / empty currency counts as base. */
    public static function isBase(int|string|null $currency): bool
    {
        return (int) $currency <= 1;
    }

    /** Today's rate of a currency; 1 for the base currency and for an unknown one. */
    public static function current(int|string|null $currency): float
    {
        if (self::isBase($currency)) {
            return 1.0;
        }
        $rate = (float) DB::table('tbl_currency')->where('id', (int) $currency)->value('exchange_rate');

        return $rate > 0 ? $rate : 1.0;
    }

    /** Every currency's rate today (id => rate, the base currency 1): the Classic forms refill from it. */
    public static function rates(): array
    {
        $rates = [];
        foreach (DB::table('tbl_currency')->pluck('exchange_rate', 'id') as $id => $rate) {
            $rates[(int) $id] = self::isBase($id) || (float) $rate <= 0 ? 1.0 : (float) $rate;
        }

        return $rates;
    }

    /**
     * The value the rate field opens with: the payment's stored rate (an edit), else the currency's
     * rate now (a new payment, or one saved before the rate was kept), at the exchange-rate accuracy.
     */
    public static function fieldValue(int|string|null $currency, mixed $stored = null): string
    {
        return InvoiceMath::fmtRate(self::isBase($currency) ? 1.0 : self::of($stored, self::current($currency)));
    }

    /**
     * Why the posted rate cannot be saved, or null. Not posted: nothing to check (older callers). The
     * base currency's rate is always 1, whatever is posted.
     */
    public static function error(mixed $posted, int|string|null $currency): ?string
    {
        if ($posted === null || self::isBase($currency)) {
            return null;
        }
        if (! ClassicDocumentInput::isNumber($posted) || trim((string) $posted) === '') {
            return trim((string) $posted) === '' ? 'Enter the exchange rate.' : '"'.$posted.'" is not a number (exchange rate).';
        }
        if (! (InvoiceMath::rate($posted) > 0)) {
            return 'The exchange rate must be above 0.';
        }

        return null;
    }

    /**
     * The rate to save with a payment in $currency: 1 for the base currency; the rate typed on the
     * form ($posted, above 0, at the exchange-rate accuracy); with none posted, on an edit ($id) the
     * payment's own rate while its currency did not change, else the currency's rate now.
     */
    public static function forSave(int|string|null $currency, int|string|null $id = null, mixed $posted = null): float
    {
        if (self::isBase($currency)) {
            return 1.0;
        }
        if ($posted !== null && $posted !== '' && InvoiceMath::rate($posted) > 0) {
            return InvoiceMath::rate($posted);
        }
        if ($id) {
            $row = DB::table('tbl_transaction_currency')->where('id', (int) $id)->first(['currency', 'exchangerate']);
            if ($row && (int) $row->currency === (int) $currency && $row->exchangerate !== null && (float) $row->exchangerate > 0) {
                return (float) $row->exchangerate;
            }
        }

        return self::current($currency);
    }
}

<?php

namespace App\Support;

use App\Filament\Support\BillMath;

/**
 * The price of a purchase bill's metal when that metal is not Gold (new, no legacy file):
 * tbl_bill.metal_rate, the base-currency price of one PURE gram, pre-filled from Metal Types
 * (Metal::rate()) and editable per bill. A bill of one metal (App\Support\DocumentMetal) other than
 * Gold has no use for an ounce rate: its page shows "<Metal> rate (<base> / pure g)" where Gold shows
 * Rate (Ounce), its lines and totals are priced at it, and its hedge fixing (DocumentFixing::raise())
 * takes it as the fixing's gram rate.
 *
 * NULL on a Gold bill, on an old "Mixed" bill and on every bill saved before the column: a non-gold
 * bill with NULL reads Metal::rate() of its metal (of()).
 *
 * The bill's gold fields (metalozrate / metalgrate / metalexchangerate) are still posted, hidden, with
 * what they posted before (today's gold rate on a Fix bill, 0 on an Unfix one W/O Hedge), so every
 * reader of those columns — Fix / Unfix detection, the FIFO gold market rate, the stock ledger — keeps
 * reading them as before. Where a non-gold bill needs to know whether it prices its metal, it asks its
 * metal rate (rateFor()), never the gold rate.
 *
 * Classic pages post the rate as `metal_rate` (only on a non-gold bill: the field is not rendered on a
 * Gold or Mixed bill); the Filament form carries it as the `metal_rate` state.
 */
final class BillMetalRate
{
    /** The posted / form field and the tbl_bill column. */
    public const INPUT = 'metal_rate';

    /** Whether a bill of $metal (a tbl_bill.metal_type_id value; null = Mixed) is priced by its own metal rate. */
    public static function applies(mixed $metal): bool
    {
        $metal = DocumentMetal::stored($metal);

        return $metal !== null && $metal !== Metal::GOLD;
    }

    /** The Metal Types rate a new bill of $metal starts from (0 = not priced yet); null for Gold / Mixed. */
    public static function default(mixed $metal): ?float
    {
        return self::applies($metal) ? Metal::rate($metal) : null;
    }

    /** The rate of a stored bill: its metal_rate, else its metal's Metal Types rate; null for a Gold / Mixed bill. */
    public static function of(?object $bill): ?float
    {
        if ($bill === null || ! self::applies($bill->metal_type_id ?? null)) {
            return null;
        }

        $stored = $bill->metal_rate ?? null;

        return $stored === null || $stored === '' ? Metal::rate($bill->metal_type_id) : (float) $stored;
    }

    /** Whether the posted / form value was given (an old form, or a Gold page, does not post it). */
    public static function given(mixed $value): bool
    {
        return $value !== null && $value !== '';
    }

    /**
     * The rate to save for a bill of $metal: null on a Gold / Mixed bill; the posted / form value when given,
     * else the metal's Metal Types rate (an old form that posts no rate).
     */
    public static function forSave(mixed $metal, mixed $value): ?float
    {
        if (! self::applies($metal)) {
            return null;
        }

        return self::given($value) ? round(BillMath::n($value), 6) : Metal::rate($metal);
    }

    /**
     * Why a bill cannot be saved with this rate, or null: a Fix bill, and a hedged one (its fixing is priced
     * at it), needs a rate above 0. Only checked when the rate was given (a non-gold page posts it).
     */
    public static function error(mixed $metal, mixed $value, mixed $billtype, mixed $billhedgetype): ?string
    {
        if (! self::applies($metal) || ! self::given($value)) {
            return null;
        }

        if (! is_numeric(str_replace(',', '', trim((string) $value)))) {
            return '"'.$value.'" is not a number ('.self::label($metal).').';
        }

        $priced = (int) $billtype === HedgeFixing::FIX || HedgeFixing::raises($billtype, $billhedgetype);
        if ($priced && ! (BillMath::n($value) > 0)) {
            return 'Enter the '.self::label($metal).' of this '.((int) $billtype === HedgeFixing::FIX ? 'Fix' : 'hedged').' bill.';
        }

        return null;
    }

    /**
     * The rate a hedge of this bill is checked against (HedgeFixing::error() / problem()): the bill's metal
     * rate when it has one, else the gold Rate (Ounce) as before.
     */
    public static function hedgeRate(mixed $metal, mixed $value, mixed $metalozrate): mixed
    {
        return self::applies($metal) && self::given($value) ? $value : $metalozrate;
    }

    /**
     * The metal => rate a hedged bill's fixing is priced at (DocumentFixing::raise() $metalRates): the
     * bill's metal at its rate; nothing for a Gold / Mixed bill.
     *
     * @return array<int, float>
     */
    public static function fixingRates(mixed $metal, ?float $rate): array
    {
        return self::applies($metal) && $rate !== null ? [(int) DocumentMetal::stored($metal) => $rate] : [];
    }

    /** "Silver rate (AED / pure g)". */
    public static function label(mixed $metal): string
    {
        return Metal::label($metal).' rate ('.self::currency().' / pure g)';
    }

    /** The base currency's abbreviation (tbl_currency id 1), AED when it has none. */
    public static function currency(): string
    {
        return (string) (fetchcurrencyabb(1) ?: 'AED');
    }
}

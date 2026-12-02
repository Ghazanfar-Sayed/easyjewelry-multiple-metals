<?php

namespace App\Filament\Support;

use App\Support\MakingVat;
use App\Support\TaxCodeOverride;

/**
 * Every formula of the legacy return pages (entersalesreturn.php, editsalesreturn.php,
 * enterpurchasereturn.php, editpurchasereturn.php) in one place, so the Filament
 * create / edit pages share them and the server recomputes the stored figures
 * independently of the browser.
 *
 * Sales return line chain (subtotal-driven, as the inline JavaScript did it):
 *   pweight      = gweight * purity
 *   vat          = subtotal * rate/100        (rate = 0 when salesreturntax = 2 or item taxable = 2)
 *   total        = subtotal + vat             (typing "total" instead: subtotal = total / (1 + rate/100), vat = total - subtotal)
 *   metalvalue   = ((pweight / grams_per_ounce) * metalozrate) / exchangerate
 *   totalmaking  = subtotal - metalvalue
 *   unitmaking   = totalmaking / gweight
 *
 * Purchase return line chain (making-driven):
 *   pweight      = gweight * purity
 *   totalmaking  = unitmaking * gweight       (typing "totalmaking": unitmaking = totalmaking / gweight)
 *   metalvalue   = (pweight / grams_per_ounce) * metalozrate
 *   subtotal     = (totalmaking + metalvalue) / exchangerate
 *   vat          = subtotal * rate/100        (enterpurchasereturn.php)
 *   vat          = totalmaking * rate/100     (editpurchasereturn.php taxed the making only)
 *   total        = subtotal + vat
 *
 * One metal per return (App\Support\ReturnMetal): every recompute*() reads the header 'metalrate' — a non-gold
 * return's own price of one pure gram (SalesReturnMetalRate / PurchaseReturnMetalRate::pricing()). A line of a
 * non-gold item is then valued pweight × it (KaratPricing::metalValue()), whatever Rate (Ounce) says; null
 * (Gold / Mixed, or no rate given) keeps today's pricing. Pass each line's item_id: the item decides its metal.
 *
 * Header:
 *   metalgrate   = metalozrate / 31.1035 * metalexchangerate   (and the inverse; gramsInOunce(), not the
 *                  USD -> AED-scaled gramsPerOunce(), which made the gram rate $/AED times too big)
 *   subtotalmaking = sum(line totalmaking); totalmaking = subtotalmaking * (1 + vat_rate/100) when tax = 1 (store())
 *   total        = sum(line total) - roundoff
 */
final class ReturnMath
{
    public const SALES = 'sales';

    public const PURCHASE = 'purchase';

    /** Legacy AutoNumeric inputs (and every ported store()) treat "1,234.5" as 1234.5. */
    public static function n(mixed $value): float
    {
        if ($value === null || $value === '') {
            return 0.0;
        }
        if (is_string($value)) {
            $value = str_replace(',', '', trim($value));
        }

        return is_numeric($value) ? (float) $value : 0.0;
    }

    /** Legacy $grams_per_ounce_rate: 31.1035 x 0.27218291, so dividing by it also converts USD -> AED. */
    public static function gramsPerOunce(): float
    {
        return (float) cfg('grams_per_ounce_rate');
    }

    /** Grams in a troy ounce (31.1035, no USD -> AED inside), for the ounce <-> gram rate conversion. */
    public static function gramsInOunce(): float
    {
        return (float) cfg('grams_per_ounce', 31.1035);
    }

    public static function vatRate(): float
    {
        return (float) cfg('vat_rate');
    }

    public static function weightAccuracy(): int
    {
        return (int) cfg('weight_accuracy', 3);
    }

    public static function amountAccuracy(): int
    {
        return (int) cfg('amount_accuracy', 2);
    }

    public static function rateAccuracy(): int
    {
        return (int) cfg('exchange_rate_accuracy', 4);
    }

    /** Rounded like the legacy AutoNumeric weight inputs (decimalPlaces = weight_accuracy). */
    public static function w(float $v): float
    {
        return round($v, self::weightAccuracy());
    }

    /** Rounded like the legacy AutoNumeric amount inputs (decimalPlaces = amount_accuracy). */
    public static function a(float $v): float
    {
        return round($v, self::amountAccuracy());
    }

    /** Rounded like the legacy AutoNumeric rate inputs (decimalPlaces = exchange_rate_accuracy). */
    public static function r(float $v): float
    {
        return round($v, self::rateAccuracy());
    }

    /** JavaScript produced Infinity / NaN here, which AutoNumeric refused to display; treat as 0. */
    private static function div(float $a, float $b): float
    {
        return $b == 0.0 ? 0.0 : $a / $b;
    }

    public static function fmt(float $value, int $accuracy): string
    {
        return number_format($value, $accuracy);
    }

    // ---- header -------------------------------------------------------------

    public static function pureWeight(mixed $gweight, mixed $purity): float
    {
        return self::w(self::n($gweight) * self::n($purity));
    }

    /** #metalgrate change: ozrate = grate * 31.1035 / metalexchangerate (AED/g -> $/oz) */
    public static function ozRateFromGramRate(mixed $metalgrate, mixed $metalexchangerate): float
    {
        return self::r(self::div(self::n($metalgrate) * self::gramsInOunce(), self::n($metalexchangerate)));
    }

    /** #metalozrate change: grate = ozrate / 31.1035 * metalexchangerate ($/oz -> AED/g) */
    public static function gramRateFromOzRate(mixed $metalozrate, mixed $metalexchangerate): float
    {
        return self::r(self::div(self::n($metalozrate), self::gramsInOunce()) * self::n($metalexchangerate));
    }

    /**
     * vat_rate, or 0 when the document is tax-free (2) or the item is non-taxable (2). A line whose tax
     * code a user chose (FTA plan R1.1, App\Support\TaxCodeOverride) follows that code: the rate for SR,
     * else 0.
     */
    public static function effectiveVatRate(mixed $documentTax, mixed $taxable, mixed $taxCode = null): float
    {
        $rate = ((int) $documentTax === 2 || (int) $taxable === 2) ? 0.0 : self::vatRate();

        return TaxCodeOverride::vatPercent($taxCode, $rate, (int) $documentTax !== 2);
    }

    /** store(): totalmaking = sum(totalmaking) * (1 + vat/100) for taxed documents. */
    public static function headerTotalMaking(float $subtotalmaking, mixed $documentTax): float
    {
        return (int) $documentTax === 1 ? $subtotalmaking * (1 + self::vatRate() / 100) : $subtotalmaking;
    }

    // ---- sales return lines -------------------------------------------------

    /**
     * .psubtotal handler.
     *
     * @return array{vat: float, total: float}
     */
    public static function salesFromSubtotal(mixed $subtotal, float $rate): array
    {
        $subtotal = self::n($subtotal);
        $vat = self::a($subtotal * ($rate / 100));

        return ['vat' => $vat, 'total' => self::a($vat + $subtotal)];
    }

    /**
     * .ptotal handler.
     *
     * @return array{subtotal: float, vat: float}
     */
    public static function salesFromTotal(mixed $total, float $rate): array
    {
        $total = self::n($total);
        $subtotal = self::a($total / (1 + ($rate / 100)));

        return ['subtotal' => $subtotal, 'vat' => self::a($total - $subtotal)];
    }

    /** metalvalue = ((pweight / grams_per_ounce) * metalozrate) / exchangerate */
    public static function salesMetalValue(mixed $pweight, mixed $metalozrate, mixed $exchangerate): float
    {
        return self::div(self::div(self::n($pweight), self::gramsPerOunce()) * self::n($metalozrate), self::n($exchangerate));
    }

    /** @return array{unitmaking: float, totalmaking: float} */
    public static function salesMaking(mixed $subtotal, float $metalvalue, mixed $gweight): array
    {
        $totalmaking = self::n($subtotal) - $metalvalue;

        return [
            'unitmaking' => self::a(self::div($totalmaking, self::n($gweight))),
            'totalmaking' => self::a($totalmaking),
        ];
    }

    // ---- purchase return lines ----------------------------------------------

    public static function purchaseTotalMaking(mixed $unitmaking, mixed $gweight): float
    {
        return self::a(self::n($unitmaking) * self::n($gweight));
    }

    public static function purchaseUnitMaking(mixed $totalmaking, mixed $gweight): float
    {
        return self::a(self::div(self::n($totalmaking), self::n($gweight)));
    }

    /** metalvalue = (pweight / grams_per_ounce) * metalozrate */
    public static function purchaseMetalValue(mixed $pweight, mixed $metalozrate): float
    {
        return self::div(self::n($pweight), self::gramsPerOunce()) * self::n($metalozrate);
    }

    /**
     * subtotal = (totalmaking + metalvalue) / exchangerate; vat on the subtotal (enter page)
     * or on the making only (edit page); total = subtotal + vat.
     *
     * @return array{subtotal: float, vat: float, total: float}
     */
    public static function purchaseAmounts(mixed $totalmaking, float $metalvalue, mixed $exchangerate, float $rate, bool $vatOnMaking): array
    {
        $subtotal = self::div(self::n($totalmaking) + $metalvalue, self::n($exchangerate));
        // the making is in the base currency, so its VAT is converted to the document currency (FTA plan F4)
        $vat = ($vatOnMaking ? self::div(self::n($totalmaking), self::n($exchangerate)) : $subtotal) * ($rate / 100);

        return ['subtotal' => self::a($subtotal), 'vat' => self::a($vat), 'total' => self::a($subtotal + $vat)];
    }

    // ---- whole line / document ---------------------------------------------

    /**
     * Server-side recomputation of one sales-return line from its inputs
     * (purity, quantity, gweight, subtotal, taxable).
     *
     * @param  array<string, mixed>  $line
     * @param  array<string, mixed>  $header  tax, metalozrate, exchangerate, metalrate (optional)
     * @return array<string, mixed>
     */
    public static function recomputeSalesLine(array $line, array $header): array
    {
        $line['purity'] = self::w(self::n($line['purity'] ?? 0));
        $line['quantity'] = (int) self::n($line['quantity'] ?? 0);
        $line['gweight'] = self::w(self::n($line['gweight'] ?? 0));
        $line['pweight'] = self::pureWeight($line['gweight'], $line['purity']);
        $line['subtotal'] = self::a(self::n($line['subtotal'] ?? 0));

        $rate = self::effectiveVatRate($header['tax'] ?? 1, $line['taxable'] ?? 0, $line['tax_code'] ?? null);
        $line = array_merge($line, self::salesFromSubtotal($line['subtotal'], $rate));

        // a karat priced in the navbar values the line itself; see KaratPricing
        // header 'metalrate': a non-gold return's own metal rate (App\Support\ReturnMetal::pricing()), else Metal::rate()
        $metalvalue = KaratPricing::metalValue($line, $header['metalozrate'] ?? 0, $header['exchangerate'] ?? 1, null, $header['metalrate'] ?? null)
            ?? self::salesMetalValue($line['pweight'], $header['metalozrate'] ?? 0, $header['exchangerate'] ?? 1);
        $line = array_merge($line, self::salesMaking($line['subtotal'], $metalvalue, $line['gweight']));

        return $line;
    }

    /**
     * A sales-return line priced from its making (legacy entersalesreturn2.php, and the lines
     * entersalesreturn1.php picks from the party's invoices, whose making stays blank = 0):
     *   totalmaking = unitmaking * gweight      (typing "totalmaking": unitmaking = totalmaking / gweight)
     *   metalvalue  = (pweight / grams_per_ounce) * metalozrate   (a karat rate: KaratPricing, no exchange rate)
     *   subtotal    = (totalmaking + metalvalue) / exchangerate
     *   vat         = subtotal * rate/100,  total = subtotal + vat
     * The page's own VAT on the making only is not what it saves: the server (App\Support\ClassicDocumentInput,
     * FTA plan F19) taxes a sales return line's subtotal, so this does too. The making is kept as typed.
     *
     * @param  array<string, mixed>  $line
     * @param  array<string, mixed>  $header  tax, metalozrate, exchangerate, metalrate (optional)
     * @return array<string, mixed>
     */
    public static function recomputeSalesLineFromMaking(array $line, array $header): array
    {
        $line['purity'] = self::w(self::n($line['purity'] ?? 0));
        $line['quantity'] = (int) self::n($line['quantity'] ?? 0);
        $line['gweight'] = self::w(self::n($line['gweight'] ?? 0));
        $line['pweight'] = self::pureWeight($line['gweight'], $line['purity']);
        $line['totalmaking'] = self::a(self::n($line['totalmaking'] ?? 0));
        $line['unitmaking'] = ($line['unitmaking'] ?? null) === null || $line['unitmaking'] === ''
            ? self::purchaseUnitMaking($line['totalmaking'], $line['gweight'])
            : self::a(self::n($line['unitmaking']));

        $rate = self::effectiveVatRate($header['tax'] ?? 1, $line['taxable'] ?? 0, $line['tax_code'] ?? null);
        $metalvalue = KaratPricing::metalValue($line, $header['metalozrate'] ?? 0, null, null, $header['metalrate'] ?? null)
            ?? self::purchaseMetalValue($line['pweight'], $header['metalozrate'] ?? 0);
        $line['subtotal'] = self::a(self::div($line['totalmaking'] + $metalvalue, self::n($header['exchangerate'] ?? 1)));

        return array_merge($line, self::salesFromSubtotal($line['subtotal'], $rate));
    }

    /**
     * Server-side recomputation of one purchase-return line from its inputs
     * (purity, quantity, gweight, totalmaking, taxable).
     *
     * @param  array<string, mixed>  $line
     * @param  array<string, mixed>  $header  tax, metalozrate, exchangerate, metalrate (optional)
     * @return array<string, mixed>
     */
    public static function recomputePurchaseLine(array $line, array $header, bool $vatOnMaking): array
    {
        $line['purity'] = self::w(self::n($line['purity'] ?? 0));
        $line['quantity'] = (int) self::n($line['quantity'] ?? 0);
        $line['gweight'] = self::w(self::n($line['gweight'] ?? 0));
        $line['pweight'] = self::pureWeight($line['gweight'], $line['purity']);
        $line['totalmaking'] = self::a(self::n($line['totalmaking'] ?? 0));
        $line['unitmaking'] = self::purchaseUnitMaking($line['totalmaking'], $line['gweight']);

        $rate = self::effectiveVatRate($header['tax'] ?? 1, $line['taxable'] ?? 0, $line['tax_code'] ?? null);
        // as above, but this page's own formula does not divide by the exchange rate
        $metalvalue = KaratPricing::metalValue($line, $header['metalozrate'] ?? 0, null, null, $header['metalrate'] ?? null)
            ?? self::purchaseMetalValue($line['pweight'], $header['metalozrate'] ?? 0);
        $line = array_merge($line, self::purchaseAmounts($line['totalmaking'], $metalvalue, $header['exchangerate'] ?? 1, $rate, $vatOnMaking));

        return $line;
    }

    /**
     * The legacy totalcalc() block plus the store() making totals.
     *
     * @param  array<int|string, array<string, mixed>>  $lines
     * @param  mixed  $documentType  salesreturntype / purchasereturntype (1 = Unfix, 2 = Fix)
     * @return array{totalquantity: float, totalgweight: float, totalpweight: float, subtotalmaking: float, totalmaking: float, subtotal: float, vat: float, total: float}
     */
    public static function totals(array $lines, mixed $roundoff, mixed $documentTax = 1, mixed $documentType = null): array
    {
        $sum = fn (string $key) => array_reduce($lines, fn (float $carry, $l) => $carry + self::n(is_array($l) ? ($l[$key] ?? 0) : 0), 0.0);
        $subtotalmaking = $sum('totalmaking');
        $rows = array_filter($lines, 'is_array');

        return [
            'totalquantity' => $sum('quantity'),
            'totalgweight' => self::w($sum('gweight')),
            'totalpweight' => self::w($sum('pweight')),
            'subtotalmaking' => $subtotalmaking,
            // an Unfix return's VAT on the making follows each line's tax code: none on a zero-rated line
            // (App\Support\MakingVat); FTA plan R1.1: with an overridden line it is worked out line by line
            'totalmaking' => MakingVat::total($documentType, $documentTax, $rows, $subtotalmaking, TaxCodeOverride::anyIn($rows)
                ? TaxCodeOverride::totalMaking($rows, $subtotalmaking, (int) $documentTax === 1)
                : self::headerTotalMaking($subtotalmaking, $documentTax)),
            'subtotal' => self::a($sum('subtotal')),
            'vat' => self::a($sum('vat')),
            'total' => self::a($sum('total') - self::n($roundoff)),
        ];
    }
}

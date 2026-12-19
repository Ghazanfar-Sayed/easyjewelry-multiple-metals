<?php

namespace App\Filament\Support;

use App\Support\NoGoldValue;
use App\Support\Stones;
use App\Support\TaxCodeOverride;

/**
 * Every formula of the legacy purchase-bill pages (enterbill.php, editbill.php,
 * enterbillwholesale.php, editbillwholesale.php) in one place, so the Filament
 * create / edit / wholesale pages share them and the server can recompute the
 * stored figures independently of the browser.
 *
 * Retail (enterbill / editbill) line chain, as the inline JavaScript did it:
 *   pweight      = gweight * purity
 *   vat          = subtotal * rate/100        (rate = 0 when billtax = 2 or item taxable = 2)
 *   total        = subtotal + vat             (typing "total" instead: subtotal = total / (1 + rate/100))
 *   metalvalue   = (pweight / grams_per_ounce) * metalozrate [/ exchangerate on the enter page]
 *   totalmaking  = subtotal - metalvalue
 *   unitmaking   = totalmaking / gweight
 *
 * Wholesale line chain:
 *   pweight      = gweight * purity
 *   totalmaking  = unitmaking * gweight       (typing "totalmaking": unitmaking = totalmaking / gweight)
 *   metalvalue   = (pweight / grams_per_ounce) * metalozrate
 *   subtotal     = (totalmaking + metalvalue) / exchangerate
 *   vat          = subtotal * rate/100
 *   total        = subtotal + vat
 *
 * Header:
 *   metalozrate  = metalgrate * 31.1035 / metalexchangerate   (and the inverse; gramsInOunce(), not the
 *                  USD -> AED-scaled gramsPerOunce(), which made the gram rate $/AED times too big)
 *   totalmaking  = subtotalmaking * (1 + vat_rate/100) when billtax = 1 (store() did this)
 *   total        = sum(line total) - roundoff
 *
 * Stones (App\Support\Stones): a line's stone_weight comes off its gross weight (pweight = (gweight −
 * stone_weight) * purity), its stone_value = stone_weight * stone_rate / exchangerate is part of its subtotal
 * apart from the metal and the making, and is never taxed:
 *   retail       totalmaking = subtotal - metalvalue - stone_value ; vat = (subtotal - stone_value) * rate/100
 *                (typing "total": subtotal = (total + rate/100 * stone_value) / (1 + rate/100))
 *   wholesale    subtotal = (totalmaking + metalvalue + stone_weight * stone_rate) / exchangerate ;
 *                vat = (subtotal - stone_value) * rate/100
 *   making       per gram of the NET weight, as WinGold's Item Details does (Making Value = Making Rate × Net
 *                Weight): unitmaking = totalmaking / net ; wholesale totalmaking = unitmaking * net. The stock
 *                keeps its making per GROSS gram (BillStones::stockUnitMaking()), the house rule of every report.
 *
 * Hedge, Unfix or Fix (App\Support\HedgeFixing, header 'hedged'): the VAT is on the making only, as on any
 * Unfix bill (decisions 2026-11-28 / 2026-11-29); the hedge's fixing carries the metal value VAT-free:
 *   retail       vat = totalmaking * rate/100 ; total = subtotal + vat
 *                (typing "total": subtotal = (total + rate/100 * metalvalue) / (1 + rate/100))
 *   wholesale    vat = (totalmaking / exchangerate) * rate/100 ; total = subtotal + vat
 *                (the making is in the base currency, as the wholesale invoice page taxes it)
 */
final class BillMath
{
    public const RETAIL = 'retail';

    public const WHOLESALE = 'wholesale';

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

    public static function w(float $v): float
    {
        return round($v, self::weightAccuracy());
    }

    public static function a(float $v): float
    {
        return round($v, self::amountAccuracy());
    }

    public static function r(float $v): float
    {
        return round($v, self::rateAccuracy());
    }

    private static function div(float $a, float $b): float
    {
        return $b == 0.0 ? 0.0 : $a / $b;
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
     * vat_rate, or 0 when the bill is tax-free or the item is non-taxable. A line whose tax code a user
     * chose (FTA plan R1.1, App\Support\TaxCodeOverride) follows that code: the rate for SR, else 0.
     */
    public static function effectiveVatRate(mixed $billtax, mixed $taxable, mixed $taxCode = null): float
    {
        $rate = ((int) $billtax === 2 || (int) $taxable === 2) ? 0.0 : self::vatRate();

        return TaxCodeOverride::vatPercent($taxCode, $rate, (int) $billtax !== 2);
    }

    /**
     * Metal value of a line. The enter (retail) page divided by the exchange rate,
     * the retail edit page and both wholesale pages did not.
     */
    public static function metalValue(mixed $pweight, mixed $metalozrate, mixed $exchangerate, bool $divideByExchangeRate): float
    {
        $value = self::div(self::n($pweight), self::gramsPerOunce()) * self::n($metalozrate);

        return $divideByExchangeRate ? self::div($value, self::n($exchangerate)) : $value;
    }

    /** store(): totalmaking = sum(totalmaking) * (1 + vat/100) for taxed bills. */
    public static function headerTotalMaking(float $subtotalmaking, mixed $billtax): float
    {
        return (int) $billtax === 1 ? $subtotalmaking * (1 + self::vatRate() / 100) : $subtotalmaking;
    }

    // ---- retail lines -------------------------------------------------------

    /** @return array{vat: float, total: float} ($stoneValue: the line's untaxed stones, App\Support\Stones) */
    public static function retailFromSubtotal(mixed $subtotal, float $rate, float $stoneValue = 0.0): array
    {
        $subtotal = self::n($subtotal);
        $vat = self::a(($subtotal - $stoneValue) * ($rate / 100));

        return ['vat' => $vat, 'total' => self::a($vat + $subtotal)];
    }

    /** @return array{subtotal: float, vat: float} ($stoneValue: the line's untaxed stones, App\Support\Stones) */
    public static function retailFromTotal(mixed $total, float $rate, float $stoneValue = 0.0): array
    {
        $total = self::n($total);
        $subtotal = self::a(($total + ($rate / 100) * $stoneValue) / (1 + ($rate / 100)));

        return ['subtotal' => $subtotal, 'vat' => self::a($total - $subtotal)];
    }

    /** @return array{unitmaking: float, totalmaking: float} ($stoneValue: the line's stones, App\Support\Stones) */
    public static function retailMaking(mixed $subtotal, float $metalvalue, mixed $gweight, float $stoneValue = 0.0): array
    {
        $totalmaking = self::n($subtotal) - $metalvalue - $stoneValue;

        return [
            'unitmaking' => self::a(self::div($totalmaking, self::n($gweight))),
            'totalmaking' => self::a($totalmaking),
        ];
    }

    // ---- wholesale lines ----------------------------------------------------

    public static function wholesaleTotalMaking(mixed $unitmaking, mixed $gweight): float
    {
        return self::a(self::n($unitmaking) * self::n($gweight));
    }

    public static function wholesaleUnitMaking(mixed $totalmaking, mixed $gweight): float
    {
        return self::a(self::div(self::n($totalmaking), self::n($gweight)));
    }

    /**
     * @param  float  $stoneBase  the line's stone value in the base currency; $stoneValue the same in the
     *                            document currency (untaxed, App\Support\Stones)
     * @return array{subtotal: float, vat: float, total: float}
     */
    public static function wholesaleAmounts(mixed $totalmaking, float $metalvalue, mixed $exchangerate, float $rate, float $stoneBase = 0.0, float $stoneValue = 0.0): array
    {
        $subtotal = self::a(self::div(self::n($totalmaking) + $metalvalue + $stoneBase, self::n($exchangerate)));
        $vat = self::a(($subtotal - $stoneValue) * ($rate / 100));

        return ['subtotal' => $subtotal, 'vat' => $vat, 'total' => self::a($subtotal + $vat)];
    }

    // ---- whole line / document ---------------------------------------------

    /**
     * Server-side recomputation of one line from its inputs (item, purity,
     * quantity, gweight and — retail: subtotal / wholesale: totalmaking).
     *
     * @param  array<string, mixed>  $line
     * @param  array<string, mixed>  $header  billtax, metalozrate, exchangerate, karatrates (bool, default true),
     *                                        hedged (Hedge, Unfix or Fix: VAT on the making only, default false),
     *                                        metalrate (a non-gold bill's own price of one pure gram, App\Support\BillMetalRate:
     *                                        its lines are valued pweight × metalrate instead of Metal::rate(); null = Gold / Mixed)
     * @param  string|null  $trigger  'total' = the retail line's total was typed (its subtotal is solved from it)
     * @return array<string, mixed>
     */
    public static function recomputeLine(array $line, array $header, string $variant, bool $divideMetalByExchangeRate, ?string $trigger = null): array
    {
        $hedged = (bool) ($header['hedged'] ?? false);
        $line['purity'] = self::w(self::n($line['purity'] ?? 0));
        $line['quantity'] = (int) self::n($line['quantity'] ?? 0);
        $line['gweight'] = self::w(self::n($line['gweight'] ?? 0));
        // stones come off the gross weight; their value is apart from the metal and the making, untaxed
        $line = array_merge($line, Stones::line($line, $header['exchangerate'] ?? 1));
        $stoneValue = (float) $line['stone_value'];
        // the gold's own grams: the pure weight and the making per gram are on them (WinGold's Net Weight)
        $net = Stones::netWeight($line['gweight'], $line['stone_weight']);
        $line['pweight'] = self::pureWeight($net, $line['purity']);

        $rate = self::effectiveVatRate($header['billtax'] ?? 2, $line['taxable'] ?? 1, $line['tax_code'] ?? null);

        // A karat priced in the navbar values the line itself (gross gram × that karat's rate);
        // only when it carries no rate does the pure-weight formula below price it. The karat
        // rate is in the base currency, so it is converted on the pages whose own formula
        // divides by the exchange rate — see App\Filament\Support\KaratPricing.
        // The form's "Karat Rates" toggle (header 'karatrates' = false) disconnects them for this
        // bill, so every line prices from the bill's own (manual) Rate (Ounce).
        $karatValue = KaratPricing::forDocument(
            $line,
            $header,
            $divideMetalByExchangeRate ? ($header['exchangerate'] ?? 1) : null,
        );
        $metalvalue = $karatValue ?? self::metalValue($line['pweight'], $header['metalozrate'] ?? 0, $header['exchangerate'] ?? 1, $divideMetalByExchangeRate);
        if ($header[NoGoldValue::FIELD] ?? false) {
            // "Don't use gold value" (Unfix W/O Hedge): the line carries the making only
            $metalvalue = 0.0;
        }

        if ($variant === self::WHOLESALE) {
            $line['totalmaking'] = self::a(self::n($line['totalmaking'] ?? 0));
            $line['unitmaking'] = self::wholesaleUnitMaking($line['totalmaking'], $net);
            $line = array_merge($line, self::wholesaleAmounts($line['totalmaking'], $metalvalue, $header['exchangerate'] ?? 1, $rate,
                Stones::baseValue($line['stone_weight'], $line['stone_rate']), $stoneValue));
            if ($hedged) {
                // Hedge (Unfix or Fix): the VAT on the making only, in the document currency
                $line['vat'] = self::a(self::div($line['totalmaking'], self::n($header['exchangerate'] ?? 1)) * ($rate / 100));
                $line['total'] = self::a($line['subtotal'] + $line['vat']);
            }
        } elseif ($hedged) {
            // Hedge (Unfix or Fix): the VAT on the making only (see the class comment)
            $line['subtotal'] = $trigger === 'total'
                ? self::a((self::n($line['total'] ?? 0) + ($rate / 100) * ($metalvalue + $stoneValue)) / (1 + $rate / 100))
                : self::a(self::n($line['subtotal'] ?? 0));
            $line = array_merge($line, self::retailMaking($line['subtotal'], $metalvalue, $net, $stoneValue));
            $line['vat'] = self::a(self::n($line['totalmaking']) * ($rate / 100));
            $line['total'] = self::a($line['subtotal'] + $line['vat']);
        } else {
            if ($trigger === 'total') {
                $line['subtotal'] = self::retailFromTotal($line['total'] ?? 0, $rate, $stoneValue)['subtotal'];
            }
            $line['subtotal'] = self::a(self::n($line['subtotal'] ?? 0));
            $line = array_merge($line, self::retailFromSubtotal($line['subtotal'], $rate, $stoneValue));
            $line = array_merge($line, self::retailMaking($line['subtotal'], $metalvalue, $net, $stoneValue));
        }

        return $line;
    }

    /**
     * The legacy totalcalc() block.
     *
     * @param  array<int|string, array<string, mixed>>  $lines
     * @param  array<int|string, array<string, mixed>>  $payments
     * @return array{totalquantity: float, totalgweight: float, totalpweight: float, subtotalmaking: float, subtotal: float, vat: float, total: float, totalpayment: float, totalstoneweight: float, totalstonevalue: float}
     */
    public static function totals(array $lines, mixed $roundoff, array $payments = []): array
    {
        $sum = fn (string $key) => array_reduce($lines, fn (float $carry, $l) => $carry + self::n(is_array($l) ? ($l[$key] ?? 0) : 0), 0.0);

        return [
            'totalquantity' => $sum('quantity'),
            'totalgweight' => self::w($sum('gweight')),
            'totalpweight' => self::w($sum('pweight')),
            'subtotalmaking' => self::a($sum('totalmaking')),
            'subtotal' => self::a($sum('subtotal')),
            'vat' => self::a($sum('vat')),
            'total' => self::a($sum('total') - self::n($roundoff)),
            'totalpayment' => self::a(array_reduce($payments, fn (float $c, $p) => $c + self::n(is_array($p) ? ($p['amount'] ?? 0) : 0), 0.0)),
            'totalstoneweight' => self::w($sum('stone_weight')),
            'totalstonevalue' => self::a($sum('stone_value')),
        ];
    }

    public static function fmt(float $value, int $accuracy): string
    {
        return number_format($value, $accuracy);
    }
}

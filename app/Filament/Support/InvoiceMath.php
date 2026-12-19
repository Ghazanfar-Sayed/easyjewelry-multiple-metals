<?php

namespace App\Filament\Support;

use App\Support\HedgeFixing;
use App\Support\InvoiceMetalRate;
use App\Support\MakingVat;
use App\Support\NoGoldValue;
use App\Support\Stones;
use App\Support\TaxCodeOverride;

/**
 * The arithmetic of the legacy invoice entry pages (createinvoice.php,
 * createinvoicewholesale.php, editinvoice.php — their inline JavaScript), as pure static
 * functions. The Filament pages call them from `afterStateUpdated` hooks so the form reacts
 * like the old page did, and again in `mutateFormDataBeforeCreate/Save` so the stored
 * figures never depend on the browser.
 *
 * Rounding: every legacy input was an AutoNumeric field that displayed (and submitted) the
 * value rounded to the configured accuracy, and each JS formula read the *displayed* value
 * of the previous field. The helpers therefore round every intermediate result exactly
 * where the old page did (weights → weight_accuracy, money → amount_accuracy, rates →
 * exchange_rate_accuracy).
 *
 * Retail (createinvoice / editinvoice) — the salesman types the line subtotal or total:
 *   pweight      = gweight × purity
 *   vat          = subtotal × vat% ; total = subtotal + vat            (typing subtotal)
 *   subtotal     = total / (1 + vat%) ; vat = total − subtotal        (typing total)
 *   metalvalue   = ((pweight / grams_per_ounce_rate) × metalozrate) / exchangerate
 *   totalmaking  = subtotal − metalvalue ; unitmaking = totalmaking / gweight
 *   invoice total = Σtotal − rounding
 *
 * Wholesale (createinvoicewholesale) — the salesman types the making:
 *   totalmaking  = unitmaking × gweight        (typing unit making / gross weight)
 *   unitmaking   = totalmaking / gweight       (typing total making)
 *   metalvalue   = (pweight / grams_per_ounce) × (metalexchangerate × metalozrate)   (= pweight × Rate (g))
 *   subtotal     = (totalmaking + metalvalue) / exchangerate
 *   vat          = (totalmaking / exchangerate) × vat% ; total = subtotal + vat
 *   invoice total = Σtotal + rounding
 *
 * vat% is 0 when the invoice is tax-free (invoicetax = 2) or the item is non-taxable
 * (tbl_item.taxable = 2), otherwise cfg('vat_rate').
 *
 * Hedge, Unfix or Fix (App\Support\HedgeFixing, header 'hedged'): the VAT is on the making only, as on any
 * Unfix invoice (decisions 2026-11-28 / 2026-11-29) — the hedge's fixing carries the metal value VAT-free. Retail:
 *   vat          = totalmaking × vat% ; total = subtotal + vat            (typing subtotal)
 *   subtotal     = (total + vat% × metalvalue) / (1 + vat%)               (typing total)
 * The wholesale formula already taxes the making only.
 *
 * Stones (App\Support\Stones): a line's stone_weight comes off its gross weight (pweight = (gweight −
 * stone_weight) × purity), its stone_value = stone_weight × stone_rate / exchangerate is part of the subtotal
 * apart from the metal and the making, and is never taxed:
 *   retail       totalmaking = subtotal − metalvalue − stone_value ; vat = (subtotal − stone_value) × vat%
 *                (typing total: subtotal = (total + vat% × stone_value) / (1 + vat%))
 *   wholesale    subtotal = (totalmaking + metalvalue + stone_weight × stone_rate) / exchangerate (VAT on the making)
 *   making       per gram of the NET weight (WinGold's Making Value = Making Rate × Net Weight)
 *
 * Metal rate conversion (both pages): metalgrate = (metalozrate / grams_per_ounce) ×
 * metalexchangerate and the reverse, with the plain 31.1035 (cfg('grams_per_ounce')):
 * grams_per_ounce_rate already holds the USD → AED conversion, so the legacy JS that divided by
 * it gave a gram rate $/AED times too big.
 */
class InvoiceMath
{
    public const RETAIL = 'retail';

    public const WHOLESALE = 'wholesale';

    /** Line fields the formulas derive (everything else on a line is user/picker input). */
    public const COMPUTED_LINE_FIELDS = ['pweight', 'unitmaking', 'totalmaking', 'subtotal', 'vat', 'total', 'stone_value'];

    // ---------------------------------------------------------------- config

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

    /** Legacy $grams_per_ounce_rate (tbl_config value × 0.27218291, see SiteConfig). */
    public static function gramsPerOunceRate(): float
    {
        return (float) cfg('grams_per_ounce_rate', 0);
    }

    /** Grams in a troy ounce (tbl_config.grams_per_ounce_rate as stored, no USD → AED inside). */
    public static function gramsPerOunce(): float
    {
        return (float) cfg('grams_per_ounce', 31.1035);
    }

    public static function vatRate(): float
    {
        return (float) cfg('vat_rate', 0);
    }

    public static function usdAedRate(): float
    {
        return (float) cfg('usd_aed_rate', 3.674);
    }

    // ---------------------------------------------------------------- numbers

    /** Legacy `Number($el.val().replace(/,/g,''))`: blanks and junk count as 0. */
    public static function num(mixed $value): float
    {
        if ($value === null || $value === '' || $value === false) {
            return 0.0;
        }
        if (is_int($value) || is_float($value)) {
            return (float) $value;
        }
        $value = str_replace(',', '', trim((string) $value));

        return is_numeric($value) ? (float) $value : 0.0;
    }

    public static function weight(mixed $value): float
    {
        return round(self::num($value), self::weightAccuracy());
    }

    public static function amount(mixed $value): float
    {
        return round(self::num($value), self::amountAccuracy());
    }

    public static function rate(mixed $value): float
    {
        return round(self::num($value), self::rateAccuracy());
    }

    /** Fixed-decimal string, the way AutoNumeric displayed the value (no thousands separator). */
    public static function fmtWeight(mixed $value): string
    {
        return number_format(self::weight($value), self::weightAccuracy(), '.', '');
    }

    public static function fmtAmount(mixed $value): string
    {
        return number_format(self::amount($value), self::amountAccuracy(), '.', '');
    }

    public static function fmtRate(mixed $value): string
    {
        return number_format(self::rate($value), self::rateAccuracy(), '.', '');
    }

    protected static function div(float $a, float $b): float
    {
        // JS produced Infinity/NaN here and AutoNumeric refused it; treat as 0.
        return $b == 0.0 ? 0.0 : $a / $b;
    }

    // ---------------------------------------------------------------- formulas

    /**
     * VAT percentage of a line: 0 for tax-free invoices and non-taxable items. A line whose tax code a
     * user chose (FTA plan R1.1, App\Support\TaxCodeOverride) follows that code instead: the VAT rate
     * for SR, 0 for any other code.
     */
    public static function lineVatRate(mixed $invoiceTax, mixed $itemTaxable, mixed $taxCode = null): float
    {
        $rate = ((int) $invoiceTax === 2 || (int) $itemTaxable === 2) ? 0.0 : self::vatRate();

        return TaxCodeOverride::vatPercent($taxCode, $rate, (int) $invoiceTax !== 2);
    }

    /** #metalozrate change → metalgrate = (oz / grams_per_ounce) × metalexchangerate ($/oz → AED/g) */
    public static function ounceRateToGramRate(mixed $metalozrate, mixed $metalexchangerate): float
    {
        return self::rate(self::div(self::num($metalozrate), self::gramsPerOunce()) * self::num($metalexchangerate));
    }

    /** #metalgrate change → metalozrate = (g × grams_per_ounce) / metalexchangerate (AED/g → $/oz) */
    public static function gramRateToOunceRate(mixed $metalgrate, mixed $metalexchangerate): float
    {
        return self::rate(self::div(self::num($metalgrate) * self::gramsPerOunce(), self::num($metalexchangerate)));
    }

    /** purity × gross weight = pure weight */
    public static function pureWeight(mixed $gweight, mixed $purity): float
    {
        return self::weight(self::num($gweight) * self::num($purity));
    }

    /** Retail: ((pweight / grams_per_ounce_rate) × metalozrate) / exchangerate */
    public static function retailMetalValue(mixed $pweight, mixed $metalozrate, mixed $exchangerate): float
    {
        $value = self::div(self::num($pweight), self::gramsPerOunceRate()) * self::num($metalozrate);

        return self::div($value, self::num($exchangerate));
    }

    /**
     * Retail: [unitmaking, totalmaking] from the subtotal and the metal value.
     *
     * $metalvalue overrides the pure-weight formula with the line's karat rate when that karat
     * carries one (App\Filament\Support\KaratPricing).
     */
    public static function retailMaking(mixed $subtotal, mixed $pweight, mixed $gweight, mixed $metalozrate, mixed $exchangerate, ?float $metalvalue = null, float $stoneValue = 0.0): array
    {
        $metalvalue ??= self::retailMetalValue($pweight, $metalozrate, $exchangerate);

        $totalmaking = self::amount(self::num($subtotal) - $metalvalue - $stoneValue);
        $unitmaking = self::amount(self::div($totalmaking, self::num($gweight)));

        return [$unitmaking, $totalmaking];
    }

    /** [subtotal, vat, total] when the subtotal was typed ($stoneValue: the line's untaxed stones). */
    public static function amountsFromSubtotal(mixed $subtotal, float $vatPercent, float $stoneValue = 0.0): array
    {
        $subtotal = self::amount($subtotal);
        $vat = self::amount(($subtotal - $stoneValue) * ($vatPercent / 100));
        $total = self::amount($vat + $subtotal);

        return [$subtotal, $vat, $total];
    }

    /** [subtotal, vat, total] when the total was typed ($stoneValue: the line's untaxed stones). */
    public static function amountsFromTotal(mixed $total, float $vatPercent, float $stoneValue = 0.0): array
    {
        $total = self::amount($total);
        $subtotal = self::amount(($total + ($vatPercent / 100) * $stoneValue) / (1 + ($vatPercent / 100)));
        $vat = self::amount($total - $subtotal);

        return [$subtotal, $vat, $total];
    }

    /**
     * Wholesale: (pweight / grams_per_ounce) × (metalexchangerate × metalozrate) = pweight × Rate (g).
     *
     * The legacy page divided by grams_per_ounce_rate, which already holds the USD → AED conversion,
     * and then multiplied by the $/AED exchange rate again: every line came out $/AED (3.674) times
     * too big. The plain 31.1035 converts once, like the header's Rate (g).
     */
    public static function wholesaleMetalValue(mixed $pweight, mixed $metalozrate, mixed $metalexchangerate): float
    {
        return self::div(self::num($pweight), self::gramsPerOunce()) * (self::num($metalexchangerate) * self::num($metalozrate));
    }

    public static function wholesaleTotalMaking(mixed $unitmaking, mixed $gweight): float
    {
        return self::amount(self::num($unitmaking) * self::num($gweight));
    }

    public static function wholesaleUnitMaking(mixed $totalmaking, mixed $gweight): float
    {
        return self::amount(self::div(self::num($totalmaking), self::num($gweight)));
    }

    /** Wholesale: [subtotal, vat, total] from the total making ($stoneBase: the line's stones in the base currency, untaxed). */
    public static function wholesaleAmounts(mixed $totalmaking, mixed $pweight, mixed $metalozrate, mixed $metalexchangerate, mixed $exchangerate, float $vatPercent, ?float $metalvalue = null, float $stoneBase = 0.0): array
    {
        $totalmaking = self::num($totalmaking);
        $metalvalue ??= self::wholesaleMetalValue($pweight, $metalozrate, $metalexchangerate);
        $subtotal = self::amount(self::div($totalmaking + $metalvalue + $stoneBase, self::num($exchangerate)));
        // the making is in the base currency like the metal value, so its VAT is converted to the
        // document currency of the subtotal and total (FTA plan F4; the same for AED documents)
        $vat = self::amount(self::div($totalmaking, self::num($exchangerate)) * ($vatPercent / 100));
        $total = self::amount($subtotal + $vat);

        return [$subtotal, $vat, $total];
    }

    /** tbl_invoice.totalmaking: the making incl. VAT for taxed invoices. */
    public static function invoiceTotalMaking(float $subtotalmaking, mixed $invoiceTax): float
    {
        if ((int) $invoiceTax === 1) {
            return $subtotalmaking * (1 + (self::vatRate() / 100));
        }

        return $subtotalmaking;
    }

    // ---------------------------------------------------------------- lines

    /**
     * The header values the line formulas need, picked from the form state. 'metalrate': a non-gold
     * invoice's own price of one pure gram (App\Support\InvoiceMetalRate::pricing() of the state's
     * metal_type_id and metal_rate): its lines are valued pweight × it instead of Metal::rate(), whatever
     * Rate (Ounce) and the Karat Rates switch say; null on a Gold / Mixed invoice or when no rate is given.
     */
    public static function header(array $data): array
    {
        return [
            'metalozrate' => $data['metalozrate'] ?? 0,
            'metalexchangerate' => $data['metalexchangerate'] ?? 0,
            'exchangerate' => $data['exchangerate'] ?? 1,
            'invoicetax' => $data['invoicetax'] ?? 1,
            // the form's "Karat Rates" switch (KaratPricing::linked); absent = on, as before it existed
            KaratPricing::SWITCH => KaratPricing::linked($data),
            // Hedge (Unfix or Fix): VAT on the making only (App\Support\HedgeFixing)
            'hedged' => HedgeFixing::vatOnMaking($data['invoicetype'] ?? null, $data['invoicehedgetype'] ?? null),
            'metalrate' => InvoiceMetalRate::pricing($data['metal_type_id'] ?? null, $data[InvoiceMetalRate::INPUT] ?? null),
            // "Don't use gold value" (Unfix W/O Hedge only): the lines carry the making only
            NoGoldValue::FIELD => NoGoldValue::active($data[NoGoldValue::FIELD] ?? false, $data['invoicetype'] ?? null, $data['invoicehedgetype'] ?? null),
        ];
    }

    /** A line's metal value: 0 without the gold value (NoGoldValue), else the karat rate's (null = the mode's formula). */
    private static function lineMetalValue(array $row, array $header, mixed $exchangerate, mixed $pweight): ?float
    {
        if ($header[NoGoldValue::FIELD] ?? false) {
            return 0.0;
        }

        return KaratPricing::forDocument($row, $header, $exchangerate, $pweight);
    }

    /**
     * The normal edit of a document saved without its gold value changed to Fix / Hedge (or back): every line keeps
     * its making and its subtotal takes the gold value in (or out), instead of the gold value coming out of the making.
     */
    public static function keepMaking(array $items, array $header): array
    {
        foreach ($items as $key => $row) {
            $row = is_array($row) ? $row : [];
            $priced = self::recomputeLine($row, $header, self::RETAIL);
            $row['subtotal'] = self::num($row['totalmaking'] ?? 0) + self::num($priced['subtotal']) - self::num($priced['totalmaking']);
            $items[$key] = self::recomputeLine($row, $header, self::RETAIL);
        }

        return $items;
    }

    /**
     * Recompute the derived fields of one line.
     *
     * $trigger names the field the user just changed ('total' / 'subtotal' on retail lines,
     * 'totalmaking' / 'unitmaking' on wholesale lines); null means "from the primary input"
     * (subtotal on retail, unit making on wholesale).
     * The returned values are fixed-decimal strings (as the old inputs displayed them).
     */
    public static function recomputeLine(array $row, array $header, string $mode, ?string $trigger = null): array
    {
        // PORT-ERA ADDITION (Edit Invoice): unit making typed on a retail-maths line — the subtotal becomes the
        // line's metal value + unit making × gross weight, and the line goes on from that subtotal
        if ($mode === self::RETAIL && $trigger === 'unitmaking') {
            $making = self::wholesaleTotalMaking($row['unitmaking'] ?? 0, Stones::netWeight($row['gweight'] ?? 0, $row['stone_weight'] ?? 0));
            $priced = self::recomputeLine($row, $header, self::RETAIL);
            // the metal and the stones of the line (subtotal − making), the making typed on top
            $metalvalue = self::num($priced['subtotal']) - self::num($priced['totalmaking']);
            $row['subtotal'] = self::fmtAmount(self::amount($metalvalue + $making));
            $trigger = null;
        }

        // stones come off the gross weight; their value is apart from the metal and the making, untaxed (App\Support\Stones)
        $stones = Stones::line($row, $header['exchangerate'] ?? 1);
        $stoneValue = $stones['stone_value'];

        $vatPercent = self::lineVatRate($header['invoicetax'] ?? 1, $row['taxable'] ?? null, $row['tax_code'] ?? null);

        // A barcode line starts with the barcode's stored pure weight; the legacy page only
        // replaced it by gweight × purity when one of those two inputs was edited.
        $keepStoredPweight = (int) ($row['barcodeable'] ?? 0) === 1
            && ! in_array($trigger, ['gweight', 'purity', 'stone_weight'], true)
            && ($row['pweight'] ?? '') !== '' && ($row['pweight'] ?? null) !== null;

        $pweight = $keepStoredPweight
            ? self::weight($row['pweight'])
            : self::pureWeight(Stones::netWeight($row['gweight'] ?? 0, $stones['stone_weight']), $row['purity'] ?? 0);
        // the making per gram is on the gold's own grams too (WinGold's Making Value = Making Rate × Net Weight)
        $net = Stones::netWeight($row['gweight'] ?? 0, $stones['stone_weight']);

        if ($mode === self::WHOLESALE) {
            if ($trigger === 'totalmaking') {
                $totalmaking = self::amount($row['totalmaking'] ?? 0);
                $unitmaking = self::wholesaleUnitMaking($totalmaking, $net);
            } else {
                $unitmaking = self::amount($row['unitmaking'] ?? 0);
                $totalmaking = self::wholesaleTotalMaking($unitmaking, $net);
            }

            // the wholesale page's own formula does not divide by the party's exchange rate,
            // so the karat rate is not converted either (window.ejKaratValue, same pages)
            [$subtotal, $vat, $total] = self::wholesaleAmounts(
                $totalmaking, $pweight, $header['metalozrate'] ?? 0, $header['metalexchangerate'] ?? 0, $header['exchangerate'] ?? 1, $vatPercent,
                self::lineMetalValue($row, $header, null, $pweight), Stones::baseValue($stones['stone_weight'], $stones['stone_rate'])
            );
        } elseif ($header['hedged'] ?? false) {
            // Hedge (Unfix or Fix): the VAT on the making only (see the class comment)
            $metalvalue = KaratPricing::forDocument($row, $header, $header['exchangerate'] ?? 1, $pweight)
                ?? self::retailMetalValue($pweight, $header['metalozrate'] ?? 0, $header['exchangerate'] ?? 1);
            $subtotal = $trigger === 'total'
                ? self::amount((self::num($row['total'] ?? 0) + $vatPercent / 100 * ($metalvalue + $stoneValue)) / (1 + $vatPercent / 100))
                : self::amount($row['subtotal'] ?? 0);
            [$unitmaking, $totalmaking] = self::retailMaking($subtotal, $pweight, $net, $header['metalozrate'] ?? 0, $header['exchangerate'] ?? 1, $metalvalue, $stoneValue);
            $vat = self::amount($totalmaking * ($vatPercent / 100));
            $total = self::amount($subtotal + $vat);
        } else {
            [$subtotal, $vat, $total] = $trigger === 'total'
                ? self::amountsFromTotal($row['total'] ?? 0, $vatPercent, $stoneValue)
                : self::amountsFromSubtotal($row['subtotal'] ?? 0, $vatPercent, $stoneValue);

            [$unitmaking, $totalmaking] = self::retailMaking(
                $subtotal, $pweight, $net, $header['metalozrate'] ?? 0, $header['exchangerate'] ?? 1,
                self::lineMetalValue($row, $header, $header['exchangerate'] ?? 1, $pweight), $stoneValue
            );
        }

        $row['stone_weight'] = self::fmtWeight($stones['stone_weight']);
        $row['stone_rate'] = (string) $stones['stone_rate'];
        $row['stone_value'] = self::fmtAmount($stoneValue);

        $row['pweight'] = self::fmtWeight($pweight);
        $row['unitmaking'] = self::fmtAmount($unitmaking);
        $row['totalmaking'] = self::fmtAmount($totalmaking);
        $row['subtotal'] = self::fmtAmount($subtotal);
        $row['vat'] = self::fmtAmount($vat);
        $row['total'] = self::fmtAmount($total);

        return $row;
    }

    /** Recompute every line (header rate / tax / exchange-rate changes). Keys are preserved. */
    public static function recomputeLines(array $items, array $header, string $mode): array
    {
        foreach ($items as $key => $row) {
            $items[$key] = self::recomputeLine(is_array($row) ? $row : [], $header, $mode);
        }

        return $items;
    }

    /**
     * Server-side recompute of one line before saving. Same formulas, but values the user
     * typed (retail total, wholesale total making) are kept when they only differ from the
     * recomputed figure by a rounding artefact, exactly as the browser would have submitted them.
     */
    public static function normalizeLine(array $row, array $header, string $mode): array
    {
        $tolerance = 1.5 / (10 ** self::amountAccuracy());
        $computed = self::recomputeLine($row, $header, $mode);

        if ($mode === self::WHOLESALE) {
            if (abs(self::num($row['totalmaking'] ?? 0) - self::num($computed['totalmaking'])) <= $tolerance) {
                $computed['totalmaking'] = self::fmtAmount($row['totalmaking'] ?? 0);
                [$subtotal, $vat, $total] = self::wholesaleAmounts(
                    $computed['totalmaking'], $computed['pweight'], $header['metalozrate'] ?? 0, $header['metalexchangerate'] ?? 0, $header['exchangerate'] ?? 1,
                    self::lineVatRate($header['invoicetax'] ?? 1, $row['taxable'] ?? null, $row['tax_code'] ?? null),
                    self::lineMetalValue($row, $header, null, $computed['pweight']),
                    Stones::baseValue($computed['stone_weight'], $computed['stone_rate'])
                );
                $computed['subtotal'] = self::fmtAmount($subtotal);
                $computed['vat'] = self::fmtAmount($vat);
                $computed['total'] = self::fmtAmount($total);
            }
        } elseif (abs(self::num($row['total'] ?? 0) - self::num($computed['total'])) <= $tolerance
            && abs(self::num($row['vat'] ?? 0) - self::num($computed['vat'])) <= $tolerance) {
            $computed['vat'] = self::fmtAmount($row['vat'] ?? 0);
            $computed['total'] = self::fmtAmount($row['total'] ?? 0);
        }

        return $computed;
    }

    // ---------------------------------------------------------------- totals

    /**
     * The totals block (legacy totalcalc()).
     *
     * @return array{quantity: float, gweight: float, pweight: float, subtotalmaking: float, subtotal: float, vat: float, total: float, totalstoneweight: float, totalstonevalue: float}
     */
    public static function totals(array $items, mixed $rounding, string $mode): array
    {
        $quantity = $gweight = $pweight = $subtotalmaking = $subtotal = $vat = $total = $stoneweight = $stonevalue = 0.0;

        foreach ($items as $row) {
            if (! is_array($row)) {
                continue;
            }
            $quantity += self::num($row['quantity'] ?? 0);
            $gweight += self::num($row['gweight'] ?? 0);
            $pweight += self::num($row['pweight'] ?? 0);
            $subtotalmaking += self::num($row['totalmaking'] ?? 0);
            $subtotal += self::num($row['subtotal'] ?? 0);
            $vat += self::num($row['vat'] ?? 0);
            $total += self::num($row['total'] ?? 0);
            $stoneweight += self::num($row['stone_weight'] ?? 0);
            $stonevalue += self::num($row['stone_value'] ?? 0);
        }

        // Retail subtracted the rounding, the wholesale page added it.
        $total = $mode === self::WHOLESALE
            ? $total + self::num($rounding)
            : $total - self::num($rounding);

        return [
            'quantity' => round($quantity),
            'gweight' => self::weight($gweight),
            'pweight' => self::weight($pweight),
            'subtotalmaking' => self::amount($subtotalmaking),
            'subtotal' => self::amount($subtotal),
            'vat' => self::amount($vat),
            'total' => self::amount($total),
            'totalstoneweight' => self::weight($stoneweight),
            'totalstonevalue' => self::amount($stonevalue),
        ];
    }

    /** Σ payment amounts + applied credit. */
    public static function paymentsTotal(array $payments, mixed $credit): float
    {
        $sum = 0.0;
        foreach ($payments as $row) {
            if (is_array($row)) {
                $sum += self::num($row['amount'] ?? 0);
            }
        }

        return self::amount($sum + self::num($credit));
    }

    /**
     * Server-side recompute of a whole form submission: every line, the totals and the
     * making figures tbl_invoice stores. The result carries the legacy column names.
     */
    public static function recompute(array $data, string $mode): array
    {
        $header = self::header($data);

        $items = [];
        foreach (($data['items'] ?? []) as $key => $row) {
            if (! is_array($row)) {
                continue;
            }
            $items[$key] = self::normalizeLine($row, $header, $mode);
        }
        $data['items'] = $items;

        $totals = self::totals($items, $data['roundingamount'] ?? 0, $mode);

        $data['metalgrate'] = self::fmtRate(self::ounceRateToGramRate($data['metalozrate'] ?? 0, $data['metalexchangerate'] ?? 0));
        $data['roundingamount'] = self::amount($data['roundingamount'] ?? 0);
        $data['totalquantity'] = $totals['quantity'];
        $data['totalgweight'] = $totals['gweight'];
        $data['totalpweight'] = $totals['pweight'];
        $data['totalstoneweight'] = $totals['totalstoneweight'];
        $data['totalstonevalue'] = $totals['totalstonevalue'];
        $data['subtotal'] = $totals['subtotal'];
        $data['vat'] = $totals['vat'];
        $data['total'] = $totals['total'];
        $data['subtotalmaking'] = $totals['subtotalmaking'];
        $data['totalmaking'] = TaxCodeOverride::anyIn($items)
            // FTA plan R1.1: with an overridden line the VAT on the making is worked out line by line
            ? TaxCodeOverride::totalMaking($items, $totals['subtotalmaking'], (int) ($data['invoicetax'] ?? 1) === 1)
            : self::invoiceTotalMaking($totals['subtotalmaking'], $data['invoicetax'] ?? 1);
        // an Unfix invoice's VAT on the making follows each line's tax code: none on a zero-rated line (App\Support\MakingVat);
        // a hedged one too, its lines carry the VAT on their making only (header 'hedged')
        $data['totalmaking'] = MakingVat::total($data['invoicetype'] ?? null, $data['invoicetax'] ?? 1, $items, (float) $totals['subtotalmaking'], (float) $data['totalmaking'], $data['invoicehedgetype'] ?? null);

        if ($mode !== self::WHOLESALE) {
            $data['credit'] = self::amount($data['credit'] ?? 0);
            $data['totalpayment'] = self::paymentsTotal($data['payments'] ?? [], $data['credit']);
        }

        return $data;
    }
}

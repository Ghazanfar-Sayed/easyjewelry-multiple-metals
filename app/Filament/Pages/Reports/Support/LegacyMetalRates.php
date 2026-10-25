<?php

namespace App\Filament\Pages\Reports\Support;

/**
 * The "Rate (Ounce) / Rate (g) / Exchange Rate" block and the "Metal Value / Currency
 * Value" summary that companybalancesheet.php and profitandlosssheet.php printed under
 * their table.
 *
 * In the legacy pages those six figures were produced by jQuery on page load:
 *
 *   var goldrate = <?php echo fetchgoldrate(); ?>;
 *   if (goldrate != 0) { set('#metalozrate', goldrate); $('#metalozrate').change(); }
 *
 * and the change handler then computed
 *
 *   metalgrate            = (metalozrate / grams_per_ounce_rate) * metalexchangerate
 *   metalvalueincurrency  = (metalvalue / grams_per_ounce_rate) * (metalexchangerate * metalozrate)
 *   totalcurrencyvalue    = metalvalueincurrency + Number($('#currencyvalue').val()…)   <-- (!)
 *   currenyvalueinmetal   = (currencyvalue / (metalexchangerate * metalozrate)) * grams_per_ounce_rate
 *   totalmetalvalue       = currenyvalueinmetal + Number($('#metalvalue').text()…)
 *
 * #currencyvalue is a <span>, so jQuery's .val() returns undefined and `.replace()` on it
 * raises a TypeError: the handler aborted on the "totalcurrencyvalue" line, which means
 * the legacy pages never wrote either summary box and both stayed at their initial 0 —
 * every time, on both pages. metal-position.blade.php therefore prints 0 in both boxes, so
 * the Filament pages show the same figures as the pages they replace; the two rate inputs,
 * which the handler *did* set before it threw, are computed for real — the gram rate with the
 * plain 31.1035 (cfg('grams_per_ounce')): grams_per_ounce_rate already holds the USD -> AED
 * conversion, so the legacy metalgrate line came out $/AED times too big.
 */
class LegacyMetalRates
{
    /**
     * @return array{ozrate: ?float, grate: ?float, exchangerate: float, accuracy: int}
     */
    public static function rates(): array
    {
        $accuracy = (int) cfg('exchange_rate_accuracy');
        $exchangerate = (float) cfg('usd_aed_rate');
        $gramsPerOunce = (float) cfg('grams_per_ounce', 31.1035);

        $goldrate = fetchgoldrate();

        // the legacy JS only filled the inputs when fetchgoldrate() was not 0
        if ($goldrate == 0) {
            return ['ozrate' => null, 'grate' => null, 'exchangerate' => $exchangerate, 'accuracy' => $accuracy];
        }

        // The legacy handler read the two rates back out of the AutoNumeric inputs, which hold
        // them rounded to exchange_rate_accuracy — so the gram rate is derived from the rounded
        // ounce rate and the rounded USD/AED rate, not from the raw config values.
        $ozrate = round($goldrate, $accuracy);
        $exchangerate = round($exchangerate, $accuracy);

        $grate = $gramsPerOunce != 0 ? (($ozrate / $gramsPerOunce) * $exchangerate) : null;

        return ['ozrate' => $ozrate, 'grate' => $grate, 'exchangerate' => $exchangerate, 'accuracy' => $accuracy];
    }
}

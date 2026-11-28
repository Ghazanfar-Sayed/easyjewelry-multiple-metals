<?php

namespace App\Support;

use App\Filament\Support\BillMath;

/**
 * The per-gram figure of a printed "Gold Rate @ $ x/Oz  AED y/g" line, in the base currency (AED),
 * from the document's own stored rates — never today's rates.
 *
 * metalgrate is stored as AED per pure gram (Rate (Ounce) / grams_per_ounce × metal $/AED rate),
 * which is the rate the document's metal amounts were computed at, so it is printed as it is.
 * A document without one (older rows, a template preview) falls back to that formula on its stored
 * metalozrate and metalexchangerate. Earlier the wholesale sheets and the metal voucher divided the
 * stored AED gram rate by usd_aed_rate under an "AED" label, so they printed US$ per gram as AED.
 */
final class PrintGoldRate
{
    /** AED per pure gram of a bill / invoice / return / voucher row (object or array). */
    public static function gram(object|array|null $row): float
    {
        $row = (array) ($row ?? []);
        $grate = (float) ($row['metalgrate'] ?? 0);

        if ($grate > 0) {
            return $grate;
        }

        return BillMath::gramRateFromOzRate($row['metalozrate'] ?? 0, $row['metalexchangerate'] ?? 0);
    }
}

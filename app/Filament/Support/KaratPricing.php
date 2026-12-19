<?php

namespace App\Filament\Support;

use App\Services\MetalRates;
use App\Support\Metal;
use App\Support\Stones;

/**
 * Added after the port — the per-karat gold rate applied to one document line, which is the
 * Filament half of `window.ejKaratValue()` in resources/views/layouts/app.blade.php.
 *
 * The classic entry pages ask this question of every line before they price it: does this
 * line's karat carry a rate of its own? A karat rate is the price of one **gross** gram at that
 * karat in the base currency, deliberately not purity × a pure rate, because a shop quotes 18K
 * with its own margin (see App\Services\MetalRates). The Filament forms priced every line from
 * the document's single Rate (Ounce) instead, so a 1 g 18K line came out at
 * 0.75 × 502.7174 = 377.04 where the navbar said 380.00 — close, and wrong.
 *
 * Both rules of the classic helper are kept:
 *
 *   - Rate (Ounce) = 0 wins. That is how an Unfix bill or invoice says "the metal is not valued
 *     here, only the making is charged, and the weight stays an open position with the party".
 *     A karat priced in the navbar must not quietly value it anyway.
 *   - A karat with no rate (0) means "not priced", so the caller keeps its own pure-weight
 *     formula and nothing changes until a rate is actually set.
 *
 * A karat rate is in the base currency, so pages whose own formula divides the metal value by
 * the party's exchange rate pass that rate here and the others leave it out — exactly as the
 * classic pages do (retail invoices, bills and sales returns divide; the wholesale pages and
 * purchase returns do not).
 *
 * Only a Gold line takes a karat rate (added with the metal types, App\Support\Metal): a line whose
 * item is of another metal is valued at pure weight × that metal's own rate, and at 0 while the
 * metal has no rate — never at a gold rate, whatever its karat says.
 */
class KaratPricing
{
    /**
     * The line's metal value from its karat rate, or null when the karat rate does not apply
     * and the caller must fall back to its own formula.
     *
     * @param  array<string, mixed>  $line  the line's form state; 'item_id', 'karat', 'gweight' and 'stone_weight'
     *                                      (the stones come off the gross weight, 0 when absent) are read
     *                                      ('pweight' / 'purity' for a non-gold line)
     * @param  mixed  $pweight  the line's pure weight when the caller has just worked it out
     * @param  mixed  $metalRate  the document's own price of one pure gram of a non-gold line's metal (a non-gold
     *                            purchase bill's / sales invoice's / return's metal_rate, App\Support\DocumentMetalRate); null = Metal::rate()
     */
    public static function metalValue(array $line, mixed $metalozrate, mixed $exchangerate = null, mixed $pweight = null, mixed $metalRate = null): ?float
    {
        $metal = Metal::ofItem($line['item_id'] ?? 0);

        // a bill / invoice / return of one non-gold metal prices it at its own rate, whatever its (hidden) gold rate says:
        // 0 = the metal is not priced (an Unfix document), never null (that would fall back to the gold formula)
        if ($metal !== Metal::GOLD && $metalRate !== null && $metalRate !== '') {
            $value = self::pureWeight($line, $pweight) * self::num($metalRate);
            $exchangerate = $exchangerate === null ? 0.0 : self::num($exchangerate);

            return $exchangerate > 0 ? $value / $exchangerate : $value;
        }

        // an Unfix document prices no metal, whatever the navbar says
        if (! (self::num($metalozrate) > 0)) {
            return null;
        }

        // the one valuation of a metal (Metal::value()): gold by its karat rate, another metal never by
        // a gold rate but by its own rate per pure gram (0 = not priced)
        if ($metal !== Metal::GOLD) {
            $value = Metal::value($metal, 0.0, self::pureWeight($line, $pweight));
        } else {
            $karat = trim((string) ($line['karat'] ?? ''));

            if (! (MetalRates::for($karat) > 0)) {
                return null;
            }

            // a karat rate prices the gold's own grams: the gross weight less the line's stones (App\Support\Stones)
            $grams = self::num($line['stone_weight'] ?? 0) > 0 ? Stones::netWeight($line['gweight'] ?? 0, $line['stone_weight']) : self::num($line['gweight'] ?? 0);
            $value = Metal::value(Metal::GOLD, $grams, 0.0, $karat);
        }
        $exchangerate = $exchangerate === null ? 0.0 : self::num($exchangerate);

        return $exchangerate > 0 ? $value / $exchangerate : $value;
    }

    /** The pure weight a non-gold line is priced by: the caller's, the line's, else gweight × purity. */
    private static function pureWeight(array $line, mixed $pweight): float
    {
        if ($pweight !== null && $pweight !== '') {
            return self::num($pweight);
        }
        if (($line['pweight'] ?? '') !== '' && ($line['pweight'] ?? null) !== null) {
            return self::num($line['pweight']);
        }

        return self::num($line['gweight'] ?? 0) * self::num($line['purity'] ?? 0);
    }

    /** The header key of the document's "Karat Rates" switch (BillMath / InvoiceMath header arrays). */
    public const SWITCH = 'karatrates';

    /**
     * Whether the document's "Karat Rates" switch is on. On (the default, and what a header that
     * never mentions it means) the lines are priced at the navbar karat rates — typed by hand in the
     * Karat rates dropdown or synced automatically from the online feed (App\Services\GoldRateFeed).
     * Off ("Manual"), the document is disconnected from them and every Gold line prices from its own,
     * manually typed Rate (Ounce); other metals keep their own rate. Not stored on the document: a form switch for one save only.
     *
     * @param  array<string, mixed>  $header
     */
    public static function linked(array $header): bool
    {
        $value = $header[self::SWITCH] ?? true;

        if (is_string($value)) {
            return ! in_array(strtolower(trim($value)), ['0', 'false', 'off', 'no', ''], true);
        }

        return $value === null ? true : (bool) $value;
    }

    /**
     * metalValue() for a document: the karat rate value while its "Karat Rates" switch is on.
     * Off ("Manual"), a Gold line gets null (the caller's own Rate (Ounce) formula), while a line of
     * another metal keeps its own metal rate: the switch only disconnects the karat (gold) rates,
     * the metal a document's Rate (Ounce) stands for — exactly as window.ejKaratValue() does on the
     * classic pages. Shared by bills and invoices.
     *
     * @param  array<string, mixed>  $line
     * @param  array<string, mixed>  $header  metalozrate and the 'karatrates' switch are read
     * @param  mixed  $pweight  the line's pure weight when the caller has just worked it out
     */
    public static function forDocument(array $line, array $header, mixed $exchangerate = null, mixed $pweight = null): ?float
    {
        if (! self::linked($header) && Metal::ofItem($line['item_id'] ?? 0) === Metal::GOLD) {
            return null;
        }

        // header 'metalrate': a non-gold purchase bill's / sales invoice's own metal rate (App\Support\DocumentMetalRate)
        return self::metalValue($line, $header['metalozrate'] ?? 0, $exchangerate, $pweight, $header['metalrate'] ?? null);
    }

    /** The same parsing of a displayed number the maths classes do (AutoNumeric writes "1,234.56"). */
    private static function num(mixed $value): float
    {
        if ($value === null || $value === '' || $value === false) {
            return 0.0;
        }

        if (is_int($value) || is_float($value)) {
            return (float) $value;
        }

        return (float) str_replace(',', '', trim((string) $value));
    }
}

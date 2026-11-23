<?php

namespace App\Filament\Support;

use App\Services\MetalRates;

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
 */
class KaratPricing
{
    /**
     * The line's metal value from its karat rate, or null when the karat rate does not apply
     * and the caller must fall back to its own formula.
     *
     * @param  array<string, mixed>  $line  the line's form state; 'karat' and 'gweight' are read
     */
    public static function metalValue(array $line, mixed $metalozrate, mixed $exchangerate = null): ?float
    {
        // an Unfix document prices no gold, whatever the navbar says
        if (! (self::num($metalozrate) > 0)) {
            return null;
        }

        $rate = MetalRates::for(trim((string) ($line['karat'] ?? '')));

        if (! ($rate > 0)) {
            return null;
        }

        $value = self::num($line['gweight'] ?? 0) * $rate;
        $exchangerate = $exchangerate === null ? 0.0 : self::num($exchangerate);

        return $exchangerate > 0 ? $value / $exchangerate : $value;
    }

    /** The header key of the document's "Karat Rates" switch (BillMath / InvoiceMath header arrays). */
    public const SWITCH = 'karatrates';

    /**
     * Whether the document's "Karat Rates" switch is on. On (the default, and what a header that
     * never mentions it means) the lines are priced at the navbar karat rates — typed by hand in the
     * Karat rates dropdown or synced automatically from the online feed (App\Services\GoldRateFeed).
     * Off ("Manual"), the document is disconnected from them and every line prices from its own,
     * manually typed Rate (Ounce). Not stored on the document: a form switch for one save only.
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
     * metalValue() for a document: null (the caller's own Rate (Ounce) formula) when its
     * "Karat Rates" switch is off, the karat rate value otherwise. Shared by bills and invoices.
     *
     * @param  array<string, mixed>  $line
     * @param  array<string, mixed>  $header  metalozrate and the 'karatrates' switch are read
     */
    public static function forDocument(array $line, array $header, mixed $exchangerate = null): ?float
    {
        return self::linked($header) ? self::metalValue($line, $header['metalozrate'] ?? 0, $exchangerate) : null;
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

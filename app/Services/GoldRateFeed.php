<?php

namespace App\Services;

use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Log;
use RuntimeException;
use Throwable;

/**
 * Added after the port — "Today's Suggested Retail Gold Jewellery Price" of the Dubai
 * Jewellery Group (dubaicityofgold.com), in AED per gram, so the navbar's karat rates can be
 * filled from the published Dubai rate instead of being typed in every morning.
 *
 * DJG publishes no documented API. The rate panel on their home page is server-rendered and
 * its date dropdown re-reads the figures through the WordPress admin-ajax action
 * `sortd_gold_price`, which needs no key, cookie or nonce. DJG were asked and confirmed we may
 * use it, with the explicit caveat that they do not support it and will not keep it working —
 * so every failure here is an expected outcome, never an exception the user should see: the
 * caller reports "feed unavailable, enter the rates by hand" and nothing is written.
 *
 * Two things about that endpoint are load-bearing:
 *
 *   - Their nginx answers 403 to a `GuzzleHttp/7` User-Agent, which is what the HTTP client
 *     sends by default, so a browser UA is set explicitly (config legacy.gold_rate_feed.agent).
 *   - The `date` parameter is accepted and then ignored — every date returns the current
 *     figures — so this is a "today's rate" feed only and no history can be read from it.
 *
 * The response is a JSON envelope wrapping an HTML fragment, so the figures are parsed out of
 * the markup. That is as brittle as it sounds, which is the whole reason parse failures are
 * treated exactly like network failures.
 */
class GoldRateFeed
{
    /** Where the figures came from, named in the message shown after a sync. */
    public const SOURCE = 'Dubai City of Gold (Dubai Jewellery Group)';

    /**
     * Millesimal fineness => the karat it is, for the labels that carry a fineness instead of a
     * karat ("999", "9999", "750").
     *
     * Deliberately a table of the gold finenesses the trade actually uses and not fineness × 24:
     * that arithmetic turns sterling silver, 925, into "22K" and would price a silver line at the
     * gold rate. Anything not listed here is reported as skipped and left for the user to type in.
     */
    private const FINENESS_KARAT = [
        '375' => 9,
        '417' => 10,
        '585' => 14,
        '750' => 18,
        '875' => 21,
        '916' => 22,
        '917' => 22,
        '958' => 23,
        '990' => 24,
        '995' => 24,
        '999' => 24,
        '9999' => 24,
    ];

    /** Where a reading of the feed, good or bad, is remembered between requests. */
    public const CACHE_KEY = 'gold-rate-feed:reading';

    /**
     * The published rates, keyed by plain karat number (24, 22, 21, 18, 14).
     *
     * The invoice pages sync on load, so this is read far more often than a rate can change —
     * and DJG support none of it. A reading is therefore remembered for a few minutes and
     * replayed to the page loads that follow, so a shop with several tills open all morning
     * makes a handful of requests of them rather than one per invoice. A failure is remembered
     * too, for a shorter while, so an outage is not met with a retry on every page load, each
     * sitting out the full timeout.
     *
     * $fresh ignores both and always asks them, which is what the Sync button does: someone who
     * presses it is asking for the rate *now*.
     *
     * @return array{rates: array<int, float>, updated: string}
     *
     * @throws RuntimeException when the feed cannot be read or cannot be understood
     */
    public static function fetch(bool $fresh = false): array
    {
        $config = (array) config('legacy.gold_rate_feed');

        if (! $fresh && is_array($cached = Cache::get(self::CACHE_KEY))) {
            if (isset($cached['failed'])) {
                throw new RuntimeException((string) $cached['failed']);
            }

            return ['rates' => $cached['rates'], 'updated' => (string) $cached['updated']];
        }

        try {
            $response = Http::asForm()
                ->withHeaders(['User-Agent' => (string) ($config['agent'] ?? '')])
                ->timeout((int) ($config['timeout'] ?? 15))
                ->post((string) ($config['url'] ?? ''), ['action' => (string) ($config['action'] ?? '')]);
        } catch (Throwable $e) {
            self::fail('the feed could not be reached: '.$e->getMessage());
        }

        if (! $response->successful()) {
            self::fail('the feed answered HTTP '.$response->status().'.');
        }

        // {"success":true,"data":"<div class=\"sortd-gold-price-item\">…"}
        $fragment = (string) ($response->json('data') ?? '');

        if ($response->json('success') !== true || $fragment === '') {
            self::fail('the feed answered without any rate markup.');
        }

        $rates = self::parse($fragment);

        if ($rates === []) {
            self::fail('no karat rates could be read out of the feed — their page layout has probably changed.');
        }

        $reading = ['rates' => $rates, 'updated' => self::updatedLabel($fragment)];

        Cache::put(self::CACHE_KEY, $reading, (int) ($config['cache_ttl'] ?? 300));

        return $reading;
    }

    /**
     * Writes the published rates onto the karats this company actually uses.
     *
     * Only karats DJG publishes a figure for are touched; anything else (a karat they do not
     * quote, or one whose label carries no readable karat) is left exactly as it was and named
     * in `skipped` so the user knows which ones still need typing in.
     *
     * @param  array<int, float>  $published  karat number => AED per gram
     * @return array{changed: list<array{karat: string, from: float, to: float}>, unchanged: list<string>, skipped: list<string>}
     */
    public static function apply(array $published, int $userId = 0): array
    {
        $current = MetalRates::all();

        $changed = $unchanged = $skipped = [];

        foreach (MetalRates::karats() as $karat) {
            $karatNumber = self::karatNumber($karat);
            $rate = $karatNumber !== null ? ($published[$karatNumber] ?? null) : null;

            if ($rate === null) {
                $skipped[] = $karat;

                continue;
            }

            $was = (float) ($current[$karat] ?? 0);

            // the stored rates carry 4 decimals (MetalRates::sync), the feed quotes 2
            if (abs($was - $rate) < 0.00005) {
                $unchanged[] = $karat;

                continue;
            }

            MetalRates::set($karat, $rate, $userId, 'feed');

            $changed[] = ['karat' => $karat, 'from' => $was, 'to' => $rate];
        }

        return ['changed' => $changed, 'unchanged' => $unchanged, 'skipped' => $skipped];
    }

    /**
     * The karat a stored label prices, or null when it carries no readable one.
     *
     * The labels are whatever tbl_item.karat holds, which the trade writes several ways:
     * a plain karat ("18", "22"), a karat with a fineness suffix ("24-995", "24-999") or a
     * millesimal fineness on its own ("999", "9999", "916", "750"). The first number decides:
     * up to 24 it is already a karat, otherwise it has to be a fineness this knows (925 is
     * silver, not 22K gold — see FINENESS_KARAT).
     */
    public static function karatNumber(string $karat): ?int
    {
        if (! preg_match('/\d+/', trim($karat), $match)) {
            return null;
        }

        $number = (int) $match[0];

        if ($number >= 1 && $number <= 24) {
            return $number;
        }

        return self::FINENESS_KARAT[$match[0]] ?? null;
    }

    /**
     * karat number => AED per gram, read out of the fragment's
     * `<span class="sortd-gold-type">24K Gold</span><span class="sortd-gold-value">AED 499.50</span>` pairs.
     *
     * @return array<int, float>
     */
    private static function parse(string $fragment): array
    {
        preg_match_all(
            '/sortd-gold-type[^>]*>(.*?)<\/span>.*?sortd-gold-value[^>]*>(.*?)<\/span>/s',
            $fragment,
            $matches,
            PREG_SET_ORDER
        );

        $rates = [];

        foreach ($matches as $match) {
            $label = html_entity_decode(strip_tags($match[1]));
            $value = html_entity_decode(strip_tags($match[2]));

            // "24K Gold" -> 24, and only a plain karat: a fineness has no meaning in their panel
            if (! preg_match('/(\d+)\s*K/i', $label, $karat)) {
                continue;
            }

            // "AED 499.50" -> 499.50
            if (! preg_match('/\d[\d,]*(?:\.\d+)?/', $value, $amount)) {
                continue;
            }

            $rate = (float) str_replace(',', '', $amount[0]);

            if ($rate > 0) {
                $rates[(int) $karat[1]] = $rate;
            }
        }

        return $rates;
    }

    /** Their own "Updated 3 minutes ago" stamp, shown with the result so a stale feed is visible. */
    private static function updatedLabel(string $fragment): string
    {
        if (! preg_match('/update-dte[^>]*>(.*?)<\/span>/s', $fragment, $match)) {
            return '';
        }

        return trim((string) preg_replace('/\s+/', ' ', html_entity_decode(strip_tags($match[1]))));
    }

    /**
     * @throws RuntimeException
     */
    private static function fail(string $reason): never
    {
        Log::warning('Gold rate feed unavailable: '.$reason);

        // so an outage is not retried on every invoice page load, each waiting out the timeout
        Cache::put(
            self::CACHE_KEY,
            ['failed' => $reason],
            (int) (config('legacy.gold_rate_feed.failure_cache_ttl') ?? 60),
        );

        throw new RuntimeException($reason);
    }
}

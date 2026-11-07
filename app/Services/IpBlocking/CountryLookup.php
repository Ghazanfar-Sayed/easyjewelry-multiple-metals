<?php

namespace App\Services\IpBlocking;

use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Http;
use Throwable;

/**
 * The country of a visitor's IP through an online service: IPinfo Lite when config('ipblocking.ipinfo_token')
 * is set (https://api.ipinfo.io/lite/{ip}), country.is otherwise (https://api.country.is/{ip}).
 * Answers are cached for config('ipblocking.cache_days'); a failed lookup is remembered for 5 minutes
 * so an outage does not slow every request down.
 */
class CountryLookup
{
    /** country() for a loopback / private / reserved address: it belongs to no country. */
    public const NONE = '';

    private const FAILED = '?';

    /**
     * ISO 3166-1 alpha-2 code ("AE"), self::NONE for a private address, or null when the lookup failed.
     */
    public function country(string $ip): ?string
    {
        $ip = IpRange::canonical($ip);

        if (IpRange::isPrivate($ip)) {
            return self::NONE;
        }

        $key = 'ipblocking.country.'.$ip;
        $cached = Cache::get($key);
        if (is_string($cached)) {
            return $cached === self::FAILED ? null : $cached;
        }

        $code = $this->fetch($ip);
        if ($code === null) {
            Cache::put($key, self::FAILED, now()->addMinutes(5));

            return null;
        }

        Cache::put($key, $code, now()->addDays(max(1, (int) config('ipblocking.cache_days', 7))));

        return $code;
    }

    /** Which service answers (shown on the settings page). */
    public static function provider(): string
    {
        return filled(config('ipblocking.ipinfo_token')) ? 'IPinfo Lite' : 'country.is';
    }

    protected function fetch(string $ip): ?string
    {
        $token = (string) config('ipblocking.ipinfo_token');
        $timeout = (float) config('ipblocking.timeout', 2);

        try {
            if ($token !== '') {
                $response = Http::timeout($timeout)->acceptJson()
                    ->get('https://api.ipinfo.io/lite/'.rawurlencode($ip), ['token' => $token]);
                $code = $response->successful() ? $response->json('country_code') : null;
            } else {
                $response = Http::timeout($timeout)->acceptJson()
                    ->get('https://api.country.is/'.rawurlencode($ip));
                $code = $response->successful() ? $response->json('country') : null;
            }
        } catch (Throwable $e) {
            report($e);

            return null;
        }

        $code = strtoupper(trim((string) $code));

        return preg_match('/^[A-Z]{2}$/', $code) ? $code : null;
    }
}

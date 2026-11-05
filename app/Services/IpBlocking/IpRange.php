<?php

namespace App\Services\IpBlocking;

/**
 * An IPv4 or IPv6 address range held as two packed (inet_pton) addresses of the same length, so a
 * plain string comparison orders them. Built from what the admin types:
 *
 *   203.0.113.7            single address
 *   203.0.113.0/24         CIDR (IPv6 too: 2001:db8::/32)
 *   10.0.0.1-10.0.0.50     start-end (spaces allowed around the dash)
 */
final class IpRange
{
    private function __construct(
        public readonly string $start,
        public readonly string $end,
        public readonly string $normalized,
    ) {}

    /** A single address, or null when $ip is not one. */
    public static function ip(string $ip): ?self
    {
        $packed = self::pack(trim($ip));

        return $packed === null ? null : new self($packed, $packed, (string) inet_ntop($packed));
    }

    /** A CIDR block or start-end range (a single address is accepted too); null when invalid. */
    public static function range(string $text): ?self
    {
        $text = trim($text);

        if (str_contains($text, '/')) {
            [$base, $bits] = array_map('trim', explode('/', $text, 2));
            $packed = self::pack($base);
            if ($packed === null || $bits === '' || ! ctype_digit($bits)) {
                return null;
            }
            $bits = (int) $bits;
            $max = strlen($packed) * 8;
            if ($bits > $max) {
                return null;
            }

            $start = '';
            $end = '';
            for ($i = 0; $i < strlen($packed); $i++) {
                $keep = max(0, min(8, $bits - $i * 8));
                $mask = $keep === 0 ? 0 : (0xFF << (8 - $keep)) & 0xFF;
                $byte = ord($packed[$i]);
                $start .= chr($byte & $mask);
                $end .= chr(($byte & $mask) | (~$mask & 0xFF));
            }

            return new self($start, $end, inet_ntop($start).'/'.$bits);
        }

        if (str_contains($text, '-')) {
            [$a, $b] = array_map('trim', explode('-', $text, 2));
            $start = self::pack($a);
            $end = self::pack($b);
            if ($start === null || $end === null || strlen($start) !== strlen($end) || strcmp($start, $end) > 0) {
                return null;
            }

            return new self($start, $end, inet_ntop($start).'-'.inet_ntop($end));
        }

        return self::ip($text);
    }

    public function contains(string $ip): bool
    {
        $packed = self::pack($ip);

        return $packed !== null
            && strlen($packed) === strlen($this->start)
            && strcmp($packed, $this->start) >= 0
            && strcmp($packed, $this->end) <= 0;
    }

    /** The address in its canonical text form, an IPv4-mapped IPv6 address (::ffff:1.2.3.4) as plain IPv4. */
    public static function canonical(string $ip): string
    {
        $packed = self::pack(trim($ip));

        return $packed === null ? trim($ip) : (string) inet_ntop($packed);
    }

    /** True for loopback, private (RFC 1918 / ULA), link-local and other reserved addresses: they have no country. */
    public static function isPrivate(string $ip): bool
    {
        $ip = self::canonical($ip);

        return filter_var($ip, FILTER_VALIDATE_IP) !== false
            && filter_var($ip, FILTER_VALIDATE_IP, FILTER_FLAG_NO_PRIV_RANGE | FILTER_FLAG_NO_RES_RANGE) === false;
    }

    public static function isLoopback(string $ip): bool
    {
        return (self::range('127.0.0.0/8')?->contains($ip) ?? false) || self::pack($ip) === inet_pton('::1');
    }

    /** IPv4-mapped IPv6 (::ffff:1.2.3.4) is treated as the IPv4 address. */
    private static function pack(string $ip): ?string
    {
        if (filter_var($ip, FILTER_VALIDATE_IP) === false) {
            return null;
        }
        $packed = inet_pton($ip);
        if ($packed === false) {
            return null;
        }
        if (strlen($packed) === 16 && str_starts_with($packed, str_repeat("\0", 10)."\xFF\xFF")) {
            $packed = substr($packed, 12);
        }

        return $packed;
    }
}

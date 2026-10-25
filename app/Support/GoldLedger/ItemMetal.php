<?php

namespace App\Support\GoldLedger;

use App\Services\GoldRateFeed;

/**
 * tbl_item.metal — which metal an item is made of, so the ledger never mixes gold and silver in
 * one priced pool. The legacy item has no such field: silver is only implied by its karat label
 * ("925") or its description, which is what derive() reads to classify the existing items once.
 */
final class ItemMetal
{
    public const UNCLASSIFIED = 0;

    public const GOLD = 1;

    public const SILVER = 2;

    public const PLATINUM = 3;

    /** Stones, packaging, services: no metal at all. */
    public const NON_METAL = 9;

    public const OPTIONS = [
        self::GOLD => 'Gold',
        self::SILVER => 'Silver',
        self::PLATINUM => 'Platinum',
        self::NON_METAL => 'No metal',
        self::UNCLASSIFIED => 'Unclassified',
    ];

    /** The metals that have a priced pool. */
    public const PRICED = [self::GOLD, self::SILVER, self::PLATINUM];

    /** Silver finenesses (millesimal) the trade uses. 999 is NOT here: "24-999" is fine gold. */
    private const SILVER_FINENESS = ['925', '900', '835', '800'];

    public static function label(int $metal): string
    {
        return self::OPTIONS[$metal] ?? 'Unclassified';
    }

    /**
     * The metal a legacy item most likely is, from its karat label, description and purity.
     * Anything that cannot be told is UNCLASSIFIED and listed for the user to set by hand.
     */
    public static function derive(?string $karat, ?string $description, mixed $standardPurity): int
    {
        $karat = strtolower(trim((string) $karat));
        $text = $karat.' '.strtolower((string) $description);

        if (preg_match('/\b(silver|sterling)\b/', $text)) {
            return self::SILVER;
        }

        if (preg_match('/\b(platinum|pt\s?\d{3})\b/', $text)) {
            return self::PLATINUM;
        }

        if (preg_match('/^\d+/', $karat, $match) && in_array($match[0], self::SILVER_FINENESS, true)) {
            return self::SILVER;
        }

        if ((float) $standardPurity <= 0 && $karat === '') {
            return self::NON_METAL;
        }

        if ($karat !== '' && GoldRateFeed::karatNumber($karat) !== null) {
            return self::GOLD;
        }

        return self::UNCLASSIFIED;
    }
}

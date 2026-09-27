<?php

namespace App\Filament\Support;

/**
 * Trading figures of viewpositions.php / closedpositions.php / modalopenposition.php.
 * The legacy pages hard-coded the USD -> AED factor 3.674.
 */
class PositionMath
{
    public const USD_AED = 3.674;

    /** modalopenposition.js: quantity * rate * 3.674 */
    public static function openTotal(float|int|string|null $quantity, float|int|string|null $rate): float
    {
        return (float) $quantity * (float) $rate * self::USD_AED;
    }

    /** viewpositions.php: (actual gold rate - opening rate) * remaining, sign flipped for shorts; in AED. */
    public static function openPnl(int $type, float $openingRate, float $remaining, float $actualRate): float
    {
        $pnl = ($actualRate - $openingRate) * $remaining;
        if ($type === 2) {
            $pnl = $pnl * -1;
        }

        return $pnl * self::USD_AED;
    }

    /** closedpositions.php: (closing rate - opening rate) * closed quantity, sign flipped for shorts; in AED. */
    public static function closedPnl(int $type, float $openingRate, float $closingRate, float $quantity): float
    {
        $pnl = ($closingRate - $openingRate) * $quantity;
        if ($type === 2) {
            $pnl = $pnl * -1;
        }

        return $pnl * self::USD_AED;
    }
}

<?php

namespace App\Filament\Support;

/**
 * modalsalesfixing.js: total = quantity(g) * (rate(USD/oz) / 31.1035) * usd_aed_rate
 */
class SalesFixingMath
{
    public const GRAMS_PER_OUNCE = 31.1035;

    public static function total(float|int|string|null $quantity, float|int|string|null $rate): float
    {
        return (float) $quantity * ((float) $rate / self::GRAMS_PER_OUNCE) * (float) cfg('usd_aed_rate', 3.674);
    }
}

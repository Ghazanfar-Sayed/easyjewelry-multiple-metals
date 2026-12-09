<?php

namespace App\Support;

/**
 * Weight units a Purchase Fixing rate can be defined per (WinGold Next UOM list). The codebase so far
 * only knew grams ↔ troy ounces (App\Filament\Support\TransactionMath); the extra units are new.
 *
 * PCS (pieces) is in the list for completeness but has no gram conversion — convertsToGrams() is false
 * for it, and gramsPer() / PurchaseFixingMath::perGram() refuse it.
 */
class WeightUom
{
    /** alias => name, in the order the WinGold screenshot lists them. */
    public static function options(): array
    {
        return [
            'CT' => 'CARAT',
            'GMS' => 'GRAM',
            'KG' => 'KILOGRAMS',
            'OZ' => 'OUNCE',
            'PCS' => 'PIECES',
            'TTB' => 'TEN TOLA BAR',
        ];
    }

    /** Grams one unit of $uom weighs (OZ = cfg('grams_per_ounce', 31.1035), the troy ounce). */
    public static function gramsPer(string $uom): float
    {
        if (! self::convertsToGrams($uom)) {
            throw new \InvalidArgumentException('Weight UOM ['.$uom.'] has no gram conversion');
        }

        return match ($uom) {
            'CT' => 0.2,
            'GMS' => 1.0,
            'KG' => 1000.0,
            'OZ' => (float) cfg('grams_per_ounce', 31.1035),
            'TTB' => 116.64,
        };
    }

    /** $uom is a known alias (PCS included — known, just not weight-based). */
    public static function isValid(string $uom): bool
    {
        return array_key_exists($uom, self::options());
    }

    /** True when gramsPer($uom) is defined; false for PCS and unknown aliases. */
    public static function convertsToGrams(string $uom): bool
    {
        return self::isValid($uom) && $uom !== 'PCS';
    }
}

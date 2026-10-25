<?php

namespace App\Support\GoldLedger;

use Brick\Math\BigDecimal;
use Brick\Math\RoundingMode;

/**
 * Exact decimal arithmetic for the gold ledger (Brick\Math\BigDecimal), so no ledger figure is
 * ever the result of float arithmetic.
 *
 * The legacy schema stores every weight and amount as a `double`; a value read from it is
 * converted ONCE, at the boundary, through a fixed 10-decimal rendering (so 91.6 stored as
 * 91.599999999999994 becomes exactly 91.6) and then rounded half-up to the scale of what it is:
 *
 *   WEIGHT  6 dp  pure / gross grams           (DECIMAL(18,6))
 *   PURITY  6 dp  fraction, 0.916 = 22K         (DECIMAL(9,6))
 *   AMOUNT  6 dp  base-currency money          (DECIMAL(20,6)) — rounded to amount_accuracy only on screen
 *   RATE    8 dp  money per gram                (DECIMAL(20,8))
 */
final class Dec
{
    public const WEIGHT = 6;

    public const PURITY = 6;

    public const AMOUNT = 6;

    public const RATE = 8;

    public static function of(mixed $value, int $scale = self::AMOUNT): BigDecimal
    {
        if ($value instanceof BigDecimal) {
            return $value->toScale($scale, RoundingMode::HalfUp);
        }

        if ($value === null || $value === '' || $value === false) {
            return BigDecimal::zero()->toScale($scale);
        }

        if (is_float($value)) {
            if (! is_finite($value)) {
                return BigDecimal::zero()->toScale($scale);
            }
            $value = sprintf('%.10F', $value);
        } elseif (is_int($value)) {
            $value = (string) $value;
        } else {
            $value = trim((string) $value);
            if (! is_numeric($value)) {
                return BigDecimal::zero()->toScale($scale);
            }
            // "1e-7" and friends: let PHP render them first
            if (stripos($value, 'e') !== false) {
                $value = sprintf('%.10F', (float) $value);
            }
        }

        return BigDecimal::of($value)->toScale($scale, RoundingMode::HalfUp);
    }

    public static function weight(mixed $value): BigDecimal
    {
        return self::of($value, self::WEIGHT);
    }

    public static function amount(mixed $value): BigDecimal
    {
        return self::of($value, self::AMOUNT);
    }

    public static function rate(mixed $value): BigDecimal
    {
        return self::of($value, self::RATE);
    }

    public static function purity(mixed $value): BigDecimal
    {
        return self::of($value, self::PURITY);
    }

    public static function zero(int $scale = self::AMOUNT): BigDecimal
    {
        return BigDecimal::zero()->toScale($scale);
    }

    /** $a × $b rounded to $scale. */
    public static function mul(BigDecimal $a, BigDecimal $b, int $scale = self::AMOUNT): BigDecimal
    {
        return $a->multipliedBy($b)->toScale($scale, RoundingMode::HalfUp);
    }

    /** $a ÷ $b rounded to $scale, or null when $b is zero. */
    public static function div(BigDecimal $a, BigDecimal $b, int $scale = self::RATE): ?BigDecimal
    {
        return $b->isZero() ? null : $a->dividedBy($b, $scale, RoundingMode::HalfUp);
    }

    /**
     * $amount × $part ÷ $whole rounded to $scale — a pro-rata share (0 when $whole is zero).
     * Multiplying first keeps the share exact to the last digit of $scale.
     */
    public static function share(BigDecimal $amount, BigDecimal $part, BigDecimal $whole, int $scale = self::AMOUNT): BigDecimal
    {
        if ($whole->isZero()) {
            return self::zero($scale);
        }

        return $amount->multipliedBy($part)->dividedBy($whole, $scale, RoundingMode::HalfUp);
    }

    public static function min(BigDecimal $a, BigDecimal $b): BigDecimal
    {
        return $a->isLessThanOrEqualTo($b) ? $a : $b;
    }

    public static function max(BigDecimal $a, BigDecimal $b): BigDecimal
    {
        return $a->isGreaterThanOrEqualTo($b) ? $a : $b;
    }

    /** Fixed-scale string for a DECIMAL column / a fingerprint. */
    public static function str(mixed $value, int $scale = self::AMOUNT): string
    {
        return (string) self::of($value, $scale);
    }

    /** Float for display code only (number_format) — never feed it back into the ledger. */
    public static function float(mixed $value): float
    {
        return (float) (string) self::of($value, 10);
    }
}

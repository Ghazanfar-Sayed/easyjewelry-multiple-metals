<?php

namespace App\Filament\Support;

/**
 * The cheque ("expense") arithmetic of legacy enterexpense.php / editexpense.php.
 *
 * Browser side (inline JavaScript):
 *   subtotal = sum(line amounts)
 *   vat      = subtotal * vat_rate / 100        (vat_rate = 0 when taxtype = 2 "Tax-Free")
 *   total    = subtotal * (1 + vat_rate / 100)
 *
 * Server side (store(), per tbl_expense line):
 *   taxtype 1: vat = amount * vat_rate / 100, total = amount + vat
 *   taxtype 2: vat = 0,                       total = amount
 *
 * Both create and edit share these so the stored numbers never depend on the browser.
 */
class ExpenseMath
{
    public const TAX = 1;

    public const TAX_FREE = 2;

    public static function vatRate(): float
    {
        return (float) cfg('vat_rate');
    }

    /** Effective VAT rate for a taxation type (legacy JS: `if (taxtype == 2) vat_rate = 0`). */
    public static function effectiveRate(int|string|null $taxtype, ?float $vatRate = null): float
    {
        $vatRate ??= self::vatRate();

        return (int) $taxtype === self::TAX_FREE ? 0.0 : $vatRate;
    }

    /**
     * One tbl_expense line, exactly like store(): [subtotal, vat, total].
     *
     * @return array{0: float, 1: float, 2: float}
     */
    public static function line(float|int|string|null $amount, int|string|null $taxtype, ?float $vatRate = null): array
    {
        $vatRate ??= self::vatRate();
        $subtotal = self::toFloat($amount);

        if ((int) $taxtype === self::TAX) {
            $vat = $subtotal * ($vatRate / 100);
            $total = $subtotal + ($subtotal * ($vatRate / 100));
        } else {
            $vat = 0.0;
            $total = $subtotal;
        }

        return [$subtotal, $vat, $total];
    }

    /**
     * Header totals from the line amounts, exactly like the legacy JavaScript:
     * [subtotal, vat, total].
     *
     * @param  iterable<array<string, mixed>>  $lines  each with a "subtotal" (the "Amount" column)
     * @return array{0: float, 1: float, 2: float}
     */
    public static function totals(iterable $lines, int|string|null $taxtype, ?float $vatRate = null): array
    {
        $rate = self::effectiveRate($taxtype, $vatRate);

        $subtotal = 0.0;
        foreach ($lines as $line) {
            $subtotal += self::toFloat($line['subtotal'] ?? 0);
        }

        $vat = $subtotal * ($rate / 100);
        $total = $subtotal * (1 + ($rate / 100));

        return [$subtotal, $vat, $total];
    }

    /** AutoNumeric-style input: strip thousands separators, blank -> 0. */
    public static function toFloat(mixed $value): float
    {
        if ($value === null || $value === '') {
            return 0.0;
        }

        return (float) str_replace(',', '', (string) $value);
    }

    /** number_format(..., cfg('amount_accuracy')) without thousands separators (for inputs). */
    public static function money(float|int|string|null $value): string
    {
        return number_format(self::toFloat($value), (int) cfg('amount_accuracy'), '.', '');
    }
}

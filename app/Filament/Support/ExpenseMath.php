<?php

namespace App\Filament\Support;

use App\Support\ChequePayment;

/**
 * The cheque ("expense") arithmetic of legacy enterexpense.php / editexpense.php.
 *
 * Browser side (inline JavaScript):
 *   subtotal = sum(line amounts)
 *   vat      = subtotal of the taxed lines * vat_rate / 100        (vat_rate = 0 when taxtype = 2 "Tax-Free")
 *   total    = subtotal + vat
 *
 * Server side (store(), per tbl_expense line):
 *   taxtype 1: vat = amount * vat_rate / 100, total = amount + vat
 *   taxtype 2: vat = 0,                       total = amount
 *
 * A line charging a bank, a cash account or a party carries no VAT, whatever the taxation (App\Support\ChequePayment).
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
     * Whether a line of the form ("bank_account" is an account id or "P-<party id>") or of the save ("line_party" beside
     * it) carries no VAT.
     *
     * @param  array<string, mixed>  $line
     * @param  list<int>|null  $accounts  ChequePayment::vatFreeAccounts(), when several lines are asked about
     */
    public static function vatFree(array $line, ?array $accounts = null): bool
    {
        return (int) ($line['line_party'] ?? 0) > 0 || ChequePayment::vatFree($line['bank_account'] ?? null, $accounts);
    }

    /**
     * One tbl_expense line, exactly like store(): [subtotal, vat, total].
     *
     * @return array{0: float, 1: float, 2: float}
     */
    public static function line(float|int|string|null $amount, int|string|null $taxtype, ?float $vatRate = null, bool $vatFree = false): array
    {
        $vatRate ??= self::vatRate();
        $subtotal = self::toFloat($amount);

        if ((int) $taxtype === self::TAX && ! $vatFree) {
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
     * @param  iterable<array<string, mixed>>  $lines  each with a "subtotal" (the "Amount" column) and what it charges
     * @return array{0: float, 1: float, 2: float}
     */
    public static function totals(iterable $lines, int|string|null $taxtype, ?float $vatRate = null): array
    {
        $rate = self::effectiveRate($taxtype, $vatRate);

        $accounts = ChequePayment::vatFreeAccounts();

        $subtotal = $taxed = 0.0;
        foreach ($lines as $line) {
            $amount = self::toFloat($line['subtotal'] ?? 0);
            $subtotal += $amount;
            $taxed += self::vatFree((array) $line, $accounts) ? 0.0 : $amount;
        }

        $vat = $taxed * ($rate / 100);

        return [$subtotal, $vat, $subtotal + $vat];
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

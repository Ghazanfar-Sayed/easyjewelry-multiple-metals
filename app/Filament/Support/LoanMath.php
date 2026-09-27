<?php

namespace App\Filament\Support;

/**
 * Loan figures of viewloans.php / dashboardloan.php / closedloans.php.
 */
class LoanMath
{
    /** Legacy: $rowloan->amount * (($rowloan->mir / 100) * $rowloan->duration) */
    public static function interest(float|int|string|null $amount, float|int|string|null $mir, float|int|string|null $duration): float
    {
        return (float) $amount * (((float) $mir / 100) * (float) $duration);
    }

    /** Legacy: strtotime('+duration months', strtotime(date)) as a timestamp (0 when the date is invalid). */
    public static function dueDate(?string $date, float|int|string|null $duration): int
    {
        $base = strtotime((string) $date);
        if ($base === false) {
            return 0;
        }

        return (int) strtotime('+'.(int) $duration.' months', $base);
    }

    /** Collateral pure weight: gross weight x purity (legacy .pgweight/.ppurity keyup). */
    public static function pureWeight(float|int|string|null $gweight, float|int|string|null $purity): float
    {
        return (float) str_replace(',', '', (string) $gweight) * (float) str_replace(',', '', (string) $purity);
    }
}

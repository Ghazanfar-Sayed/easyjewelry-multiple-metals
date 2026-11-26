<?php

namespace App\Filament\Pages\Reports\OpeningBalances;

use App\Services\OpeningBalanceReports;

/**
 * Report Center > Opening Balances > Customer Opening Balances (what each customer owed at the opening date: money by its side, grams by the metal side): the panel twin of the classic /customeropeningbalances page
 * (OpeningBalanceReports::CUSTOMERS, shared by both UIs).
 */
class CustomerOpeningBalances extends OpeningBalanceReport
{
    protected static ?string $navigationLabel = 'Customer Opening Balances';

    protected static ?string $title = 'Customer Opening Balances';

    protected static ?int $navigationSort = 3;

    protected static ?string $slug = 'customer-opening-balances';

    public static function report(): string
    {
        return OpeningBalanceReports::CUSTOMERS;
    }
}

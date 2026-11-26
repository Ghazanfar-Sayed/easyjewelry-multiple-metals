<?php

namespace App\Filament\Pages\Reports\OpeningBalances;

use App\Services\OpeningBalanceReports;

/**
 * Report Center > Opening Balances > Opening Balances by Account (the opening debit and credit of every account the openings post to): the panel twin of the classic /openingbalancesbyaccount page
 * (OpeningBalanceReports::ACCOUNTS, shared by both UIs).
 */
class OpeningBalancesByAccount extends OpeningBalanceReport
{
    protected static ?string $navigationLabel = 'Opening Balances by Account';

    protected static ?string $title = 'Opening Balances by Account';

    protected static ?int $navigationSort = 2;

    protected static ?string $slug = 'opening-balances-by-account';

    public static function report(): string
    {
        return OpeningBalanceReports::ACCOUNTS;
    }
}

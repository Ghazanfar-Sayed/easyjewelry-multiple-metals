<?php

namespace App\Filament\Pages\Reports\OpeningBalances;

use App\Services\OpeningBalanceReports;

/**
 * Report Center > Opening Balances > Opening Balance Register (every posted opening, by date): the panel twin of the classic /openingbalanceregister page
 * (OpeningBalanceReports::REGISTER, shared by both UIs).
 */
class OpeningBalanceRegister extends OpeningBalanceReport
{
    protected static ?string $navigationLabel = 'Opening Balance Register';

    protected static ?string $title = 'Opening Balance Register';

    protected static ?int $navigationSort = 6;

    protected static ?string $slug = 'opening-balance-register';

    public static function report(): string
    {
        return OpeningBalanceReports::REGISTER;
    }
}

<?php

namespace App\Filament\Pages\Reports\OpeningBalances;

use App\Services\OpeningBalanceReports;

/**
 * Report Center > Opening Balances > Vendor Opening Balances (what was owed to each vendor at the opening date): the panel twin of the classic /vendoropeningbalances page
 * (OpeningBalanceReports::VENDORS, shared by both UIs).
 */
class VendorOpeningBalances extends OpeningBalanceReport
{
    protected static ?string $navigationLabel = 'Vendor Opening Balances';

    protected static ?string $title = 'Vendor Opening Balances';

    protected static ?int $navigationSort = 4;

    protected static ?string $slug = 'vendor-opening-balances';

    public static function report(): string
    {
        return OpeningBalanceReports::VENDORS;
    }
}

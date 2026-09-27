<?php

namespace App\Filament\Pages;

use App\Filament\Pages\LoanDashboard\CollateralItems;
use App\Filament\Pages\LoanDashboard\LoanTotals;
use App\Filament\Pages\LoanDashboard\OpenLoans;
use App\Support\LegacyAccess;
use BackedEnum;
use Filament\Pages\Page;
use UnitEnum;

/**
 * Filament replacement for dashboardloan.php ("Loan > Loan Dashboard"):
 * the open loans with their balances / due dates / interest, the totals and
 * the collateral held per non-barcodeable item. Same figures as
 * DashboardloanController, rendered with standard Filament widgets.
 */
class LoanDashboard extends Page
{
    protected static string|BackedEnum|null $navigationIcon = null; // group carries the icon (legacy sidebar style)

    protected static string|UnitEnum|null $navigationGroup = 'Loan';

    protected static ?string $navigationLabel = 'Loan Dashboard';

    protected static ?string $title = 'Loan Dashboard';

    protected static ?int $navigationSort = 1;

    protected static ?string $slug = 'loan-dashboard';

    public static function canAccess(): bool
    {
        return LegacyAccess::allows('dashboardloan');
    }

    protected function getHeaderWidgets(): array
    {
        return [
            LoanTotals::class,
            OpenLoans::class,
            CollateralItems::class,
        ];
    }

    public function getHeaderWidgetsColumns(): int|array
    {
        return 1;
    }
}

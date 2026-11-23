<?php

namespace App\Filament\Pages\Reports;

use App\Filament\Pages\Reports\DashboardTest\AccountLedger;
use App\Filament\Pages\Reports\DashboardTest\BankAccounts;
use App\Filament\Pages\Reports\DashboardTest\RetailBalances;
use App\Filament\Pages\Reports\DashboardTest\Stock;
use App\Filament\Pages\Reports\DashboardTest\WholesaleBalances;
use App\Support\LegacyAccess;
use BackedEnum;
use Filament\Pages\Page;
use Filament\Schemas\Components\Component;
use Filament\Schemas\Components\Grid;
use Filament\Schemas\Schema;
use UnitEnum;

/**
 * Filament replacement for dashboardtest.php — the experimental three-pane
 * dashboard. It never had a sidebar entry, so it is reachable by URL only
 * (/admin/dashboard-test).
 *
 * Same figures as DashboardtestController: the ledger of the first account of
 * the visible branch(es) for the hard-coded 17-10-2021, the wholesale (type 2)
 * and retail (type 1) party balances, the bank account balances and the stock.
 * The legacy page hid two of the three panes behind the 1 / 2 / 3 buttons; here
 * every pane is simply stacked (no custom JavaScript).
 */
class DashboardTest extends Page
{
    protected static string|BackedEnum|null $navigationIcon = null;

    protected static string|UnitEnum|null $navigationGroup = 'Company & Financial';

    protected static bool $shouldRegisterNavigation = false;

    protected static ?string $navigationLabel = 'Dashboard Test';

    protected static ?string $title = 'Dashboard';

    protected static ?string $slug = 'dashboard-test';

    public const PANES = [
        AccountLedger::class,
        WholesaleBalances::class,
        RetailBalances::class,
        BankAccounts::class,
        Stock::class,
    ];

    public static function canAccess(): bool
    {
        return LegacyAccess::allows('dashboardtest');
    }

    public function content(Schema $schema): Schema
    {
        return $schema->components([$this->getPanesContentComponent()]);
    }

    public function getPanesContentComponent(): Component
    {
        return Grid::make(1)
            ->schema(fn (): array => $this->getWidgetsSchemaComponents(self::PANES));
    }
}

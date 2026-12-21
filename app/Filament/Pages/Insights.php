<?php

namespace App\Filament\Pages;

use App\Filament\Widgets\Home\AlertsReminders;
use App\Filament\Widgets\Home\CashBank;
use App\Filament\Widgets\Home\GoldStock;
use App\Filament\Widgets\Home\TodayActivity;
use App\Services\HomeDashboard;
use Filament\Forms\Components\Select;
use Filament\Pages\Dashboard;
use Filament\Pages\Dashboard\Concerns\HasFiltersForm;
use Filament\Schemas\Components\Section;
use Filament\Schemas\Components\View;
use Filament\Schemas\Schema;

/**
 * Insights (/admin/insights), the tab next to Home (QuickBooks Desktop's "Home Page | Insights"),
 * the Classic /insights in panel form: Cash & bank, Gold rate & stock, Today's activity and
 * Alerts & reminders — lazy widgets, each shown only to a role that may open the page it summarises
 * (App\Services\HomeDashboard). A user of every branch picks the branch (All by default); everyone
 * else sees their own.
 */
class Insights extends Dashboard
{
    use HasFiltersForm;

    protected static string $routePath = '/insights';

    protected static ?string $title = 'Insights';

    protected static bool $shouldRegisterNavigation = false;

    public static function canAccess(): bool
    {
        return HomeDashboard::visibleWidgets() !== [];
    }

    public function filtersForm(Schema $schema): Schema
    {
        return $schema->components([
            Section::make()
                ->schema([
                    Select::make('branch')
                        ->label('Branch')
                        ->options(fn () => [0 => 'All branches'] + HomeDashboard::branchOptions())
                        ->default(0)
                        ->selectablePlaceholder(false),
                ])
                // only a user of every branch picks one
                ->visible(fn () => HomeDashboard::canPickBranch()),
        ]);
    }

    public function content(Schema $schema): Schema
    {
        return $schema->components([
            View::make('home.tabs')->viewData([
                'active' => 'insights',
                'homeUrl' => Home::getUrl(),
                'insightsUrl' => static::getUrl(),
                'postDatedUrl' => PostDatedTransactions::canAccess() ? PostDatedTransactions::getUrl() : null,
            ]),
            $this->getFiltersFormContentComponent(),
            $this->getWidgetsContentComponent(),
        ]);
    }

    public function getWidgets(): array
    {
        return [
            CashBank::class,
            GoldStock::class,
            TodayActivity::class,
            AlertsReminders::class,
        ];
    }

    public function getColumns(): int|array
    {
        return ['default' => 1, 'lg' => 2];
    }
}

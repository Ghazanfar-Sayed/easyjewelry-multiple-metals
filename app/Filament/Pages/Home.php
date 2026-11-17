<?php

namespace App\Filament\Pages;

use App\Filament\Widgets\Home\AlertsReminders;
use App\Filament\Widgets\Home\CashBank;
use App\Filament\Widgets\Home\GoldStock;
use App\Filament\Widgets\Home\QuickActionTiles;
use App\Filament\Widgets\Home\TodayActivity;
use App\Services\HomeDashboard;
use Filament\Forms\Components\Select;
use Filament\Pages\Dashboard;
use Filament\Pages\Dashboard\Concerns\HasFiltersForm;
use Filament\Schemas\Components\Section;
use Filament\Schemas\Schema;
use Filament\Support\Icons\Heroicon;

/**
 * The panel's home page (/admin), the Classic /home (Pages\HomeController) in panel form:
 * the quick-action tiles, then Cash & bank, Gold rate & stock, Today's activity and
 * Alerts & reminders — lazy widgets, each shown only to a role that may open the page it
 * summarises (App\Services\HomeDashboard). A user of every branch picks the branch (All by
 * default); everyone else sees their own.
 */
class Home extends Dashboard
{
    use HasFiltersForm;

    protected static ?string $title = 'Home';

    protected static ?string $navigationLabel = 'Home';

    protected static string|\BackedEnum|null $navigationIcon = Heroicon::OutlinedHome;

    protected static ?int $navigationSort = 0;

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
                // only a user of every branch picks one, and only when a widget shows branch figures
                ->visible(fn () => HomeDashboard::canPickBranch() && array_diff_key(HomeDashboard::visibleWidgets(), ['alerts' => 1]) !== []),
        ]);
    }

    public function getWidgets(): array
    {
        return [
            QuickActionTiles::class,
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

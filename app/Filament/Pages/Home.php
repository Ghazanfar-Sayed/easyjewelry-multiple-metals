<?php

namespace App\Filament\Pages;

use App\Support\QuickActions;
use Filament\Pages\Dashboard;
use Filament\Schemas\Components\View;
use Filament\Schemas\Schema;
use Filament\Support\Icons\Heroicon;

/**
 * The panel's home page (/admin), the Classic /home (Pages\HomeController) in panel form, QuickBooks
 * Desktop style: the Vendor, Customer, Bank, Metal, Inventory and Company Centers of
 * App\Support\QuickActions::centers(), each
 * icon shown only to a role that may open it. The widgets are on the Insights tab (Insights),
 * the documents due after today on the Post Dated Transactions tab (PostDatedTransactions).
 */
class Home extends Dashboard
{
    protected static ?string $title = 'Home';

    protected static ?string $navigationLabel = 'Home';

    protected static string|\BackedEnum|null $navigationIcon = Heroicon::OutlinedHome;

    protected static ?int $navigationSort = 0;

    public function content(Schema $schema): Schema
    {
        return $schema->components([
            View::make('home.tabs')->viewData([
                'active' => 'home',
                'homeUrl' => static::getUrl(),
                'insightsUrl' => Insights::canAccess() ? Insights::getUrl() : null,
                'postDatedUrl' => PostDatedTransactions::canAccess() ? PostDatedTransactions::getUrl() : null,
            ]),
            View::make('home.centers')->viewData([
                'centers' => QuickActions::centers(QuickActions::FILAMENT),
                'ui' => QuickActions::FILAMENT,
            ]),
        ]);
    }

    public function getWidgets(): array
    {
        return [];
    }
}

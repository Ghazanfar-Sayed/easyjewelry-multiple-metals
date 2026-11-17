<?php

namespace App\Filament\Widgets\Home;

use App\Services\HomeDashboard;
use App\Support\QuickActions;
use Filament\Widgets\Concerns\InteractsWithPageFilters;
use Filament\Widgets\Widget;

/**
 * One widget of the panel's Insights page (App\Filament\Pages\Insights): lazy, so the page shows at
 * once; the data and the markup are the Classic /insights page's (App\Services\HomeDashboard,
 * resources/views/home/widgets), only the links lead into the panel.
 */
abstract class HomeWidget extends Widget
{
    use InteractsWithPageFilters;

    protected static bool $isLazy = true;

    protected static bool $isDiscovered = false;

    protected string $view = 'filament.widgets.home-widget';

    /** HomeDashboard::WIDGETS key */
    protected const KEY = '';

    public static function canView(): bool
    {
        return HomeDashboard::canSee(static::KEY);
    }

    protected function getViewData(): array
    {
        $branch = HomeDashboard::branch($this->pageFilters['branch'] ?? 0);

        return [
            'key' => static::KEY,
            'title' => HomeDashboard::WIDGETS[static::KEY],
            'd' => (new HomeDashboard(QuickActions::FILAMENT))->data(static::KEY, $branch),
            'ui' => QuickActions::FILAMENT,
        ];
    }
}

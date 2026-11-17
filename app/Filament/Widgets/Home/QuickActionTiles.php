<?php

namespace App\Filament\Widgets\Home;

use App\Support\QuickActions;
use Filament\Widgets\Widget;

/** The eight quick-action tiles at the top of the panel's Home page (App\Support\QuickActions). */
class QuickActionTiles extends Widget
{
    /** Links only: rendered with the page. */
    protected static bool $isLazy = false;

    protected static bool $isDiscovered = false;

    protected string $view = 'filament.widgets.home-tiles';

    protected int|string|array $columnSpan = 'full';

    public static function canView(): bool
    {
        return QuickActions::tiles(QuickActions::FILAMENT) !== [];
    }

    protected function getViewData(): array
    {
        return ['tiles' => QuickActions::tiles(QuickActions::FILAMENT)];
    }
}

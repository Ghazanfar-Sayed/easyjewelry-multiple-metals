<?php

namespace App\Filament\Widgets\Home;

use App\Services\HomeDashboard;

/**
 * Insights widget: Gold rate & stock (App\Services\HomeDashboard) — "Metal rates & stock" when the
 * branch shown trades more than Gold (HomeDashboard::title()).
 */
class GoldStock extends HomeWidget
{
    protected const KEY = 'stock';

    protected function getViewData(): array
    {
        $data = parent::getViewData();
        $data['title'] = HomeDashboard::title(static::KEY, HomeDashboard::branch($this->pageFilters['branch'] ?? 0));

        return $data;
    }
}

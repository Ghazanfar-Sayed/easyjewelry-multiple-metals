<?php

namespace App\Filament\Resources\Openings\Pages;

use App\Filament\Resources\Openings\OpeningResource;
use App\Filament\Resources\Openings\Widgets\OpeningKaratTotals;
use App\Support\Legacy;
use Filament\Actions\CreateAction;
use Filament\Pages\Concerns\ExposesTableToWidgets;
use Filament\Resources\Pages\ListRecords;

class ListOpenings extends ListRecords
{
    // OpeningKaratTotals follows the table's filters (branch, date, metal)
    use ExposesTableToWidgets;

    protected static string $resource = OpeningResource::class;

    /** The legacy card-header "Open Metal" button (openmetal.php?branch=N). */
    protected function getHeaderActions(): array
    {
        return [
            CreateAction::make()
                ->label('Open Metal')
                ->color('warning')
                ->url(fn () => OpeningResource::getUrl('create', ['branch' => Legacy::branch()])),
        ];
    }

    /** viewopeningsm.php's second table: totals by karat. */
    protected function getFooterWidgets(): array
    {
        return [
            OpeningKaratTotals::class,
        ];
    }
}

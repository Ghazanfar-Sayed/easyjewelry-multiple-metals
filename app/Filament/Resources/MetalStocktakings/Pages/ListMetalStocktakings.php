<?php

namespace App\Filament\Resources\MetalStocktakings\Pages;

use App\Filament\Resources\MetalStocktakings\MetalStocktakingResource;
use App\Support\Legacy;
use Filament\Actions\CreateAction;
use Filament\Resources\Pages\ListRecords;

class ListMetalStocktakings extends ListRecords
{
    protected static string $resource = MetalStocktakingResource::class;

    /** The legacy card-header "New Stocktaking" button (newstocktaking.php?branch=N). */
    protected function getHeaderActions(): array
    {
        return [
            CreateAction::make()
                ->label('New Stocktaking')
                ->color('warning')
                ->url(fn () => MetalStocktakingResource::getUrl('create', ['branch' => Legacy::branch()])),
        ];
    }
}

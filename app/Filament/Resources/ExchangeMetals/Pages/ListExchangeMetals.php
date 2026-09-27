<?php

namespace App\Filament\Resources\ExchangeMetals\Pages;

use App\Filament\Resources\ExchangeMetals\ExchangeMetalResource;
use App\Support\Legacy;
use Filament\Actions\CreateAction;
use Filament\Resources\Pages\ListRecords;

class ListExchangeMetals extends ListRecords
{
    protected static string $resource = ExchangeMetalResource::class;

    /** The legacy card-header "Exchange Metal" button (exchangemetal.php?branch=N). */
    protected function getHeaderActions(): array
    {
        return [
            CreateAction::make()
                ->label('Exchange Metal')
                ->color('warning')
                ->url(fn () => ExchangeMetalResource::getUrl('create', ['branch' => Legacy::branch()])),
        ];
    }
}

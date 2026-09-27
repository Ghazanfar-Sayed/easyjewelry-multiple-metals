<?php

namespace App\Filament\Resources\FixMetals\Pages;

use App\Filament\Resources\FixMetals\FixMetalResource;
use App\Support\Legacy;
use Filament\Actions\CreateAction;
use Filament\Resources\Pages\ListRecords;

class ListFixMetals extends ListRecords
{
    protected static string $resource = FixMetalResource::class;

    /** The legacy card-header "Fix Metal" button (fixmetal.php?branch=). */
    protected function getHeaderActions(): array
    {
        return [
            CreateAction::make()->label('Fix Metal')->color('warning')
                ->url(fn () => FixMetalResource::getUrl('create', ['branch' => Legacy::branch()])),
        ];
    }
}

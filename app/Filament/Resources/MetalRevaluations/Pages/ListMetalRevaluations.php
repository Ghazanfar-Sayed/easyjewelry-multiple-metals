<?php

namespace App\Filament\Resources\MetalRevaluations\Pages;

use App\Filament\Resources\MetalRevaluations\MetalRevaluationResource;
use Filament\Actions\CreateAction;
use Filament\Resources\Pages\ListRecords;

class ListMetalRevaluations extends ListRecords
{
    protected static string $resource = MetalRevaluationResource::class;

    protected function getHeaderActions(): array
    {
        return [
            CreateAction::make()->label('Revalue Metal'),
        ];
    }
}

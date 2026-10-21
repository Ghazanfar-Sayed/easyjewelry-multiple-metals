<?php

namespace App\Filament\Resources\MetalRevaluations\Pages;

use App\Filament\Resources\MetalRevaluations\MetalRevaluationResource;
use Filament\Actions\Action;
use Filament\Actions\CreateAction;
use Filament\Resources\Pages\ListRecords;
use Filament\Support\Icons\Heroicon;

class ListMetalRevaluations extends ListRecords
{
    protected static string $resource = MetalRevaluationResource::class;

    protected function getHeaderActions(): array
    {
        return [
            CreateAction::make()->label('Revalue Metal'),

            // The Non-Barcodes half is its own page: the two kinds of stock share only half their
            // columns, and their row keys come from different tables.
            Action::make('createNonBarcode')
                ->label('Revalue Non-Barcoded')
                ->icon(Heroicon::OutlinedScale)
                ->color('gray')
                ->visible(fn (): bool => MetalRevaluationResource::permits('create'))
                ->url(fn () => CreateNonBarcodeRevaluation::getUrl()),
        ];
    }
}

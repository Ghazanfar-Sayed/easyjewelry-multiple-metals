<?php

namespace App\Filament\Resources\Layaways\Pages;

use App\Filament\Resources\Layaways\LayawayResource;
use App\Filament\Support\ClosingDateFields;
use Filament\Actions\CreateAction;
use Filament\Resources\Pages\ListRecords;

class ListLayaways extends ListRecords
{
    protected static string $resource = LayawayResource::class;

    /** The legacy "Enter Layaway" button opened modals/modalenterlayaway.php. */
    protected function getHeaderActions(): array
    {
        return [
            CreateAction::make()
                ->label('Enter Layaway')
                ->modalHeading('Enter Layaway')
                ->modalWidth('2xl')
                ->createAnother(false)
                ->using(function (array $data, CreateAction $action) {
                    if (! ClosingDateFields::authorize(LayawayResource::closingChecks($data), $data['closing_password'] ?? null)) {
                        $action->halt();
                    }

                    return LayawayResource::createLayaway($data);
                }),
        ];
    }
}

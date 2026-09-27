<?php

namespace App\Filament\Resources\Journals\Pages;

use App\Filament\Resources\Journals\JournalResource;
use Filament\Actions\CreateAction;
use Filament\Resources\Pages\ListRecords;

class ListJournals extends ListRecords
{
    protected static string $resource = JournalResource::class;

    /** The legacy card-header "Enter Journal" button. */
    protected function getHeaderActions(): array
    {
        return [
            CreateAction::make()->label('Enter Journal')->color('warning'),
        ];
    }
}

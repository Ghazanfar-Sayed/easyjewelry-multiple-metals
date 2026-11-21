<?php

namespace App\Filament\Resources\Journals\Pages;

use App\Filament\Resources\Journals\JournalResource;
use App\Filament\Resources\Journals\Widgets\JournalStats;
use Filament\Actions\CreateAction;
use Filament\Pages\Concerns\ExposesTableToWidgets;
use Filament\Resources\Pages\ListRecords;

/** "View Journals": the register of general journal entries (JournalsTable) with the JournalStats totals. */
class ListJournals extends ListRecords
{
    use ExposesTableToWidgets;

    protected static string $resource = JournalResource::class;

    /** The legacy card-header "Enter Journal" button. */
    protected function getHeaderActions(): array
    {
        return [
            CreateAction::make()->label('New journal entry')->icon('heroicon-o-plus')->color('warning'),
        ];
    }

    protected function getHeaderWidgets(): array
    {
        return [
            JournalStats::class,
        ];
    }
}

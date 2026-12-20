<?php

namespace App\Filament\Resources\Incomes\Pages;

use App\Filament\Resources\Incomes\IncomeResource;
use Filament\Actions\CreateAction;
use Filament\Resources\Pages\ListRecords;

class ListIncomes extends ListRecords
{
    protected static string $resource = IncomeResource::class;

    /** The Classic list's "Enter Income" button. */
    protected function getHeaderActions(): array
    {
        return [
            CreateAction::make()->label('Enter Income')->color('warning'),
        ];
    }
}

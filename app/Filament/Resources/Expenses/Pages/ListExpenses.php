<?php

namespace App\Filament\Resources\Expenses\Pages;

use App\Filament\Resources\Expenses\ExpenseResource;
use Filament\Actions\CreateAction;
use Filament\Resources\Pages\ListRecords;

class ListExpenses extends ListRecords
{
    protected static string $resource = ExpenseResource::class;

    /** The legacy card-header "Enter Cheque" button. */
    protected function getHeaderActions(): array
    {
        return [
            CreateAction::make()->label('Enter Cheque')->color('warning'),
        ];
    }
}

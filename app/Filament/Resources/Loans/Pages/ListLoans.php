<?php

namespace App\Filament\Resources\Loans\Pages;

use App\Filament\Resources\Loans\LoanResource;
use Filament\Actions\CreateAction;
use Filament\Resources\Pages\ListRecords;
use Filament\Schemas\Components\Tabs\Tab;
use Illuminate\Database\Eloquent\Builder;

class ListLoans extends ListRecords
{
    protected static string $resource = LoanResource::class;

    protected function getHeaderActions(): array
    {
        return [
            CreateAction::make()->label('Enter Loan'),
        ];
    }

    /** viewloans.php (every loan) and closedloans.php (status = 1). */
    public function getTabs(): array
    {
        return [
            'all' => Tab::make('View Loans'),
            'closed' => Tab::make('Closed Loans')
                ->modifyQueryUsing(fn (Builder $query) => $query->where('status', 1)),
        ];
    }
}

<?php

namespace App\Filament\Resources\SalesReturns\Pages;

use App\Filament\Resources\SalesReturns\SalesReturnResource;
use App\Support\Legacy;
use App\Support\LegacyAccess;
use Filament\Actions\CreateAction;
use Filament\Resources\Pages\ListRecords;

class ListSalesReturns extends ListRecords
{
    protected static string $resource = SalesReturnResource::class;

    /** The legacy card-header button: entersalesreturn.php?branch=<user branch>. */
    protected function getHeaderActions(): array
    {
        return [
            CreateAction::make()
                ->label('Enter Sales Return Credit Note')
                ->color('warning')
                ->url(fn () => SalesReturnResource::getUrl('create', ['branch' => Legacy::branch()]))
                ->visible(fn () => LegacyAccess::allows('entersalesreturn')),
        ];
    }
}

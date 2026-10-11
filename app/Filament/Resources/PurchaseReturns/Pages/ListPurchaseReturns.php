<?php

namespace App\Filament\Resources\PurchaseReturns\Pages;

use App\Filament\Resources\PurchaseReturns\PurchaseReturnResource;
use App\Support\Legacy;
use App\Support\LegacyAccess;
use Filament\Actions\CreateAction;
use Filament\Resources\Pages\ListRecords;

class ListPurchaseReturns extends ListRecords
{
    protected static string $resource = PurchaseReturnResource::class;

    /** The legacy card-header button: enterpurchasereturn.php?branch=<user branch>. */
    protected function getHeaderActions(): array
    {
        return [
            CreateAction::make()
                ->label('Enter Purchase Return Debit Note')
                ->color('warning')
                ->url(fn () => PurchaseReturnResource::getUrl('create', ['branch' => Legacy::branch()]))
                ->visible(fn () => LegacyAccess::allows('enterpurchasereturn')),
        ];
    }
}

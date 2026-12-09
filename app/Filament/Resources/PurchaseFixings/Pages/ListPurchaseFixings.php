<?php

namespace App\Filament\Resources\PurchaseFixings\Pages;

use App\Filament\Resources\PurchaseFixings\PurchaseFixingResource;
use App\Support\Legacy;
use Filament\Actions\CreateAction;
use Filament\Resources\Pages\ListRecords;

class ListPurchaseFixings extends ListRecords
{
    protected static string $resource = PurchaseFixingResource::class;

    /** The Classic card-header "Purchase Fixing" button (/purchasefixing?branch=). */
    protected function getHeaderActions(): array
    {
        return [
            CreateAction::make()->label('Fixing & Premium')->color('warning')
                ->url(fn () => PurchaseFixingResource::getUrl('create', ['branch' => Legacy::branch()])),
        ];
    }
}

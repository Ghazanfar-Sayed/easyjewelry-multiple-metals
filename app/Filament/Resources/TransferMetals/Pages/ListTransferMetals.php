<?php

namespace App\Filament\Resources\TransferMetals\Pages;

use App\Filament\Pages\TransferMetal;
use App\Filament\Resources\TransferMetals\TransferMetalResource;
use Filament\Actions\Action;
use Filament\Resources\Pages\ListRecords;
use Filament\Support\Icons\Heroicon;

class ListTransferMetals extends ListRecords
{
    protected static string $resource = TransferMetalResource::class;

    /** The legacy "Transfer Metal" button opened modals/modaltransfermetal.php. */
    protected function getHeaderActions(): array
    {
        return [
            Action::make('transfer')
                ->authorize(fn () => TransferMetalResource::permits('create'))
                ->label('Transfer Metal')
                ->icon(Heroicon::OutlinedArrowsRightLeft)
                ->color('warning')
                ->url(TransferMetal::getUrl()),
        ];
    }
}

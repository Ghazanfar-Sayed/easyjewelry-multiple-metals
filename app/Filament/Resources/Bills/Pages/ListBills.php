<?php

namespace App\Filament\Resources\Bills\Pages;

use App\Filament\Resources\Bills\BillResource;
use App\Support\Legacy;
use App\Support\LegacyAccess;
use Filament\Actions\Action;
use Filament\Support\Icons\Heroicon;
use Filament\Resources\Pages\ListRecords;

class ListBills extends ListRecords
{
    protected static string $resource = BillResource::class;

    /** The legacy card-header buttons (they carried ?branch=N like the sidebar links). */
    protected function getHeaderActions(): array
    {
        return [
            Action::make('enter_bill_wholesale')->label('Enter Bill Wholesale')->color('warning')->icon(Heroicon::OutlinedPlus)
                ->url(fn () => BillResource::getUrl('create-wholesale', ['branch' => Legacy::branch()]))
                ->visible(fn () => LegacyAccess::allows('enterbillwholesale')),
            Action::make('enter_bill')->label('Enter Bill')->color('warning')->icon(Heroicon::OutlinedPlus)
                ->url(fn () => BillResource::getUrl('create', ['branch' => Legacy::branch()]))
                ->visible(fn () => LegacyAccess::allows('enterbill')),
        ];
    }
}

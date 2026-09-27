<?php

namespace App\Filament\Resources\Locations\Pages;

use App\Filament\Resources\Locations\LocationResource;
use App\Support\Legacy;
use Filament\Actions\Action;
use Filament\Actions\CreateAction;
use Filament\Resources\Pages\ListRecords;
use Filament\Support\Icons\Heroicon;
use Illuminate\Support\Facades\DB;

class ListLocations extends ListRecords
{
    protected static string $resource = LocationResource::class;

    /** Legacy appended an "Unspecified" row (barcodes with location = 0) after the list. */
    protected function unspecifiedTotals(): array
    {
        $sub = DB::table('tbl_item_barcode');
        branch_scope($sub, 'branch', Legacy::sessionBranch());
        $row = $sub->where('available', 0)->where('location', 0)
            ->selectRaw('sum(gweight) as tgweight, count(id) as tquantity')->first();

        return [(float) ($row->tquantity ?? 0), (float) ($row->tgweight ?? 0)];
    }

    protected function getHeaderActions(): array
    {
        $weightAccuracy = (int) cfg('weight_accuracy', 3);

        return [
            Action::make('unspecified')
                ->label(function () use ($weightAccuracy) {
                    [$quantity, $gweight] = $this->unspecifiedTotals();

                    return 'Unspecified: '.number_format($quantity, 0).' Pc(s), '.number_format($gweight, $weightAccuracy).' g';
                })
                ->icon(Heroicon::OutlinedEye)
                ->color('gray')
                ->url(\App\Filament\Pages\Locations\ItemsByLocation::getUrl(['id' => 0])),
            CreateAction::make(),
        ];
    }
}

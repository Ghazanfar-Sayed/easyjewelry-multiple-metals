<?php

namespace App\Filament\Resources\SoldMetalFixings\Tables;

use App\Filament\Resources\Support\LegacyList;
use App\Filament\Support\LegacyActions;
use App\Services\Deletion\LegacyDeleter;
use Filament\Tables\Columns\Summarizers\Sum;
use Filament\Tables\Columns\TextColumn;
use Filament\Tables\Table;
use Illuminate\Support\HtmlString;

/**
 * "Metal Fixings > Sales Fixings" (legacy salesfixings.php) on tbl_sold_metal_fixing.
 *
 * Legacy rules reproduced:
 *  - from / to date filter (defaults 1970-01-01 .. today) driving both the list and the
 *    summary figures shown above it (SalesFixingStats);
 *  - columns date, fixing #, reference, party, quantity (g), rate (USD), amount, creator, branch
 *    with quantity / amount totals;
 *  - delete = ajaxdelete 36 (the legacy page had the button commented out; the modal's
 *    handler existed, so it is offered here).
 */
class SoldMetalFixingsTable
{
    public static function configure(Table $table): Table
    {
        $amountAccuracy = (int) cfg('amount_accuracy');
        $weightAccuracy = (int) cfg('weight_accuracy');
        $currency = (string) fetchcurrencyabb(1);

        return $table
            ->defaultSort('id', 'desc')
            ->striped()
            ->description(function ($livewire) {
                $range = $livewire->tableFilters['date_range'] ?? [];

                return SalesFixingStats::html($range['from'] ?? null, $range['until'] ?? null);
            })
            ->columns([
                LegacyList::dateColumn(),
                TextColumn::make('id')->label('Fixing #')->sortable()->searchable()->weight('bold'),
                TextColumn::make('reference')->label('Reference')->searchable()->wrap(),
                LegacyList::partyColumn(),
                TextColumn::make('quantity')->label('P.Weight')->sortable()->html()
                    ->formatStateUsing(fn ($state) => new HtmlString(number_format((float) $state, $weightAccuracy).' <b>g</b>'))
                    ->summarize(Sum::make()->label('Total')->formatStateUsing(fn ($state) => number_format((float) $state, $weightAccuracy).' g')),
                TextColumn::make('rate')->label('Rate')->sortable()->html()
                    ->formatStateUsing(fn ($state) => new HtmlString(number_format((float) $state, $amountAccuracy).' <b>USD</b>')),
                TextColumn::make('amount')->label('Amount')->sortable()->html()
                    ->formatStateUsing(fn ($state) => LegacyList::amount($state, $amountAccuracy, $currency))
                    ->summarize(Sum::make()->label('Total')->formatStateUsing(fn ($state) => number_format((float) $state, $amountAccuracy).' '.$currency)),
                LegacyList::userColumn('creator', 'Creator'),
                LegacyList::branchColumn(),
            ])
            ->filters([
                LegacyList::dateRangeFilter(),
            ])
            ->recordActions([
                LegacyActions::deleteAction(LegacyDeleter::SOLD_METAL_FIXING, 'fixing'),
            ]);
    }
}

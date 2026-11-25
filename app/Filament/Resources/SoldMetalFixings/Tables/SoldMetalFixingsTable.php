<?php

namespace App\Filament\Resources\SoldMetalFixings\Tables;

use App\Filament\Resources\Support\LegacyList;
use App\Filament\Support\LegacyActions;
use App\Services\Deletion\LegacyDeleter;
use App\Support\Legacy;
use App\Support\Metal;
use App\Support\MetalListing;
use App\Support\SalesFixingMetal;
use Filament\Tables\Columns\Summarizers\Sum;
use Filament\Tables\Columns\TextColumn;
use Filament\Tables\Filters\SelectFilter;
use Filament\Tables\Table;
use Illuminate\Database\Eloquent\Builder;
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
 *
 * Added with the metal types: a Metal filter (Gold by default, no "all"; only when the branch trades
 * more than one metal) — the summary figures are of that metal (SalesFixingStats), and the list too:
 * a sales fixing stores no metal, so its rows are Gold's (none under another metal).
 */
class SoldMetalFixingsTable
{
    /** The metal of the figures: the Metal filter's, Gold by default (and with one metal). */
    public static function metal(mixed $livewire): int
    {
        $options = MetalListing::options(Legacy::sessionBranch());

        return MetalListing::chosen(MetalListing::filtered($livewire), $options) ?? Metal::GOLD;
    }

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

                return SalesFixingStats::html($range['from'] ?? null, $range['until'] ?? null, self::metal($livewire));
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
                // one metal at a time (Gold by default): the figures above and the rows (Gold's)
                SelectFilter::make('metal')->label('Metal')
                    ->options(fn () => MetalListing::options(Legacy::sessionBranch()))
                    ->default(Metal::GOLD)
                    ->selectablePlaceholder(false)
                    ->visible(fn () => MetalListing::options(Legacy::sessionBranch()) !== [])
                    ->query(function (Builder $query, array $data) {
                        if (is_numeric($data['value'] ?? null)) {
                            SalesFixingMetal::soldFixings($query->getQuery(), (int) $data['value']);
                        }
                    }),
            ])
            ->recordActions([
                LegacyActions::deleteAction(LegacyDeleter::SOLD_METAL_FIXING, 'fixing'),
            ]);
    }
}

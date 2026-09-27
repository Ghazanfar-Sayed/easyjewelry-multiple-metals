<?php

namespace App\Filament\Resources\MetalStocktakings\Tables;

use App\Filament\Resources\Support\LegacyList;
use App\Services\Deletion\LegacyDeleter;
use App\Support\Legacy;
use Filament\Actions\EditAction;
use Filament\Actions\ViewAction;
use Filament\Tables\Columns\TextColumn;
use Filament\Tables\Table;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Support\HtmlString;

/**
 * "Metal Stocktakings > View Stocktakings" (legacy viewstocktakings.php).
 *
 * Legacy rules reproduced: rows scoped by branch, newest date first; available totals in green,
 * missing totals in red; View link to viewstocktaking.php; Edit / Delete always enabled
 * (the legacy $disabled was never set); delete = ajaxdelete type 20.
 */
class MetalStocktakingsTable
{
    public static function configure(Table $table): Table
    {
        $weightAccuracy = (int) cfg('weight_accuracy');
        $pcs = fn (string $color) => fn ($state) => new HtmlString('<span style="color:'.$color.'">'.(int) $state.' <b>Pc(s)</b></span>');
        $grams = fn (string $color) => fn ($state) => new HtmlString('<span style="color:'.$color.'">'.number_format((float) $state, $weightAccuracy).' <b>g</b></span>');

        return $table
            ->modifyQueryUsing(fn (Builder $query) => branch_scope($query, 'branch', Legacy::sessionBranch()))
            ->defaultSort('date', 'desc')
            ->striped()
            ->columns([
                LegacyList::dateColumn(),
                TextColumn::make('id')->label('Stocktaking ID')->sortable()->searchable()->weight('bold'),
                TextColumn::make('totalavailablequantity')->label('Total Available Quantity')->sortable()->html()->formatStateUsing($pcs('green')),
                TextColumn::make('totalavailablegweight')->label('Total Available G.Weight')->sortable()->html()->formatStateUsing($grams('green')),
                TextColumn::make('totalavailablepweight')->label('Total Available P.Weight')->sortable()->html()->formatStateUsing($grams('green')),
                TextColumn::make('totalmissingquantity')->label('Total Missing Quantity')->sortable()->html()->formatStateUsing($pcs('red')),
                TextColumn::make('totalmissinggweight')->label('Total Missing G.Weight')->sortable()->html()->formatStateUsing($grams('red')),
                TextColumn::make('totalmissingpweight')->label('Total Missing P.Weight')->sortable()->html()->formatStateUsing($grams('red')),
                LegacyList::userColumn('creator', 'Creator'),
                LegacyList::branchColumn(),
            ])
            ->filters([
                LegacyList::branchFilter(),
                LegacyList::dateRangeFilter(),
            ])
            ->recordActions([
                ViewAction::make()->color('info'),
                EditAction::make()->color('warning'),
                LegacyList::deleteAction(LegacyDeleter::METAL_STOCKTAKING, 'stocktaking'),
            ]);
    }
}

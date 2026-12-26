<?php

namespace App\Filament\Resources\PurchaseFixings\Tables;

use App\Filament\Resources\Support\LegacyList;
use App\Models\PurchaseFixing;
use App\Services\Deletion\LegacyDeleter;
use App\Support\Legacy;
use App\Support\Metal;
use App\Support\PurchaseFixingMath;
use Filament\Actions\EditAction;
use Filament\Actions\ViewAction;
use Filament\Tables\Columns\TextColumn;
use Filament\Tables\Filters\SelectFilter;
use Filament\Tables\Table;
use Illuminate\Database\Eloquent\Builder;

/**
 * "Metal Fixings > View Purchase Fixings" (the Classic /viewpurchasefixings).
 *
 * Rules reproduced: rows scoped by branch, last edited first; the PFS- number is display-only
 * (App\Models\PurchaseFixing::number(), the stored id stays the plain integer); Delete is
 * ajaxdelete type 45 (LegacyDeleter::PURCHASE_FIXING).
 */
class PurchaseFixingsTable
{
    public static function configure(Table $table): Table
    {
        $amountAccuracy = (int) cfg('amount_accuracy');
        $rateAccuracy = PurchaseFixingMath::RATE_ACCURACY;

        return $table
            ->modifyQueryUsing(fn (Builder $query) => branch_scope($query, 'branch', Legacy::sessionBranch()))
            ->defaultSort('edited_at', 'desc')
            ->striped()
            ->columns([
                LegacyList::dateColumn(),
                TextColumn::make('id')->label('Document No')->sortable()->searchable()->weight('bold')
                    ->formatStateUsing(fn ($state, PurchaseFixing $record) => PurchaseFixing::numberOf($record)),
                TextColumn::make('fixing_type')->label('Fixing Type')->badge()
                    ->formatStateUsing(fn ($state) => PurchaseFixing::typeLabel($state))
                    ->color(fn ($state) => (int) $state === PurchaseFixing::TYPE_HEDGE ? 'warning' : 'success'),
                TextColumn::make('position')->label('Position')->badge()
                    ->formatStateUsing(fn ($state) => PurchaseFixing::positionLabel($state))
                    ->color(fn ($state) => (int) $state === PurchaseFixing::POSITION_SELL ? 'warning' : 'success'),
                TextColumn::make('reference_number')->label('Reference No')->searchable(),
                LegacyList::partyColumn('party', 'Supplier'),
                TextColumn::make('memo')->label('Notes')->searchable()->wrap(),
                TextColumn::make('metal_type_id')->label('Metal')
                    ->formatStateUsing(fn ($state) => Metal::label($state))
                    ->hidden(fn () => Metal::goldOnly()),
                TextColumn::make('pure_weight')->label('P.Weight')
                    ->formatStateUsing(fn ($state) => number_format((float) $state, $amountAccuracy).' g'),
                TextColumn::make('metal_rate_aed')->label('Metal Rate (AED/g)')
                    ->formatStateUsing(fn ($state) => number_format((float) $state, $rateAccuracy)),
                LegacyList::moneyColumn('net_amount', 'Net'),
                LegacyList::moneyColumn('outstanding', 'Outstanding'),
                LegacyList::userColumn('creator', 'Creator'),
                LegacyList::branchColumn(),
                LegacyList::timestampColumn('created_at', 'Created'),
                LegacyList::timestampColumn('edited_at', 'Edited'),
            ])
            ->filters([
                LegacyList::branchFilter(),
                LegacyList::dateRangeFilter(),
                SelectFilter::make('metal_type_id')->label('Metal')
                    ->options(fn () => Metal::options(Legacy::sessionBranch()))
                    ->hidden(fn () => Metal::goldOnly()),
                SelectFilter::make('fixing_type')->label('Fixing Type')->options([
                    PurchaseFixing::TYPE_NORMAL => 'Normal',
                    PurchaseFixing::TYPE_HEDGE => 'Hedge',
                ]),
                SelectFilter::make('position')->label('Position')->options([
                    PurchaseFixing::POSITION_BUY => 'Buy (Currency to Metal)',
                    PurchaseFixing::POSITION_SELL => 'Sell (Metal to Currency)',
                ]),
            ])
            ->recordActions([
                LegacyList::printLink(fn (PurchaseFixing $record) => route('admin.print.purchase-fixing', ['id' => $record->id]))
                    ->tooltip('Print voucher'),
                ViewAction::make()->color('info'),
                EditAction::make()->color('warning'),
                LegacyList::deleteAction(LegacyDeleter::PURCHASE_FIXING, 'fixing & premium'),
            ]);
    }
}

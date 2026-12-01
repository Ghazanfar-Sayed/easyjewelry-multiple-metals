<?php

namespace App\Filament\Resources\Layaways\Tables;

use App\Filament\Resources\Invoices\InvoiceResource;
use App\Filament\Resources\Layaways\LayawayResource;
use App\Filament\Resources\Support\LegacyList;
use App\Filament\Support\LegacyActions;
use App\Models\Layaway;
use App\Services\Deletion\LegacyDeleter;
use App\Support\Legacy;
use Filament\Actions\Action;
use Filament\Support\Icons\Heroicon;
use Filament\Tables\Columns\TextColumn;
use Filament\Tables\Table;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Support\Facades\DB;

/**
 * "Metal Layaway > View Layaways" (legacy viewlayaways.php).
 *
 * Legacy rules reproduced:
 *  - rows scoped by branch and, for non-admins, by creator;
 *  - balance = price - payments (tbl_transaction_currency.layawayidpaid);
 *  - Create Invoice link (createinvoice?branch=&party=&barcode=) disabled once the
 *    barcode is no longer available (sold);
 *  - Delete (ajaxdelete 28: releases the barcode's layaway flag) disabled once paid.
 */
class LayawaysTable
{
    public static function barcode(Layaway $layaway): ?object
    {
        static $cache = [];

        if (! array_key_exists($layaway->id, $cache)) {
            $cache[$layaway->id] = DB::table('tbl_item_barcode')->where('id', $layaway->item_details_id)->first();
        }

        return $cache[$layaway->id];
    }

    public static function paid(Layaway $layaway): float
    {
        return (float) DB::table('tbl_transaction_currency')->where('layawayidpaid', $layaway->id)->sum('amount');
    }

    public static function sold(Layaway $layaway): bool
    {
        return (int) (self::barcode($layaway)->available ?? 0) === 1;
    }

    public static function configure(Table $table): Table
    {
        $amountAccuracy = (int) cfg('amount_accuracy');
        $currency = (string) fetchcurrencyabb(1);

        return $table
            ->modifyQueryUsing(function (Builder $query) {
                branch_scope($query, 'branch', Legacy::sessionBranch());
                branch_scope($query, 'creator', Legacy::sessionRoleForCreator());

                return $query;
            })
            ->defaultSort('id', 'desc')
            ->striped()
            ->columns([
                LegacyList::dateColumn(),
                TextColumn::make('id')->label('Layaway #')->sortable()->searchable()->weight('bold'),
                LegacyList::partyColumn(),
                TextColumn::make('item')->label('Item')->weight('bold')
                    ->state(fn (Layaway $record) => fetchitemcode(self::barcode($record)->item_id ?? 0)),
                TextColumn::make('item_details_id')->label('Barcode')->sortable()
                    ->formatStateUsing(fn ($state, Layaway $record) => (string) (self::barcode($record)->barcode ?? $state))
                    ->tooltip(fn (Layaway $record) => 'Barcode id '.$record->item_details_id),
                TextColumn::make('price')->label('Price')->sortable()->html()
                    ->formatStateUsing(fn ($state) => LegacyList::amount($state, $amountAccuracy, $currency)),
                TextColumn::make('balance')->label('Balance')->html()
                    ->state(fn (Layaway $record) => LegacyList::amount((float) $record->price - self::paid($record), $amountAccuracy, $currency))
                    ->url(fn (Layaway $record) => LayawayResource::getUrl('payments', ['record' => $record])),
                LegacyList::userColumn('creator', 'Creator'),
                LegacyList::branchColumn(),
            ])
            ->filters([
                LegacyList::branchFilter(),
                LegacyList::dateRangeFilter(),
            ])
            ->recordActions([
                Action::make('payments')
                    ->label('Payments')
                    ->icon(Heroicon::OutlinedEye)
                    ->color('info')
                    ->url(fn (Layaway $record) => LayawayResource::getUrl('payments', ['record' => $record])),
                Action::make('invoice')
                    ->label('Create Invoice')
                    ->icon(Heroicon::OutlinedShoppingCart)
                    ->color('success')
                    ->disabled(fn (Layaway $record) => self::sold($record))
                    ->tooltip(fn (Layaway $record) => self::sold($record) ? 'Item already invoiced' : null)
                    ->url(fn (Layaway $record) => InvoiceResource::getUrl('create', ['branch' => $record->branch, 'party' => $record->party, 'barcode' => $record->item_details_id])),
                LegacyActions::deleteAction(LegacyDeleter::LAYAWAY, 'layaway')
                    ->disabled(fn (Layaway $record) => self::paid($record) > 0)
                    ->tooltip(fn (Layaway $record) => self::paid($record) > 0 ? 'Layaways with payments cannot be deleted' : null),
            ]);
    }
}

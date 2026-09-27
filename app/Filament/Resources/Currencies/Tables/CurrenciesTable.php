<?php

namespace App\Filament\Resources\Currencies\Tables;

use App\Models\Currency;
use Filament\Actions\DeleteAction;
use Filament\Actions\EditAction;
use Filament\Notifications\Notification;
use Filament\Tables\Columns\TextColumn;
use Filament\Tables\Table;

/**
 * "View Currencies" list (tbl_currency rows maintained by the legacy currency modals).
 */
class CurrenciesTable
{
    /** Legacy rule: validatedelete("currency", id) - any table with a `currency` column referencing the row. */
    public static function inUse(Currency $currency): bool
    {
        static $cache = [];

        return $cache[$currency->id] ??= validatedelete('currency', $currency->id);
    }

    public static function configure(Table $table): Table
    {
        return $table
            ->defaultSort('id')
            ->striped()
            ->columns([
                TextColumn::make('id')->label('ID')->sortable()->weight('bold'),
                TextColumn::make('currency_abbreviation')->label('Currency Abbreviation')->sortable()->searchable(),
                TextColumn::make('exchange_rate')->label('Exchange Rate')->sortable()
                    ->formatStateUsing(fn ($state) => rtrim(rtrim(number_format((float) $state, 6, '.', ','), '0'), '.')),
                TextColumn::make('primary_currency')->label('Primary Currency')->badge()
                    ->formatStateUsing(fn ($state) => (int) $state === 1 ? 'Primary' : 'Secondary')
                    ->color(fn ($state) => (int) $state === 1 ? 'success' : 'gray'),
            ])
            ->recordActions([
                EditAction::make(),
                DeleteAction::make()
                    ->disabled(fn (Currency $record) => self::inUse($record))
                    ->tooltip(fn (Currency $record) => self::inUse($record) ? 'Currency is in use and cannot be deleted' : null)
                    ->modalDescription('Once deleted, you will not be able to recover the currency !')
                    ->successNotification(Notification::make()->success()->title('Currency deleted')),
            ]);
    }
}

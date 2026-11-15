<?php

namespace App\Filament\Resources\VatCodes\Tables;

use App\Filament\Resources\Items\ItemResource;
use App\Models\VatCode;
use Filament\Actions\DeleteAction;
use Filament\Actions\EditAction;
use Filament\Notifications\Notification;
use Filament\Tables\Columns\TextColumn;
use Filament\Tables\Table;

/**
 * VAT codes list: code, name, rate, taxable, number of items (opens View Items filtered on the
 * code), edit, delete (disabled while an item uses the code).
 */
class VatCodesTable
{
    /** The list rows carry items_count (counts('items')); the edit page asks the database. */
    public static function inUse(VatCode $code): bool
    {
        // the FTA codes always stay (FTA plan F4)
        if (VatCode::isFtaCode($code->code)) {
            return true;
        }

        return isset($code->items_count) ? $code->items_count > 0 : $code->items()->exists();
    }

    public static function configure(Table $table): Table
    {
        return $table
            ->defaultSort('code')
            ->striped()
            ->columns([
                TextColumn::make('id')->label('ID')->sortable()->weight('bold'),
                TextColumn::make('code')->label('Code')->sortable()->searchable()->weight('bold'),
                TextColumn::make('name')->label('Name')->sortable()->searchable(),
                TextColumn::make('rate')->label('Rate')->sortable()->alignEnd()
                    ->formatStateUsing(fn ($state) => rtrim(rtrim(number_format((float) $state, 2, '.', ''), '0'), '.').'%'),
                TextColumn::make('taxable')->label('Taxable')->badge()
                    ->state(fn (VatCode $record) => VatCode::taxableOf($record->rate) === 1 ? 'Taxable' : 'Non-Taxable')
                    ->color(fn (string $state) => $state === 'Taxable' ? 'success' : 'gray'),
                TextColumn::make('items_count')->label('Items')->counts('items')->sortable()
                    ->url(fn (VatCode $record) => ItemResource::getUrl('index', ['filters' => ['vat_code_id' => ['value' => $record->id]]])),
            ])
            ->recordActions([
                EditAction::make(),
                DeleteAction::make()
                    ->disabled(fn (VatCode $record) => self::inUse($record))
                    ->tooltip(fn (VatCode $record) => self::inUse($record) ? 'VAT code is used by items and cannot be deleted' : null)
                    ->modalDescription('Once deleted, you will not be able to recover the VAT code !')
                    ->successNotification(Notification::make()->success()->title('VAT code deleted')),
            ]);
    }
}

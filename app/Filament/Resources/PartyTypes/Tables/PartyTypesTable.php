<?php

namespace App\Filament\Resources\PartyTypes\Tables;

use App\Filament\Resources\Parties\PartyResource;
use App\Models\PartyType;
use Filament\Actions\DeleteAction;
use Filament\Actions\EditAction;
use Filament\Notifications\Notification;
use Filament\Tables\Columns\IconColumn;
use Filament\Tables\Columns\TextColumn;
use Filament\Tables\Table;

/**
 * Party types list: name, flags, number of parties (opens View Parties filtered on the type),
 * edit, delete (disabled for the built-in types and while a party uses the type).
 */
class PartyTypesTable
{
    /** The list rows carry parties_count (counts('parties')); the edit page asks the database. */
    public static function inUse(PartyType $type): bool
    {
        return isset($type->parties_count) ? $type->parties_count > 0 : $type->parties()->exists();
    }

    public static function canDelete(PartyType $type): bool
    {
        return ! $type->isBuiltIn() && ! self::inUse($type);
    }

    public static function deleteTooltip(PartyType $type): ?string
    {
        return match (true) {
            $type->isBuiltIn() => 'Built-in type: it can be renamed but not deleted',
            self::inUse($type) => 'Party type is used by parties and cannot be deleted',
            default => null,
        };
    }

    public static function configure(Table $table): Table
    {
        return $table
            ->defaultSort('id')
            ->striped()
            ->columns([
                TextColumn::make('id')->label('ID')->sortable()->weight('bold'),
                TextColumn::make('name')->label('Name')->sortable()->searchable()
                    ->description(fn (PartyType $record) => $record->isBuiltIn() ? 'Built-in' : null),
                IconColumn::make('is_partner')->label('Partners & Equities')->boolean(),
                IconColumn::make('no_trn')->label('No TRN')->boolean(),
                TextColumn::make('parties_count')->label('Parties')->counts('parties')->sortable()
                    ->url(fn (PartyType $record) => PartyResource::getUrl('index', ['filters' => ['type' => ['value' => $record->id]]])),
            ])
            ->recordActions([
                EditAction::make(),
                DeleteAction::make()
                    ->disabled(fn (PartyType $record) => ! self::canDelete($record))
                    ->tooltip(fn (PartyType $record) => self::deleteTooltip($record))
                    ->modalDescription('Once deleted, you will not be able to recover the party type !')
                    ->successNotification(Notification::make()->success()->title('Party type deleted')),
            ]);
    }
}

<?php

namespace App\Filament\Resources\Fields\Tables;

use App\Filament\Resources\Fields\FieldResource;
use App\Models\Field;
use Filament\Actions\DeleteAction;
use Filament\Actions\EditAction;
use Filament\Notifications\Notification;
use Filament\Tables\Columns\TextColumn;
use Filament\Tables\Filters\SelectFilter;
use Filament\Tables\Table;
use Illuminate\Support\Facades\DB;

/**
 * "Fields" list (legacy viewfields.php): category label, name, edit, delete
 * (disabled once tbl_field_inputs references the field).
 */
class FieldsTable
{
    public static function inUse(Field $field): bool
    {
        static $cache = [];

        return $cache[$field->id] ??= DB::table('tbl_field_inputs')->where('field_id', $field->id)->exists();
    }

    public static function configure(Table $table): Table
    {
        return $table
            ->defaultSort('id')
            ->striped()
            ->columns([
                TextColumn::make('id')->label('ID')->sortable()->weight('bold'),
                TextColumn::make('category')->label('Category')->sortable()->badge()
                    ->formatStateUsing(fn ($state) => FieldResource::CATEGORIES[(int) $state] ?? '-'),
                TextColumn::make('name')->label('Name')->sortable()->searchable(),
            ])
            ->filters([
                SelectFilter::make('category')->options(FieldResource::CATEGORIES),
            ])
            ->recordActions([
                EditAction::make(),
                DeleteAction::make()
                    ->disabled(fn (Field $record) => self::inUse($record))
                    ->tooltip(fn (Field $record) => self::inUse($record) ? 'Field has inputs and cannot be deleted' : null)
                    ->modalDescription('Once deleted, you will not be able to recover the field !')
                    ->successNotification(Notification::make()->success()->title('Field deleted')),
            ]);
    }
}

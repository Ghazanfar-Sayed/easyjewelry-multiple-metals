<?php

namespace App\Filament\Resources\ItemCategories\Tables;

use App\Filament\Resources\Items\ItemResource;
use App\Models\ItemCategory;
use Filament\Actions\DeleteAction;
use Filament\Actions\EditAction;
use Filament\Notifications\Notification;
use Filament\Tables\Columns\TextColumn;
use Filament\Tables\Table;

/**
 * Item categories list: name, number of items (opens View Items filtered on the category),
 * edit, delete (disabled while an item uses the category).
 */
class ItemCategoriesTable
{
    /** The list rows carry items_count (counts('items')); the edit page asks the database. */
    public static function inUse(ItemCategory $category): bool
    {
        return isset($category->items_count) ? $category->items_count > 0 : $category->items()->exists();
    }

    public static function configure(Table $table): Table
    {
        return $table
            ->defaultSort('name')
            ->striped()
            ->columns([
                TextColumn::make('id')->label('ID')->sortable()->weight('bold'),
                TextColumn::make('name')->label('Name')->sortable()->searchable(),
                TextColumn::make('items_count')->label('Items')->counts('items')->sortable()
                    ->url(fn (ItemCategory $record) => ItemResource::getUrl('index', ['filters' => ['category_id' => ['value' => $record->id]]])),
            ])
            ->recordActions([
                EditAction::make(),
                DeleteAction::make()
                    ->disabled(fn (ItemCategory $record) => self::inUse($record))
                    ->tooltip(fn (ItemCategory $record) => self::inUse($record) ? 'Category is used by items and cannot be deleted' : null)
                    ->modalDescription('Once deleted, you will not be able to recover the category !')
                    ->successNotification(Notification::make()->success()->title('Category deleted')),
            ]);
    }
}

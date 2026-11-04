<?php

namespace App\Filament\Resources\ItemCategories\Pages;

use App\Filament\Resources\ItemCategories\ItemCategoryResource;
use App\Filament\Resources\ItemCategories\Tables\ItemCategoriesTable;
use App\Filament\Support\GuardsEditConflict;
use Filament\Actions\DeleteAction;
use Filament\Resources\Pages\EditRecord;

class EditItemCategory extends EditRecord
{
    use GuardsEditConflict;

    protected static string $resource = ItemCategoryResource::class;

    protected function getRedirectUrl(): string
    {
        return $this->getResource()::getUrl('index');
    }

    protected function getHeaderActions(): array
    {
        return [
            DeleteAction::make()
                ->disabled(fn ($record) => ItemCategoriesTable::inUse($record))
                ->tooltip(fn ($record) => ItemCategoriesTable::inUse($record) ? 'Category is used by items and cannot be deleted' : null),
        ];
    }
}

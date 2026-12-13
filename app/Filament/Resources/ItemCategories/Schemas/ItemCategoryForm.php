<?php

namespace App\Filament\Resources\ItemCategories\Schemas;

use App\Filament\Support\FormGrid;
use Filament\Forms\Components\TextInput;
use Filament\Schemas\Schema;

/** Add / Edit Category form: a unique name (same rules as the classic modals). */
class ItemCategoryForm
{
    public static function configure(Schema $schema): Schema
    {
        return $schema
            ->components([
                FormGrid::make([
                    TextInput::make('name')
                        ->label('Name')
                        ->required()
                        ->maxLength(100)
                        ->unique(ignoreRecord: true)
                        ->validationMessages(['unique' => 'Duplicate Category'])
                        ->dehydrateStateUsing(fn (?string $state) => trim((string) $state)),
                ]),
            ]);
    }
}

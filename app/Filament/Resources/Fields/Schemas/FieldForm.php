<?php

namespace App\Filament\Resources\Fields\Schemas;

use App\Filament\Resources\Fields\FieldResource;
use App\Filament\Support\FormGrid;
use Filament\Forms\Components\Select;
use Filament\Forms\Components\TextInput;
use Filament\Schemas\Schema;

/**
 * Add / Edit Field form (legacy modaladdfield.php / modaleditfield.php):
 * name + category (integer code), both required.
 */
class FieldForm
{
    public static function configure(Schema $schema): Schema
    {
        return $schema
            ->components([
                FormGrid::make([
                    TextInput::make('name')
                        ->label('Name')
                        ->required()
                        ->maxLength(500),

                    Select::make('category')
                        ->label('Category')
                        ->placeholder('Select Category')
                        ->options(FieldResource::CATEGORIES)
                        ->required(),
                ]),
            ]);
    }
}

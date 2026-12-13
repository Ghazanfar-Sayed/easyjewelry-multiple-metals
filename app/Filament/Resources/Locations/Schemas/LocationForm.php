<?php

namespace App\Filament\Resources\Locations\Schemas;

use App\Filament\Support\FormGrid;
use Filament\Forms\Components\Textarea;
use Filament\Forms\Components\TextInput;
use Filament\Schemas\Schema;

/**
 * Add / Edit Location form (legacy modaladdlocation.php / modaleditlocation.php):
 * code, initial weight and description were all required.
 */
class LocationForm
{
    public static function configure(Schema $schema): Schema
    {
        $weightAccuracy = (int) cfg('weight_accuracy', 3);

        return $schema
            ->components([
                FormGrid::make([
                    TextInput::make('code')
                        ->label('Code')
                        ->required()
                        ->maxLength(200)
                        ->unique(ignoreRecord: true)
                        ->validationMessages(['unique' => 'Duplicate Location']),

                    TextInput::make('weight')
                        ->label('Initial Weight')
                        ->numeric()
                        ->minValue(0)
                        ->step(1 / (10 ** $weightAccuracy))
                        ->suffix('g')
                        ->default(0)
                        ->required(),

                    Textarea::make('description')
                        ->label('Description')
                        ->required()
                        ->rows(4)
                        ->maxLength(1000)
                        ->columnSpan(FormGrid::WIDE),
                ]),
            ]);
    }
}

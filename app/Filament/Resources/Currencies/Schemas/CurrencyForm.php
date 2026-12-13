<?php

namespace App\Filament\Resources\Currencies\Schemas;

use App\Filament\Support\FormGrid;
use Filament\Forms\Components\Select;
use Filament\Forms\Components\TextInput;
use Filament\Schemas\Schema;

/**
 * Add / Edit Currency form (legacy modaladdcurrency.php / modaleditcurrency.php).
 * The modals only wrote currency_abbreviation + exchange_rate; primary_currency
 * (0/1, NOT NULL) is exposed as well so the row is always complete.
 */
class CurrencyForm
{
    public static function configure(Schema $schema): Schema
    {
        return $schema
            ->components([
                FormGrid::make([
                    TextInput::make('currency_abbreviation')
                        ->label('Currency Abbreviation')
                        ->required()
                        ->maxLength(100)
                        ->unique(ignoreRecord: true)
                        ->validationMessages(['unique' => 'Duplicate Currency']),

                    TextInput::make('exchange_rate')
                        ->label('Exchange Rate')
                        ->numeric()
                        ->minValue(0)
                        ->step('any')
                        ->required(),

                    Select::make('primary_currency')
                        ->label('Primary Currency')
                        ->options([0 => 'No', 1 => 'Yes'])
                        ->default(0)
                        ->required(),
                ]),
            ]);
    }
}

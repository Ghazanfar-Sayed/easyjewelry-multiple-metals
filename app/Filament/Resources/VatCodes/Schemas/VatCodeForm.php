<?php

namespace App\Filament\Resources\VatCodes\Schemas;

use Filament\Forms\Components\TextInput;
use Filament\Schemas\Schema;

/** Add / Edit VAT Code form: a unique code, its name and rate (same rules as the classic modals). */
class VatCodeForm
{
    public static function configure(Schema $schema): Schema
    {
        return $schema
            ->columns(3)
            ->components([
                TextInput::make('code')
                    ->label('Code')
                    ->required()
                    ->maxLength(20)
                    ->unique(ignoreRecord: true)
                    ->validationMessages(['unique' => 'Duplicate VAT Code'])
                    ->dehydrateStateUsing(fn (?string $state) => strtoupper(trim((string) $state))),

                TextInput::make('name')
                    ->label('Name')
                    ->required()
                    ->maxLength(100)
                    ->dehydrateStateUsing(fn (?string $state) => trim((string) $state)),

                TextInput::make('rate')
                    ->label('Rate')
                    ->suffix('%')
                    ->numeric()
                    ->minValue(0)
                    ->maxValue(100)
                    ->step(0.01)
                    ->default(0)
                    ->required()
                    ->helperText('Above 0 = taxable: the items of this code are taxable, at 0 they are not.'),
            ]);
    }
}

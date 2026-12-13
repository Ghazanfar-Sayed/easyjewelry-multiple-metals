<?php

namespace App\Filament\Resources\VatCodes\Schemas;

use App\Filament\Support\FormGrid;
use App\Models\VatCode;
use Filament\Forms\Components\TextInput;
use Filament\Schemas\Schema;

/** Add / Edit VAT Code form: a unique code, its name and rate (same rules as the classic modals). */
class VatCodeForm
{
    public static function configure(Schema $schema): Schema
    {
        return $schema
            ->components([
                FormGrid::make([
                    TextInput::make('code')
                        ->label('Code')
                        ->required()
                        ->maxLength(20)
                        // an FTA code keeps its code: saved lines refer to it (FTA plan F4)
                        ->disabled(fn ($record): bool => $record !== null && VatCode::isFtaCode($record->code))
                        ->dehydrated(fn ($record): bool => ! ($record !== null && VatCode::isFtaCode($record->code)))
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
                ]),
            ]);
    }
}

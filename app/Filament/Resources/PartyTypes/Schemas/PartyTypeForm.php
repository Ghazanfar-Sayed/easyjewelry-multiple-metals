<?php

namespace App\Filament\Resources\PartyTypes\Schemas;

use App\Filament\Support\FormGrid;
use App\Models\PartyType;
use Filament\Forms\Components\TextInput;
use Filament\Forms\Components\Toggle;
use Filament\Schemas\Schema;

/**
 * Add / Edit Party Type form: a unique name and the two flags that decide how its parties are
 * treated (same rules as the classic modals). A built-in type keeps its flags.
 */
class PartyTypeForm
{
    public static function configure(Schema $schema): Schema
    {
        $builtIn = fn (?PartyType $record): bool => (bool) $record?->isBuiltIn();

        return $schema
            ->components([
                FormGrid::make([
                    TextInput::make('name')
                        ->label('Name')
                        ->required()
                        ->maxLength(100)
                        ->unique(ignoreRecord: true)
                        ->validationMessages(['unique' => 'Duplicate Party Type'])
                        ->dehydrateStateUsing(fn (?string $state) => trim((string) $state))
                        ->columnSpan(FormGrid::WIDE),

                    Toggle::make('is_partner')
                        ->label('Partners & Equities')
                        ->helperText('Shown in the Partners & Equities block of the balance sheet instead of Party Balances.')
                        ->default(false)
                        ->disabled($builtIn),

                    Toggle::make('no_trn')
                        ->label('No TRN')
                        ->helperText('Like Retail: the TRN of these parties is cleared and locked.')
                        ->default(false)
                        ->disabled($builtIn),
                ]),
            ]);
    }
}

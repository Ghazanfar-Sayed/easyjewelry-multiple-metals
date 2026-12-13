<?php

namespace App\Filament\Resources\SubAccounts\Schemas;

use App\Filament\Resources\SubAccounts\SubAccountResource;
use App\Filament\Support\FormGrid;
use App\Models\SubAccount;
use Filament\Forms\Components\Select;
use Filament\Forms\Components\TextInput;
use Filament\Schemas\Components\Utilities\Get;
use Filament\Schemas\Schema;
use Illuminate\Validation\Rules\Unique;

/**
 * Add Sub Account form (legacy modals/modaladdsubaccount.php).
 * Unique key (name, type) -> "Duplicate Sub Account".
 * The type is chosen once: its accounts take it, so it cannot change afterwards.
 */
class SubAccountForm
{
    public static function configure(Schema $schema): Schema
    {
        return $schema
            ->components([
                FormGrid::make([
                    TextInput::make('name')
                        ->label('Name')
                        ->required()
                        ->maxLength(200)
                        ->unique(
                            ignoreRecord: true,
                            modifyRuleUsing: fn (Unique $rule, Get $get) => $rule->where('type', (int) $get('type')),
                        )
                        ->validationMessages(['unique' => 'Duplicate Detail Type']),

                    Select::make('type')
                        ->label('Type')
                        ->options(fn (?SubAccount $record) => SubAccountResource::typeOptions($record ? (int) $record->type : null))
                        ->required()
                        ->live()
                        ->disabled(fn (string $operation): bool => $operation === 'edit'),
                ]),
            ]);
    }
}

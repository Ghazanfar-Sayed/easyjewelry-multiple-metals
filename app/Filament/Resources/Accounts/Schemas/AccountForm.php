<?php

namespace App\Filament\Resources\Accounts\Schemas;

use App\Filament\Resources\Accounts\AccountResource;
use App\Models\Account;
use App\Support\Legacy;
use Filament\Forms\Components\Select;
use Filament\Forms\Components\Textarea;
use Filament\Forms\Components\TextInput;
use Filament\Schemas\Components\Utilities\Get;
use Filament\Schemas\Components\Utilities\Set;
use Filament\Schemas\Schema;
use Illuminate\Validation\Rules\Unique;

/**
 * Add / Edit Account form (legacy modaladdaccount.php / modaleditaccount.php).
 *
 * The legacy type select mixed main types ("1") and sub accounts ("1-7"):
 * here it is split into a type select and an optional sub account select;
 * parentcategory = sub account id, or the type when none is chosen. Choosing a
 * sub account fills in its type and locks it (AccountResource::applyParentCategory()
 * holds the same rule on save).
 * Type, currency and branch were read-only in the edit modal.
 * Unique key (name, type, parentcategory, currency, branch) -> "Duplicate Account".
 */
class AccountForm
{
    public static function configure(Schema $schema): Schema
    {
        return $schema
            ->columns(2)
            ->components([
                TextInput::make('name')
                    ->label('Name')
                    ->required()
                    ->maxLength(200)
                    ->unique(
                        ignoreRecord: true,
                        modifyRuleUsing: fn (Unique $rule, Get $get) => $rule
                            ->where('type', (int) $get('type'))
                            ->where('parentcategory', (int) $get('subaccount') ?: (int) $get('type'))
                            ->where('currency', (int) $get('currency'))
                            ->where('branch', (int) $get('branch')),
                    )
                    ->validationMessages(['unique' => 'Duplicate Account']),

                Select::make('type')
                    ->label('Type')
                    ->options(fn (?Account $record) => AccountResource::typeOptions($record ? (int) $record->type : null))
                    ->required()
                    ->live()
                    ->helperText(fn (Get $get): ?string => $get('subaccount') ? 'Taken from the sub account.' : null)
                    // Read-only in the legacy edit modal (value still submitted), and whenever a sub account gives it.
                    ->disabled(fn (string $operation, Get $get): bool => $operation === 'edit' || (bool) $get('subaccount'))
                    ->dehydrated(),

                Select::make('subaccount')
                    ->label('Sub Account (optional)')
                    ->options(fn () => AccountResource::subAccountOptions())
                    ->placeholder('None: the type itself is the parent category')
                    ->live()
                    ->afterStateUpdated(function (Set $set, $state): void {
                        if ($state) {
                            $set('type', Account::subAccountType($state));
                        }
                    })
                    ->disabled(fn (string $operation): bool => $operation === 'edit')
                    ->dehydrated(),

                Textarea::make('description')
                    ->label('Description')
                    ->rows(3)
                    ->maxLength(2000)
                    ->columnSpanFull(),

                Select::make('currency')
                    ->label('Currency')
                    ->options(fn () => AccountResource::currencyOptions())
                    ->required()
                    ->live()
                    ->disabled(fn (string $operation): bool => $operation === 'edit')
                    ->dehydrated(),

                Select::make('branch')
                    ->label('Branch')
                    ->options(fn () => AccountResource::branchOptions())
                    ->default(fn () => Legacy::branch() === 0 ? null : Legacy::branch())
                    ->required()
                    ->live()
                    ->disabled(fn (string $operation): bool => $operation === 'edit')
                    ->dehydrated(),
            ]);
    }
}

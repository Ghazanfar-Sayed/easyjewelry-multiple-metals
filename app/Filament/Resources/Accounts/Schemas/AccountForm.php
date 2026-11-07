<?php

namespace App\Filament\Resources\Accounts\Schemas;

use App\Filament\Resources\Accounts\AccountResource;
use App\Models\Account;
use App\Support\Legacy;
use Filament\Forms\Components\Select;
use Filament\Forms\Components\Textarea;
use Filament\Forms\Components\TextInput;
use Filament\Forms\Components\Toggle;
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
 *
 * QuickBooks layout: Account Type, then Detail Type (the old "sub account", tbl_subaccount, offered
 * for the chosen type only), and "Is sub-account" with the parent account (tbl_account.parent_account):
 * an account of the same type and branch, at most Account::MAX_DEPTH levels deep. Unlike the type,
 * the parent can still change on edit, to anything but the account itself or its own sub-accounts.
 */
class AccountForm
{
    public static function configure(Schema $schema): Schema
    {
        return $schema
            ->columns(2)
            ->components([
                Select::make('type')
                    ->label('Account Type')
                    ->options(fn (?Account $record) => AccountResource::typeOptions($record ? (int) $record->type : null))
                    ->required()
                    ->live()
                    ->afterStateUpdated(function (Set $set, Get $get, $state): void {
                        // a parent of another type cannot stay
                        if ($get('parent_account') && ! array_key_exists((int) $get('parent_account'), Account::parentOptions($state, $get('branch')))) {
                            $set('parent_account', null);
                        }
                    })
                    ->helperText(fn (Get $get): ?string => $get('subaccount') ? 'Taken from the detail type.' : null)
                    // Read-only in the legacy edit modal (value still submitted), and whenever a sub account gives it.
                    ->disabled(fn (string $operation, Get $get): bool => $operation === 'edit' || (bool) $get('subaccount'))
                    ->dehydrated(),

                Select::make('subaccount')
                    ->label('Detail Type (optional)')
                    // the chosen type's detail types; all of them, with their type, while none is chosen
                    ->options(fn (Get $get) => AccountResource::subAccountOptions($get('subaccount') ? null : $get('type')))
                    ->placeholder('None: the account type itself')
                    ->live()
                    ->afterStateUpdated(function (Set $set, $state): void {
                        if ($state) {
                            $set('type', Account::subAccountType($state));
                        }
                    })
                    ->disabled(fn (string $operation): bool => $operation === 'edit')
                    ->dehydrated(),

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
                    ->validationMessages(['unique' => 'Duplicate Account'])
                    ->columnSpanFull(),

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
                    ->afterStateUpdated(function (Set $set, Get $get, $state): void {
                        if ($get('parent_account') && ! array_key_exists((int) $get('parent_account'), Account::parentOptions($get('type'), $state))) {
                            $set('parent_account', null);
                        }
                    })
                    ->disabled(fn (string $operation): bool => $operation === 'edit')
                    ->dehydrated(),

                // QuickBooks "Is sub-account": a Shareholders account has none and is none
                Toggle::make('is_subaccount')
                    ->label('Is sub-account')
                    ->helperText('List this account under a parent account of the same type: the parent total includes it.')
                    ->live()
                    ->afterStateUpdated(fn (Set $set, $state) => $state ? null : $set('parent_account', null))
                    ->hidden(fn (?Account $record) => $record?->isShareholders() ?? false)
                    ->columnSpanFull(),

                Select::make('parent_account')
                    ->label('Parent account')
                    ->options(fn (Get $get, ?Account $record) => Account::parentOptions($get('type'), $get('branch'), $record?->id))
                    ->searchable()
                    ->placeholder(fn (Get $get) => $get('type') ? 'Select the parent account' : 'Choose the account type first')
                    ->visible(fn (Get $get) => (bool) $get('is_subaccount'))
                    ->required(fn (Get $get) => (bool) $get('is_subaccount'))
                    ->rule(fn (Get $get, ?Account $record) => function (string $attribute, $value, \Closure $fail) use ($get, $record): void {
                        if ($error = Account::parentError($value, (int) $get('type'), (int) $get('branch'), $record?->id)) {
                            $fail($error);
                        }
                    })
                    ->columnSpanFull(),
            ]);
    }
}

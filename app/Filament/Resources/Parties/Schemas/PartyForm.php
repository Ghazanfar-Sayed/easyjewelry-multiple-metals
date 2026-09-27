<?php

namespace App\Filament\Resources\Parties\Schemas;

use App\Filament\Resources\Parties\PartyResource;
use App\Models\Party;
use App\Support\Legacy;
use Filament\Forms\Components\DatePicker;
use Filament\Forms\Components\Select;
use Filament\Forms\Components\Textarea;
use Filament\Forms\Components\TextInput;
use Filament\Schemas\Components\Section;
use Filament\Schemas\Components\Utilities\Get;
use Filament\Schemas\Components\Utilities\Set;
use Filament\Schemas\Schema;
use Illuminate\Validation\Rules\Unique;

/**
 * Add / Edit Party form (legacy modaladdparty.php / modaleditparty.php).
 *
 * - Retail parties (type 1) have no TRN: the field is cleared and locked.
 * - Currency and branch were read-only selects in the edit modal.
 * - The KYC block was only part of the add modal; the edit modal never
 *   touched those columns, so it is hidden on edit.
 * - Unique key (contact_number, currency, branch) -> "Duplicate Party".
 */
class PartyForm
{
    public static function configure(Schema $schema): Schema
    {
        return $schema
            ->columns(1)
            ->components([
                Section::make('Party')
                    ->columns(2)
                    ->components([
                        TextInput::make('party_name')
                            ->label('Party Name')
                            ->required()
                            ->maxLength(200),

                        Select::make('type')
                            ->label('Type')
                            ->options(function (?Party $record): array {
                                $options = PartyResource::TYPE_OPTIONS;
                                // Old rows may still carry the retired "Equities" code.
                                if ($record && (int) $record->type === 4) {
                                    $options[4] = 'Equities';
                                }

                                return $options;
                            })
                            ->default(1)
                            ->required()
                            ->live()
                            ->afterStateUpdated(function ($state, Set $set) {
                                if ((int) $state === 1) {
                                    $set('trn', '');
                                }
                            }),

                        Textarea::make('description')
                            ->label('Description')
                            ->rows(3)
                            ->maxLength(2000)
                            ->columnSpanFull(),

                        TextInput::make('contact_number')
                            ->label('Contact Number')
                            ->tel()
                            ->required()
                            ->maxLength(20)
                            ->unique(
                                ignoreRecord: true,
                                modifyRuleUsing: fn (Unique $rule, Get $get) => $rule
                                    ->where('currency', (int) $get('currency'))
                                    ->where('branch', (int) $get('branch')),
                            )
                            ->validationMessages(['unique' => 'Duplicate Party']),

                        TextInput::make('email')
                            ->label('Email')
                            ->email()
                            ->maxLength(50),

                        Select::make('currency')
                            ->label('Currency')
                            ->options(fn () => PartyResource::currencyOptions())
                            ->default(1)
                            ->required()
                            ->live()
                            // Read-only in the legacy edit modal (value still submitted).
                            ->disabled(fn (string $operation): bool => $operation === 'edit')
                            ->dehydrated(),

                        TextInput::make('trn')
                            ->label('TRN')
                            ->maxLength(15)
                            ->regex('/^[0-9]*$/')
                            ->validationMessages(['regex' => 'The TRN may only contain digits.'])
                            // Retail parties have no TRN (legacy: cleared + readonly).
                            ->disabled(fn (Get $get): bool => (int) $get('type') === 1)
                            ->dehydrated(),

                        Select::make('branch')
                            ->label('Branch')
                            ->options(fn () => PartyResource::branchOptions())
                            ->default(fn () => Legacy::branch() === 0 ? null : Legacy::branch())
                            ->required()
                            ->live()
                            // Read-only in the legacy edit modal (value still submitted).
                            ->disabled(fn (string $operation): bool => $operation === 'edit')
                            ->dehydrated(),
                    ]),

                Section::make('KYC')
                    ->description('Know-your-customer details (legacy add modal only).')
                    ->columns(2)
                    ->hiddenOn('edit')
                    ->components([
                        TextInput::make('placeofbirth')->label('Place of Birth')->maxLength(100),
                        DatePicker::make('birthday')->label('Birthday')->native(false)->displayFormat('d/m/Y'),
                        TextInput::make('pid')->label('Passport/ ID #')->maxLength(100),
                        TextInput::make('nationality')->label('Nationality')->maxLength(100),
                        Select::make('resedentialstatus')
                            ->label('Resedential Status')
                            ->options(self::valueOptions(['UAE Resident', 'UAE Citizen', 'Tourist'])),
                        TextInput::make('address')->label('Address')->maxLength(1000),
                        Select::make('sourceoffund')
                            ->label('Source of Fund/Wealth')
                            ->options(self::valueOptions(['Savings', 'Gift', 'Business', 'Salary'])),
                        Select::make('politicalconnection')
                            ->label('Political Connection')
                            ->options(self::valueOptions(['Yes', 'No'])),
                        Select::make('employmentstatus')
                            ->label('Employment Status')
                            ->options(self::valueOptions(['Employed', 'Self-employed', 'Unemployed'])),
                        TextInput::make('employmentdetails')->label('Employment Details')->maxLength(1000),
                    ]),
            ]);
    }

    /** Legacy <option> without a value attribute: the label is the stored value. */
    protected static function valueOptions(array $values): array
    {
        return array_combine($values, $values);
    }
}

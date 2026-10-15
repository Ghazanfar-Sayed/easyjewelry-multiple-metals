<?php

namespace App\Filament\Resources\Parties\Schemas;

use App\Filament\Resources\Parties\PartyResource;
use App\Models\Party;
use App\Models\PartyType;
use App\Support\Legacy;
use Closure;
use Filament\Forms\Components\DatePicker;
use Filament\Forms\Components\Select;
use Filament\Forms\Components\Textarea;
use Filament\Forms\Components\TextInput;
use Filament\Notifications\Notification;
use Filament\Schemas\Components\Section;
use Filament\Schemas\Components\Utilities\Get;
use Filament\Schemas\Components\Utilities\Set;
use Filament\Schemas\Schema;

/**
 * Add / Edit Party form (legacy modaladdparty.php / modaleditparty.php).
 *
 * - The type comes from tbl_party_type; parties of a "No TRN" type (Retail) have no TRN: the
 *   field is cleared and locked.
 * - Currency was a read-only select in the edit modal.
 * - Branch: one or more branches or "All Branches" (App\Models\Party), chosen by users who see every
 *   branch; editable, except the branches the party has records in.
 * - The KYC block was only part of the add modal; the edit modal never
 *   touched those columns, so it is hidden on edit.
 * - Same contact number + currency in a shared branch -> "Duplicate Party".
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
                            // tbl_party_type (Parties > Party Types)
                            ->options(fn () => PartyType::options())
                            ->default(PartyType::RETAIL)
                            ->required()
                            ->live()
                            ->afterStateUpdated(function ($state, Set $set) {
                                if (PartyType::hasNoTrn($state)) {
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
                            ->rules([fn (Get $get, ?Party $record): Closure => function (string $attribute, $value, Closure $fail) use ($get, $record) {
                                $branches = Party::chosenBranches($get('branches'), $record?->id);
                                if ($branches !== [] && Party::duplicateExists((string) $value, (string) $get('currency'), $branches, $record?->id)) {
                                    $fail('Duplicate Party');
                                }
                            }]),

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
                            // "No TRN" types (Retail) have no TRN (legacy: cleared + readonly).
                            ->disabled(fn (Get $get): bool => PartyType::hasNoTrn($get('type')))
                            ->dehydrated(),

                        Select::make('branches')
                            ->label('Branch')
                            ->multiple()
                            ->options(fn () => PartyResource::branchSelectOptions())
                            ->default(fn () => Party::canChooseBranches() ? [] : [(string) Legacy::branch()])
                            ->required()
                            ->live()
                            // Users tied to a branch keep it (Create/EditParty, Party::chosenBranches()).
                            ->disabled(fn (): bool => ! Party::canChooseBranches())
                            ->afterStateUpdated(fn (?array $state, ?array $old, Set $set, ?Party $record) => self::branchesUpdated($state, $old, $set, $record))
                            ->helperText(fn (?Party $record): ?string => ($locked = self::lockedBranches($record))
                                ? 'Has records in '.Party::namesOf($locked).', so it must stay in that branch.'
                                : null)
                            ->rules([fn (?Party $record): Closure => function (string $attribute, $value, Closure $fail) use ($record) {
                                if ($record && ($locked = Party::lockedBranchesRemoved($record->id, Party::chosenBranches($value, $record->id)))) {
                                    $fail('The party has records in '.Party::namesOf($locked).', so it must stay in that branch.');
                                }
                            }]),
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

    /**
     * "All Branches" replaces the single branches and the other way round; a branch the party has
     * records in is put back (with a warning when it was taken off).
     */
    protected static function branchesUpdated(?array $state, ?array $old, Set $set, ?Party $record): void
    {
        $all = (string) Party::ALL_BRANCHES;
        $state = array_map('strval', $state ?? []);
        $hadAll = in_array($all, array_map('strval', $old ?? []), true);

        if (in_array($all, $state, true) && ! $hadAll) {
            $set('branches', [$all]);

            return;
        }

        $branches = array_values(array_diff($state, [$all]));
        $missing = $record ? array_map('strval', Party::lockedBranchesRemoved($record->id, array_map('intval', $branches))) : [];
        if ($branches !== $state || $missing) {
            $set('branches', [...$branches, ...$missing]);
        }

        if ($missing && ! $hadAll) {
            Notification::make()->warning()->title('Branch in use')
                ->body('The party has records in '.Party::namesOf($missing).', so it must stay in that branch.')
                ->send();
        }
    }

    /** Party::lockedBranches() once per request (helper text of the live field). */
    protected static function lockedBranches(?Party $record): array
    {
        static $cache = [];

        return $record ? $cache[$record->id] ??= Party::lockedBranches($record->id) : [];
    }

    /** Legacy <option> without a value attribute: the label is the stored value. */
    protected static function valueOptions(array $values): array
    {
        return array_combine($values, $values);
    }
}

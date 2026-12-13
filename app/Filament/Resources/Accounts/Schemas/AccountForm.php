<?php

namespace App\Filament\Resources\Accounts\Schemas;

use App\Filament\Resources\Accounts\AccountResource;
use App\Filament\Resources\SubAccounts\SubAccountResource;
use App\Filament\Support\FormGrid;
use App\Models\Account;
use App\Models\Party;
use App\Models\SubAccount;
use App\Support\AccountCodes;
use App\Support\Legacy;
use Filament\Actions\Action;
use Filament\Forms\Components\DatePicker;
use Filament\Forms\Components\Select;
use Filament\Forms\Components\Textarea;
use Filament\Forms\Components\TextInput;
use Filament\Forms\Components\Toggle;
use Filament\Notifications\Notification;
use Filament\Schemas\Components\Utilities\Get;
use Filament\Schemas\Components\Utilities\Set;
use Filament\Schemas\Schema;
use Filament\Support\Exceptions\Halt;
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
 *
 * The "+" of the Detail Type select adds a detail type without leaving the form (QuickBooks "+ Add new");
 * editing, the detail type can still change, within the account's own type (Account::detailTypeError()).
 *
 * Adding an account also takes its opening (QuickBooks "Opening balance ... as of"): the signed
 * amount (currency_opening_balance), its date (opening_edit_date, the opening's date shown on Account
 * Openings) and the shareholder on the other side (opening_from_party), as the "Opening balance"
 * action (AccountOpeningAction) saves them; CreateAccount maps the fields onto those columns.
 */
class AccountForm
{
    public static function configure(Schema $schema): Schema
    {
        return $schema
            ->components([
                FormGrid::make([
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
                        // the chosen type's detail types; all of them, with their type, while none is chosen.
                        // Editing: the account type is fixed, so only its own detail types (QuickBooks).
                        ->options(fn (Get $get, string $operation, ?Account $record) => $operation === 'edit' && $record
                            ? AccountResource::editSubAccountOptions($record)
                            : AccountResource::subAccountOptions($get('subaccount') ? null : $get('type')))
                        ->placeholder('None: the account type itself')
                        ->live()
                        ->afterStateUpdated(function (Set $set, $state): void {
                            if ($state) {
                                $set('type', Account::subAccountType($state));
                            }
                        })
                        ->rule(fn (string $operation, ?Account $record) => function (string $attribute, $value, \Closure $fail) use ($operation, $record): void {
                            if ($operation === 'edit' && $record && ($error = Account::detailTypeError((int) $record->type, $value, $record->parentcategory))) {
                                $fail($error);
                            }
                        })
                        // QuickBooks "+ Add new" in the Detail Type list: add one without leaving the account
                        ->createOptionForm(fn (string $operation, ?Account $record): array => self::detailTypeFields($operation, $record))
                        ->createOptionUsing(fn (array $data, string $operation, ?Account $record): int => self::addDetailType($data, $operation, $record))
                        ->createOptionModalHeading('Add detail type')
                        ->createOptionAction(fn (Action $action) => $action
                            ->tooltip('Add a new detail type')
                            ->fillForm(fn (Select $component, ?Account $record): array => [
                                'type' => $record ? (int) $record->type : ($component->makeGetUtility()('type') ?: null),
                            ])
                            ->visible(fn (): bool => self::canAddDetailType()))
                        ->helperText(fn (string $operation, ?Account $record): ?string => self::canAddDetailType() && ! self::detailTypeLocked($operation, $record)
                            ? 'Not in the list? Click + to add a new detail type right here.'
                            : null)
                        // a Shareholders account has none; any other account may change it within its own type
                        ->disabled(fn (string $operation, ?Account $record): bool => self::detailTypeLocked($operation, $record))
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
                        ->columnSpan(FormGrid::WIDE),

                    // FTA plan R1.4: the QuickBooks account number — optional, unique when set, used as the
                    // account's ID in the General Ledger and the FTA Audit File (App\Support\AccountCodes).
                    // A Shareholders account takes the Shareholders number of the Account Numbers page.
                    TextInput::make('code')
                        ->label('Account No.')
                        ->placeholder('e.g. 1010')
                        ->helperText('Optional. Shown before the name ("1010 · Cash") and used as the account ID in the General Ledger and the FTA Audit File.')
                        ->maxLength(AccountCodes::MAX_LENGTH)
                        ->nullable()
                        ->dehydrateStateUsing(fn ($state) => AccountCodes::normalize($state))
                        ->rule(fn (?Account $record) => function (string $attribute, $value, \Closure $fail) use ($record): void {
                            if ($error = AccountCodes::error($value, $record?->id)) {
                                $fail($error);
                            }
                        })
                        ->hidden(fn (?Account $record, Get $get) => ($record?->isShareholders() ?? false) || (int) $get('type') === Account::SHAREHOLDERS),

                    Textarea::make('description')
                        ->label('Description')
                        ->rows(3)
                        ->maxLength(2000)
                        ->columnSpan(FormGrid::WIDE),

                    Select::make('currency')
                        ->label('Currency')
                        ->options(fn () => AccountResource::currencyOptions())
                        ->default(fn () => AccountResource::defaultCurrencyId()) // AED on a new account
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
                        ->afterStateUpdated(function (Set $set, Get $get, $state, string $operation): void {
                            if ($get('parent_account') && ! array_key_exists((int) $get('parent_account'), Account::parentOptions($get('type'), $state))) {
                                $set('parent_account', null);
                            }
                            // the opening's shareholder belongs to the branch: start on its default one
                            if ($operation === 'create' && ! Party::isShareholderOf($get('opening_from_party'), $state)) {
                                $set('opening_from_party', Party::defaultShareholder($state));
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
                        ->columnSpan(FormGrid::WIDE),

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
                        ->columnSpan(FormGrid::WIDE),

                    // QuickBooks "Opening balance ... as of": only when adding an account (afterwards the
                    // "Opening balance" action of the list edits it). A Shareholders account has none:
                    // its openings are on its partner parties.
                    TextInput::make('opening_balance')
                        ->label('Opening balance')
                        // signed, as fetchaccountbals() reads it: negative is a credit opening
                        ->numeric()
                        ->step(1 / (10 ** (int) cfg('amount_accuracy', 2)))
                        ->placeholder('0')
                        ->suffix(fn (Get $get): ?string => $get('currency') ? (string) fetchcurrencyabb($get('currency')) : null)
                        ->helperText('Positive is a debit, negative a credit.')
                        ->live(onBlur: true)
                        ->visible(fn (string $operation, Get $get): bool => self::takesOpening($operation, $get)),

                    DatePicker::make('opening_date')
                        ->label('As of')
                        ->native(false)
                        ->displayFormat('d/m/Y')
                        ->default(fn () => date('Y-m-d'))
                        ->required(fn (Get $get): bool => self::hasOpening($get))
                        ->visible(fn (string $operation, Get $get): bool => self::takesOpening($operation, $get)),

                    Select::make('opening_from_party')
                        ->label('Shareholder')
                        ->options(fn (Get $get): array => Party::shareholderOptions($get('branch')))
                        ->default(fn () => Party::defaultShareholder(Legacy::branch()))
                        ->helperText('The shareholder on the other side: a debit (positive) opening credits them, a credit (negative) one debits them.')
                        ->required(fn (Get $get): bool => self::hasOpening($get))
                        ->rule(fn (Get $get) => function (string $attribute, $value, \Closure $fail) use ($get): void {
                            $row = (object) ['branch' => (int) $get('branch'), 'opening_from_party' => 0, 'currency_opening_balance' => 0];
                            if ($error = Party::openingFromError((int) $value, $row, self::hasOpening($get))) {
                                $fail($error);
                            }
                        })
                        ->native(false)
                        ->visible(fn (string $operation, Get $get): bool => self::takesOpening($operation, $get)
                            && Party::shareholderOptions($get('branch')) !== [])
                        ->columnSpan(FormGrid::WIDE),
                ]),
            ]);
    }

    /** The account's detail type is fixed only for a Shareholders account (editing it). */
    private static function detailTypeLocked(string $operation, ?Account $record): bool
    {
        return $operation === 'edit' && ($record?->isShareholders() ?? false);
    }

    /** Adding a detail type is the Detail Types page's create permission (account.create). */
    private static function canAddDetailType(): bool
    {
        return SubAccountResource::canCreate();
    }

    /**
     * The "Add detail type" modal of the Detail Type select: the fields of the Detail Types page.
     * The type starts on the form's type; editing an account it is the account's own type and fixed.
     */
    private static function detailTypeFields(string $operation, ?Account $record): array
    {
        $locked = $operation === 'edit' && $record !== null;

        return [
            TextInput::make('name')
                ->label('Name')
                ->required()
                ->maxLength(200)
                ->unique(
                    table: 'tbl_subaccount',
                    column: 'name',
                    ignoreRecord: false, // the record is the account, not a detail type
                    modifyRuleUsing: fn (Unique $rule, Get $get) => $rule->where('type', $locked ? (int) $record->type : (int) $get('type')),
                )
                ->validationMessages(['unique' => SubAccount::DUPLICATE]),

            Select::make('type')
                ->label('Account Type')
                ->options(fn () => $locked
                    ? [(int) $record->type => accounttypename($record->type)]
                    : SubAccountResource::typeOptions())
                ->in($locked ? [(int) $record->type] : SubAccountResource::TYPE_OPTION_CODES)
                ->required()
                ->live()
                ->helperText($locked ? 'An account keeps its type: the new detail type is of the same type.' : null)
                ->disabled($locked)
                ->dehydrated(),
        ];
    }

    /** Saves the new detail type (tbl_subaccount); the select then shows it chosen. */
    private static function addDetailType(array $data, string $operation, ?Account $record): int
    {
        abort_unless(self::canAddDetailType(), 403);

        $type = $operation === 'edit' && $record ? (int) $record->type : (int) ($data['type'] ?? 0);
        $added = SubAccount::addInline((string) ($data['name'] ?? ''), $type);

        if (is_string($added)) {
            Notification::make()->danger()->title($added)->send();

            throw new Halt;
        }

        return $added;
    }

    /** The opening fields show on the add form, for any type but Shareholders. */
    private static function takesOpening(string $operation, Get $get): bool
    {
        return $operation === 'create' && (int) $get('type') !== Account::SHAREHOLDERS;
    }

    private static function hasOpening(Get $get): bool
    {
        return (float) $get('opening_balance') != 0;
    }
}

<?php

namespace App\Filament\Resources\Parties\Schemas;

use App\Filament\Resources\Parties\PartyResource;
use App\Filament\Support\FormGrid;
use App\Models\Party;
use App\Models\PartyType;
use App\Support\Countries;
use App\Support\EInvoiceCodes;
use App\Support\Emirates;
use App\Support\Legacy;
use App\Support\PartyContact;
use App\Support\PartyEInvoice;
use App\Support\PartyTax;
use App\Support\PhoneNumber;
use App\Support\TaxProfile;
use Closure;
use Filament\Forms\Components\DatePicker;
use Filament\Forms\Components\Placeholder;
use Filament\Forms\Components\Select;
use Filament\Forms\Components\Textarea;
use Filament\Forms\Components\TextInput;
use Filament\Forms\Components\Toggle;
use Filament\Schemas\Components\Fieldset;
use Filament\Schemas\Components\FusedGroup;
use Filament\Schemas\Components\Section;
use Filament\Schemas\Components\Utilities\Get;
use Filament\Schemas\Components\Utilities\Set;
use Filament\Schemas\Schema;
use Illuminate\Support\Facades\Blade;
use Illuminate\Support\HtmlString;
use Illuminate\Validation\ValidationException;

/**
 * Add / Edit Party form (legacy modaladdparty.php / modaleditparty.php).
 *
 * - The type comes from tbl_party_type; parties of a "No TRN" type (Retail) have no TRN: the
 *   field is cleared and locked.
 * - Currency was a read-only select in the edit modal.
 * - Branch: on add one or more branches or "All Branches" (users who see every branch), the party is
 *   added to each as its own row (CreateParty, Party::createInBranches()); on edit the branch (read-only
 *   in the legacy modal) can be changed while the party has no records in it.
 * - The KYC block is on both: the legacy edit modal never touched those columns although the add
 *   modal collects them and invoice.php prints them, so they could not be corrected once saved.
 * - Unique key (contact_number, currency, branch) -> "Duplicate Party" (on add: every chosen branch has it).
 * - $documentBranch: the add form opened from the party select of a document (AddPartyOption), which
 *   lists one branch only: the party goes into that branch, shown but not chosen.
 */
class PartyForm
{
    public static function configure(Schema $schema, ?int $documentBranch = null): Schema
    {
        return $schema
            ->columns(1)
            ->components([
                Section::make('Party')
                    ->gridContainer()
                    ->columns(FormGrid::COLUMNS)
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
                            // a default shareholder stays a partner party (value still submitted)
                            ->disabled(fn (?Party $record): bool => (bool) $record?->is_system)
                            ->dehydrated()
                            ->helperText(fn (?Party $record): ?string => $record?->is_system ? 'Default shareholder: it can be edited but not deleted, and it stays this type.' : null)
                            ->afterStateUpdated(function ($state, Set $set) {
                                if (PartyType::hasNoTrn($state)) {
                                    $set('trn', '');
                                    $set('vat_registered', false);
                                }
                            }),

                        Textarea::make('description')
                            ->label('Description')
                            ->rows(3)
                            ->maxLength(2000)
                            ->columnSpan(FormGrid::WIDE),

                        // the dialling code (UAE by default) and the digits after it, saved as one
                        // "+971501234567" (App\Support\PhoneNumber); the edit page splits it again
                        FusedGroup::make([
                            Select::make('contact_country')
                                ->hiddenLabel()
                                ->options(Countries::dialOptions())
                                ->searchable()
                                ->default(PhoneNumber::DEFAULT_COUNTRY)
                                // a number saved before the codes may stay without one
                                ->placeholder('No code')
                                ->required(fn (?Party $record): bool => ! ($record && PhoneNumber::hasNoCode($record->contact_number)))
                                ->live()
                                ->columnSpan(2),
                            TextInput::make('contact_number')
                                ->hiddenLabel()
                                ->tel()
                                ->placeholder('50 123 4567')
                                ->required()
                                ->maxLength(20)
                                ->rules([fn (Get $get, ?Party $record, string $operation): Closure => function (string $attribute, $value, Closure $fail) use ($get, $record, $operation) {
                                    [$number, $error] = PhoneNumber::fromInput((string) $get('contact_country'), $value, $record?->contact_number);
                                    if ($error !== null) {
                                        $fail($error);

                                        return;
                                    }
                                    // on add the branches that already have the party are skipped, so only all of them is a duplicate
                                    $branches = $operation === 'create' ? Party::chosenBranches($get('branches')) : [(int) $get('branch')];
                                    $taken = Party::branchesWithParty($number, (string) $get('currency'), $branches, $record?->id);
                                    if ($branches !== [] && count($taken) === count($branches)) {
                                        $fail('Duplicate Party');
                                    }
                                }])
                                ->columnSpan(3),
                        ])
                            ->label('Contact Number')
                            ->columns(5)
                            ->columnSpan(FormGrid::WIDE),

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
                            ->label(fn (Get $get): string => Countries::isUae($get('country')) ? 'TRN' : 'Tax Number')
                            // no maxlength: it dropped a 16th digit silently; the rule below refuses it with its reason
                            ->inputMode('numeric')
                            ->placeholder(fn (Get $get): string => Countries::isUae($get('country')) ? '15 digits' : 'Digits, at most 15')
                            ->regex('/^[0-9]*$/')
                            ->validationMessages(['regex' => 'The TRN may only contain digits.', 'required' => 'A VAT registered party needs its TRN.'])
                            // FTA plan F3: a UAE TRN is exactly 15 digits, a foreign tax number at most 15 (App\Support\PartyTax);
                            // a VAT registered party needs one
                            ->rules([fn (Get $get): Closure => function (string $attribute, $value, Closure $fail) use ($get) {
                                $value = trim((string) $value);
                                if ($value === '' || ! ctype_digit($value)) {
                                    return; // blank, or the regex rule says why
                                }
                                if (Countries::isUae($get('country'))) {
                                    if (! preg_match(TaxProfile::TRN_PATTERN, $value)) {
                                        $fail('The TRN must be exactly 15 digits.');
                                    }
                                } elseif (strlen($value) > 15) {
                                    $fail('The tax number may only contain digits (at most 15).');
                                }
                            }])
                            ->required(fn (Get $get): bool => (bool) $get('vat_registered') && ! PartyType::hasNoTrn($get('type')))
                            // "No TRN" types (Retail) have no TRN (legacy: cleared + readonly).
                            ->disabled(fn (Get $get): bool => PartyType::hasNoTrn($get('type')))
                            ->dehydrated()
                            ->live(onBlur: true), // the e-invoicing Peppol ID and badge follow it

                        Select::make('branches')
                            ->label('Branch')
                            ->multiple()
                            ->options(fn () => PartyResource::branchSelectOptions())
                            ->default(fn () => match (true) {
                                $documentBranch !== null => [(string) $documentBranch],
                                Party::canChooseBranches() => [],
                                default => [(string) Legacy::branch()],
                            })
                            ->required()
                            ->live()
                            // Users tied to a branch add parties to it (Party::chosenBranches()).
                            ->disabled(fn (): bool => $documentBranch !== null || ! Party::canChooseBranches())
                            ->afterStateUpdated(fn (?array $state, ?array $old, Set $set) => self::branchesUpdated($state, $old, $set))
                            ->visibleOn('create'),

                        Select::make('branch')
                            ->label('Branch')
                            ->options(fn () => PartyResource::branchOptions())
                            ->required()
                            ->live()
                            // Read-only in the legacy edit modal; now while the party has records in it (value still submitted).
                            ->disabled(fn (?Party $record): bool => ! Party::canChooseBranches() || self::branchLocked($record))
                            ->helperText(fn (?Party $record): ?string => match (true) {
                                (bool) $record?->is_system => 'Default shareholder: it stays in this branch.',
                                self::branchLocked($record) => 'Has records in this branch, so it cannot be moved.',
                                default => null,
                            })
                            ->dehydrated()
                            ->visibleOn('edit'),
                    ]),

                // FTA plan F3 (App\Support\PartyTax): location, VAT registration, reverse-charge
                // declaration and self-billing agreement
                Section::make('Tax')
                    ->description('Where the party is and whether it is VAT registered. Used for the tax codes of its invoices and bills, the VAT return and the FTA Audit File.')
                    ->columns(3)
                    ->collapsible()
                    ->components([
                        Select::make('country')
                            ->label('Country')
                            ->options(Countries::LIST)
                            ->default(Countries::UAE)
                            ->searchable()
                            ->required()
                            ->live()
                            ->afterStateUpdated(function ($state, Set $set) {
                                if (! Countries::isUae($state)) {
                                    $set('emirate', null);
                                }
                            }),

                        Select::make('emirate')
                            ->label('Emirate')
                            ->options(Emirates::LIST)
                            ->native(false)
                            ->live()
                            ->visible(fn (Get $get): bool => Countries::isUae($get('country'))),

                        Toggle::make('vat_registered')
                            ->label('VAT registered')
                            ->inline(false)
                            ->live()
                            ->disabled(fn (Get $get): bool => PartyType::hasNoTrn($get('type')))
                            ->helperText(fn (Get $get): ?string => Countries::isUae($get('country')) ? 'Registered with the FTA (needs its 15-digit TRN).' : 'Registered for VAT in its own country.'),

                        Fieldset::make('Reverse-charge declaration')
                            ->columns(3)
                            ->columnSpanFull()
                            ->visible(fn (Get $get): bool => (bool) $get('vat_registered') && Countries::isUae($get('country')))
                            ->schema([
                                DatePicker::make('rc_declaration_date')
                                    ->label('Signed On')
                                    ->native(false)->displayFormat('d/m/Y')
                                    ->required(fn (Get $get): bool => filled($get('rc_declaration_ref')) || filled($get('rc_declaration_expiry')))
                                    ->helperText('Gold, silver, platinum, diamonds and precious stones bought by a registered dealer to resell (Cabinet Decision 127/2024): no VAT is charged, the buyer accounts for it.'),
                                DatePicker::make('rc_declaration_expiry')
                                    ->label('Valid Until')
                                    ->native(false)->displayFormat('d/m/Y')
                                    ->afterOrEqual('rc_declaration_date')
                                    ->helperText('Blank = until withdrawn.'),
                                TextInput::make('rc_declaration_ref')
                                    ->label('Reference')
                                    ->maxLength(100)
                                    ->helperText('Upload the signed declaration as an attachment of the party.'),
                            ]),

                        // E-invoicing W0 (App\Support\PartyEInvoice, PINT-AE terms): the buyer data an e-invoice
                        // needs; the street is the KYC "Address"
                        Fieldset::make('E-invoicing')
                            ->columns(3)
                            ->columnSpanFull()
                            ->schema([
                                Placeholder::make('einvoice_ready')
                                    ->hiddenLabel()
                                    ->columnSpanFull()
                                    ->content(fn (Get $get): HtmlString => self::einvoiceBadge($get)),
                                TextInput::make('city')
                                    ->label('City')
                                    ->maxLength(PartyEInvoice::CITY_MAX)
                                    ->live(onBlur: true),
                                Select::make('legal_reg_type')
                                    ->label('Legal Registration Type')
                                    ->options(EInvoiceCodes::LEGAL_REGISTRATION_TYPES)
                                    ->native(false)
                                    ->live()
                                    ->required(fn (Get $get): bool => filled($get('legal_reg_id'))),
                                TextInput::make('legal_reg_id')
                                    ->label('Registration Number')
                                    ->placeholder('Licence / Emirates ID / passport no.')
                                    ->maxLength(PartyEInvoice::LEGAL_ID_MAX)
                                    ->live(onBlur: true),
                                TextInput::make('legal_reg_authority')
                                    ->label('Issuing Authority')
                                    ->placeholder('e.g. Dubai Economy and Tourism')
                                    ->maxLength(128)
                                    ->live(onBlur: true)
                                    ->visible(fn (Get $get): bool => $get('legal_reg_type') === EInvoiceCodes::LEGAL_REGISTRATION_WITH_AUTHORITY),
                                Select::make('legal_reg_country')
                                    ->label('Passport Issued By')
                                    ->options(Countries::LIST)
                                    ->searchable()
                                    ->live()
                                    ->visible(fn (Get $get): bool => $get('legal_reg_type') === EInvoiceCodes::LEGAL_REGISTRATION_WITH_COUNTRY),
                                Placeholder::make('peppol_id')
                                    ->label('Peppol ID')
                                    ->content(fn (Get $get): string => PartyEInvoice::peppolId($get('trn')) ?? '—')
                                    ->helperText('0235: + the first 10 digits of the TRN (the TIN).'),

                                // Self-billing agreement (FTA plan F9; e-invoicing: App\Services\EInvoice\Readiness).
                                // Parties are not typed as suppliers, so every party has it. With an agreement
                                // covering a bill's / expense's / purchase return's date we issue the self-billed
                                // invoice / credit note for the supplier; "No" clears the fields (hidden = not saved).
                                Toggle::make('self_billing')
                                    ->label('Has self-billing agreement')
                                    ->inline(false)
                                    ->live()
                                    ->dehydrated(false)
                                    ->afterStateHydrated(fn (Toggle $component, ?Party $record) => $component->state(PartyEInvoice::hasAgreement((object) ['self_billing_ref' => $record?->self_billing_ref])))
                                    ->helperText('For a supplier whose purchases you invoice yourself (it is the seller: it needs the data above).'),
                                Placeholder::make('self_billing_ready')
                                    ->hiddenLabel()
                                    ->columnSpan(2)
                                    ->visible(fn (Get $get): bool => (bool) $get('self_billing'))
                                    ->content(fn (Get $get): HtmlString => self::selfBillingBadge($get)),
                                TextInput::make('self_billing_ref')
                                    ->label('Agreement / FTA Approval Ref')
                                    ->maxLength(100)
                                    ->live(onBlur: true)
                                    ->visible(fn (Get $get): bool => (bool) $get('self_billing'))
                                    ->required(fn (Get $get): bool => (bool) $get('self_billing')),
                                DatePicker::make('self_billing_from')
                                    ->label('Valid From')
                                    ->native(false)->displayFormat('d/m/Y')
                                    ->visible(fn (Get $get): bool => (bool) $get('self_billing'))
                                    ->required(fn (Get $get): bool => (bool) $get('self_billing')),
                                DatePicker::make('self_billing_to')
                                    ->label('Valid To')
                                    ->native(false)->displayFormat('d/m/Y')
                                    ->visible(fn (Get $get): bool => (bool) $get('self_billing'))
                                    ->afterOrEqual('self_billing_from')
                                    ->helperText('Blank = until ended.'),
                            ]),
                    ]),

                Section::make('KYC')
                    ->description('Know-your-customer details; these print on the invoice.')
                    ->gridContainer()
                    ->columns(FormGrid::COLUMNS)
                    ->components([
                        TextInput::make('placeofbirth')->label('Place of Birth')->maxLength(100),
                        DatePicker::make('birthday')->label('Birthday')->native(false)->displayFormat('d/m/Y'),
                        TextInput::make('pid')->label('Passport/ ID #')->maxLength(100),
                        // a country of the list (the name is stored), the UAE on add; a value typed
                        // before the list stays as its own option
                        Select::make('nationality')
                            ->label('Nationality')
                            ->options(fn (?Party $record): array => Countries::nationalityOptions($record?->nationality))
                            ->searchable()
                            ->default(Countries::LIST[Countries::UAE]),
                        Select::make('resedentialstatus')
                            ->label('Resedential Status')
                            ->options(self::valueOptions(['UAE Resident', 'UAE Citizen', 'Tourist'])),
                        TextInput::make('address')->label('Address')->maxLength(1000)
                            ->helperText('Also the street of the e-invoice address.')->live(onBlur: true),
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
     * The tax profile as tbl_party columns (App\Support\PartyTax; nullable dates stay null), merged
     * into the saved data. The form validates the same rules; this is the server-side check.
     */
    public static function withTax(array $data): array
    {
        $input = $data;
        foreach (['rc_declaration_date', 'rc_declaration_expiry', 'self_billing_from', 'self_billing_to'] as $column) {
            $input[$column] = (string) ($data[$column] ?? '');
        }

        [$tax, $error] = PartyTax::fromInput($input, PartyType::hasNoTrn($data['type'] ?? null));
        if ($error !== null) {
            throw ValidationException::withMessages(['data.'.$error['field'] => $error['message']]);
        }

        // E-invoicing W0: the buyer data (App\Support\PartyEInvoice)
        [$einvoice, $einvoiceError] = PartyEInvoice::fromInput(array_intersect_key($data, PartyEInvoice::COLUMNS));
        if ($einvoiceError !== null) {
            throw ValidationException::withMessages(['data.'.$einvoiceError['field'] => $einvoiceError['message']]);
        }

        return array_merge($data, $tax, $einvoice);
    }

    /** E-invoicing W0: the live "E-invoice ready" / "data missing" badge of the form (nothing without a TRN). */
    protected static function einvoiceBadge(Get $get): HtmlString
    {
        $party = [
            'trn' => $get('trn'), 'address' => $get('address'), 'city' => $get('city'), 'country' => $get('country') ?: Countries::UAE,
            'emirate' => $get('emirate'), 'legal_reg_type' => $get('legal_reg_type'), 'legal_reg_id' => $get('legal_reg_id'),
            'legal_reg_authority' => $get('legal_reg_authority'), 'legal_reg_country' => $get('legal_reg_country'),
        ];
        $badge = PartyEInvoice::badge($party);
        if ($badge === null) {
            return new HtmlString('<span style="color:#6b7280;font-size:.85rem">A party with a TRN gets e-invoices: it needs the address (KYC "Address"), city, emirate and a legal registration.</span>');
        }

        return new HtmlString(Blade::render(
            '<x-filament::badge :color="$color" title="{{ $tip }}">{{ $label }}</x-filament::badge> <span style="color:#6b7280;font-size:.85rem">{{ $tip }}</span>',
            ['color' => $badge['color'], 'label' => $badge['label'], 'tip' => $badge['tooltip']],
        ));
    }

    /** Self-billing: the live "Self-billing ready" / "data missing" badge (App\Support\PartyEInvoice::missingAsSupplier()). */
    protected static function selfBillingBadge(Get $get): HtmlString
    {
        $badge = PartyEInvoice::selfBillingBadge([
            'self_billing_ref' => (string) ($get('self_billing_ref') ?: '-'), // the toggle is on: judge the supplier data
            'trn' => $get('trn'), 'address' => $get('address'), 'city' => $get('city'), 'country' => $get('country') ?: Countries::UAE,
            'emirate' => $get('emirate'), 'legal_reg_type' => $get('legal_reg_type'), 'legal_reg_id' => $get('legal_reg_id'),
            'legal_reg_authority' => $get('legal_reg_authority'), 'legal_reg_country' => $get('legal_reg_country'),
            'vat_registered' => $get('vat_registered') ? 1 : 0,
        ]);

        return new HtmlString(Blade::render(
            '<x-filament::badge :color="$color" title="{{ $tip }}">{{ $label }}</x-filament::badge> <span style="color:#6b7280;font-size:.85rem">{{ $tip }}</span>',
            ['color' => $badge['color'], 'label' => $badge['label'], 'tip' => $badge['tooltip']],
        ));
    }

    /**
     * The dialling code + number as the stored contact_number and the nationality checked against
     * the country list (App\Support\PartyContact), the server-side check of what the form validates.
     * $record is the edited party (null on add).
     */
    public static function withContact(array $data, ?Party $record = null): array
    {
        [$contact, $error] = PartyContact::fromInput(
            array_key_exists('contact_country', $data) ? (string) $data['contact_country'] : null,
            $data['contact_number'] ?? '',
            $data['nationality'] ?? '',
            $record,
        );
        if ($error !== null) {
            throw ValidationException::withMessages(['data.'.$error['field'] => $error['message']]);
        }
        unset($data['contact_country']);

        return array_merge($data, $contact);
    }

    /** The stored contact_number split into the form's picker and number (the edit page). */
    public static function splitContact(array $data): array
    {
        [$data['contact_country'], $data['contact_number']] = PhoneNumber::split($data['contact_number'] ?? '');

        return $data;
    }

    /** "All Branches" replaces the single branches and the other way round. */
    protected static function branchesUpdated(?array $state, ?array $old, Set $set): void
    {
        $all = (string) Party::ALL_BRANCHES;
        $state = array_map('strval', $state ?? []);
        if (! in_array($all, $state, true) || count($state) === 1) {
            return;
        }

        $hadAll = in_array($all, array_map('strval', $old ?? []), true);
        $set('branches', $hadAll ? array_values(array_diff($state, [$all])) : [$all]);
    }

    /** Party::branchLocked() once per request (disabled + helper text of the live form). */
    protected static function branchLocked(?Party $record): bool
    {
        static $cache = [];

        return $record ? $cache[$record->id] ??= Party::branchLocked($record) : false;
    }

    /** Legacy <option> without a value attribute: the label is the stored value. */
    protected static function valueOptions(array $values): array
    {
        return array_combine($values, $values);
    }
}

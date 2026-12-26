<?php

namespace App\Filament\Resources\FixMetals\Schemas;

use App\Filament\Resources\Parties\Support\AddPartyOption;
use App\Filament\Support\ClosingDateFields;
use App\Filament\Support\EditGuardField;
use App\Filament\Support\HedgeVoucherMessageField;
use App\Filament\Support\TransactionMath;
use App\Models\FixMetal;
use App\Support\DocumentFixing;
use App\Support\HedgeFixingVoucher;
use App\Support\HedgeVoucherMessage;
use App\Support\Legacy;
use App\Support\Metal;
use Filament\Forms\Components\DatePicker;
use Filament\Forms\Components\Hidden;
use Filament\Forms\Components\Select;
use Filament\Forms\Components\TextInput;
use Filament\Infolists\Components\TextEntry;
use Filament\Schemas\Components\Grid;
use Filament\Schemas\Components\Utilities\Get;
use Filament\Schemas\Components\Utilities\Set;
use Filament\Schemas\Schema;
use Illuminate\Validation\Rule;

/**
 * Fix Metal / Edit Fixing (legacy fixmetal.php / editfixing.php): the form of the modals of
 * Actions\FixMetalActions.
 *
 * Legacy behaviours reproduced:
 *  - branch from ?branch= (or the user's branch), chosen first by all-branch users, fixed on edit;
 *  - type 0 = Buy (Currency to Metal, the default), 1 = Sell (Metal to Currency);
 *  - Rate (Ounce) preset with fetchgoldrate() (a fixing of another metal: that metal's own rate,
 *    defaultOzRate()); the hidden Rate (g) and $/AED exchange rate are still stored
 *    (metalgrate = ozToG(metalozrate, metalexchangerate), metalexchangerate = $usd_aed_rate);
 *  - the party sets the currency and the party-currency exchange rate (ajaxgetpartybal[3..5]);
 *  - amount = ((pweight / grams_per_ounce_rate) * metalozrate) / exchangerate, recomputed whenever
 *    pweight, ounce rate or exchange rate change; editable on entry (the legacy input was not
 *    read-only there, an override is kept), read-only on edit exactly like editfixing.php;
 *  - party balance box (includes/partybalance.php).
 */
class FixMetalForm
{
    public const TYPES = [0 => 'Buy (Currency to Metal)', 1 => 'Sell (Metal to Currency)'];

    public static function configure(Schema $schema): Schema
    {
        $exchangeAccuracy = TransactionMath::exchangeRateAccuracy();
        $weightAccuracy = TransactionMath::weightAccuracy();
        $amountAccuracy = TransactionMath::amountAccuracy();

        $recomputeAmount = fn (Get $get, Set $set) => $set('amount', TransactionMath::fixMetalAmount(
            $get('pweight'), $get('metalozrate'), $get('exchangerate')
        ));

        return $schema
            ->columns(1)
            ->components([
                // concurrent edit protection of the Edit modal (FixMetalActions::edit)
                EditGuardField::make(),
                Grid::make(['default' => 1, 'md' => 6])
                    ->components([
                        Select::make('branch')
                            ->label('Branch')
                            ->options(fn () => TransactionMath::branchOptions())
                            ->default(fn () => TransactionMath::defaultBranch())
                            ->required()
                            ->live()
                            ->rule(fn () => Rule::in(array_keys(TransactionMath::branchOptions())))
                            ->disabled(fn (string $operation): bool => $operation === 'edit' || Legacy::branch() !== 0)
                            ->dehydrated()
                            ->afterStateUpdated(function (Set $set) {
                                $set('party', null);
                                $set('currency', null);
                            })
                            ->columnSpan(2),

                        Select::make('type')
                            ->label('Type')
                            ->options(self::TYPES)
                            ->placeholder('Select Type')
                            ->default(0)
                            ->required()
                            ->columnSpan(2),

                        // the metal type (App\Support\Metal; one the branch trades): which sheet of the Trial Balance this fixing is on
                        Select::make('metal_type_id')
                            ->label('Metal')
                            ->options(fn (Get $get, $state) => Metal::options($get('branch')) + array_intersect_key(Metal::options(), [(int) $state => true]))
                            ->default(Metal::GOLD)
                            ->selectablePlaceholder(false)
                            ->required()
                            ->live()
                            // a fixing is for one metal at its own rate: picking another metal re-defaults the rate
                            ->afterStateUpdated(function ($state, Get $get, Set $set) use ($recomputeAmount) {
                                $oz = self::defaultOzRate($state, $get('metalexchangerate'));
                                $set('metalozrate', $oz);
                                $set('metalgrate', TransactionMath::ozToG($oz ?? 0, $get('metalexchangerate')));
                                $recomputeAmount($get, $set);
                            })
                            ->visible(fn (?FixMetal $record): bool => self::linkedTo($record) === null && ! Metal::goldOnly())
                            // hidden on a gold only site, but still saved; a document's fixing keeps its own metal
                            ->dehydratedWhenHidden(fn (?FixMetal $record): bool => self::linkedTo($record) === null)
                            ->columnSpan(2),

                        // a fixing raised from an invoice / a bill: its document's only fixing follows the
                        // document's items, one of its per-metal fixings is of its own metal (DocumentFixing)
                        TextEntry::make('metal_follows')
                            ->label('Metal')
                            ->state(fn (?FixMetal $record): string => (string) DocumentFixing::linkLabel($record))
                            ->visible(fn (?FixMetal $record): bool => self::linkedTo($record) !== null)
                            ->columnSpan(2),

                        TextInput::make('id')
                            ->label('Fixing #')
                            ->default(fn () => TransactionMath::nextId('tbl_fix_metal'))
                            ->readOnly()
                            ->dehydrated(false)
                            ->columnSpan(2),

                        TextInput::make('fixingrefnumber')
                            ->label('Fixing Ref')
                            ->maxLength(200)
                            ->columnSpan(2),

                        TextInput::make('metalozrate')
                            ->label('Rate (Ounce)')
                            ->numeric()
                            ->minValue(0)
                            ->step(1 / (10 ** $exchangeAccuracy))
                            ->suffix('$')
                            ->default(fn () => TransactionMath::defaultOzRate())
                            ->required()
                            ->live(onBlur: true)
                            ->afterStateUpdated(function ($state, Get $get, Set $set) use ($recomputeAmount) {
                                $set('metalgrate', TransactionMath::ozToG($state, $get('metalexchangerate')));
                                $recomputeAmount($get, $set);
                            })
                            ->columnSpan(2),

                        // visibility:hidden on the legacy page, still submitted.
                        Hidden::make('metalgrate')
                            ->default(fn () => TransactionMath::defaultGRate() ?? 0),
                        Hidden::make('metalexchangerate')
                            ->default(fn () => TransactionMath::roundExchange(TransactionMath::usdAedRate())),

                        DatePicker::make('date')
                            ->label('Date')
                            ->native(false)
                            ->displayFormat('d/m/Y')
                            ->default(fn () => date('Y-m-d'))
                            ->required()
                            ->columnSpan(2),

                        AddPartyOption::on(Select::make('party')
                            ->label('Party')
                            ->options(fn (Get $get) => TransactionMath::partyOptions($get('branch')))
                            ->placeholder('Select Party')
                            ->searchable()
                            ->required()
                            ->live()
                            ->afterStateUpdated(function ($state, Get $get, Set $set) use ($recomputeAmount) {
                                if ($state === null || $state === '') {
                                    $set('currency', null);

                                    return;
                                }
                                $bal = TransactionMath::partyBalance($state);
                                $set('currency', $bal[3]);
                                $set('exchangerate', TransactionMath::roundExchange($bal[5]));
                                $recomputeAmount($get, $set);
                            })
                            ->columnSpan(2), hint: true),

                        Select::make('currency')
                            ->label('Currency')
                            ->options(fn () => TransactionMath::currencyAbbreviations())
                            ->disabled()
                            ->dehydrated()
                            ->required()
                            ->columnSpan(1),

                        TextInput::make('exchangerate')
                            ->label('Exchange Rate')
                            ->numeric()
                            ->minValue(0)
                            ->step(1 / (10 ** $exchangeAccuracy))
                            ->default(1)
                            ->required()
                            ->live(onBlur: true)
                            ->afterStateUpdated($recomputeAmount)
                            ->columnSpan(1),

                        TextInput::make('memo')
                            ->label('Memo')
                            ->maxLength(500)
                            ->columnSpanFull(),

                        // the customer message of this fixing's hedge voucher; a fixing raised by an invoice /
                        // bill / opening prints the document's message, entered on that document
                        HedgeVoucherMessageField::make()
                            ->visible(fn (?FixMetal $record): bool => $record === null || HedgeFixingVoucher::linkedDocument($record) === null),

                        TextInput::make('pweight')
                            ->label('Pure Weight')
                            ->numeric()
                            ->minValue(0)
                            ->step(1 / (10 ** $weightAccuracy))
                            ->suffix('g')
                            ->required()
                            ->live(onBlur: true)
                            ->afterStateUpdated($recomputeAmount)
                            ->columnSpan(3),

                        TextInput::make('amount')
                            ->label('Amount')
                            ->numeric()
                            ->step(1 / (10 ** $amountAccuracy))
                            ->suffix(fn (Get $get) => fetchcurrencyabb($get('currency') ?: 1))
                            ->readOnly(fn (string $operation): bool => $operation === 'edit')
                            ->dehydrated()
                            ->columnSpan(3),
                    ]),

                ClosingDateFields::passwordField(),

                TransactionMath::partyBalanceSection(),
            ]);
    }

    /** @return array<string, mixed> Legacy $_POST -> column mapping shared by create and edit. */
    public static function columns(array $data): array
    {
        return [
            'fixingrefnumber' => (string) ($data['fixingrefnumber'] ?? ''),
            'type' => (int) ($data['type'] ?? 0),
            'metalozrate' => TransactionMath::num($data['metalozrate'] ?? 0),
            'metalgrate' => TransactionMath::num($data['metalgrate'] ?? 0),
            'metalexchangerate' => TransactionMath::num($data['metalexchangerate'] ?? 0),
            'date' => todbdate($data['date'] ?? null),
            'party' => (int) ($data['party'] ?? 0),
            'currency' => (int) ($data['currency'] ?? 0),
            'exchangerate' => TransactionMath::num($data['exchangerate'] ?? 0),
            'memo' => (string) ($data['memo'] ?? ''),
            'pweight' => TransactionMath::roundWeight($data['pweight'] ?? 0),
            'amount' => TransactionMath::roundAmount($data['amount'] ?? 0),
        ] + (array_key_exists('metal_type_id', $data) ? ['metal_type_id' => Metal::normalise($data['metal_type_id'])] : [])
            // a stand-alone fixing's hedge voucher message (the field is not on a document fixing's form)
            + (array_key_exists(HedgeVoucherMessage::FIELD, $data) ? [HedgeVoucherMessage::FIELD => HedgeVoucherMessage::toStored($data[HedgeVoucherMessage::FIELD])] : []);
        // no Metal select on a fixing raised from a document: its stored metal is left alone
    }

    /**
     * The Rate (Ounce) a fixing of $metal starts from: Gold the navbar gold rate as before
     * (fetchgoldrate()), another metal its own rate per pure gram (Metal::rate()) in $ per ounce at the
     * form's $/AED rate; null while that rate is not set.
     */
    public static function defaultOzRate(mixed $metal, mixed $metalexchangerate = null): ?float
    {
        if (Metal::isGold($metal)) {
            return TransactionMath::defaultOzRate();
        }

        $rate = Metal::rate($metal);
        $exchange = TransactionMath::num($metalexchangerate) > 0 ? $metalexchangerate : TransactionMath::roundExchange(TransactionMath::usdAedRate());

        return $rate > 0 ? TransactionMath::gToOz($rate, $exchange) : null;
    }

    /** "Invoice #12" / "Bill #7" for a fixing raised from a document, null for a stand-alone one. */
    public static function linkedTo(?FixMetal $record): ?string
    {
        return match (true) {
            (int) ($record?->invoice_id ?? 0) > 0 => 'Invoice #'.(int) $record->invoice_id,
            (int) ($record?->bill_id ?? 0) > 0 => 'Bill #'.(int) $record->bill_id,
            (int) ($record?->opening_id ?? 0) > 0 => 'Opening #'.(int) $record->opening_id,
            // the fixing a Purchase Fixing voucher raises when its Fixing Type is Hedge
            (int) ($record?->purchase_fixing_id ?? 0) > 0 => 'Fixing & Premium #'.(int) $record->purchase_fixing_id,
            default => null,
        };
    }
}

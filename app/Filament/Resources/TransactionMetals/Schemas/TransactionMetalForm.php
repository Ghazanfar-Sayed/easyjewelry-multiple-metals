<?php

namespace App\Filament\Resources\TransactionMetals\Schemas;

use App\Filament\Resources\Parties\Support\AddPartyOption;
use App\Filament\Support\ClosingDateFields;
use App\Filament\Support\EditGuardField;
use App\Filament\Support\TransactionMath;
use App\Support\Legacy;
use App\Support\MetalTransactionKind;
use Closure;
use Filament\Forms\Components\DatePicker;
use Filament\Forms\Components\Repeater;
use Filament\Forms\Components\Repeater\TableColumn;
use Filament\Forms\Components\Select;
use Filament\Forms\Components\TextInput;
use Filament\Forms\Components\ToggleButtons;
use Filament\Schemas\Components\Grid;
use Filament\Schemas\Components\Section;
use Filament\Schemas\Components\Utilities\Get;
use Filament\Schemas\Components\Utilities\Set;
use Filament\Schemas\Schema;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\Rule;

/**
 * Enter / Edit Metal Transaction modal (legacy entertransactionm.php / edittransactionm.php, see
 * Actions\TransactionMetalActions).
 *
 * Legacy behaviours reproduced:
 *  - branch = the user's branch, chosen first by all-branch users, fixed on edit;
 *  - Rate (Ounce) preset with fetchgoldrate(); ounce <-> gram conversion through the $/AED rate
 *    (TransactionMath::ozToG / gToOz), exchange rate preset with $usd_aed_rate;
 *  - party / to-party lists = fetchselectparty($branch);
 *  - item lines: only non-barcodeable items (getavailableitemsfortransaction), picking one presets the
 *    purity with the item's actual purity and clears the weights; pure weight = gross weight x purity
 *    (read-only); every input rounded like the legacy AutoNumeric fields (weight accuracy, qty integer);
 *  - party balance box (includes/partybalance.php).
 *
 * Kind (App\Support\MetalTransactionKind, "Enter P2P Transaction" presets it, fixed on edit): a normal transaction asks
 * Type + Party (the company is the other side); a P2P asks From Party (`party`) -> To Party (`to_party`),
 * no Type, and the To list never offers the From party.
 */
class TransactionMetalForm
{
    public const TYPES = [1 => 'Pay', 2 => 'Receive'];

    private static function isP2p(Get $get): bool
    {
        return $get('kind') === MetalTransactionKind::P2P;
    }

    public static function configure(Schema $schema): Schema
    {
        $exchangeAccuracy = TransactionMath::exchangeRateAccuracy();
        $weightAccuracy = TransactionMath::weightAccuracy();
        $weightStep = 1 / (10 ** $weightAccuracy);

        return $schema
            ->columns(1)
            ->components([
                // concurrent edit protection of the Edit modal (TransactionMetalActions::edit)
                EditGuardField::make(),
                Grid::make(6)
                    ->components([
                        ToggleButtons::make('kind')
                            ->label('Kind')
                            ->options(MetalTransactionKind::OPTIONS)
                            ->inline()
                            ->default(MetalTransactionKind::NORMAL)
                            ->required()
                            ->live()
                            ->disabled(fn (string $operation): bool => $operation === 'edit')
                            ->dehydrated()
                            ->afterStateUpdated(function (Set $set) {
                                $set('type', null);
                                $set('party', null);
                                $set('to_party', null);
                            })
                            ->columnSpanFull(),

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
                                $set('to_party', null);
                            })
                            ->columnSpan(2),

                        TextInput::make('id')
                            ->label('Transaction #')
                            ->default(fn () => TransactionMath::nextId('tbl_transaction_metal_main'))
                            ->readOnly()
                            ->dehydrated(false)
                            ->columnSpan(2),

                        TextInput::make('transactionrefnumber')
                            ->label('Transaction Ref')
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
                            ->afterStateUpdated(fn ($state, Get $get, Set $set) => $set('metalgrate', TransactionMath::ozToG($state, $get('metalexchangerate'))))
                            ->columnSpan(2),

                        TextInput::make('metalgrate')
                            ->label('Rate (g)')
                            ->numeric()
                            ->minValue(0)
                            ->step(1 / (10 ** $exchangeAccuracy))
                            ->suffix(fn () => fetchcurrencyabb(1))
                            ->default(fn () => TransactionMath::defaultGRate())
                            ->required()
                            ->live(onBlur: true)
                            ->afterStateUpdated(fn ($state, Get $get, Set $set) => $set('metalozrate', TransactionMath::gToOz($state, $get('metalexchangerate'))))
                            ->columnSpan(2),

                        TextInput::make('metalexchangerate')
                            ->label('Exchange Rate')
                            ->numeric()
                            ->minValue(0)
                            ->step(1 / (10 ** $exchangeAccuracy))
                            ->suffix('$/AED')
                            ->default(fn () => TransactionMath::roundExchange(TransactionMath::usdAedRate()))
                            ->required()
                            ->live(onBlur: true)
                            ->columnSpan(2),

                        DatePicker::make('date')
                            ->label('Date')
                            ->native(false)
                            ->displayFormat('d/m/Y')
                            ->default(fn () => date('Y-m-d'))
                            ->required()
                            ->columnSpan(3),

                        Select::make('type')
                            ->label('Type')
                            ->options(self::TYPES)
                            ->placeholder('Select Type')
                            ->required()
                            ->visible(fn (Get $get): bool => ! self::isP2p($get))
                            ->columnSpan(3),

                        AddPartyOption::on(Select::make('party')
                            ->label(fn (Get $get): string => self::isP2p($get) ? 'From Party' : 'Party')
                            ->options(fn (Get $get) => TransactionMath::partyOptions($get('branch')))
                            ->placeholder(fn (Get $get): string => self::isP2p($get) ? 'Select From Party' : 'Select Party')
                            ->searchable()
                            ->required()
                            ->live()
                            ->afterStateUpdated(function ($state, Get $get, Set $set) {
                                if ($state !== null && (int) $get('to_party') === (int) $state) {
                                    $set('to_party', null);
                                }
                            })
                            ->columnSpan(3), hint: true),

                        AddPartyOption::on(Select::make('to_party')
                            ->label('To Party')
                            ->options(fn (Get $get) => array_diff_key(TransactionMath::partyOptions($get('branch')), [(int) $get('party') => true]))
                            ->placeholder('Select To Party')
                            ->searchable()
                            ->required()
                            ->live()
                            ->visible(fn (Get $get): bool => self::isP2p($get))
                            ->rule(fn (Get $get): Closure => function (string $attribute, $value, Closure $fail) use ($get) {
                                if ($value !== null && $value !== '' && (int) $value === (int) $get('party')) {
                                    $fail('From Party and To Party must be different.');
                                }
                            })
                            ->columnSpan(3), hint: true),

                        TextInput::make('memo')
                            ->label('Memo')
                            ->maxLength(500)
                            ->columnSpanFull(),
                    ]),

                Section::make('Items')
                    ->components([
                        Repeater::make('items')
                            ->hiddenLabel()
                            ->table([
                                TableColumn::make('Item')->markAsRequired(),
                                TableColumn::make('Purity')->markAsRequired(),
                                TableColumn::make('Quantity')->markAsRequired(),
                                TableColumn::make('Gross Weight')->markAsRequired(),
                                TableColumn::make('Pure Weight'),
                            ])
                            ->schema([
                                Select::make('item_id')
                                    ->label('Item')
                                    ->options(fn (Get $get, $state) => TransactionMath::nonBarcodeItemOptions($get('../../branch'), $state))
                                    ->placeholder('Select Item')
                                    ->searchable()
                                    ->required()
                                    ->live()
                                    ->afterStateUpdated(function ($state, Set $set) {
                                        $purity = $state ? DB::table('tbl_item')->where('id', (int) $state)->value('actual_purity') : null;
                                        $set('purity', $purity === null ? null : (float) $purity);
                                        $set('gweight', null);
                                        $set('pweight', null);
                                        $set('quantity', 0);
                                    }),
                                TextInput::make('purity')
                                    ->label('Purity')
                                    ->numeric()
                                    ->minValue(0)
                                    ->step($weightStep)
                                    ->required()
                                    ->live(onBlur: true)
                                    ->afterStateUpdated(fn (Get $get, Set $set) => $set('pweight', TransactionMath::pureWeight($get('gweight'), $get('purity')))),
                                TextInput::make('quantity')
                                    ->label('Quantity')
                                    ->numeric()
                                    ->integer()
                                    ->minValue(0)
                                    ->default(0)
                                    ->required(),
                                TextInput::make('gweight')
                                    ->label('Gross Weight')
                                    ->numeric()
                                    ->minValue(0)
                                    ->step($weightStep)
                                    ->required()
                                    ->live(onBlur: true)
                                    ->afterStateUpdated(fn (Get $get, Set $set) => $set('pweight', TransactionMath::pureWeight($get('gweight'), $get('purity')))),
                                TextInput::make('pweight')
                                    ->label('Pure Weight')
                                    ->numeric()
                                    ->readOnly()
                                    ->dehydrated(),
                            ])
                            ->defaultItems(0)
                            ->addActionLabel('Add Item')
                            ->reorderable(false)
                            ->columnSpanFull(),
                    ]),

                TransactionMath::partyBalanceSection(),

                ClosingDateFields::passwordField(),
            ]);
    }

    /**
     * Server-side copy of the legacy row calculations (AutoNumeric rounding + pweight = gweight x purity),
     * so the stored lines never depend on the browser.
     */
    public static function normaliseLines(array $items): array
    {
        $out = [];
        foreach ($items as $line) {
            $purity = TransactionMath::roundWeight($line['purity'] ?? 0);
            $gweight = TransactionMath::roundWeight($line['gweight'] ?? 0);
            $out[] = [
                'item_id' => (int) ($line['item_id'] ?? 0),
                'purity' => $purity,
                'quantity' => (int) TransactionMath::num($line['quantity'] ?? 0),
                'gweight' => $gweight,
                'pweight' => TransactionMath::pureWeight($gweight, $purity),
            ];
        }

        return $out;
    }
}

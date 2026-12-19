<?php

namespace App\Filament\Resources\PurchaseFixings\Schemas;

use App\Filament\Resources\Parties\Support\AddPartyOption;
use App\Filament\Support\BillItemPicker;
use App\Filament\Support\TransactionMath;
use App\Models\PurchaseFixing;
use App\Models\PurchaseFixingNumber;
use App\Services\PartyBalanceService;
use App\Support\Legacy;
use App\Support\Metal;
use App\Support\PurchaseFixingMath;
use App\Support\WeightUom;
use Filament\Forms\Components\DatePicker;
use Filament\Forms\Components\Repeater;
use Filament\Forms\Components\Repeater\TableColumn;
use Filament\Forms\Components\Select;
use Filament\Forms\Components\TextInput;
use Filament\Infolists\Components\TextEntry;
use Filament\Schemas\Components\Fieldset;
use Filament\Schemas\Components\Grid;
use Filament\Schemas\Components\Group;
use Filament\Schemas\Components\Section;
use Filament\Schemas\Components\Tabs;
use Filament\Schemas\Components\Tabs\Tab;
use Filament\Schemas\Components\Utilities\Get;
use Filament\Schemas\Components\Utilities\Set;
use Filament\Schemas\Schema;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\Rule;

/**
 * Purchase Fixing / Edit Purchase Fixing (the Classic /purchasefixing + /editpurchasefixing pages;
 * no legacy file).
 *
 * Every computed figure is worked out on the client for display only (the same
 * App\Support\PurchaseFixingMath the server saves with — PurchaseFixingWriter::normalize()
 * recomputes it): the per-gram rates at 8 decimals, net weight, metal / premium / stone values,
 * gross, net, outstanding and total. Stones (Stone Weight, Stone Rate in AED per gram) come off the
 * gross weight and are priced apart from the metal (App\Support\PurchaseFixingStone). The Metal Rate Definition and Premium Rate Definition groups are the
 * Classic page's modals as inline groups (UOM, Currency, Rate, @ exchange rate); the premium is
 * signed — positive adds to the metal value, negative subtracts.
 *
 * Arranged like the WinGold Next Purchase Fixing screen (structure only, the app's own look): a
 * three-column header, Item / Payment Detail tabs with Gross Weight | Rate | Amount columns, and a
 * three-column totals footer.
 */
class PurchaseFixingForm
{
    public static function configure(Schema $schema): Schema
    {
        $exchangeAccuracy = TransactionMath::exchangeRateAccuracy();
        $weightAccuracy = TransactionMath::weightAccuracy();
        $amountAccuracy = TransactionMath::amountAccuracy();
        $rateAccuracy = PurchaseFixingMath::RATE_ACCURACY;

        $num = fn (mixed $value) => TransactionMath::num($value);

        // display-only recalculation: the writer recomputes the same figures before saving
        $recompute = function (Get $get, Set $set) use ($num) {
            try {
                $metalAed = PurchaseFixingMath::metalRateAed($num($get('metal_rate')), $num($get('metal_rate_exch')), (string) ($get('rate_uom') ?? 'OZ'));
                $premiumAed = PurchaseFixingMath::premiumRateAed($num($get('premium_rate')), $num($get('premium_exch')), (string) ($get('premium_uom') ?? 'OZ'));
            } catch (\InvalidArgumentException) {
                return;
            }

            // stones come off the gross weight; Actual Pure Wt. left empty is the net (metal) weight
            $stoneWeight = $num($get('stone_weight'));
            $netWeight = PurchaseFixingMath::netWeight($num($get('gross_weight')), $stoneWeight);
            $weight = filled($get('pure_weight')) ? $num($get('pure_weight')) : $netWeight;

            $cash = 0.0;
            $other = 0.0;
            foreach (array_filter((array) $get('payments'), 'is_array') as $payment) {
                if ((int) ($payment['method'] ?? 0) === 1) {
                    $cash += $num($payment['amount'] ?? 0);
                } else {
                    $other += $num($payment['amount'] ?? 0);
                }
            }

            $set('net_weight', $netWeight);
            $set('metal_rate_aed', $metalAed);
            $set('premium_rate_aed', $premiumAed);
            $set('cash_payment', $cash);
            $set('other_payment', $other);

            $totals = PurchaseFixingMath::totals(
                $weight, $metalAed, $premiumAed,
                rounding: $num($get('rounding')), discount: $num($get('discount')), additionalCharges: $num($get('additional_charges')),
                cashPayment: $cash, otherPayment: $other,
                stoneWeight: $stoneWeight, stoneRate: $num($get('stone_rate')),
            );
            $set('metal_value', $totals['metal_value']);
            $set('premium_value', $totals['premium_value']);
            $set('stone_value', $totals['stone_value']);
            $set('gross_amount', $totals['gross_amount']);
            $set('net_amount', $totals['net_amount']);
            $set('outstanding', $totals['outstanding']);
            $set('total', $totals['total']);
        };

        $rateInput = function (string $name, string $label, int $accuracy) use ($recompute) {
            return TextInput::make($name)
                ->label($label)
                ->numeric()
                ->step(1 / (10 ** $accuracy))
                ->default(fn () => number_format(0, $accuracy, '.', ''))
                ->live(onBlur: true)
                ->afterStateUpdated($recompute);
        };

        $readOnlyAmount = function (string $name, string $label, int $accuracy, int $span = 1) {
            return TextInput::make($name)
                ->label($label)
                ->numeric()
                ->step(1 / (10 ** $accuracy))
                ->readOnly()
                ->dehydrated()
                ->columnSpan($span);
        };

        return $schema
            ->columns(1)
            ->components([
                // the header in three columns like the WinGold Next Purchase Fixing screen (structure only):
                // supplier + currency + balance | document no + references + fixing type | exchange rate + dates
                Section::make(fn (string $operation) => $operation === 'edit' ? 'Edit Fixing & Premium' : 'Fixing & Premium')
                    ->columns(['default' => 1, 'lg' => 3])
                    ->components([
                        Group::make([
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
                                }),
                            AddPartyOption::on(Select::make('party')
                                ->label(fn (Get $get) => (int) $get('position') === PurchaseFixing::POSITION_SELL ? 'Customer' : 'Supplier')
                                ->options(fn (Get $get) => TransactionMath::partyOptions($get('branch')))
                                ->placeholder(fn (Get $get) => (int) $get('position') === PurchaseFixing::POSITION_SELL ? 'Select Customer' : 'Select Supplier')
                                ->searchable()
                                ->required()
                                ->live()
                                ->afterStateUpdated(function ($state, Set $set) {
                                    if ($state === null || $state === '') {
                                        $set('currency', null);

                                        return;
                                    }
                                    // legacy ajaxgetpartybal: currency + exchange rate follow the party
                                    $bal = TransactionMath::partyBalance($state);
                                    $set('currency', $bal[3]);
                                    $set('exchangerate', TransactionMath::roundExchange($bal[5]));
                                }), hint: true),
                            Select::make('currency')
                                ->label('Currency')
                                ->options(fn () => TransactionMath::currencyAbbreviations())
                                ->disabled()
                                ->dehydrated()
                                ->required(),
                            TextEntry::make('party_balance_line')
                                ->label('Party Balance')
                                ->state(fn (Get $get) => self::partyBalanceLine($get('party'), $get('metal_type_id'))),
                        ]),
                        Group::make([
                            TextInput::make('id')
                                ->label('Document No')
                                ->default(fn (Get $get) => PurchaseFixingNumber::next($get('branch') ?? Legacy::branch()))
                                ->readOnly()
                                ->dehydrated(false),
                            TextInput::make('reference_number')
                                ->label('Reference No')
                                ->maxLength(200),
                            TextInput::make('terms_of_payment')
                                ->label('Terms of Payment')
                                ->maxLength(200),
                            Select::make('fixing_type')
                                ->label('Fixing Type')
                                ->options([
                                    PurchaseFixing::TYPE_NORMAL => 'Normal',
                                    PurchaseFixing::TYPE_HEDGE => 'Hedge',
                                ])
                                ->default(PurchaseFixing::TYPE_NORMAL)
                                ->selectablePlaceholder(false)
                                ->required()
                                ->live()
                                ->helperText('Hedge settles the fixed metal in money and raises its fixing (tbl_fix_metal).'),
                            // the Buy / Sell direction, like /fixmetal's Buy (Currency to Metal) / Sell (Metal to Currency)
                            Select::make('position')
                                ->label('Position')
                                ->options([
                                    PurchaseFixing::POSITION_BUY => 'Buy (Currency to Metal)',
                                    PurchaseFixing::POSITION_SELL => 'Sell (Metal to Currency)',
                                ])
                                ->default(PurchaseFixing::POSITION_BUY)
                                ->selectablePlaceholder(false)
                                ->required()
                                ->live(),
                        ]),
                        Group::make([
                            TextInput::make('exchangerate')
                                ->label('Exchange Rate')
                                ->numeric()
                                ->minValue(0)
                                ->step(1 / (10 ** $exchangeAccuracy))
                                ->default(1)
                                ->required()
                                ->live(onBlur: true),
                            DatePicker::make('date')
                                ->label('Document Date')
                                ->native(false)
                                ->displayFormat('d/m/Y')
                                ->default(fn () => date('Y-m-d'))
                                ->required(),
                            DatePicker::make('reference_date')
                                ->label('Reference Date')
                                ->native(false)
                                ->displayFormat('d/m/Y'),
                            DatePicker::make('due_date')
                                ->label('Due Date')
                                ->native(false)
                                ->displayFormat('d/m/Y'),
                        ]),
                    ]),

                Tabs::make('Detail')
                    ->contained()
                    ->tabs([
                        Tab::make('Item')
                            ->columns(['default' => 1, 'lg' => 3])
                            ->components([
                                Select::make('metal_type_id')
                                    ->label('Item Type')
                                    ->options(fn (Get $get, $state) => Metal::options($get('branch')) + array_intersect_key(Metal::options(), [(int) $state => true]))
                                    ->default(Metal::GOLD)
                                    ->selectablePlaceholder(false)
                                    ->required()
                                    ->live(), // the Party Balance line shows this metal's grams
                                Grid::make(['default' => 1, 'md' => 2])
                                    ->columnSpan(['default' => 1, 'lg' => 2])
                                    ->schema([
                                        Fieldset::make('Metal Rate Definition')
                                            ->columns(2)
                                            ->components([
                                                Select::make('rate_uom')
                                                    ->label('UOM')
                                                    ->options(WeightUom::options())
                                                    ->default('OZ')
                                                    ->selectablePlaceholder(false)
                                                    ->required()
                                                    ->live()
                                                    ->afterStateUpdated($recompute),
                                                Select::make('rate_currency')
                                                    ->label('Currency')
                                                    ->options(fn () => TransactionMath::currencyAbbreviations())
                                                    ->default(fn () => (int) (DB::table('tbl_currency')->where('primary_currency', 1)->value('id') ?? 1))
                                                    ->selectablePlaceholder(false)
                                                    ->required(),
                                                $rateInput('metal_rate', 'Rate', $rateAccuracy),
                                                $rateInput('metal_rate_exch', '@ Exchange Rate', $rateAccuracy)
                                                    ->default(fn () => number_format((float) cfg('usd_aed_rate', 3.674), PurchaseFixingMath::RATE_ACCURACY, '.', '')),
                                            ]),
                                        Fieldset::make('Premium Rate Definition')
                                            ->columns(2)
                                            ->components([
                                                Select::make('premium_uom')
                                                    ->label('UOM')
                                                    ->options(WeightUom::options())
                                                    ->default('OZ')
                                                    ->selectablePlaceholder(false)
                                                    ->required()
                                                    ->live()
                                                    ->afterStateUpdated($recompute),
                                                Select::make('premium_currency')
                                                    ->label('Currency')
                                                    ->options(fn () => TransactionMath::currencyAbbreviations())
                                                    ->default(fn () => (int) (DB::table('tbl_currency')->where('primary_currency', 1)->value('id') ?? 1))
                                                    ->selectablePlaceholder(false)
                                                    ->required(),
                                                $rateInput('premium_rate', 'Rate', $rateAccuracy)
                                                    ->helperText('A positive premium adds to the metal value, a negative premium subtracts.'),
                                                $rateInput('premium_exch', '@ Exchange Rate', $rateAccuracy)
                                                    ->default(fn () => number_format((float) cfg('usd_aed_rate', 3.674), PurchaseFixingMath::RATE_ACCURACY, '.', '')),
                                            ]),
                                    ]),

                                // Gross Weight | Rate | Amount, the stones on their own row in each column
                                // (the WinGold Item Details popup: Stone Weight / Stone Rate / Stone Value)
                                Group::make([
                                    TextInput::make('gross_weight')
                                        ->label('Gross Weight (GMS)')
                                        ->numeric()
                                        ->minValue(0)
                                        ->step(1 / (10 ** $weightAccuracy))
                                        ->suffix('g')
                                        ->required()
                                        ->live(onBlur: true)
                                        ->afterStateUpdated($recompute),
                                    TextInput::make('stone_weight')
                                        ->label('Stone Weight (GMS)')
                                        ->numeric()
                                        ->minValue(0)
                                        ->step(1 / (10 ** $weightAccuracy))
                                        ->suffix('g')
                                        ->default(0)
                                        ->live(onBlur: true)
                                        ->afterStateUpdated($recompute),
                                    TextInput::make('net_weight')
                                        ->label('Net Weight (GMS)')
                                        ->numeric()
                                        ->suffix('g')
                                        ->readOnly()
                                        ->dehydrated(false)
                                        ->helperText('Gross weight less the stones: the metal.'),
                                ]),
                                Group::make([
                                    $readOnlyAmount('metal_rate_aed', 'Metal Rate (AED/g)', $rateAccuracy),
                                    $readOnlyAmount('premium_rate_aed', 'Premium Rate (AED/g)', $rateAccuracy),
                                    TextInput::make('stone_rate')
                                        ->label('Stone Rate (AED/g)')
                                        ->numeric()
                                        ->minValue(0)
                                        ->step(1 / (10 ** $rateAccuracy))
                                        ->default(0)
                                        ->live(onBlur: true)
                                        ->afterStateUpdated($recompute),
                                ]),
                                Group::make([
                                    $readOnlyAmount('metal_value', 'Metal Value (AED)', $amountAccuracy),
                                    $readOnlyAmount('premium_value', 'Premium Value (AED)', $amountAccuracy),
                                    $readOnlyAmount('stone_value', 'Stone Value (AED)', $amountAccuracy),
                                    $readOnlyAmount('gross_amount', 'Total Amount (AED)', $amountAccuracy),
                                    $readOnlyAmount('net_amount', 'Net Amount (AED)', $amountAccuracy),
                                ]),

                                TextInput::make('memo')
                                    ->label('Notes')
                                    ->maxLength(500)
                                    ->columnSpanFull(),
                            ]),
                        Tab::make(fn (Get $get) => (int) $get('position') === PurchaseFixing::POSITION_SELL ? 'Receipt Detail' : 'Payment Detail')
                            ->components([
                                Repeater::make('payments')
                                    ->hiddenLabel()
                                    ->defaultItems(0)
                                    ->addActionLabel(fn (Get $get) => (int) $get('position') === PurchaseFixing::POSITION_SELL ? 'Add receipt' : 'Add payment')
                                    ->reorderable(false)
                                    ->live()
                                    ->afterStateUpdated($recompute)
                                    ->table([
                                        TableColumn::make('Method'),
                                        TableColumn::make('Bank'),
                                        TableColumn::make('Amount'),
                                    ])
                                    ->components([
                                        Select::make('method')
                                            ->options(BillItemPicker::PAYMENT_METHODS)
                                            ->default(1)
                                            ->required(),
                                        Select::make('bank_account')
                                            ->options(fn (Get $get) => BillItemPicker::bankAccountOptions($get('../../branch')))
                                            ->searchable(),
                                        TextInput::make('amount')
                                            ->numeric()
                                            ->minValue(0)
                                            ->step(1 / (10 ** $amountAccuracy))
                                            ->required(),
                                    ]),
                            ]),
                    ]),

                // the footer in three columns: pure weight | amounts | payments
                Section::make('Totals')
                    ->columns(['default' => 1, 'lg' => 3])
                    ->components([
                        Group::make([
                            TextInput::make('pure_weight')
                                ->label('Actual Pure Wt. (GMS)')
                                ->numeric()
                                ->minValue(0)
                                ->step(1 / (10 ** $weightAccuracy))
                                ->suffix('g')
                                ->helperText('Left empty it is the net weight (gross less the stones).')
                                ->live(onBlur: true)
                                ->afterStateUpdated($recompute),
                        ]),
                        Group::make([
                            $readOnlyAmount('gross_amount', 'Gross Amount (AED)', $amountAccuracy),
                            TextInput::make('rounding')
                                ->label('Rounding Amount (AED)')
                                ->numeric()
                                ->step(1 / (10 ** $amountAccuracy))
                                ->default(0)
                                ->live(onBlur: true)
                                ->afterStateUpdated($recompute),
                            TextInput::make('discount')
                                ->label('Discount (AED)')
                                ->numeric()
                                ->minValue(0)
                                ->step(1 / (10 ** $amountAccuracy))
                                ->default(0)
                                ->live(onBlur: true)
                                ->afterStateUpdated($recompute),
                            TextInput::make('additional_charges')
                                ->label('Add. Charges (AED)')
                                ->numeric()
                                ->minValue(0)
                                ->step(1 / (10 ** $amountAccuracy))
                                ->default(0)
                                ->live(onBlur: true)
                                ->afterStateUpdated($recompute),
                            // WinGold shows Net Amount twice; kept for exact match (the writer computes one)
                            $readOnlyAmount('net_amount', 'Net Amount (AED)', $amountAccuracy),
                        ]),
                        Group::make([
                            $readOnlyAmount('cash_payment', 'Cash Payment (AED)', $amountAccuracy),
                            $readOnlyAmount('other_payment', 'Other Payment (AED)', $amountAccuracy),
                            $readOnlyAmount('outstanding', 'Outstanding (AED)', $amountAccuracy),
                            $readOnlyAmount('total', 'Total Amount (AED)', $amountAccuracy),
                        ]),
                    ]),
            ]);
    }

    /**
     * The supplier's balance under the supplier, like the Classic page's Party Balance line:
     * money in the party's currency and pure grams of the voucher's metal, Dr / Cr.
     */
    public static function partyBalanceLine(int|string|null $party, int|string|null $metal): string
    {
        if ($party === null || $party === '') {
            return '-';
        }
        $bal = TransactionMath::partyBalance($party);
        $metalId = Metal::normalise($metal);
        $grams = (float) ((PartyBalanceService::metalBalances([(int) $party])[(int) $party] ?? [])[$metalId] ?? 0);
        $drcr = fn (float $v, int $dp) => number_format(abs($v), $dp).($v < 0 ? ' Cr' : ' Dr');

        return trim((string) $bal[4]).' '.$drcr((float) $bal[2], TransactionMath::amountAccuracy())
            .'  ·  '.strtoupper((string) (Metal::all()[$metalId]->name ?? '')).' : GMS '.$drcr($grams, TransactionMath::weightAccuracy());
    }
}

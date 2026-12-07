<?php

namespace App\Filament\Resources\PurchaseFixings\Schemas;

use App\Filament\Resources\Parties\Support\AddPartyOption;
use App\Filament\Support\BillItemPicker;
use App\Filament\Support\TransactionMath;
use App\Models\PurchaseFixing;
use App\Models\PurchaseFixingNumber;
use App\Support\Legacy;
use App\Support\Metal;
use App\Support\PurchaseFixingMath;
use App\Support\WeightUom;
use Filament\Forms\Components\DatePicker;
use Filament\Forms\Components\Repeater;
use Filament\Forms\Components\Repeater\TableColumn;
use Filament\Forms\Components\Select;
use Filament\Forms\Components\TextInput;
use Filament\Schemas\Components\Fieldset;
use Filament\Schemas\Components\Section;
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
 * recomputes it): the per-gram rates at 8 decimals, metal / premium values, gross, net,
 * outstanding and total. The Metal Rate Definition and Premium Rate Definition groups are the
 * Classic page's modals as inline groups (UOM, Currency, Rate, @ exchange rate); the premium is
 * signed — positive adds to the metal value, negative subtracts.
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

            $gross = $num($get('gross_weight'));
            $weight = filled($get('pure_weight')) ? $num($get('pure_weight')) : $gross;

            $cash = 0.0;
            $other = 0.0;
            foreach (array_filter((array) $get('payments'), 'is_array') as $payment) {
                if ((int) ($payment['method'] ?? 0) === 1) {
                    $cash += $num($payment['amount'] ?? 0);
                } else {
                    $other += $num($payment['amount'] ?? 0);
                }
            }

            $set('metal_rate_aed', $metalAed);
            $set('premium_rate_aed', $premiumAed);
            $set('cash_payment', $cash);
            $set('other_payment', $other);

            $totals = PurchaseFixingMath::totals(
                $weight, $metalAed, $premiumAed,
                rounding: $num($get('rounding')), discount: $num($get('discount')), additionalCharges: $num($get('additional_charges')),
                cashPayment: $cash, otherPayment: $other,
            );
            $set('metal_value', $totals['metal_value']);
            $set('premium_value', $totals['premium_value']);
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
                Section::make(fn (string $operation) => $operation === 'edit' ? 'Edit Fixing & Premium' : 'Fixing & Premium')
                    ->columns(6)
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

                        // the voucher's one metal (App\Support\DocumentMetal; one the branch trades)
                        Select::make('metal_type_id')
                            ->label('Metal')
                            ->options(fn (Get $get, $state) => Metal::options($get('branch')) + array_intersect_key(Metal::options(), [(int) $state => true]))
                            ->default(Metal::GOLD)
                            ->selectablePlaceholder(false)
                            ->required()
                            ->columnSpan(2),

                        // the next voucher number of the branch (PurchaseFixingNumber::next()), taken on save
                        TextInput::make('id')
                            ->label('Document No')
                            ->default(fn (Get $get) => PurchaseFixingNumber::next($get('branch') ?? Legacy::branch()))
                            ->readOnly()
                            ->dehydrated(false)
                            ->columnSpan(2),

                        Select::make('fixing_type')
                            ->label('Fixing Type')
                            ->options([
                                PurchaseFixing::TYPE_NORMAL => 'Normal',
                                PurchaseFixing::TYPE_HEDGE => 'Hedge',
                            ])
                            ->default(PurchaseFixing::TYPE_NORMAL)
                            ->selectablePlaceholder(false)
                            ->required()
                            ->helperText('Hedge settles the fixed metal in money and raises its fixing (tbl_fix_metal).')
                            ->columnSpan(2),

                        TextInput::make('reference_number')
                            ->label('Reference No')
                            ->maxLength(200)
                            ->columnSpan(2),

                        DatePicker::make('date')
                            ->label('Document Date')
                            ->native(false)
                            ->displayFormat('d/m/Y')
                            ->default(fn () => date('Y-m-d'))
                            ->required()
                            ->columnSpan(2),

                        DatePicker::make('reference_date')
                            ->label('Reference Date')
                            ->native(false)
                            ->displayFormat('d/m/Y')
                            ->columnSpan(2),

                        TextInput::make('terms_of_payment')
                            ->label('Terms of Payment')
                            ->maxLength(200)
                            ->columnSpan(2),

                        DatePicker::make('due_date')
                            ->label('Due Date')
                            ->native(false)
                            ->displayFormat('d/m/Y')
                            ->columnSpan(2),

                        AddPartyOption::on(Select::make('party')
                            ->label('Supplier')
                            ->options(fn (Get $get) => TransactionMath::partyOptions($get('branch')))
                            ->placeholder('Select Supplier')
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
                            ->columnSpan(1),

                        TextInput::make('memo')
                            ->label('Notes')
                            ->maxLength(500)
                            ->columnSpanFull(),
                    ]),

                Section::make('Item')
                    ->columns(4)
                    ->components([
                        TextInput::make('gross_weight')
                            ->label('Gross Weight (GMS)')
                            ->numeric()
                            ->minValue(0)
                            ->step(1 / (10 ** $weightAccuracy))
                            ->suffix('g')
                            ->required()
                            ->live(onBlur: true)
                            ->afterStateUpdated($recompute)
                            ->columnSpan(2),

                        Fieldset::make('Metal Rate Definition')
                            ->columns(4)
                            ->columnSpanFull()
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
                            ->columns(4)
                            ->columnSpanFull()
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

                        $readOnlyAmount('metal_rate_aed', 'Metal Rate (AED/g)', $rateAccuracy),
                        $readOnlyAmount('premium_rate_aed', 'Premium Rate (AED/g)', $rateAccuracy),
                        $readOnlyAmount('metal_value', 'Metal Value (AED)', $amountAccuracy),
                        $readOnlyAmount('premium_value', 'Premium Value (AED)', $amountAccuracy),
                        $readOnlyAmount('gross_amount', 'Total Amount (AED)', $amountAccuracy),
                        $readOnlyAmount('net_amount', 'Net Amount (AED)', $amountAccuracy),
                    ]),

                Section::make('Totals')
                    ->columns(4)
                    ->components([
                        TextInput::make('pure_weight')
                            ->label('Actual Pure Wt. (GMS)')
                            ->numeric()
                            ->minValue(0)
                            ->step(1 / (10 ** $weightAccuracy))
                            ->suffix('g')
                            ->helperText('Left empty it is the gross weight.')
                            ->live(onBlur: true)
                            ->afterStateUpdated($recompute),
                        $readOnlyAmount('gross_amount', 'Gross Amount (AED)', $amountAccuracy),
                        TextInput::make('rounding')
                            ->label('Rounding (AED)')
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
                        $readOnlyAmount('cash_payment', 'Cash Payment (AED)', $amountAccuracy),
                        $readOnlyAmount('other_payment', 'Other Payment (AED)', $amountAccuracy),
                        $readOnlyAmount('outstanding', 'Outstanding (AED)', $amountAccuracy),
                        $readOnlyAmount('total', 'Total Amount (AED)', $amountAccuracy),
                    ]),

                Section::make('Payment Detail')
                    ->components([
                        Repeater::make('payments')
                            ->hiddenLabel()
                            ->defaultItems(0)
                            ->addActionLabel('Add payment')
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

                TransactionMath::partyBalanceSection(),
            ]);
    }
}

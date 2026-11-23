<?php

namespace App\Filament\Resources\TransactionCurrencies\Schemas;

use App\Filament\Resources\TransactionCurrencies\Tables\TransactionCurrenciesTable;
use App\Filament\Support\ClosingDateFields;
use App\Filament\Support\EditGuardField;
use App\Filament\Support\InvoiceMath;
use App\Filament\Support\TransactionMath;
use App\Support\Legacy;
use App\Support\PaymentRate;
use Closure;
use Filament\Forms\Components\DatePicker;
use Filament\Forms\Components\Select;
use Filament\Forms\Components\TextInput;
use Filament\Schemas\Components\Grid;
use Filament\Schemas\Components\Utilities\Get;
use Filament\Schemas\Components\Utilities\Set;
use Filament\Schemas\Schema;
use Illuminate\Validation\Rule;

/**
 * Enter / Edit Currency Transaction modal (legacy entertransactionc.php / edittransactionc.php, see
 * Actions\TransactionCurrencyActions).
 *
 * Legacy behaviours reproduced:
 *  - branch = the user's branch; a user who sees every branch picks it first
 *    (the legacy "choose branch" modal) and the branch is fixed on edit;
 *  - party list = fetchselectparty($branch) + "Federal Tax Authority" (party 0);
 *  - the currency follows the party (ajaxgetpartybal) and is read-only;
 *  - bank = fetchselectaccount($branch, 1) restricted to the transaction currency
 *    (legacy swal "Wrong Bank Selected" when the currencies differed);
 *
 * PORT-ERA ADDITION (user decision 2026-11-18): a VAT payment to / refund from the Federal Tax Authority
 * (party 0) may be in a foreign currency. The FTA has no currency of its own, so the payment is made in the
 * currency of the bank used: choosing the FTA sets AED and makes Currency a choice; the bank list shows every
 * bank, and a bank in another currency switches the payment to the bank's currency; changing the currency
 * clears a bank of another one. The Exchange Rate field then works as for any party.
 *  - cheque date / number only for the Cheque method (cleared otherwise; the legacy JS compared
 *    the method with 2, which is the "Credit/Debit Card" option - the label is used here);
 *  - party balance box (includes/partybalance.php) refreshed when the party changes.
 *
 * PORT-ERA ADDITION (user decision 2026-11-18, QuickBooks style): an Exchange Rate field, the rate the
 * payment is made at (tbl_transaction_currency.exchangerate, App\Support\PaymentRate): prefilled with
 * the currency's rate and refilled when the party brings another currency, editable, above 0, at the
 * exchange-rate accuracy; 1 and read-only for the base currency. The edit form shows the stored rate.
 */
class TransactionCurrencyForm
{
    public const TYPES = [1 => 'Pay', 2 => 'Receive'];

    public const METHOD_CHEQUE = 4;

    public static function configure(Schema $schema): Schema
    {
        $amountAccuracy = TransactionMath::amountAccuracy();

        return $schema
            ->columns(1)
            ->components([
                // concurrent edit protection of the Edit modal (TransactionCurrencyActions::edit)
                EditGuardField::make(),
                Grid::make(6)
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
                                $set('bank_account', null);
                            })
                            ->columnSpan(2),

                        TextInput::make('id')
                            ->label('Transaction #')
                            ->default(fn () => TransactionMath::nextId('tbl_transaction_currency'))
                            ->readOnly()
                            ->dehydrated(false)
                            ->columnSpan(2),

                        TextInput::make('transactionrefnumber')
                            ->label('Transaction Ref')
                            ->maxLength(200)
                            ->columnSpan(2),

                        Select::make('type')
                            ->label('Type')
                            ->options(self::TYPES)
                            ->placeholder('Select Type')
                            ->required()
                            ->columnSpan(3),

                        Select::make('method')
                            ->label('Method')
                            ->options(TransactionCurrenciesTable::METHODS)
                            ->placeholder('Select Method')
                            ->required()
                            ->live()
                            ->afterStateUpdated(function ($state, Set $set) {
                                if ((int) $state !== self::METHOD_CHEQUE) {
                                    $set('chequedate', null);
                                    $set('chequenumber', null);
                                }
                            })
                            ->columnSpan(3),

                        DatePicker::make('date')
                            ->label('Date')
                            ->native(false)
                            ->displayFormat('d/m/Y')
                            ->default(fn () => date('Y-m-d'))
                            ->required()
                            ->columnSpan(2),

                        Select::make('party')
                            ->label('Party')
                            ->options(fn (Get $get) => TransactionMath::partyOptions($get('branch')) + [0 => 'Federal Tax Authority'])
                            ->placeholder('Select Party')
                            ->searchable()
                            ->required()
                            ->live()
                            ->afterStateUpdated(function ($state, Get $get, Set $set) {
                                $set('bank_account', null);
                                $previous = $get('currency');
                                if ($state === null || $state === '') {
                                    $set('currency', null);
                                    $set(PaymentRate::FIELD, PaymentRate::fieldValue(null));

                                    return;
                                }
                                // the Federal Tax Authority: AED to start with, the currency of the bank used can be chosen
                                $currency = TransactionMath::isFta($state) ? 1 : (int) fetchpartycurrency($state);
                                $set('currency', $currency);
                                // another currency: its rate today; the same one keeps the rate typed
                                if ((int) $previous !== $currency || ! (InvoiceMath::num($get(PaymentRate::FIELD)) > 0) || PaymentRate::isBase($currency)) {
                                    $set(PaymentRate::FIELD, PaymentRate::fieldValue($currency));
                                }
                            })
                            ->columnSpan(2),

                        Select::make('currency')
                            ->label('Currency')
                            ->options(fn () => TransactionMath::currencyAbbreviations())
                            // the party's currency; the Federal Tax Authority's is chosen (decision 2026-11-18)
                            ->disabled(fn (Get $get): bool => ! TransactionMath::isFta($get('party')))
                            ->dehydrated()
                            ->required()
                            ->selectablePlaceholder(false)
                            ->live()
                            ->afterStateUpdated(function ($state, Get $get, Set $set) {
                                if (TransactionMath::bankCurrencyError($get('bank_account'), $state) !== null) {
                                    $set('bank_account', null);
                                }
                                $set(PaymentRate::FIELD, PaymentRate::fieldValue($state));
                            })
                            ->columnSpan(2),

                        TextInput::make('memo')
                            ->label('Memo')
                            ->maxLength(500)
                            ->columnSpanFull(),

                        DatePicker::make('chequedate')
                            ->label('Cheque Date')
                            ->native(false)
                            ->displayFormat('d/m/Y')
                            ->disabled(fn (Get $get): bool => (int) $get('method') !== self::METHOD_CHEQUE)
                            ->dehydrated()
                            ->columnSpan(3),

                        TextInput::make('chequenumber')
                            ->label('Cheque #')
                            ->maxLength(200)
                            ->disabled(fn (Get $get): bool => (int) $get('method') !== self::METHOD_CHEQUE)
                            ->dehydrated()
                            ->columnSpan(3),

                        Select::make('bank_account')
                            ->label('Bank')
                            // the Federal Tax Authority: every bank, the payment follows the bank's currency
                            ->options(fn (Get $get) => TransactionMath::accountOptions($get('branch'), TransactionMath::isFta($get('party')) ? null : $get('currency')))
                            ->placeholder('Select Bank')
                            ->searchable()
                            ->required()
                            ->live()
                            ->afterStateUpdated(function ($state, Get $get, Set $set) {
                                if (! TransactionMath::isFta($get('party')) || TransactionMath::bankCurrencyError($state, $get('currency')) === null) {
                                    return;
                                }
                                $currency = TransactionMath::accountCurrency($state);
                                $set('currency', $currency);
                                $set(PaymentRate::FIELD, PaymentRate::fieldValue($currency));
                            })
                            ->rule(fn (Get $get): Closure => function (string $attribute, $value, Closure $fail) use ($get) {
                                if (($error = TransactionMath::bankCurrencyError($value, $get('currency'))) !== null) {
                                    $fail($error);
                                }
                            })
                            ->columnSpan(2),

                        TextInput::make('amount')
                            ->label('Amount')
                            ->numeric()
                            ->minValue(0)
                            ->step(1 / (10 ** $amountAccuracy))
                            ->required()
                            ->suffix(fn (Get $get) => fetchcurrencyabb($get('currency') ?: 1))
                            ->columnSpan(2),

                        self::exchangeRateField()->columnSpan(2),
                    ]),

                TransactionMath::partyBalanceSection(),

                ClosingDateFields::passwordField(),
            ]);
    }

    /**
     * The rate the payment is made at (App\Support\PaymentRate): today's rate of the currency, editable,
     * above 0, at the exchange-rate accuracy (as the invoice / bill Exchange Rate fields); 1 and
     * read-only for the base currency.
     */
    public static function exchangeRateField(): TextInput
    {
        return TextInput::make(PaymentRate::FIELD)
            ->label('Exchange Rate')
            ->numeric()
            ->required()
            ->default(fn () => PaymentRate::fieldValue(null))
            ->step(1 / (10 ** InvoiceMath::rateAccuracy()))
            ->readOnly(fn (Get $get): bool => PaymentRate::isBase($get('currency')))
            ->helperText(fn (Get $get): ?string => PaymentRate::isBase($get('currency'))
                ? null
                : fetchcurrencyabb(1).' per 1 '.fetchcurrencyabb($get('currency')))
            ->rule(fn (Get $get): Closure => function (string $attribute, $value, Closure $fail) use ($get) {
                if (($error = PaymentRate::error($value ?? '', $get('currency'))) !== null) {
                    $fail($error);
                }
            });
    }
}

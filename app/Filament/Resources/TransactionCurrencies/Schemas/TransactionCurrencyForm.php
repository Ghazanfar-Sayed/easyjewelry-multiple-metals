<?php

namespace App\Filament\Resources\TransactionCurrencies\Schemas;

use App\Filament\Resources\Parties\Support\AddPartyOption;
use App\Filament\Resources\TransactionCurrencies\Tables\TransactionCurrenciesTable;
use App\Filament\Support\ClosingDateFields;
use App\Filament\Support\EditGuardField;
use App\Filament\Support\InvoiceMath;
use App\Filament\Support\TransactionMath;
use App\Support\CurrencyTransactionKind;
use App\Support\Legacy;
use App\Support\PaymentRate;
use App\Support\PostDatedCheque;
use Closure;
use Filament\Forms\Components\DatePicker;
use Filament\Forms\Components\Select;
use Filament\Forms\Components\TextInput;
use Filament\Forms\Components\ToggleButtons;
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
 *
 * Kind (App\Support\CurrencyTransactionKind, "Enter P2P Transaction" presets it, fixed on edit), as the
 * metal transactions: a normal transaction asks Type / Method / Party / Bank (the company is the other
 * side); a P2P asks From Party (`party`) -> To Party (`to_party`, never the From party nor the FTA), the
 * amount in the From party's currency and, when the To party's currency differs, a Rate and the To
 * Amount (to_amount = amount x rate, either can be typed); no Type, method, bank or cheque.
 */
class TransactionCurrencyForm
{
    public const TYPES = [1 => 'Pay', 2 => 'Receive'];

    /** Form-only P2P fields: the To party's currency and the From -> To rate (to_amount / amount). */
    public const TO_CURRENCY = 'to_currency';

    public const P2P_RATE = 'p2p_rate';

    private static function isP2p(Get $get): bool
    {
        return $get('kind') === CurrencyTransactionKind::P2P;
    }

    /** The Method is PDC (App\Support\PostDatedCheque). */
    private static function isPdc(Get $get): bool
    {
        return (int) $get('method') === PostDatedCheque::METHOD_PDC;
    }

    /** Both P2P parties chosen and in different currencies: the Rate / To Amount are asked. */
    public static function crossCurrency(Get $get): bool
    {
        return self::isP2p($get) && filled($get(self::TO_CURRENCY)) && filled($get('currency'))
            && (int) $get(self::TO_CURRENCY) !== (int) $get('currency');
    }

    /** Today's From -> To rate: base per 1 From / base per 1 To (1 for the same currency). */
    public static function defaultP2pRate(int|string|null $from, int|string|null $to): float
    {
        if ((int) $from === (int) $to || ! $from || ! $to) {
            return 1.0;
        }
        $toRate = (float) fetchcurrencyexchangerate($to);

        return $toRate > 0 ? round((float) fetchcurrencyexchangerate($from) / $toRate, InvoiceMath::rateAccuracy()) : 1.0;
    }

    /** Refill the P2P rate (today's) and the To amount after a party / currency change. */
    private static function refreshP2p(Get $get, Set $set): void
    {
        $toParty = $get('to_party');
        $toCurrency = filled($toParty) ? CurrencyTransactionKind::partyCurrency($toParty) : null;
        $set(self::TO_CURRENCY, $toCurrency);
        $rate = self::defaultP2pRate($get('currency'), $toCurrency);
        $set(self::P2P_RATE, $rate);
        self::recalcToAmount($get, $set, $rate);
    }

    private static function recalcToAmount(Get $get, Set $set, mixed $rate = null): void
    {
        $amount = TransactionMath::num($get('amount'));
        $rate = TransactionMath::num($rate ?? $get(self::P2P_RATE));
        $set('to_amount', $amount > 0 && $rate > 0 ? CurrencyTransactionKind::toAmount($amount, $rate, TransactionMath::amountAccuracy()) : null);
    }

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
                        ToggleButtons::make('kind')
                            ->label('Kind')
                            ->options(CurrencyTransactionKind::OPTIONS)
                            ->inline()
                            ->default(CurrencyTransactionKind::NORMAL)
                            ->required()
                            ->live()
                            ->disabled(fn (string $operation): bool => $operation === 'edit')
                            ->dehydrated()
                            ->afterStateUpdated(function (Set $set) {
                                foreach (['type', 'method', 'party', 'to_party', 'currency', self::TO_CURRENCY, 'bank_account', 'to_amount', 'chequedate', 'chequenumber'] as $field) {
                                    $set($field, null);
                                }
                                $set(self::P2P_RATE, 1);
                                $set(PaymentRate::FIELD, PaymentRate::fieldValue(null));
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
                                $set('currency', null);
                                $set(self::TO_CURRENCY, null);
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
                            ->live()
                            ->visible(fn (Get $get): bool => ! self::isP2p($get))
                            ->columnSpan(3),

                        Select::make('method')
                            ->label('Method')
                            ->options(TransactionCurrenciesTable::METHODS)
                            ->placeholder('Select Method')
                            ->required()
                            ->visible(fn (Get $get): bool => ! self::isP2p($get))
                            ->live()
                            ->afterStateUpdated(function ($state, Set $set) {
                                if (! PostDatedCheque::isChequeMethod($state)) {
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

                        AddPartyOption::on(Select::make('party')
                            ->label(fn (Get $get): string => self::isP2p($get) ? 'From Party' : 'Party')
                            // a P2P is between two parties: never the Federal Tax Authority
                            ->options(fn (Get $get) => self::isP2p($get)
                                ? TransactionMath::partyOptions($get('branch'))
                                : TransactionMath::partyOptions($get('branch')) + [0 => 'Federal Tax Authority'])
                            ->placeholder(fn (Get $get): string => self::isP2p($get) ? 'Select From Party' : 'Select Party')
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
                                if (self::isP2p($get)) {
                                    if ((int) $get('to_party') === (int) $state) {
                                        $set('to_party', null);
                                    }
                                    self::refreshP2p($get, $set);
                                }
                            })
                            ->columnSpan(2), hint: true),

                        AddPartyOption::on(Select::make('to_party')
                            ->label('To Party')
                            ->options(fn (Get $get) => array_diff_key(TransactionMath::partyOptions($get('branch')), [(int) $get('party') => true]))
                            ->placeholder('Select To Party')
                            ->searchable()
                            ->required()
                            ->live()
                            ->visible(fn (Get $get): bool => self::isP2p($get))
                            ->afterStateUpdated(fn (Get $get, Set $set) => self::refreshP2p($get, $set))
                            ->rule(fn (Get $get): Closure => function (string $attribute, $value, Closure $fail) use ($get) {
                                if (($error = CurrencyTransactionKind::error($get('party'), $value)) !== null) {
                                    $fail($error);
                                }
                            })
                            ->columnSpan(2), hint: true),

                        Select::make('currency')
                            ->label(fn (Get $get): string => self::isP2p($get) ? 'From Currency' : 'Currency')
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

                        Select::make(self::TO_CURRENCY)
                            ->label('To Currency')
                            ->options(fn () => TransactionMath::currencyAbbreviations())
                            ->disabled()
                            ->dehydrated(false)
                            ->placeholder('-')
                            ->visible(fn (Get $get): bool => self::isP2p($get))
                            ->columnSpan(2),

                        TextInput::make('memo')
                            ->label('Memo')
                            ->maxLength(500)
                            ->columnSpanFull(),

                        DatePicker::make('chequedate')
                            ->label('Cheque Date')
                            ->helperText(fn (Get $get): ?string => ! self::isPdc($get) ? null : ((int) $get('type') === 1
                                ? 'Post dated: the bank goes down on this date.' : 'The day the cheque can be cashed; the bank counts it from the transaction date.'))
                            ->required(fn (Get $get): bool => self::isPdc($get))
                            ->rule(fn (Get $get): Closure => function (string $attribute, $value, Closure $fail) use ($get) {
                                if (($error = PostDatedCheque::error(self::isPdc($get), todbdate((string) $value, null), todbdate((string) $get('date'), null))) !== null) {
                                    $fail($error);
                                }
                            })
                            ->native(false)
                            ->displayFormat('d/m/Y')
                            ->disabled(fn (Get $get): bool => ! PostDatedCheque::isChequeMethod($get('method')))
                            ->dehydrated()
                            ->visible(fn (Get $get): bool => ! self::isP2p($get))
                            ->columnSpan(3),

                        TextInput::make('chequenumber')
                            ->label('Cheque #')
                            ->maxLength(200)
                            ->disabled(fn (Get $get): bool => ! PostDatedCheque::isChequeMethod($get('method')))
                            ->dehydrated()
                            ->visible(fn (Get $get): bool => ! self::isP2p($get))
                            ->columnSpan(3),

                        Select::make('bank_account')
                            ->label('Bank')
                            // the Federal Tax Authority: every bank, the payment follows the bank's currency
                            ->options(fn (Get $get) => TransactionMath::accountOptions($get('branch'), TransactionMath::isFta($get('party')) ? null : $get('currency')))
                            ->placeholder('Select Bank')
                            ->searchable()
                            ->required()
                            ->visible(fn (Get $get): bool => ! self::isP2p($get))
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
                            ->label(fn (Get $get): string => self::isP2p($get) ? 'Amount (From)' : 'Amount')
                            ->numeric()
                            ->minValue(0)
                            ->rule(fn (Get $get): Closure => function (string $attribute, $value, Closure $fail) use ($get) {
                                if (self::isP2p($get) && ! (TransactionMath::num($value) > 0)) {
                                    $fail('The amount must be above 0.');
                                }
                            })
                            ->step(1 / (10 ** $amountAccuracy))
                            ->required()
                            ->live(onBlur: true)
                            ->afterStateUpdated(fn (Get $get, Set $set) => self::isP2p($get) ? self::recalcToAmount($get, $set) : null)
                            ->suffix(fn (Get $get) => fetchcurrencyabb($get('currency') ?: 1))
                            ->columnSpan(2),

                        self::exchangeRateField()->columnSpan(2),

                        // P2P in two currencies: 1 From = Rate To; To Amount = Amount x Rate (either can be typed)
                        TextInput::make(self::P2P_RATE)
                            ->label('Rate (From → To)')
                            ->numeric()
                            ->rule('gt:0')
                            ->step(1 / (10 ** InvoiceMath::rateAccuracy()))
                            ->required(fn (Get $get): bool => self::crossCurrency($get))
                            ->live(onBlur: true)
                            ->afterStateUpdated(fn ($state, Get $get, Set $set) => self::recalcToAmount($get, $set, $state))
                            ->helperText(fn (Get $get): string => '1 '.fetchcurrencyabb($get('currency') ?: 1).' = ? '.fetchcurrencyabb($get(self::TO_CURRENCY) ?: 1))
                            ->visible(fn (Get $get): bool => self::crossCurrency($get))
                            ->dehydrated(fn (Get $get): bool => self::crossCurrency($get))
                            ->columnSpan(3),

                        TextInput::make('to_amount')
                            ->label('To Amount')
                            ->numeric()
                            ->rule('gt:0')
                            ->step(1 / (10 ** $amountAccuracy))
                            ->required(fn (Get $get): bool => self::crossCurrency($get))
                            ->live(onBlur: true)
                            ->afterStateUpdated(function ($state, Get $get, Set $set) {
                                $amount = TransactionMath::num($get('amount'));
                                if ($amount > 0 && TransactionMath::num($state) > 0) {
                                    $set(self::P2P_RATE, round(TransactionMath::num($state) / $amount, InvoiceMath::rateAccuracy()));
                                }
                            })
                            ->suffix(fn (Get $get) => fetchcurrencyabb($get(self::TO_CURRENCY) ?: 1))
                            ->visible(fn (Get $get): bool => self::crossCurrency($get))
                            ->dehydrated(fn (Get $get): bool => self::crossCurrency($get))
                            ->columnSpan(3),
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

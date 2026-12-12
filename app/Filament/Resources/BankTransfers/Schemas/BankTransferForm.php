<?php

namespace App\Filament\Resources\BankTransfers\Schemas;

use App\Filament\Support\ClosingDateFields;
use App\Filament\Support\EditGuardField;
use App\Filament\Support\TransactionMath;
use Closure;
use Filament\Forms\Components\DatePicker;
use Filament\Forms\Components\Placeholder;
use Filament\Forms\Components\Select;
use Filament\Forms\Components\TextInput;
use Filament\Schemas\Components\Fieldset;
use Filament\Schemas\Components\Grid;
use Filament\Schemas\Components\Utilities\Get;
use Filament\Schemas\Components\Utilities\Set;
use Filament\Schemas\Schema;
use Illuminate\Support\Facades\DB;

/**
 * Enter / Edit Bank Transfer (legacy entertransferbt.php / edittransferbt.php).
 *
 * Legacy behaviours reproduced:
 *  - no branch check (commented out in the legacy file); banks = fetchselectaccount(0, 1, 1), i.e.
 *    every non-expense/income account of every branch with its branch name;
 *  - picking the "from" bank clears the "to" bank; "Same Bank Selected" and
 *    "One Bank Should Be Primary Currency" (swal) become validation errors;
 *  - amount suffixes show each bank's currency; to_amount = amount x exchange rate (read-only).
 *
 * PORT-ERA ADDITION: the form of the Enter / Edit modals (BankTransferActions) in the QuickBooks "Transfer funds" layout: a From box (account + amount sent) beside a
 * To box (account + amount received); the To list leaves out the From account and every account the
 * "primary currency" rule would refuse; the exchange rate and amount received only show when the two
 * currencies differ, the rate prefilled from today's currency rates and explained as "1 AED = … USD";
 * each box shows the account's balance (and, on a new transfer, the balance after it); a summary line
 * says what moves where. Same currency: no rate on the form, 1 is saved.
 */
class BankTransferForm
{
    public static function configure(Schema $schema): Schema
    {
        $amountAccuracy = TransactionMath::amountAccuracy();
        $exchangeAccuracy = TransactionMath::exchangeRateAccuracy();

        $recompute = fn (Get $get, Set $set) => $set('to_amount', TransactionMath::bankTransferToAmount($get('amount'), $get('exchangerate') ?? 1));
        $currencyOf = fn ($accountId) => fetchcurrencyabb($accountId ? TransactionMath::accountCurrency($accountId) : 1);
        $showsRate = fn (Get $get): bool => self::currenciesDiffer($get('from_bank_account'), $get('to_bank_account'))
            || ((float) ($get('exchangerate') ?? 1) !== 1.0 && filled($get('to_bank_account')));

        return $schema
            ->columns(1)
            ->components([
                // concurrent edit protection of the Edit modal (BankTransferActions::edit)
                EditGuardField::make(),
                Grid::make(['default' => 1, 'md' => 2])
                    ->components([
                        TextInput::make('id')
                            ->label('Transfer #')
                            ->default(fn () => TransactionMath::nextId('tbl_bank_transfer'))
                            ->readOnly()
                            ->dehydrated(false),

                        DatePicker::make('date')
                            ->label('Date')
                            ->native(false)
                            ->displayFormat('d/m/Y')
                            ->default(fn () => date('Y-m-d'))
                            ->required(),

                        Grid::make(['default' => 1, 'md' => 2])
                            ->columnSpanFull()
                            ->components([
                                Fieldset::make('From')
                                    ->columns(1)
                                    ->components([
                                        Select::make('from_bank_account')
                                            ->label('Account')
                                            ->options(fn () => TransactionMath::accountOptions(0, null, true))
                                            ->placeholder('Select the account the money leaves')
                                            ->searchable()
                                            ->required()
                                            ->live()
                                            ->afterStateUpdated(function (Set $set): void {
                                                $set('to_bank_account', null);
                                                $set('exchangerate', 1);
                                                $set('to_amount', null);
                                            }),

                                        TextInput::make('amount')
                                            ->label('Amount sent')
                                            ->numeric()
                                            ->step(1 / (10 ** $amountAccuracy))
                                            ->required()
                                            ->gt(0)
                                            ->suffix(fn (Get $get) => $currencyOf($get('from_bank_account')))
                                            ->helperText(fn (Get $get, string $operation) => self::balanceHint($get('from_bank_account'), $operation === 'create' ? -TransactionMath::num($get('amount')) : null))
                                            ->live(onBlur: true)
                                            ->afterStateUpdated($recompute),
                                    ]),

                                Fieldset::make('To')
                                    ->columns(1)
                                    ->components([
                                        Select::make('to_bank_account')
                                            ->label('Account')
                                            ->options(fn (Get $get) => self::toOptions($get('from_bank_account')))
                                            ->placeholder(fn (Get $get) => filled($get('from_bank_account')) ? 'Select the account the money goes to' : 'Pick the From account first')
                                            ->disabled(fn (Get $get) => blank($get('from_bank_account')))
                                            ->searchable()
                                            ->required()
                                            ->live()
                                            ->afterStateUpdated(function (Get $get, Set $set) use ($recompute, $exchangeAccuracy): void {
                                                $set('exchangerate', self::suggestedRate($get('from_bank_account'), $get('to_bank_account'), $exchangeAccuracy));
                                                $recompute($get, $set);
                                            })
                                            ->rule(fn (Get $get): Closure => function (string $attribute, $value, Closure $fail) use ($get) {
                                                if ($value === null || $value === '') {
                                                    return;
                                                }
                                                if ((int) $value === (int) $get('from_bank_account')) {
                                                    $fail('Same Bank Selected');

                                                    return;
                                                }
                                                $from = TransactionMath::accountCurrency($get('from_bank_account'));
                                                $to = TransactionMath::accountCurrency($value);
                                                if ($from != 1 && $to != 1 && $from != $to) {
                                                    $fail('One Bank Should Be Primary Currency');
                                                }
                                            }),

                                        TextInput::make('exchangerate')
                                            ->label('Exchange rate')
                                            ->numeric()
                                            ->gt(0)
                                            ->step(1 / (10 ** $exchangeAccuracy))
                                            ->default(1)
                                            ->required()
                                            ->visible($showsRate)
                                            ->helperText(fn (Get $get) => self::rateHint($get('from_bank_account'), $get('to_bank_account'), $get('exchangerate'), $exchangeAccuracy))
                                            ->live(onBlur: true)
                                            ->afterStateUpdated($recompute),

                                        TextInput::make('to_amount')
                                            ->label('Amount received')
                                            ->numeric()
                                            ->readOnly()
                                            ->dehydrated()
                                            ->visible($showsRate)
                                            ->suffix(fn (Get $get) => $currencyOf($get('to_bank_account')))
                                            ->helperText('Amount sent × exchange rate'),

                                        Placeholder::make('to_balance')
                                            ->hiddenLabel()
                                            ->visible(fn (Get $get) => filled($get('to_bank_account')))
                                            ->content(fn (Get $get, string $operation) => self::balanceHint(
                                                $get('to_bank_account'),
                                                $operation === 'create' ? TransactionMath::bankTransferToAmount($get('amount'), $get('exchangerate') ?? 1) : null,
                                            )),
                                    ]),
                            ]),

                        Placeholder::make('summary')
                            ->hiddenLabel()
                            ->columnSpanFull()
                            ->visible(fn (Get $get) => filled($get('from_bank_account')) && filled($get('to_bank_account')) && TransactionMath::num($get('amount')) > 0)
                            ->content(fn (Get $get) => self::summary($get('from_bank_account'), $get('to_bank_account'), $get('amount'), $get('exchangerate') ?? 1)),

                        TextInput::make('memo')
                            ->label('Memo')
                            ->placeholder('What is this transfer for? (optional)')
                            ->maxLength(500)
                            ->columnSpanFull(),
                    ]),

                ClosingDateFields::passwordField(),
            ]);
    }

    /** @return array<string, mixed> Legacy $_POST -> column mapping (to_amount recomputed on the server). */
    public static function columns(array $data): array
    {
        $amount = TransactionMath::roundAmount($data['amount'] ?? 0);
        // the rate is only on the form when the two currencies differ: otherwise 1
        $rate = array_key_exists('exchangerate', $data) ? TransactionMath::num($data['exchangerate']) : 1.0;

        return [
            'date' => todbdate($data['date'] ?? null, '1970-01-01'),
            'from_bank_account' => (int) ($data['from_bank_account'] ?? 0),
            'amount' => $amount,
            'to_bank_account' => (int) ($data['to_bank_account'] ?? 0),
            'exchangerate' => $rate,
            'to_amount' => TransactionMath::bankTransferToAmount($amount, $rate),
            'memo' => (string) ($data['memo'] ?? ''),
        ];
    }

    /**
     * The To list: every account but the From one, and none the "One Bank Should Be Primary Currency"
     * rule would refuse (from a foreign-currency account only to the base currency or the same currency).
     *
     * @return array<int, string>
     */
    public static function toOptions(int|string|null $fromAccount): array
    {
        $options = TransactionMath::accountOptions(0, null, true);
        if (blank($fromAccount)) {
            return $options;
        }

        $fromCurrency = TransactionMath::accountCurrency($fromAccount);
        $currencies = DB::table('tbl_account')->whereIn('id', array_keys($options))->pluck('currency', 'id')->all();

        return array_filter($options, function (int $id) use ($fromAccount, $fromCurrency, $currencies): bool {
            if ($id === (int) $fromAccount) {
                return false;
            }
            $toCurrency = (int) ($currencies[$id] ?? 0);

            return $fromCurrency == 1 || $toCurrency == 1 || $toCurrency === $fromCurrency;
        }, ARRAY_FILTER_USE_KEY);
    }

    public static function currenciesDiffer(int|string|null $fromAccount, int|string|null $toAccount): bool
    {
        return filled($fromAccount) && filled($toAccount)
            && TransactionMath::accountCurrency($fromAccount) !== TransactionMath::accountCurrency($toAccount);
    }

    /** Today's rate from the From currency to the To currency (tbl_currency.exchange_rate is base per unit); 1 for one currency. */
    public static function suggestedRate(int|string|null $fromAccount, int|string|null $toAccount, int $accuracy): float
    {
        if (! self::currenciesDiffer($fromAccount, $toAccount)) {
            return 1.0;
        }

        $fromRate = (float) (fetchcurrencyexchangerate(TransactionMath::accountCurrency($fromAccount)) ?? 0);
        $toRate = (float) (fetchcurrencyexchangerate(TransactionMath::accountCurrency($toAccount)) ?? 0);

        return ($fromRate > 0 && $toRate > 0) ? round($fromRate / $toRate, $accuracy) : 1.0;
    }

    private static function rateHint(int|string|null $fromAccount, int|string|null $toAccount, mixed $rate, int $accuracy): ?string
    {
        if (blank($fromAccount) || blank($toAccount)) {
            return null;
        }

        $from = fetchcurrencyabb(TransactionMath::accountCurrency($fromAccount));
        $to = fetchcurrencyabb(TransactionMath::accountCurrency($toAccount));
        $hint = '1 '.$from.' = '.number_format(TransactionMath::num($rate), $accuracy).' '.$to;

        $today = self::suggestedRate($fromAccount, $toAccount, $accuracy);
        if (self::currenciesDiffer($fromAccount, $toAccount) && abs($today - TransactionMath::num($rate)) > 1e-9) {
            $hint .= ' · today\'s rate: '.number_format($today, $accuracy);
        }

        return $hint;
    }

    /** "Balance: 12,000.00 AED" and, on a new transfer with an amount, "→ after this transfer: 2,000.00 AED". */
    private static function balanceHint(int|string|null $accountId, ?float $change): ?string
    {
        if (blank($accountId)) {
            return null;
        }

        $abb = fetchcurrencyabb(TransactionMath::accountCurrency($accountId));
        $balance = (float) fetchaccountbal($accountId)[1];
        $hint = 'Balance: '.TransactionMath::formatAmount($balance, $abb);
        if ($change !== null && abs($change) > 0) {
            $after = $balance + $change;
            $hint .= ' → after this transfer: '.TransactionMath::formatAmount($after, $abb).($after < 0 ? ' (overdrawn)' : '');
        }

        return $hint;
    }

    private static function summary(int|string|null $fromAccount, int|string|null $toAccount, mixed $amount, mixed $rate): string
    {
        $names = DB::table('tbl_account')->whereIn('id', [(int) $fromAccount, (int) $toAccount])->pluck('name', 'id');
        $sent = TransactionMath::formatAmount(TransactionMath::roundAmount($amount), fetchcurrencyabb(TransactionMath::accountCurrency($fromAccount)));
        $text = $sent.' leaves '.($names[(int) $fromAccount] ?? '').' and goes to '.($names[(int) $toAccount] ?? '');

        if (self::currenciesDiffer($fromAccount, $toAccount)) {
            $received = TransactionMath::formatAmount(TransactionMath::bankTransferToAmount($amount, $rate), fetchcurrencyabb(TransactionMath::accountCurrency($toAccount)));
            $text .= ', which receives '.$received;
        }

        return $text.'.';
    }
}

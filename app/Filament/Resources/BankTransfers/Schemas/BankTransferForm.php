<?php

namespace App\Filament\Resources\BankTransfers\Schemas;

use App\Filament\Support\TransactionMath;
use Closure;
use Filament\Forms\Components\DatePicker;
use Filament\Forms\Components\Select;
use Filament\Forms\Components\TextInput;
use Filament\Schemas\Components\Section;
use Filament\Schemas\Components\Utilities\Get;
use Filament\Schemas\Components\Utilities\Set;
use Filament\Schemas\Schema;

/**
 * Enter / Edit Bank Transfer (legacy entertransferbt.php / edittransferbt.php).
 *
 * Legacy behaviours reproduced:
 *  - no branch check (commented out in the legacy file); banks = fetchselectaccount(0, 1, 1), i.e.
 *    every non-expense/income account of every branch with its branch name;
 *  - picking the "from" bank clears the "to" bank; "Same Bank Selected" and
 *    "One Bank Should Be Primary Currency" (swal) become validation errors;
 *  - amount suffixes show each bank's currency; to_amount = amount x exchange rate (read-only).
 */
class BankTransferForm
{
    public static function configure(Schema $schema): Schema
    {
        $amountAccuracy = TransactionMath::amountAccuracy();
        $exchangeAccuracy = TransactionMath::exchangeRateAccuracy();

        $recompute = fn (Get $get, Set $set) => $set('to_amount', TransactionMath::bankTransferToAmount($get('amount'), $get('exchangerate')));
        $currencyOf = fn ($accountId) => fetchcurrencyabb($accountId ? TransactionMath::accountCurrency($accountId) : 1);

        return $schema
            ->columns(1)
            ->components([
                Section::make(fn (string $operation) => $operation === 'edit' ? 'Edit Transfer' : 'Enter Transfer')
                    ->columns(2)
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

                        TextInput::make('memo')
                            ->label('Memo')
                            ->maxLength(500)
                            ->columnSpanFull(),

                        Select::make('from_bank_account')
                            ->label('From Bank')
                            ->options(fn () => TransactionMath::accountOptions(0, null, true))
                            ->placeholder('Select Bank')
                            ->searchable()
                            ->required()
                            ->live()
                            ->afterStateUpdated(fn (Set $set) => $set('to_bank_account', null)),

                        TextInput::make('amount')
                            ->label('Amount')
                            ->numeric()
                            ->step(1 / (10 ** $amountAccuracy))
                            ->required()
                            ->suffix(fn (Get $get) => $currencyOf($get('from_bank_account')))
                            ->live(onBlur: true)
                            ->afterStateUpdated($recompute),

                        Select::make('to_bank_account')
                            ->label('To Bank')
                            ->options(fn () => TransactionMath::accountOptions(0, null, true))
                            ->placeholder('Select Bank')
                            ->searchable()
                            ->required()
                            ->live()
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
                            })
                            ->columnSpanFull(),

                        TextInput::make('exchangerate')
                            ->label('Exchange Rate')
                            ->numeric()
                            ->minValue(0)
                            ->step(1 / (10 ** $exchangeAccuracy))
                            ->default(1)
                            ->required()
                            ->live(onBlur: true)
                            ->afterStateUpdated($recompute),

                        TextInput::make('to_amount')
                            ->label('Amount')
                            ->numeric()
                            ->readOnly()
                            ->dehydrated()
                            ->suffix(fn (Get $get) => $currencyOf($get('to_bank_account'))),
                    ]),
            ]);
    }

    /** @return array<string, mixed> Legacy $_POST -> column mapping (to_amount recomputed on the server). */
    public static function columns(array $data): array
    {
        $amount = TransactionMath::roundAmount($data['amount'] ?? 0);
        $rate = TransactionMath::num($data['exchangerate'] ?? 0);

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
}

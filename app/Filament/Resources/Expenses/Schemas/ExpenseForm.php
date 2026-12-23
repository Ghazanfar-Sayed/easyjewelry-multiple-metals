<?php

namespace App\Filament\Resources\Expenses\Schemas;

use App\Filament\Resources\Accounts\Support\AddAccountOption;
use App\Filament\Resources\Expenses\ExpenseResource;
use App\Filament\Support\ExpenseMath;
use App\Models\ExpenseMain;
use App\Support\ChequePayment;
use App\Support\Legacy;
use App\Support\PostDatedCheque;
use Filament\Forms\Components\Checkbox;
use Filament\Forms\Components\DatePicker;
use Filament\Forms\Components\Hidden;
use Filament\Forms\Components\Placeholder;
use Filament\Forms\Components\Repeater;
use Filament\Forms\Components\Repeater\TableColumn;
use Filament\Forms\Components\Select;
use Filament\Forms\Components\TextInput;
use Filament\Schemas\Components\Grid;
use Filament\Schemas\Components\Section;
use Filament\Schemas\Components\Utilities\Get;
use Filament\Schemas\Components\Utilities\Set;
use Filament\Schemas\Schema;

/**
 * Enter / Edit Cheque form (legacy enterexpense.php / editexpense.php), top to bottom:
 * taxation + cheque # + date + branch, currency / payment / bank / party (+ hidden exchange rate),
 * memo, the account lines table and the subtotal / VAT / total block.
 *
 * Legacy rules reproduced:
 *  - accounts and parties are filtered by the chosen branch and currency (create); the edit
 *    page never defined $branch, so it offers the accounts of every branch;
 *  - changing the currency reloaded the page: bank, party and lines are reset and the hidden
 *    exchange rate takes the currency's exchange_rate (ajaxedit type 2);
 *  - currency is read-only on edit (value still submitted);
 *  - Payment (App\Support\ChequePayment): Buy and Pay asks the Bank; Credit Party hides it (not
 *    saved, so no bank) and asks the Party, which is credited with the total;
 *  - totals = ExpenseMath (the inline JavaScript), recomputed on the server before saving.
 */
class ExpenseForm
{
    public static function configure(Schema $schema): Schema
    {
        $step = 1 / (10 ** (int) cfg('amount_accuracy'));

        return $schema
            ->columns(1)
            ->components([
                Section::make('Cheque')
                    ->columns(4)
                    ->components([
                        Placeholder::make('expensenumber')
                            ->label('Voucher #')
                            ->content(fn (?ExpenseMain $record) => (string) ($record?->id ?? ExpenseResource::nextId('tbl_expense_main'))),

                        Select::make('taxtype')
                            ->label('Taxation')
                            ->options([ExpenseMath::TAX => 'Tax', ExpenseMath::TAX_FREE => 'Tax-Free'])
                            ->default(ExpenseMath::TAX)
                            ->required()
                            ->live()
                            ->afterStateUpdated(fn (Get $get, Set $set) => self::recalc($get, $set)),

                        DatePicker::make('date')
                            ->label('Date')
                            ->native(false)
                            ->displayFormat('d/m/Y')
                            ->default(date('Y-m-d'))
                            ->required(),

                        Select::make('branch')
                            ->label('Branch')
                            ->options(fn () => ExpenseResource::branchOptions())
                            ->default(fn () => ExpenseResource::defaultBranch())
                            ->required()
                            ->live()
                            // A branch user only ever posts to their own branch (legacy validatepermission()).
                            ->disabled(fn () => Legacy::branch() !== 0)
                            ->dehydrated()
                            ->afterStateUpdated(function (Set $set) {
                                $set('expense_account', null);
                                $set('party', null);
                            })
                            ->visibleOn('create'),

                        Placeholder::make('branch_name')
                            ->label('Branch')
                            ->content(fn (?ExpenseMain $record) => (string) fetchbranchname($record?->branch))
                            ->visibleOn('edit'),
                    ]),

                Section::make()
                    ->columns(4)
                    ->components([
                        Select::make('currency')
                            ->label('Currency')
                            ->options(fn () => ExpenseResource::currencyOptions())
                            ->default(1)
                            ->required()
                            ->live()
                            // Read-only on the legacy edit page (value still submitted).
                            ->disabled(fn (string $operation): bool => $operation === 'edit')
                            ->dehydrated()
                            ->afterStateUpdated(function ($state, Set $set) {
                                // Legacy reloaded the page with ?currency=: everything below starts over.
                                $set('exchangerate', ExpenseResource::exchangeRate($state));
                                $set('expense_account', null);
                                $set('party', null);
                                $set('lines', []);
                                $set('subtotal', ExpenseMath::money(0));
                                $set('vat', ExpenseMath::money(0));
                                $set('total', ExpenseMath::money(0));
                            }),

                        // Credit: no bank, owed to the Party. Every other term: paid now from the Bank.
                        Select::make('payment_mode')
                            ->label('Payment terms')
                            ->options(ChequePayment::OPTIONS)
                            ->default(ChequePayment::BUY_AND_PAY)
                            ->selectablePlaceholder(false)
                            ->required()
                            ->live()
                            ->afterStateUpdated(function ($state, Set $set) {
                                if (ChequePayment::isCredit($state)) {
                                    $set('expense_account', null);
                                }
                            }),

                        AddAccountOption::on(Select::make('expense_account')
                            ->label('Bank')
                            ->options(fn (Get $get, string $operation) => ExpenseResource::accountOptions(self::optionBranch($get, $operation), 1, $get('currency')))
                            ->searchable()
                            ->visible(fn (Get $get) => ! ChequePayment::isCredit($get('payment_mode')))
                            ->required(), 1, hint: true),

                        Select::make('party')
                            ->label('Party')
                            ->required(fn (Get $get) => ChequePayment::isCredit($get('payment_mode')))
                            ->helperText(fn (Get $get) => ChequePayment::isCredit($get('payment_mode')) ? 'Credited with the total; settle it later with a currency transaction (Pay).' : null)
                            ->columnSpan(fn (Get $get) => ChequePayment::isCredit($get('payment_mode')) ? 2 : 1)
                            ->searchable()
                            ->getSearchResultsUsing(fn (string $search, Get $get, string $operation) => ExpenseResource::partySearch($search, self::optionBranch($get, $operation), $get('currency')))
                            ->getOptionLabelUsing(fn ($value) => ExpenseResource::partyLabel($value)),

                        // display:none in the legacy page, still posted.
                        Hidden::make('exchangerate')
                            ->default(fn () => ExpenseResource::exchangeRate(1))
                            ->dehydrated(),

                        // the number printed on the bank's cheque; the document's own number is the Voucher #
                        TextInput::make('chequenumber')
                            ->label('Cheque number')
                            ->maxLength(200)
                            ->autocomplete(false)
                            ->visible(fn (Get $get) => ChequePayment::isCheque($get('payment_mode'))),

                        // later than the voucher's date: a post dated cheque, the bank goes down on that day
                        DatePicker::make('chequedate')
                            ->label('Cheque date')
                            ->native(false)
                            ->displayFormat('d/m/Y')
                            ->live()
                            ->afterOrEqual('date')
                            ->validationMessages(['after_or_equal' => 'The cheque date cannot be before the date of the voucher.'])
                            ->visible(fn (Get $get) => ChequePayment::isCheque($get('payment_mode')))
                            ->helperText(fn (Get $get) => PostDatedCheque::is($get('chequedate'), $get('date'))
                                ? 'Post dated: the bank goes down on this date.'
                                : 'Leave empty if the cheque has the date above.'),

                        TextInput::make('memo')
                            ->label('Memo')
                            ->maxLength(500)
                            ->columnSpan(fn (Get $get): int|string => ChequePayment::isCheque($get('payment_mode')) ? 2 : 'full'),
                    ]),

                Repeater::make('lines')
                    ->label('Accounts')
                    ->table([
                        TableColumn::make('Account')->markAsRequired(),
                        TableColumn::make('Memo'),
                        TableColumn::make('Amount')->markAsRequired(),
                        TableColumn::make('VAT'),
                        TableColumn::make('Total'),
                        // FTA plan R1.2
                        TableColumn::make('VAT recoverable'),
                    ])
                    ->schema([
                        AddAccountOption::on(Select::make('bank_account')
                            ->label('Account')
                            ->options(fn (Get $get, string $operation) => ExpenseResource::accountOptions(self::optionBranch($get, $operation, '../../'), 2, $get('../../currency')))
                            ->searchable()
                            ->required(), 2, hint: true, root: '../../'),

                        TextInput::make('memo')
                            ->label('Memo')
                            ->maxLength(500),

                        TextInput::make('subtotal')
                            ->label('Amount')
                            ->numeric()
                            ->step($step)
                            ->required()
                            ->live(onBlur: true)
                            ->afterStateUpdated(fn (Get $get, Set $set) => self::recalc($get, $set, '../../')),

                        Placeholder::make('vat')
                            ->label('VAT')
                            ->content(fn (Get $get) => ExpenseMath::money(ExpenseMath::line($get('subtotal'), $get('../../taxtype'))[1])),

                        Placeholder::make('total')
                            ->label('Total')
                            ->content(fn (Get $get) => ExpenseMath::money(ExpenseMath::line($get('subtotal'), $get('../../taxtype'))[2])),

                        // FTA plan R1.2: untick when the VAT cannot be recovered (entertainment, blocked
                        // under the UAE rules): it is then a cost, not input VAT (App\Support\ExpenseVat)
                        Checkbox::make('vat_recoverable')
                            ->label('VAT recoverable')
                            ->default(true)
                            ->helperText(fn (Get $get) => $get('vat_recoverable') === false ? 'Not recoverable: a cost' : null)
                            ->live(),
                    ])
                    ->addActionLabel('Add account')
                    ->defaultItems(0)
                    ->minItems(1)
                    ->reorderable(false)
                    ->live()
                    ->afterStateUpdated(fn (Get $get, Set $set) => self::recalc($get, $set))
                    ->columnSpanFull(),

                Grid::make(3)
                    ->components([
                        Section::make()
                            ->columnStart(3)
                            ->components([
                                TextInput::make('subtotal')
                                    ->label('Subtotal')
                                    ->default(ExpenseMath::money(0))
                                    ->disabled()
                                    ->dehydrated()
                                    ->suffix(fn (Get $get) => (string) fetchcurrencyabb($get('currency'))),

                                TextInput::make('vat')
                                    ->label('VAT')
                                    ->default(ExpenseMath::money(0))
                                    ->disabled()
                                    ->dehydrated()
                                    ->suffix(fn (Get $get) => (string) fetchcurrencyabb($get('currency'))),

                                TextInput::make('total')
                                    ->label('Total')
                                    ->default(ExpenseMath::money(0))
                                    ->disabled()
                                    ->dehydrated()
                                    ->suffix(fn (Get $get) => (string) fetchcurrencyabb($get('currency'))),
                            ]),
                    ]),
            ]);
    }

    /** Branch the account / party selects are filtered by: the chosen branch on create, none on edit (legacy $branch undefined). */
    protected static function optionBranch(Get $get, string $operation, string $root = ''): ?int
    {
        if ($operation === 'edit') {
            return null;
        }

        $branch = $get($root.'branch');

        return $branch ? (int) $branch : null;
    }

    /** The legacy `.amount change/keyup` + `#taxtype change` handlers: refill subtotal / VAT / total. */
    public static function recalc(Get $get, Set $set, string $root = ''): void
    {
        [$subtotal, $vat, $total] = ExpenseMath::totals((array) ($get($root.'lines') ?? []), $get($root.'taxtype'));

        $set($root.'subtotal', ExpenseMath::money($subtotal));
        $set($root.'vat', ExpenseMath::money($vat));
        $set($root.'total', ExpenseMath::money($total));
    }
}

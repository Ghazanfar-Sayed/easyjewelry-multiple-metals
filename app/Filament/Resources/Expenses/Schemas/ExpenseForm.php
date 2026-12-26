<?php

namespace App\Filament\Resources\Expenses\Schemas;

use App\Filament\Resources\Accounts\AccountResource;
use App\Filament\Resources\Accounts\Support\AddAccountOption;
use App\Filament\Resources\Expenses\ExpenseResource;
use App\Filament\Support\ExpenseMath;
use App\Models\Account;
use App\Models\ExpenseMain;
use App\Support\ChequePayment;
use App\Support\EInvoiceReceivedForm;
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
use Filament\Pages\Page;
use Filament\Schemas\Components\Grid;
use Filament\Schemas\Components\Section;
use Filament\Schemas\Components\Utilities\Get;
use Filament\Schemas\Components\Utilities\Set;
use Filament\Schemas\Schema;
use Illuminate\Support\Facades\DB;

/**
 * Enter / Edit Cheque form (legacy enterexpense.php / editexpense.php), top to bottom:
 * taxation + cheque # + date + branch, currency / payment terms / paid from (+ hidden exchange rate),
 * memo, the account lines table and the subtotal / VAT / total block.
 *
 * Legacy rules reproduced:
 *  - accounts and parties are filtered by the chosen branch and currency (create); the edit
 *    page never defined $branch, so it offers the accounts of every branch;
 *  - changing the currency reloaded the page: paid from and the lines are reset and the hidden
 *    exchange rate takes the currency's exchange_rate (ajaxedit type 2);
 *  - currency is read-only on edit (value still submitted);
 *  - Paid from and every line are an account or a party (App\Support\ChequePayment): a party is
 *    credited with the total, or debited with its line. The form does not ask for a party besides;
 *    a cheque that has one named on it (a received e-invoice's supplier) shows and keeps it;
 *  - totals = ExpenseMath (the inline JavaScript), recomputed on the server before saving.
 */
class ExpenseForm
{
    /** The accounts of Paid from: every bank-like one (ExpenseResource::accountOptions() types). */
    private const SOURCE = [1];

    /** The accounts of a line: expense and income, bank and cash. */
    private const TARGET = [2, Account::MONEY_LIST];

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
                            ->afterStateUpdated(function ($state, Get $get, Set $set, Page $livewire) {
                                $set('expense_account', null);
                                $set('party', self::receivedParty($livewire, $state, $get('currency')));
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
                            ->afterStateUpdated(function ($state, Get $get, Set $set, Page $livewire) {
                                // Legacy reloaded the page with ?currency=: everything below starts over.
                                $set('exchangerate', ExpenseResource::exchangeRate($state));
                                $set('expense_account', null);
                                $set('party', self::receivedParty($livewire, $get('branch'), $state));
                                $set('lines', []);
                                $set('subtotal', ExpenseMath::money(0));
                                $set('vat', ExpenseMath::money(0));
                                $set('total', ExpenseMath::money(0));
                            }),

                        // only how it was paid: what is posted follows from Paid from and the lines
                        Select::make('payment_mode')
                            ->label('Payment terms')
                            ->options(fn (?ExpenseMain $record) => ChequePayment::options($record?->payment_mode))
                            ->default(ChequePayment::BUY_AND_PAY)
                            ->selectablePlaceholder(false)
                            ->required()
                            ->live(),

                        AddAccountOption::on(self::side(Select::make('expense_account'), self::SOURCE)
                            ->label('Paid from')
                            ->required()
                            ->live()
                            ->columnSpan(2), 1)
                            ->helperText(fn (Get $get): ?string => match (true) {
                                ChequePayment::partyOf($get('expense_account')) > 0 => 'The party is credited with the total; settle it later with a currency transaction (Pay).',
                                AccountResource::permits('create') => AddAccountOption::HINT,
                                default => null,
                            }),

                        // the party named on a cheque that an account pays: kept, not asked for
                        Hidden::make('party'),

                        Placeholder::make('party_name')
                            ->label('Party on this cheque')
                            ->content(fn (Get $get) => (string) fetchpartyname($get('party')))
                            ->visible(fn (Get $get) => (int) $get('party') > 0 && ChequePayment::partyOf($get('expense_account')) === 0),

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

                        // a PDC (post dated cheque): the bank goes down on this day
                        DatePicker::make('chequedate')
                            ->label('Cheque date')
                            ->native(false)
                            ->displayFormat('d/m/Y')
                            ->required()
                            ->after('date')
                            ->validationMessages(['after' => PostDatedCheque::DATE_ERROR])
                            ->visible(fn (Get $get) => ChequePayment::isPdc($get('payment_mode')))
                            ->helperText(fn (Get $get) => ChequePayment::partyOf($get('expense_account')) > 0 ? null : 'Post dated: the bank goes down on this date.'),

                        TextInput::make('memo')
                            ->label('Memo')
                            ->maxLength(500)
                            ->columnSpan(fn (Get $get): int|string => ChequePayment::isPdc($get('payment_mode')) ? 2 : (ChequePayment::isCheque($get('payment_mode')) ? 3 : 'full')),
                    ]),

                Repeater::make('lines')
                    ->label('Accounts')
                    ->table([
                        TableColumn::make('Account / party')->markAsRequired(),
                        TableColumn::make('Memo'),
                        TableColumn::make('Amount')->markAsRequired(),
                        TableColumn::make('VAT'),
                        TableColumn::make('Total'),
                        // FTA plan R1.2
                        TableColumn::make('VAT recoverable'),
                    ])
                    ->schema([
                        AddAccountOption::on(self::side(Select::make('bank_account'), self::TARGET, '../../')
                            ->label('Account / party')
                            ->required()
                            ->live()
                            ->afterStateUpdated(fn (Get $get, Set $set) => self::recalc($get, $set, '../../')), 2, hint: true, root: '../../'),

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
                            ->content(fn (Get $get) => ExpenseMath::money(self::line($get)[1])),

                        Placeholder::make('total')
                            ->label('Total')
                            ->content(fn (Get $get) => ExpenseMath::money(self::line($get)[2])),

                        // FTA plan R1.2: untick when the VAT cannot be recovered (entertainment, blocked
                        // under the UAE rules): it is then a cost, not input VAT (App\Support\ExpenseVat)
                        Checkbox::make('vat_recoverable')
                            ->label('VAT recoverable')
                            ->default(true)
                            // nothing to recover on money moved to a bank, to cash or to a party
                            ->disabled(fn (Get $get) => self::vatFree($get))
                            ->helperText(fn (Get $get) => match (true) {
                                self::vatFree($get) => 'No VAT',
                                $get('vat_recoverable') === false => 'Not recoverable: a cost',
                                default => null,
                            })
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

    /**
     * A select of accounts and parties (Paid from, a line): values as in the journals, an account id or "P-<party id>".
     *
     * @param  list<int>  $types  the accounts it lists (ExpenseResource::accountOptions() types)
     */
    private static function side(Select $select, array $types, string $root = ''): Select
    {
        return $select
            ->placeholder('Choose an account or a party')
            ->searchable()
            ->options(fn (Get $get, string $operation) => ExpenseResource::sideOptions($types, self::optionBranch($get, $operation, $root), $get($root.'currency')))
            ->getSearchResultsUsing(fn (string $search, Get $get, string $operation) => ExpenseResource::sideOptions($types, self::optionBranch($get, $operation, $root), $get($root.'currency'), $search))
            ->getOptionLabelUsing(fn ($value, Get $get, string $operation) => ExpenseResource::sideLabel($value, $types, self::optionBranch($get, $operation, $root), $get($root.'currency')));
    }

    /** The supplier of the received e-invoice the cheque is entered from, in this branch and currency; null without one. */
    private static function receivedParty(Page $livewire, mixed $branch, mixed $currency): ?int
    {
        $prefill = method_exists($livewire, 'receivedEInvoicePrefill') ? $livewire->receivedEInvoicePrefill() : null;
        $party = EInvoiceReceivedForm::partyForBranch($prefill['party_id'] ?? null, $branch);

        return $party !== null && DB::table('tbl_party')->where('id', $party)->where('currency', (int) $currency)->exists() ? $party : null;
    }

    /** Whether the line in the repeater carries no VAT. */
    private static function vatFree(Get $get): bool
    {
        return ExpenseMath::vatFree(['bank_account' => $get('bank_account')]);
    }

    /** @return array{0: float, 1: float, 2: float} subtotal, VAT and total of the line in the repeater */
    private static function line(Get $get): array
    {
        return ExpenseMath::line($get('subtotal'), $get('../../taxtype'), vatFree: self::vatFree($get));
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

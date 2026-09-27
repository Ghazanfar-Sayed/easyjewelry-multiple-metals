<?php

namespace App\Filament\Resources\Orders\Schemas;

use App\Filament\Resources\Expenses\ExpenseResource;
use App\Filament\Resources\Orders\OrderResource;
use App\Filament\Resources\Orders\Tables\OrdersTable;
use App\Filament\Support\ExpenseMath;
use App\Models\Order;
use App\Support\Legacy;
use Filament\Forms\Components\DatePicker;
use Filament\Forms\Components\Hidden;
use Filament\Forms\Components\Placeholder;
use Filament\Forms\Components\Repeater;
use Filament\Forms\Components\Repeater\TableColumn;
use Filament\Forms\Components\Select;
use Filament\Forms\Components\Textarea;
use Filament\Forms\Components\TextInput;
use Filament\Schemas\Components\Grid;
use Filament\Schemas\Components\Section;
use Filament\Schemas\Components\Utilities\Get;
use Filament\Schemas\Components\Utilities\Set;
use Filament\Schemas\Schema;

/**
 * Enter / Edit Order form (legacy enterorder.php / editorder.php), top to bottom:
 * order # + branch, date + party (with the party balance block), details, and — on the
 * enter page only — the deposit payment rows with their total.
 *
 * Legacy rules reproduced:
 *  - parties of the branch in every currency (fetchselectparty($branch));
 *  - the party balance block (includes/partybalance.php + ajaxgetpartybal) follows the party;
 *  - the hidden currency follows the party's currency (the legacy JS set #currency from
 *    ajaxgetpartybal; the enter page never rendered that input, see CreateOrder);
 *  - payment banks = fetchselectaccount($branch, 1) (bank-like accounts, every currency);
 *  - amounts have AutoNumeric minimumValue 0;
 *  - the edit page only changed date / party / details: no payments, status stays the
 *    list's inline select (shown read-only here).
 */
class OrderForm
{
    public static function configure(Schema $schema): Schema
    {
        $step = 1 / (10 ** (int) cfg('amount_accuracy'));
        $amountAccuracy = (int) cfg('amount_accuracy');
        $weightAccuracy = (int) cfg('weight_accuracy');

        return $schema
            ->columns(1)
            ->components([
                Section::make('Order')
                    ->columns(4)
                    ->components([
                        Placeholder::make('ordernumber')
                            ->label('Order #')
                            ->content(fn (?Order $record) => (string) ($record?->id ?? ExpenseResource::nextId('tbl_order'))),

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
                                $set('party', null);
                                $set('currency', null);
                            })
                            ->visibleOn('create'),

                        Placeholder::make('branch_name')
                            ->label('Branch')
                            ->content(fn (?Order $record) => (string) fetchbranchname($record?->branch))
                            ->visibleOn('edit'),

                        Select::make('status')
                            ->label('Status')
                            ->options(OrdersTable::STATUSES)
                            // Legacy editorder.php never touched the status (the list's inline select does).
                            ->disabled()
                            ->dehydrated(false)
                            ->visibleOn('edit'),

                        Select::make('party')
                            ->label('Party')
                            ->required()
                            ->searchable()
                            ->getSearchResultsUsing(fn (string $search, Get $get, ?Order $record) => ExpenseResource::partySearch($search, self::optionBranch($get, $record)))
                            ->getOptionLabelUsing(fn ($value) => ExpenseResource::partyLabel($value))
                            ->live()
                            ->afterStateUpdated(fn ($state, Set $set) => $set('currency', OrderResource::partyBalance($state)[3] ?? null))
                            ->columnSpan(2),

                        // includes/partybalance.php: metal (g) and currency balances of the party.
                        Placeholder::make('metalbalancepartybalance')
                            ->label('Metal balance')
                            ->content(fn (Get $get) => ($bal = OrderResource::partyBalance($get('party')))
                                ? number_format((float) $bal[1], $weightAccuracy).' g'
                                : '-'),

                        Placeholder::make('currencybalancepartybalance')
                            ->label('Currency balance')
                            ->content(fn (Get $get) => ($bal = OrderResource::partyBalance($get('party')))
                                ? number_format((float) $bal[2], $amountAccuracy).' '.$bal[4]
                                : '-'),

                        // The legacy JS copied the party's currency into #currency (never rendered on the page).
                        Hidden::make('currency')
                            ->dehydrated(),

                        Textarea::make('details')
                            ->label('Details')
                            ->rows(4)
                            ->maxLength(2000)
                            ->columnSpanFull(),
                    ]),

                Section::make('Payment')
                    ->description('Deposit received with the order')
                    ->visibleOn('create')
                    ->components([
                        Repeater::make('payments')
                            ->hiddenLabel()
                            ->table([
                                TableColumn::make('Method')->markAsRequired(),
                                TableColumn::make('Bank')->markAsRequired(),
                                TableColumn::make('Amount')->markAsRequired(),
                            ])
                            ->schema([
                                Select::make('method')
                                    ->label('Method')
                                    ->options(OrderResource::PAYMENT_METHODS)
                                    ->required(),

                                Select::make('bank_account')
                                    ->label('Bank')
                                    ->options(fn (Get $get) => ExpenseResource::accountOptions(self::optionBranch($get, null, '../../'), 1))
                                    ->searchable()
                                    ->required(),

                                TextInput::make('amount')
                                    ->label('Amount')
                                    ->numeric()
                                    ->minValue(0)
                                    ->step($step)
                                    ->required()
                                    ->live(onBlur: true)
                                    ->afterStateUpdated(fn (Get $get, Set $set) => self::recalc($get, $set, '../../')),
                            ])
                            ->addActionLabel('Add payment')
                            ->defaultItems(0)
                            ->reorderable(false)
                            ->live()
                            ->afterStateUpdated(fn (Get $get, Set $set) => self::recalc($get, $set)),

                        Grid::make(3)
                            ->components([
                                TextInput::make('totalpaymentshow')
                                    ->label('Total Payment')
                                    ->default(ExpenseMath::money(0))
                                    ->disabled()
                                    ->dehydrated(false)
                                    ->suffix(fn (Get $get) => (string) fetchcurrencyabb($get('currency') ?: 1))
                                    ->columnStart(3),
                            ]),
                    ]),
            ]);
    }

    /** Branch the party / bank selects are filtered by: the chosen branch on create, the record's on edit. */
    protected static function optionBranch(Get $get, ?Order $record, string $root = ''): ?int
    {
        if ($record) {
            return (int) $record->branch ?: null;
        }

        $branch = $get($root.'branch');

        return $branch ? (int) $branch : null;
    }

    /** Sum of the payment amounts shown in the read-only "Total Payment" box. */
    public static function recalc(Get $get, Set $set, string $root = ''): void
    {
        $total = 0.0;
        foreach ((array) ($get($root.'payments') ?? []) as $payment) {
            $total += ExpenseMath::toFloat($payment['amount'] ?? 0);
        }

        $set($root.'totalpaymentshow', ExpenseMath::money($total));
    }
}

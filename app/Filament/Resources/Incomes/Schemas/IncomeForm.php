<?php

namespace App\Filament\Resources\Incomes\Schemas;

use App\Filament\Resources\Expenses\ExpenseResource;
use App\Filament\Resources\Parties\Support\AddPartyOption;
use App\Filament\Support\ExpenseMath;
use App\Filament\Support\TransactionMath;
use App\Models\IncomeMain;
use App\Support\IncomeDocument;
use App\Support\Legacy;
use Filament\Forms\Components\DatePicker;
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
 * Enter / Edit Income (the panel twin of partials.income-form), top to bottom: number + direction + date
 * + branch, party / currency / exchange rate / reference, memo, the income lines and the totals.
 *
 *  - Debit party (the default): the party owes the company; Credit party gives income back (Reference =
 *    the original document's number);
 *  - the party select lists the parties of the branch and currency (like the Classic select), with the
 *    "+" of Add Party; a line lists the Sales Income / Other Income accounts of the branch;
 *  - each line has an output VAT code (SR by default); its VAT and total, and the footer, are shown live
 *    with IncomeDocument::lineAmounts() and computed again on the server by IncomeDocument::save();
 *  - an edit keeps the document's branch (shown, not changeable), like the Classic edit page.
 */
class IncomeForm
{
    public static function configure(Schema $schema): Schema
    {
        $step = 1 / (10 ** (int) cfg('amount_accuracy'));
        $rateStep = 1 / (10 ** TransactionMath::exchangeRateAccuracy());

        return $schema
            ->columns(1)
            ->components([
                Section::make('Income Debit / Credit')
                    ->columns(4)
                    ->components([
                        Placeholder::make('incomenumber')
                            ->label('No.')
                            ->content(fn (?IncomeMain $record) => IncomeDocument::number($record?->id ?? (int) ExpenseResource::nextId(IncomeDocument::MAIN_TABLE))),

                        Select::make('direction')
                            ->label('Direction')
                            ->options(IncomeDocument::OPTIONS)
                            ->default(IncomeDocument::DEBIT_PARTY)
                            ->selectablePlaceholder(false)
                            ->required()
                            ->live()
                            ->helperText(fn (Get $get) => IncomeDocument::isCredit($get('direction'))
                                ? 'Income given back (refund, rebate, discount): the party is credited with the total.'
                                : 'Income charged: the party is debited with the total.'),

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
                            // a branch user only posts to their own branch; an edit keeps the document's branch
                            ->disabled(fn (string $operation) => $operation === 'edit' || Legacy::branch() !== 0)
                            ->dehydrated(fn (string $operation) => $operation === 'create')
                            ->afterStateUpdated(function (Set $set) {
                                $set('party', null);
                                $set('lines', []);
                                self::fillTotals($set, 0.0, 0.0);
                            }),
                    ]),

                Section::make()
                    ->columns(4)
                    ->components([
                        AddPartyOption::on(Select::make('party')
                            ->label('Party')
                            ->required()
                            ->searchable()
                            ->getSearchResultsUsing(fn (string $search, Get $get) => ExpenseResource::partySearch($search, self::branchOf($get), $get('currency')))
                            ->getOptionLabelUsing(fn ($value) => ExpenseResource::partyLabel($value))
                            // the party balance widget above the form (ShowsPartyBalance) follows the choice
                            ->live()
                            ->columnSpan(2), hint: true),

                        Select::make('currency')
                            ->label('Currency')
                            ->options(fn () => ExpenseResource::currencyOptions())
                            ->default(1)
                            ->selectablePlaceholder(false)
                            ->required()
                            ->live()
                            // the parties are listed by currency: a new currency starts the party over with its rate
                            ->afterStateUpdated(function ($state, Set $set) {
                                $set('exchangerate', ExpenseResource::exchangeRate($state));
                                $set('party', null);
                            }),

                        TextInput::make('exchangerate')
                            ->label('Exchange Rate')
                            ->numeric()
                            ->step($rateStep)
                            ->minValue(0)
                            ->default(fn () => ExpenseResource::exchangeRate(1))
                            ->required(),

                        TextInput::make('reference')
                            ->label('Reference')
                            ->maxLength(100)
                            ->helperText(fn (Get $get) => IncomeDocument::isCredit($get('direction')) ? 'Number of the original document' : 'Customer reference')
                            ->columnSpan(2),

                        TextInput::make('memo')
                            ->label('Memo')
                            ->maxLength(500)
                            ->columnSpan(2),
                    ]),

                Repeater::make('lines')
                    ->label('Income lines')
                    ->table([
                        TableColumn::make('Account')->markAsRequired(),
                        TableColumn::make('Description'),
                        TableColumn::make('Amount')->markAsRequired(),
                        TableColumn::make('VAT code')->markAsRequired(),
                        TableColumn::make('VAT'),
                        TableColumn::make('Total'),
                    ])
                    ->schema([
                        Select::make('account')
                            ->label('Account')
                            ->options(fn (Get $get) => IncomeDocument::accountOptions(self::branchOf($get, '../../')))
                            ->searchable()
                            ->required(),

                        TextInput::make('memo')
                            ->label('Description')
                            ->maxLength(500),

                        TextInput::make('subtotal')
                            ->label('Amount')
                            ->numeric()
                            ->step($step)
                            ->minValue(0)
                            ->required()
                            ->live(onBlur: true)
                            ->afterStateUpdated(fn (Get $get, Set $set) => self::recalc($get, $set, '../../')),

                        Select::make('vat_code')
                            ->label('VAT code')
                            ->options(fn () => self::vatCodeOptions())
                            ->default(IncomeDocument::DEFAULT_VAT_CODE)
                            ->selectablePlaceholder(false)
                            ->required()
                            ->live()
                            ->afterStateUpdated(fn (Get $get, Set $set) => self::recalc($get, $set, '../../')),

                        Placeholder::make('vat')
                            ->label('VAT')
                            ->content(fn (Get $get) => ExpenseMath::money(self::line($get('subtotal'), $get('vat_code'))['vat'])),

                        Placeholder::make('total')
                            ->label('Total')
                            ->content(fn (Get $get) => ExpenseMath::money(self::line($get('subtotal'), $get('vat_code'))['total'])),
                    ])
                    ->addActionLabel('Add line')
                    ->defaultItems(1)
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
                                // shown only: IncomeDocument::save() computes the stored figures
                                TextInput::make('subtotal')
                                    ->label('Subtotal')
                                    ->default(ExpenseMath::money(0))
                                    ->disabled()
                                    ->dehydrated(false)
                                    ->suffix(fn (Get $get) => (string) fetchcurrencyabb($get('currency'))),

                                TextInput::make('vat')
                                    ->label('VAT')
                                    ->default(ExpenseMath::money(0))
                                    ->disabled()
                                    ->dehydrated(false)
                                    ->suffix(fn (Get $get) => (string) fetchcurrencyabb($get('currency'))),

                                TextInput::make('total')
                                    ->label('Total')
                                    ->default(ExpenseMath::money(0))
                                    ->disabled()
                                    ->dehydrated(false)
                                    ->suffix(fn (Get $get) => (string) fetchcurrencyabb($get('currency'))),
                            ]),
                    ]),
            ]);
    }

    /** @return array<string, string> code => "SR — Standard Rated" */
    public static function vatCodeOptions(): array
    {
        return array_map(fn (array $code) => $code['label'], IncomeDocument::vatCodes());
    }

    /**
     * One line's figures as IncomeDocument::save() will store them.
     *
     * @return array{subtotal: float, vat_code: string, vat_rate: float, vat: float, total: float}
     */
    public static function line(mixed $subtotal, mixed $code): array
    {
        return IncomeDocument::lineAmounts(ExpenseMath::toFloat($subtotal), (string) ($code ?: IncomeDocument::DEFAULT_VAT_CODE));
    }

    /** Refill the footer from the lines (the same sums as IncomeDocument::save()). */
    public static function recalc(Get $get, Set $set, string $root = ''): void
    {
        $subtotal = 0.0;
        $vat = 0.0;
        foreach ((array) ($get($root.'lines') ?? []) as $line) {
            $amounts = self::line($line['subtotal'] ?? 0, $line['vat_code'] ?? null);
            $subtotal += $amounts['subtotal'];
            $vat += $amounts['vat'];
        }

        self::fillTotals($set, $subtotal, round($vat, 2), $root);
    }

    protected static function fillTotals(Set $set, float $subtotal, float $vat, string $root = ''): void
    {
        $set($root.'subtotal', ExpenseMath::money($subtotal));
        $set($root.'vat', ExpenseMath::money($vat));
        $set($root.'total', ExpenseMath::money($subtotal + $vat));
    }

    /** The document's branch (the chosen one on create, the stored one on edit); null = none yet. */
    protected static function branchOf(Get $get, string $root = ''): ?int
    {
        $branch = (int) $get($root.'branch');

        return $branch > 0 ? $branch : null;
    }
}

<?php

namespace App\Filament\Resources\Journals\Schemas;

use App\Filament\Resources\Expenses\ExpenseResource;
use App\Filament\Resources\Journals\JournalResource;
use App\Filament\Support\ExpenseMath;
use App\Models\Journal;
use App\Support\Legacy;
use Filament\Forms\Components\DatePicker;
use Filament\Forms\Components\Hidden;
use Filament\Forms\Components\Repeater;
use Filament\Forms\Components\Repeater\TableColumn;
use Filament\Forms\Components\Select;
use Filament\Forms\Components\Textarea;
use Filament\Forms\Components\TextInput;
use Filament\Infolists\Components\TextEntry;
use Filament\Schemas\Components\Grid;
use Filament\Schemas\Components\Section;
use Filament\Schemas\Components\Utilities\Get;
use Filament\Schemas\Components\Utilities\Set;
use Filament\Schemas\Schema;
use Filament\Support\Enums\Alignment;
use Filament\Support\Enums\FontWeight;

/**
 * Enter / Edit Journal form: a QuickBooks-style "Make General Journal Entries" — a header (Journal #,
 * date, branch, currency, memo) and a table of lines, each debiting or crediting one account or party,
 * with live Debit / Credit totals and a Balanced / Difference badge. Saved through
 * App\Services\JournalEntryService (CreateJournal / EditJournal), which pairs the lines into tbl_journal rows.
 *
 * Legacy rules kept from enterjournal.php / editjournal.php:
 *  - an account / party select is the combined list of bank-like accounts, expense / income accounts
 *    and parties ("P-<id>"), filtered by branch and currency on create (edit: all branches);
 *  - changing the currency resets the line accounts and sets the hidden exchange rate to the
 *    currency's rate (ajaxedit type 2); the currency is read-only on edit (still submitted);
 *  - a branch user only posts to their own branch.
 */
class JournalForm
{
    public static function configure(Schema $schema): Schema
    {
        return $schema
            ->columns(1)
            ->components([
                Section::make('Journal')
                    ->description('Every entry needs equal debits and credits. It posts to the ledgers and reports at once.')
                    ->columns(['default' => 1, 'sm' => 2, 'lg' => 4])
                    ->components([
                        TextEntry::make('journalnumber')
                            ->label('Journal #')
                            ->state(fn (?Journal $record) => (string) ($record?->getKey() ?? ExpenseResource::nextId('tbl_journal'))),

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
                            ->afterStateUpdated(fn (Get $get, Set $set) => self::resetAccounts($get, $set))
                            ->visibleOn('create'),

                        TextEntry::make('branch_name')
                            ->label('Branch')
                            ->state(fn (?Journal $record) => (string) fetchbranchname($record?->branch))
                            ->visibleOn('edit'),

                        Select::make('currency')
                            ->label('Currency')
                            ->options(fn () => ExpenseResource::currencyOptions())
                            ->default(1)
                            ->required()
                            ->live()
                            // Read-only on the legacy edit page (value still submitted).
                            ->disabled(fn (string $operation): bool => $operation === 'edit')
                            ->dehydrated()
                            ->afterStateUpdated(function ($state, Get $get, Set $set) {
                                // Legacy reloaded the page with ?currency=: the selects start over.
                                $set('exchangerate', ExpenseResource::exchangeRate($state));
                                self::resetAccounts($get, $set);
                            }),

                        Textarea::make('memo')
                            ->label('Memo / description')
                            ->placeholder('Reason for this journal entry')
                            ->rows(2)
                            ->maxLength(500)
                            ->columnSpanFull(),

                        // display:none in the legacy page, still posted.
                        Hidden::make('exchangerate')
                            ->default(fn () => ExpenseResource::exchangeRate(1))
                            ->dehydrated(),
                    ]),

                Section::make('Lines')
                    ->description('Debit or credit one account or party per line. Type a debit and the credit of that line clears, and the other way round.')
                    ->components([
                        self::linesRepeater(),
                    ]),

                // the totals block of the other entry forms (Enter Cheque / Expense): bottom right, one entry per total
                Grid::make(3)
                    ->components([
                        Section::make()
                            ->columnStart(3)
                            ->components([
                                TextEntry::make('total_debit')
                                    ->label('Total debit')
                                    ->weight(FontWeight::Bold)
                                    ->state(fn (Get $get) => self::money(self::totals($get('lines'))['debit']).' '.self::abb($get)),

                                TextEntry::make('total_credit')
                                    ->label('Total credit')
                                    ->weight(FontWeight::Bold)
                                    ->state(fn (Get $get) => self::money(self::totals($get('lines'))['credit']).' '.self::abb($get)),

                                TextEntry::make('balance')
                                    ->hiddenLabel()
                                    ->badge()
                                    ->color(fn (Get $get) => self::totals($get('lines'))['difference'] == 0 ? 'success' : 'warning')
                                    ->state(fn (Get $get) => ($d = self::totals($get('lines'))['difference']) == 0
                                        ? 'Balanced'
                                        : 'Difference '.self::money($d).' '.self::abb($get)),

                                TextEntry::make('base_total')
                                    ->label('Base-currency total')
                                    ->weight(FontWeight::Bold)
                                    ->visible(fn (Get $get) => (int) $get('currency') !== 1 && (float) $get('exchangerate') > 0)
                                    ->state(fn (Get $get) => self::money(self::totals($get('lines'))['debit'] * (float) $get('exchangerate')).' '.fetchcurrencyabb(1))
                                    ->helperText(fn (Get $get) => '1 '.self::abb($get).' = '.rtrim(rtrim(number_format((float) $get('exchangerate'), 6, '.', ''), '0'), '.').' '.fetchcurrencyabb(1)),
                            ]),
                    ]),
            ]);
    }

    /** The lines grid: Account / party | Debit | Credit, two empty lines to start, at least two lines. */
    protected static function linesRepeater(): Repeater
    {
        $step = 1 / (10 ** (int) cfg('amount_accuracy'));

        $amount = fn (string $name, string $other) => TextInput::make($name)
            // the table hides field labels on wide screens; stacked on a phone they name the input
            ->label(ucfirst($name))
            ->numeric()
            ->minValue(0)
            ->step($step)
            ->placeholder(number_format(0, (int) cfg('amount_accuracy')))
            ->suffix(fn (Get $get) => (string) fetchcurrencyabb($get('../../currency')))
            ->extraInputAttributes(['class' => 'text-end'])
            ->live(onBlur: true)
            // one side per line: typing a debit clears the credit and the other way round
            ->afterStateUpdated(function ($state, Set $set) use ($other) {
                if (ExpenseMath::toFloat($state) > 0) {
                    $set($other, null);
                }
            });

        return Repeater::make('lines')
            ->hiddenLabel()
            ->table([
                TableColumn::make('Account / party')->markAsRequired(),
                TableColumn::make('Debit')->alignment(Alignment::End)->width('13rem'),
                TableColumn::make('Credit')->alignment(Alignment::End)->width('13rem'),
            ])
            ->schema([
                Select::make('account')
                    ->label('Account / party')
                    ->placeholder('Choose an account or search a party')
                    ->searchable()
                    ->options(fn (Get $get, string $operation) => JournalResource::sideAccountOptions(self::optionBranch($get, $operation), $get('../../currency')))
                    ->getSearchResultsUsing(fn (string $search, Get $get, string $operation) => JournalResource::sideSearch($search, self::optionBranch($get, $operation), $get('../../currency')))
                    ->getOptionLabelUsing(fn ($value) => JournalResource::sideLabel($value)),
                $amount('debit', 'credit'),
                $amount('credit', 'debit'),
            ])
            ->defaultItems(2)
            ->minItems(2)
            ->reorderable(false)
            ->addActionLabel('Add line')
            ->live()
            ->validationMessages(['min' => 'A journal needs at least two lines: one debit and one credit.']);
    }

    /** Debit / credit totals and their difference of the raw lines state, to the amount accuracy. */
    public static function totals(?array $lines): array
    {
        $acc = (int) cfg('amount_accuracy');
        $debit = $credit = 0.0;
        foreach ($lines ?? [] as $line) {
            $debit += ExpenseMath::toFloat($line['debit'] ?? 0);
            $credit += ExpenseMath::toFloat($line['credit'] ?? 0);
        }
        $debit = round($debit, $acc);
        $credit = round($credit, $acc);

        return ['debit' => $debit, 'credit' => $credit, 'difference' => round(abs($debit - $credit), $acc)];
    }

    /** May the entry be posted as it stands (balanced and not empty)? Guards the submit button. */
    public static function balanced(?array $lines): bool
    {
        $totals = self::totals($lines);

        return $totals['difference'] == 0 && $totals['debit'] > 0;
    }

    protected static function money(float $value): string
    {
        return number_format($value, (int) cfg('amount_accuracy'));
    }

    protected static function abb(Get $get): string
    {
        return (string) fetchcurrencyabb($get('currency'));
    }

    /** A new branch or currency lists other accounts: every line's account starts over, amounts stay. */
    protected static function resetAccounts(Get $get, Set $set): void
    {
        $lines = $get('lines') ?? [];
        foreach ($lines as $key => $line) {
            $lines[$key]['account'] = null;
        }
        $set('lines', $lines);
    }

    /** Branch the selects are filtered by: the chosen branch on create, none on edit (legacy $branch undefined). */
    protected static function optionBranch(Get $get, string $operation): ?int
    {
        if ($operation === 'edit') {
            return null;
        }

        $branch = $get('../../branch');

        return $branch ? (int) $branch : null;
    }
}

<?php

namespace App\Filament\Resources\Journals\Schemas;

use App\Filament\Resources\Expenses\ExpenseResource;
use App\Filament\Resources\Journals\JournalResource;
use App\Models\Journal;
use App\Support\Legacy;
use Filament\Forms\Components\DatePicker;
use Filament\Forms\Components\Hidden;
use Filament\Forms\Components\Placeholder;
use Filament\Forms\Components\Select;
use Filament\Forms\Components\TextInput;
use Filament\Schemas\Components\Section;
use Filament\Schemas\Components\Utilities\Get;
use Filament\Schemas\Components\Utilities\Set;
use Filament\Schemas\Schema;

/**
 * Enter / Edit Journal form (legacy enterjournal.php / editjournal.php), top to bottom:
 * journal # + date + branch, memo, currency / from / to / amount (+ hidden exchange rate).
 *
 * Legacy rules reproduced:
 *  - From and To are one combined select of bank-like accounts, expense/income accounts and
 *    parties ("P-<id>"), filtered by branch and currency on create (edit: all branches);
 *  - changing the currency reloaded the page: from / to are reset and the hidden exchange
 *    rate takes the currency's exchange_rate (ajaxedit type 2);
 *  - currency is read-only on edit (value still submitted).
 */
class JournalForm
{
    public static function configure(Schema $schema): Schema
    {
        $step = 1 / (10 ** (int) cfg('amount_accuracy'));

        return $schema
            ->columns(1)
            ->components([
                Section::make('Journal')
                    ->columns(3)
                    ->components([
                        Placeholder::make('journalnumber')
                            ->label('Journal #')
                            ->content(fn (?Journal $record) => (string) ($record?->id ?? ExpenseResource::nextId('tbl_journal'))),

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
                                $set('from_account', null);
                                $set('to_account', null);
                            })
                            ->visibleOn('create'),

                        Placeholder::make('branch_name')
                            ->label('Branch')
                            ->content(fn (?Journal $record) => (string) fetchbranchname($record?->branch))
                            ->visibleOn('edit'),

                        TextInput::make('memo')
                            ->label('Memo')
                            ->maxLength(500)
                            ->columnSpanFull(),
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
                                // Legacy reloaded the page with ?currency=: the selects start over.
                                $set('exchangerate', ExpenseResource::exchangeRate($state));
                                $set('from_account', null);
                                $set('to_account', null);
                            }),

                        self::side('from_account', 'From'),

                        self::side('to_account', 'To'),

                        TextInput::make('amount')
                            ->label('Amount')
                            ->numeric()
                            ->step($step)
                            ->required()
                            ->suffix(fn (Get $get) => (string) fetchcurrencyabb($get('currency'))),

                        // display:none in the legacy page, still posted.
                        Hidden::make('exchangerate')
                            ->default(fn () => ExpenseResource::exchangeRate(1))
                            ->dehydrated(),
                    ]),
            ]);
    }

    /** The combined account-or-party select (accounts listed, parties found by searching). */
    protected static function side(string $name, string $label): Select
    {
        return Select::make($name)
            ->label($label)
            ->required()
            ->searchable()
            ->options(fn (Get $get, string $operation) => JournalResource::sideAccountOptions(self::optionBranch($get, $operation), $get('currency')))
            ->getSearchResultsUsing(fn (string $search, Get $get, string $operation) => JournalResource::sideSearch($search, self::optionBranch($get, $operation), $get('currency')))
            ->getOptionLabelUsing(fn ($value) => JournalResource::sideLabel($value));
    }

    /** Branch the selects are filtered by: the chosen branch on create, none on edit (legacy $branch undefined). */
    protected static function optionBranch(Get $get, string $operation): ?int
    {
        if ($operation === 'edit') {
            return null;
        }

        $branch = $get('branch');

        return $branch ? (int) $branch : null;
    }
}

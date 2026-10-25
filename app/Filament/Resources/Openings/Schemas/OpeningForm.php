<?php

namespace App\Filament\Resources\Openings\Schemas;

use App\Filament\Resources\ExchangeMetals\Schemas\ExchangeMetalForm;
use App\Filament\Support\ExchangeItemPicker;
use App\Filament\Support\ExchangeMath;
use App\Models\Opening;
use App\Support\Legacy;
use Filament\Forms\Components\DatePicker;
use Filament\Forms\Components\Hidden;
use Filament\Forms\Components\Repeater;
use Filament\Forms\Components\Select;
use Filament\Forms\Components\TextInput;
use Filament\Infolists\Components\TextEntry;
use Filament\Notifications\Notification;
use Filament\Schemas\Components\Section;
use Filament\Schemas\Components\Utilities\Get;
use Filament\Schemas\Components\Utilities\Set;
use Filament\Schemas\Schema;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

/**
 * Open Metal entry / edit form (legacy openmetal.php + editopening.php +
 * modals/modalentersubdetails.php).
 *
 * Legacy behaviours reproduced:
 *  - branch from ?branch= (create) or the record (edit); a branch user cannot pick another branch;
 *  - Opening # = next auto-increment (create) / id (edit); date defaults to today;
 *  - item select over every tbl_item row: picking one fills description and purity (actual_purity)
 *    and, for barcodeable items, one "piece" row per quantity (quantity >= 1);
 *  - pure weight = gross x purity, total making = unit making x gross, unit making = total / gross;
 *  - totals of quantity, gross weight, pure weight (and making, stored as subtotal/total making);
 *  - "Next" disabled while the table is empty.
 *
 * Port-era addition: the optional "Cost per pure gram" (tbl_opening.cost_per_pure_gram) the gold
 * ledger prices the opening's pure gold at; blank = the gold rate on the books for the date.
 */
class OpeningForm
{
    public static function configure(Schema $schema): Schema
    {
        return $schema
            ->columns(1)
            ->components([
                Section::make('Open Metal')
                    ->columns(['md' => 3])
                    ->components([
                        Select::make('branch')
                            ->label('Branch')
                            ->options(fn () => ExchangeMetalForm::branchOptions())
                            ->default(fn () => ExchangeMetalForm::defaultBranch())
                            ->required()
                            ->native(false)
                            ->live()
                            ->disabled(fn (string $operation): bool => $operation === 'edit' || Legacy::branch() !== 0)
                            ->dehydrated(),

                        TextEntry::make('opening_number')
                            ->label('Opening #')
                            ->state(fn (?Opening $record) => $record?->getKey() ?? self::nextId())
                            ->weight('bold'),

                        DatePicker::make('date')
                            ->label('Date')
                            ->native(false)
                            ->displayFormat('d/m/Y')
                            ->default(fn () => date('Y-m-d'))
                            ->required(),

                        // Gold ledger: tbl_opening.cost_per_pure_gram, in the base currency.
                        TextInput::make('cost_per_pure_gram')
                            ->label('Cost per pure gram')
                            ->numeric()
                            ->minValue(0)
                            ->step(1 / (10 ** ExchangeMath::amountAccuracy()))
                            ->placeholder('Book rate')
                            ->suffix('/ g')
                            ->helperText('Blank = the gold rate on the books for the opening date')
                            ->formatStateUsing(fn ($state) => $state === null || $state === '' ? null : (float) $state),
                    ]),

                Section::make('Items')
                    ->components([
                        self::lines(),
                    ]),

                Section::make('Totals')
                    ->columns(['md' => 2, 'xl' => 4])
                    ->components([
                        TextEntry::make('total_quantity')->label('Total Quantity')->weight('bold')
                            ->state(fn (Get $get) => (int) ExchangeMath::openingTotals($get('lines'))['quantity'].' Pcs'),
                        TextEntry::make('total_gweight')->label('Total Gross Weight')->weight('bold')
                            ->state(fn (Get $get) => ExchangeMath::fmtWeight(ExchangeMath::openingTotals($get('lines'))['gweight'])),
                        TextEntry::make('total_pweight')->label('Total Pure Weight')->weight('bold')
                            ->state(fn (Get $get) => ExchangeMath::fmtWeight(ExchangeMath::openingTotals($get('lines'))['pweight'])),
                        TextEntry::make('total_making')->label('Total Making')->weight('bold')
                            ->state(fn (Get $get) => ExchangeMath::fmtAmount(ExchangeMath::openingTotals($get('lines'))['making'])),
                    ]),
            ]);
    }

    /** The openmetal.php item table as a repeater (one row = one tbl_opening_details row). */
    public static function lines(): Repeater
    {
        $weightStep = 1 / (10 ** ExchangeMath::weightAccuracy());
        $amountStep = 1 / (10 ** ExchangeMath::amountAccuracy());

        return Repeater::make('lines')
            ->hiddenLabel()
            ->defaultItems(0)
            ->addActionLabel('Add item')
            ->cloneable() // legacy "duplicate last row" button
            ->reorderable(false)
            ->columns(['md' => 4, 'xl' => 12])
            ->itemLabel(fn (array $state): ?string => ($state['item_id'] ?? null) ? DB::table('tbl_item')->where('id', (int) $state['item_id'])->value('item_code') : null)
            ->schema([
                ExchangeItemPicker::openingSelect()->columnSpan(['md' => 2, 'xl' => 3]),

                TextInput::make('description')
                    ->label('Description')
                    ->required()
                    ->maxLength(1000)
                    ->columnSpan(['md' => 2, 'xl' => 3]),

                TextInput::make('purity')
                    ->label('Purity')
                    ->numeric()
                    ->minValue(0)
                    ->step($weightStep)
                    ->required()
                    ->live(onBlur: true)
                    ->afterStateUpdated(fn ($state, Get $get, Set $set) => $set('pweight', ExchangeMath::pureWeight($get('gweight'), $state))),

                TextInput::make('quantity')
                    ->label('Quantity')
                    ->numeric()
                    ->integer()
                    ->minValue(fn (Get $get) => (int) $get('barcodeable') === 1 ? 1 : 0)
                    ->required()
                    ->live(onBlur: true)
                    ->afterStateUpdated(function ($state, Get $get, Set $set) {
                        if ((int) $get('barcodeable') === 1) {
                            $set('pieces', ExchangeMath::resizePieces($get('pieces'), (int) ExchangeMath::num($state), $get('gweight')));
                        }
                    }),

                TextInput::make('gweight')
                    ->label('Gross Weight')
                    ->numeric()
                    ->minValue(0)
                    ->step($weightStep)
                    ->required()
                    ->live(onBlur: true)
                    ->afterStateUpdated(function ($state, Get $get, Set $set) {
                        $set('pweight', ExchangeMath::pureWeight($state, $get('purity')));
                        $set('totalmaking', ExchangeMath::totalMaking($get('unitmaking'), $state));
                        if ((int) $get('barcodeable') === 1 && (int) ExchangeMath::num($get('quantity')) === 1) {
                            $set('pieces', ExchangeMath::resizePieces($get('pieces'), 1, $state));
                        }
                    }),

                TextInput::make('pweight')
                    ->label('Pure Weight')
                    ->numeric()
                    ->step($weightStep)
                    ->readOnly()
                    ->dehydrated(),

                TextInput::make('unitmaking')
                    ->label('Unit Making')
                    ->numeric()
                    ->step($amountStep)
                    ->required()
                    ->live(onBlur: true)
                    ->afterStateUpdated(fn ($state, Get $get, Set $set) => $set('totalmaking', ExchangeMath::totalMaking($state, $get('gweight')))),

                TextInput::make('totalmaking')
                    ->label('Total Making')
                    ->numeric()
                    ->step($amountStep)
                    ->required()
                    ->live(onBlur: true)
                    ->afterStateUpdated(fn ($state, Get $get, Set $set) => $set('unitmaking', ExchangeMath::unitMaking($state, $get('gweight')))),

                Hidden::make('barcodeable')->default(0),

                ExchangeItemPicker::pieces()
                    ->visible(fn (Get $get): bool => (int) $get('barcodeable') === 1)
                    ->columnSpanFull(),

                ExchangeItemPicker::piecesTotal()
                    ->visible(fn (Get $get): bool => (int) $get('barcodeable') === 1)
                    ->columnSpanFull(),
            ]);
    }

    /** Legacy JavaScript guards, server side: a branch, at least one line, an item per line, pieces = quantity. */
    public static function validate(array $data): void
    {
        $errors = [];
        $branch = (int) ($data['branch'] ?? 0);

        if ($branch === 0) {
            $errors['data.branch'] = 'Please choose a branch.';
        } elseif (Legacy::branch() !== 0 && $branch !== Legacy::branch()) {
            $errors['data.branch'] = 'You cannot use another branch.';
        }

        $lines = array_values((array) ($data['lines'] ?? []));
        if ($lines === []) {
            $errors['data.lines'] = 'Please add at least one item.';
        }

        foreach ($lines as $i => $line) {
            $n = $i + 1;
            if ((int) ($line['item_id'] ?? 0) === 0) {
                $errors['data.lines'] = 'Line '.$n.': please select an item.';

                continue;
            }
            if ((int) ($line['barcodeable'] ?? 0) === 1) {
                $qty = (int) ExchangeMath::num($line['quantity'] ?? 0);
                if ($qty < 1) {
                    $errors['data.lines'] = 'Line '.$n.': quantity must be at least 1 for a barcodeable item.';
                } elseif (count((array) ($line['pieces'] ?? [])) !== $qty) {
                    $errors['data.lines'] = 'Line '.$n.': enter the details of every piece ('.$qty.' expected).';
                }
            }
        }

        if ($errors !== []) {
            Notification::make()->danger()->title('Please try again !')->body(implode(' ', $errors))->send();

            throw ValidationException::withMessages($errors);
        }
    }

    /** Header totals exactly as the legacy page submitted them (totalquantityshow, ...; subtotalmaking = totalmaking = sum). */
    public static function headerTotals(array $data): array
    {
        $totals = ExchangeMath::openingTotals(array_map(fn ($l) => ExchangeMath::normaliseLine($l), (array) ($data['lines'] ?? [])));

        return [
            'date' => todbdate($data['date'] ?? null, date('Y-m-d')),
            'totalquantity' => $totals['quantity'],
            'totalgweight' => $totals['gweight'],
            'totalpweight' => $totals['pweight'],
            'subtotalmaking' => $totals['making'],
            'totalmaking' => $totals['making'],
            'cost_per_pure_gram' => self::costPerPureGram($data),
        ];
    }

    /** Gold ledger: the opening's own cost per pure gram; blank = NULL = the book rate for its date. */
    public static function costPerPureGram(array $data): ?float
    {
        $value = trim((string) ($data['cost_per_pure_gram'] ?? ''));

        return $value === '' ? null : (float) $value;
    }

    public static function nextId(): string
    {
        $row = DB::selectOne("SHOW TABLE STATUS LIKE 'tbl_opening'");

        return (string) ($row->Auto_increment ?? '');
    }
}

<?php

namespace App\Filament\Resources\Openings\Schemas;

use App\Filament\Support\HedgeVoucherMessageField;
use App\Filament\Resources\ExchangeMetals\Schemas\ExchangeMetalForm;
use App\Filament\Support\BillMath;
use App\Filament\Support\ExchangeItemPicker;
use App\Filament\Support\ExchangeMath;
use App\Models\Opening;
use App\Models\Party;
use App\Support\Legacy;
use App\Support\Metal;
use App\Support\OpeningPricing;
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
 * New: "From", the shareholder (a partner party of the branch) the stock came from. It credits that
 * party (fetchpartbals()). Required on a new opening; an older one may stay without.
 *
 * Added with the metal types: the item select offers the items of the branch's metals only, a new
 * opening refuses any other item (App\Support\Metal, as bills and invoices do) and, when the lines
 * hold more than one metal, the weight totals are given per metal (never one gram total of metals).
 *
 * Added with Fix / Unfix (App\Support\OpeningPricing): Enter Bill's header controls - Type (Unfix, the
 * default / Fix), Hedge (Unfix only), Rate (Ounce), Rate (g) and the hidden $/AED rate (no Karat Rates
 * switch: an opening's Gold is always priced at its own Rate (Ounce), OpeningPricing::lineValue()).
 * Unfix W/O Hedge carries no rate (the opening of before); Fix prices the metal so the
 * shareholder is owed money instead of grams; Unfix With Hedge raises a fixing per metal at the rate.
 * The metal value is worked out again on the server when the opening is saved (OpeningPricing::sync()).
 */
class OpeningForm
{
    public static function configure(Schema $schema): Schema
    {
        return $schema
            ->columns(1)
            ->components([
                Section::make('Open Metal')
                    ->columns(['md' => 4])
                    ->components([
                        Select::make('branch')
                            ->label('Branch')
                            ->options(fn () => ExchangeMetalForm::branchOptions())
                            ->default(fn () => ExchangeMetalForm::defaultBranch())
                            ->required()
                            ->native(false)
                            ->live()
                            ->afterStateUpdated(fn ($state, Set $set) => $set('from_party', Party::defaultShareholder($state)))
                            ->disabled(fn (string $operation): bool => $operation === 'edit' || Legacy::branch() !== 0)
                            ->dehydrated(),

                        Select::make('from_party')
                            ->label('From')
                            ->options(fn (Get $get) => Party::shareholderOptions($get('branch')))
                            ->default(fn () => Party::defaultShareholder(ExchangeMetalForm::defaultBranch()))
                            ->helperText('The shareholder this metal came from. Their balance is credited.')
                            // every opening goes into Shareholders, an older one too once it is edited
                            ->required()
                            ->native(false),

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

                        ...self::pricingFields(),

                        // the customer message of the hedge voucher (only while Hedge is chosen)
                        HedgeVoucherMessageField::make('openinghedgetype'),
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
                            ->state(fn (Get $get) => self::weightTotal($get('lines'), 'gweight')),
                        TextEntry::make('total_pweight')->label('Total Pure Weight')->weight('bold')
                            ->state(fn (Get $get) => self::weightTotal($get('lines'), 'pweight')),
                        TextEntry::make('total_making')->label('Total Making')->weight('bold')
                            ->state(fn (Get $get) => ExchangeMath::fmtAmount(ExchangeMath::openingTotals($get('lines'))['making'])),
                        TextEntry::make('total_metal_value')
                            ->label(fn (Get $get) => OpeningPricing::type($get('openingtype')) === OpeningPricing::FIX ? 'Metal Value (owed in money)' : 'Metal Value (fixed by the hedge)')
                            ->weight('bold')
                            ->visible(fn (Get $get) => OpeningPricing::priced($get('openingtype'), $get('openinghedgetype')))
                            ->state(fn (Get $get) => ExchangeMath::fmtAmount(self::metalValue($get))),
                        TextEntry::make('total_owed')->label('The shareholder is owed')->weight('bold')
                            ->state(fn (Get $get) => self::owedText($get)),
                    ]),
            ]);
    }

    /**
     * Enter Bill's header controls (BillForm): Type, Hedge (Unfix only), Rate (Ounce), Rate (g) and the
     * hidden $/AED rate (no Karat Rates switch: the opening's Gold is priced at its own Rate (Ounce)).
     * The rates are only shown (and required) on a priced
     * opening: Fix, or Unfix With Hedge.
     *
     * @return list<mixed>
     */
    public static function pricingFields(): array
    {
        $ra = BillMath::rateAccuracy();
        $priced = fn (Get $get): bool => OpeningPricing::priced($get('openingtype'), $get('openinghedgetype'));
        // a priced opening with no rate yet takes today's gold rate, as Enter Bill opens
        $defaultRate = function (Get $get, Set $set): void {
            if (OpeningPricing::priced($get('openingtype'), $get('openinghedgetype')) && ! (BillMath::n($get('metalozrate')) > 0) && fetchgoldrate() != 0) {
                $set('metalozrate', BillMath::r(fetchgoldrate()));
                $set('metalgrate', BillMath::gramRateFromOzRate(fetchgoldrate(), $get('metalexchangerate') ?: cfg('usd_aed_rate')));
            }
        };

        return [
            Select::make('openingtype')
                ->label('Type')
                ->options(OpeningPricing::TYPES)
                ->default(OpeningPricing::UNFIX)
                ->helperText(fn (Get $get) => OpeningPricing::type($get('openingtype')) === OpeningPricing::FIX
                    ? 'Fix: the metal is priced at the rate; the shareholder is owed money, no grams.'
                    : 'Unfix: the shareholder is owed the grams and the making.')
                ->required()
                ->native(false)
                ->live()
                ->afterStateUpdated(function ($state, Get $get, Set $set) use ($defaultRate) {
                    if (OpeningPricing::type($state) === OpeningPricing::FIX) {
                        $set('openinghedgetype', OpeningPricing::NO_HEDGE);
                    }
                    $defaultRate($get, $set);
                }),

            Select::make('openinghedgetype')
                ->label('Hedge')
                ->options(OpeningPricing::HEDGES)
                ->default(OpeningPricing::NO_HEDGE)
                ->helperText('Hedge: one fixing per metal fixes the shareholder\'s grams into money at the rate.')
                ->visible(fn (Get $get) => OpeningPricing::type($get('openingtype')) === OpeningPricing::UNFIX)
                ->required()
                ->native(false)
                ->live()
                ->afterStateUpdated(fn (Get $get, Set $set) => $defaultRate($get, $set))
                ->dehydrated(),

            TextInput::make('metalozrate')
                ->label('Rate (Ounce)')
                ->numeric()
                ->minValue(0)
                ->step(1 / (10 ** $ra))
                ->suffix('$')
                ->visible($priced)
                ->required($priced)
                ->live(onBlur: true)
                ->afterStateUpdated(fn ($state, Get $get, Set $set) => $set('metalgrate', BillMath::gramRateFromOzRate($state, $get('metalexchangerate')))),

            TextInput::make('metalgrate')
                ->label('Rate (g)')
                ->numeric()
                ->minValue(0)
                ->step(1 / (10 ** $ra))
                ->suffix('AED')
                ->visible($priced)
                ->live(onBlur: true)
                ->afterStateUpdated(fn ($state, Get $get, Set $set) => $set('metalozrate', BillMath::ozRateFromGramRate($state, $get('metalexchangerate')))),

            Hidden::make('metalexchangerate')
                ->default(fn () => BillMath::r((float) cfg('usd_aed_rate')))
                ->dehydrated(),
        ];
    }

    /** The metal value of the lines at the form's rate, in the shareholder's currency (OpeningPricing::lineValue()). */
    public static function metalValue(Get $get): float
    {
        if (! OpeningPricing::priced($get('openingtype'), $get('openinghedgetype'))) {
            return 0.0;
        }
        $header = ['metalozrate' => $get('metalozrate'), 'exchangerate' => OpeningPricing::partyRate((int) $get('from_party'))];
        $total = 0.0;
        foreach ((array) $get('lines') as $line) {
            if ((int) ($line['item_id'] ?? 0) === 0) {
                continue;
            }
            $total += OpeningPricing::lineValue(ExchangeMath::normaliseLine($line), $header);
        }

        return $total;
    }

    /** What the shareholder in From is owed for this opening: money (Fix, Hedge) or making + grams (Unfix). */
    public static function owedText(Get $get): string
    {
        $making = ExchangeMath::openingTotals($get('lines'))['making'];
        if (OpeningPricing::type($get('openingtype')) === OpeningPricing::FIX) {
            return ExchangeMath::fmtAmount($making + self::metalValue($get)).' (metal value + making, no grams)';
        }
        if (OpeningPricing::hedge($get('openingtype'), $get('openinghedgetype')) === OpeningPricing::HEDGE) {
            return ExchangeMath::fmtAmount($making + self::metalValue($get)).' (making + the hedge fixings: the grams are fixed)';
        }

        return ExchangeMath::fmtAmount($making).' making + '.self::weightTotal($get('lines'), 'pweight').' pure';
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
                ExchangeItemPicker::openingSelect()->columnSpan(['md' => 2, 'xl' => 3])
                    // only the items of the metals the branch trades (and the line's own item, on an edit)
                    ->options(fn (Get $get, $state) => self::itemOptions($get('../../branch'), $state)),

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

    /** Legacy JavaScript guards, server side: a branch, at least one line, an item per line, pieces = quantity. New: a shareholder of the branch in "From". */
    public static function validate(array $data, bool $isNew = false): void
    {
        $errors = [];
        $branch = (int) ($data['branch'] ?? 0);

        if ($branch === 0) {
            $errors['data.branch'] = 'Please choose a branch.';
        } elseif (Legacy::branch() !== 0 && $branch !== Legacy::branch()) {
            $errors['data.branch'] = 'You cannot use another branch.';
        }

        $from = (int) ($data['from_party'] ?? 0);
        if ($from === 0 && $isNew) {
            $errors['data.from_party'] = 'Please choose the shareholder this metal came from.';
        } elseif ($from !== 0 && $branch !== 0 && ! Party::isShareholderOf($from, $branch)) {
            $errors['data.from_party'] = 'From must be a shareholder of this branch.';
        }

        $lines = array_values((array) ($data['lines'] ?? []));
        if ($lines === []) {
            $errors['data.lines'] = 'Please add at least one item.';
        }

        // Fix / Hedge: priced at a Rate (Ounce), as Enter Bill requires one
        if (($pricing = OpeningPricing::error($data)) !== null) {
            $errors['data.metalozrate'] = $pricing;
        }

        // App\Support\Metal: a branch only takes the items of the metals it trades (a new opening)
        if ($isNew && $branch !== 0 && ($untraded = Metal::untradedItems($branch, array_column($lines, 'item_id'))) !== []) {
            $errors['data.branch'] = Metal::untradedMessage($branch, $untraded);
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

    /**
     * Header totals exactly as the legacy page submitted them (totalquantityshow, ...; subtotalmaking =
     * totalmaking = sum), plus Fix / Unfix, Hedge and the rates (OpeningPricing::headerColumns()); the
     * metal value follows once the lines are written (OpeningPricing::sync()).
     */
    public static function headerTotals(array $data): array
    {
        $totals = ExchangeMath::openingTotals(array_map(fn ($l) => ExchangeMath::normaliseLine($l), (array) ($data['lines'] ?? [])));
        $from = (int) ($data['from_party'] ?? 0);

        return [
            'date' => todbdate($data['date'] ?? null, date('Y-m-d')),
            'from_party' => $from,
            'totalquantity' => $totals['quantity'],
            'totalgweight' => $totals['gweight'],
            'totalpweight' => $totals['pweight'],
            'subtotalmaking' => $totals['making'],
            'totalmaking' => $totals['making'],
        ] + OpeningPricing::headerColumns($data, $from);
    }

    /** The item select's options: the items of the metals $branch trades, plus $current (an edited line's item). */
    public static function itemOptions(mixed $branch, mixed $current = null): array
    {
        $options = Metal::whereTraded(DB::table('tbl_item'), is_numeric($branch) ? (int) $branch : null)
            ->orderBy('item_code')->pluck('item_code', 'id')->all();

        if (is_numeric($current) && ! isset($options[(int) $current])) {
            $code = DB::table('tbl_item')->where('id', (int) $current)->value('item_code');
            if ($code !== null) {
                $options[(int) $current] = $code;
            }
        }

        return $options;
    }

    /** A weight total of the lines: one figure, or "Gold 10.000 g · Silver 20.000 g" when they hold several metals. */
    public static function weightTotal(?array $lines, string $column): string
    {
        $byMetal = [];
        foreach ((array) $lines as $line) {
            if ((int) ($line['item_id'] ?? 0) === 0) {
                continue;
            }
            $metal = Metal::ofItem($line['item_id']);
            $byMetal[$metal] = ($byMetal[$metal] ?? 0.0) + ExchangeMath::num($line[$column] ?? 0);
        }

        if (count($byMetal) <= 1) {
            return ExchangeMath::fmtWeight(ExchangeMath::openingTotals($lines)[$column]);
        }

        $parts = [];
        foreach (array_keys(Metal::all()) as $metal) {
            if (array_key_exists($metal, $byMetal)) {
                $parts[] = Metal::label($metal).' '.ExchangeMath::fmtWeight($byMetal[$metal]);
            }
        }

        return implode(' · ', $parts);
    }

    public static function nextId(): string
    {
        $row = DB::selectOne("SHOW TABLE STATUS LIKE 'tbl_opening'");

        return (string) ($row->Auto_increment ?? '');
    }
}

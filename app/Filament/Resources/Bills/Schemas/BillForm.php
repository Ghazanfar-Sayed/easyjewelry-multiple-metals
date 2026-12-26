<?php

namespace App\Filament\Resources\Bills\Schemas;

use App\Filament\Resources\Parties\Support\AddPartyOption;
use App\Filament\Support\BillItemPicker;
use App\Filament\Support\BillMath;
use App\Filament\Support\HedgeVoucherMessageField;
use App\Filament\Support\ItemDetailsAction;
use App\Filament\Support\KaratRatesToggle;
use App\Filament\Support\LineTaxCode;
use App\Filament\Support\NoGoldValueToggle;
use App\Models\BillNumber;
use App\Support\BillMetalRate;
use App\Support\BillStones;
use App\Support\Countries;
use App\Support\DocumentMetal;
use App\Support\HedgeFixing;
use App\Support\Legacy;
use App\Support\MakingVat;
use App\Support\Metal;
use App\Support\NoGoldValue;
use App\Support\PurityDifference;
use App\Support\Stones;
use App\Support\SupplierCredit;
use Closure;
use Filament\Actions\Action;
use Filament\Forms\Components\DatePicker;
use Filament\Forms\Components\Hidden;
use Filament\Forms\Components\Placeholder;
use Filament\Forms\Components\Repeater;
use Filament\Forms\Components\Repeater\TableColumn;
use Filament\Forms\Components\Select;
use Filament\Forms\Components\TextInput;
use Filament\Schemas\Components\Component;
use Filament\Schemas\Components\Section;
use Filament\Schemas\Components\Utilities\Get;
use Filament\Schemas\Components\Utilities\Set;
use Filament\Schemas\Schema;
use Filament\Support\Icons\Heroicon;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\HtmlString;
use Illuminate\Support\Str;

/**
 * Enter / Edit Bill and Enter / Edit Bill Wholesale (legacy enterbill.php,
 * editbill.php, enterbillwholesale.php, editbillwholesale.php + the
 * modals/modalentersubdetails.php piece rows).
 *
 * State names follow the tbl_bill columns (so EditRecord's default fill works)
 * and the legacy input names for the line / piece / payment arrays:
 *   details[]  item_id description purity quantity gweight stone_weight stone_rate stone_value pweight unitmaking
 *              totalmaking subtotal vat total taxable barcodeable indetailsid tid pieces[]
 *              (stones, App\Support\Stones: Stone Wt comes off the gross weight, Stone Rate per gram in the base
 *              currency, Stone Value = weight × rate ÷ exchange rate, untaxed and apart from the metal and the making)
 *   pieces[]   did dbarcode dgweight dgweighttag dstoneweight dremarks dlocation dnotavailable
 *   payments[] method bank_account amount
 *
 * Every JavaScript formula lives in App\Filament\Support\BillMath.
 */
class BillForm
{
    /** The line fields the server works out (BillMath::recomputeLine()), set back on the form after a change. */
    public const COMPUTED = ['pweight', 'stone_value', 'unitmaking', 'totalmaking', 'subtotal', 'vat', 'total'];

    public static function configure(Schema $schema, string $variant): Schema
    {
        $wholesale = $variant === BillMath::WHOLESALE;
        $wa = BillMath::weightAccuracy();
        $aa = BillMath::amountAccuracy();
        $ra = BillMath::rateAccuracy();

        return $schema
            ->columns(1)
            ->components([
                Section::make(fn (string $operation) => ($operation === 'create' ? 'Enter Bill' : 'Edit Bill').($wholesale ? ' Wholesale' : ''))
                    ->description(fn (Get $get, $livewire) => 'Branch: '.(fetchbranchname($get('branch')) ?? '-')
                        .(self::showsBillMetal($livewire) ? ' · Metal: '.$livewire->billMetalLabel() : ''))
                    ->columns(['default' => 2, 'lg' => 6])
                    ->components([
                        Select::make('branch')
                            ->label('Branch')
                            ->options(fn () => BillItemPicker::branchOptions())
                            ->required()
                            ->live()
                            // legacy: a branch user cannot pick another branch; the bill's branch cannot change on edit.
                            // NEW: the create page chooses the branch together with the bill's metal (ChoosesBranchFirst::
                            // choosesMetal()), so it is locked here too; "Change" on the metal goes back to the cards.
                            ->disabled(fn (string $operation, $livewire) => $operation === 'edit' || Legacy::branch() !== 0
                                || (method_exists($livewire, 'choosesMetal') && $livewire->choosesMetal()))
                            ->dehydrated()
                            ->afterStateUpdated(function ($state, Set $set) {
                                $set('id', self::nextBillNumber($state));
                                $set('party', null);
                                $set('currency', null);
                            }),

                        // App\Support\DocumentMetal: the bill's one metal, read-only ("Mixed" for an old bill of several)
                        Placeholder::make('bill_metal')
                            ->label('Metal')
                            ->visible(fn ($livewire) => self::showsBillMetal($livewire))
                            ->content(fn ($livewire) => new HtmlString('<b>'.e($livewire->billMetalLabel()).'</b>'))
                            ->hintAction(
                                Action::make('changeBillMetal')
                                    ->label('Change')
                                    ->icon(Heroicon::OutlinedArrowPath)
                                    ->visible(fn (string $operation, $livewire) => $operation === 'create'
                                        && method_exists($livewire, 'openMetalChoice') && $livewire->choosesMetal()
                                        && (Legacy::branch() === 0 || count(DocumentMetal::choices($livewire->branch)) > 1))
                                    // another metal reloads the page: the lines already picked would be lost
                                    ->modal(fn ($livewire) => self::hasPickedItems($livewire))
                                    ->requiresConfirmation(fn ($livewire) => self::hasPickedItems($livewire))
                                    ->modalHeading('Change the metal?')
                                    ->modalDescription('The bill starts again for the metal you choose: the lines entered so far are cleared.')
                                    ->modalSubmitActionLabel('Choose the metal')
                                    ->action(fn ($livewire) => $livewire->openMetalChoice())
                            ),

                        TextInput::make('id')
                            ->label('Bill #')
                            ->disabled()
                            ->dehydrated(),

                        Select::make('billtype')
                            ->label('Type')
                            ->options([1 => 'Unfix', 2 => 'Fix'])
                            ->default($wholesale ? 1 : 2)
                            ->required()
                            ->live()
                            // a hedged bill's VAT (Unfix or Fix) is on the making only, a Fix one W/O Hedge on its
                            // subtotal (App\Support\HedgeFixing): the lines follow the type
                            ->afterStateUpdated(function (Get $get, Set $set, string $operation, $old) use ($variant, $wholesale) {
                                if ($wholesale) {
                                    NoGoldValueToggle::follow($get, $set, 'billtype', 'billhedgetype');
                                }
                                $flips = ! $wholesale && NoGoldValue::active($get(NoGoldValue::FIELD), $old, $get('billhedgetype')) !== NoGoldValue::active($get(NoGoldValue::FIELD), $get('billtype'), $get('billhedgetype'));
                                self::recomputeAllLines($get, $set, $variant, $operation, $flips);
                            }),

                        Select::make('billhedgetype')
                            ->label('Hedge')
                            ->options([1 => 'Hedge', 2 => 'W/O Hedge'])
                            ->default(2)
                            ->required()
                            ->live()
                            // Hedge turns the bill to the other side (App\Support\HedgeFixing::type()): Unfix → a Buy fixing,
                            // Fix → a Sell fixing (the legacy Sales Fixing Hedge Voucher)
                            ->helperText(fn (Get $get, $livewire) => self::hedgeHint((int) $get('billtype') === HedgeFixing::FIX, self::nonGoldMetal($livewire)))
                            // Hedge (Unfix or Fix): the VAT of every line on its making only (BillMath, header 'hedged')
                            ->afterStateUpdated(function (Get $get, Set $set, string $operation, $old) use ($variant, $wholesale) {
                                if ($wholesale) {
                                    NoGoldValueToggle::follow($get, $set, 'billtype', 'billhedgetype');
                                }
                                $flips = ! $wholesale && NoGoldValue::active($get(NoGoldValue::FIELD), $get('billtype'), $old) !== NoGoldValue::active($get(NoGoldValue::FIELD), $get('billtype'), $get('billhedgetype'));
                                self::recomputeAllLines($get, $set, $variant, $operation, $flips);
                            }),

                        Select::make('billtax')
                            ->label('Taxation')
                            ->options([1 => 'Tax', 2 => 'Tax-Free'])
                            ->default(2)
                            ->required()
                            ->live()
                            ->afterStateUpdated(fn (Get $get, Set $set, string $operation) => self::recomputeAllLines($get, $set, $variant, $operation)),

                        Select::make('purchaser')
                            ->label('Purchaser')
                            ->options(fn () => BillItemPicker::purchaserOptions())
                            ->default(fn () => Legacy::userId())
                            ->required()
                            // role 2 only ever saw itself in the legacy select
                            ->disabled(fn () => Legacy::role() === 2)
                            ->dehydrated(),

                        TextInput::make('billrefnumber')
                            ->label('Bill Ref')
                            ->maxLength(200),

                        // a bill of a metal other than Gold has no ounce rate: Rate (Ounce), the Karat Rates switch
                        // and Rate (g) are hidden there but still saved with what they hold (App\Support\BillMetalRate),
                        // and the bill's own metal rate (metal_rate, below) prices its lines
                        TextInput::make('metalozrate')
                            ->label('Rate (Ounce)')
                            ->numeric()
                            ->minValue(0)
                            ->step(1 / (10 ** $ra))
                            ->suffix('$')
                            ->required(fn ($livewire) => self::nonGoldMetal($livewire) === null)
                            ->hidden(fn ($livewire) => self::nonGoldMetal($livewire) !== null)
                            ->dehydratedWhenHidden()
                            ->default(function (string $operation) {
                                $goldrate = $operation === 'create' ? fetchgoldrate() : 0;

                                return $goldrate != 0 ? BillMath::r($goldrate) : null;
                            })
                            ->live(onBlur: true)
                            ->afterStateUpdated(function ($state, Get $get, Set $set, string $operation) use ($variant) {
                                $set('metalgrate', BillMath::gramRateFromOzRate($state, $get('metalexchangerate')));
                                self::recomputeAllLines($get, $set, $variant, $operation);
                            }),

                        // Added after the port: connect / disconnect the navbar karat rates for this bill
                        // only. Off, every line prices from the Rate (Ounce) above, typed by hand
                        // (BillMath::recomputeLine, header 'karatrates'); not stored on tbl_bill.
                        // (shared with the invoice form: App\Filament\Support\KaratRatesToggle)
                        KaratRatesToggle::make(fn (Get $get, Set $set, string $operation) => self::recomputeAllLines($get, $set, $variant, $operation))
                            ->hidden(fn ($livewire) => self::nonGoldMetal($livewire) !== null)
                            ->dehydratedWhenHidden(),

                        // wholesale, Unfix W/O Hedge: leave the gold value out of the lines (App\Support\NoGoldValue); the normal
                        // edit of a bill saved so has no switch, but prices its lines the same way
                        ...($wholesale ? [NoGoldValueToggle::make('billtype', 'billhedgetype', fn (Get $get, Set $set, string $operation) => self::recomputeAllLines($get, $set, $variant, $operation))] : [Hidden::make(NoGoldValue::FIELD)->default(0)]),

                        // NEW: the price of a non-gold bill's metal, one pure gram in the base currency, pre-filled from
                        // Metal Types and editable per bill (tbl_bill.metal_rate, App\Support\BillMetalRate)
                        TextInput::make(BillMetalRate::INPUT)
                            ->label(fn ($livewire) => BillMetalRate::label(self::nonGoldMetal($livewire)))
                            ->numeric()
                            ->minValue(0)
                            ->step(1 / (10 ** $ra))
                            ->suffix(fn () => BillMetalRate::currency().'/g')
                            ->visible(fn ($livewire) => self::nonGoldMetal($livewire) !== null)
                            // a Fix bill prices its metal at it, a hedged one fixes it at it
                            ->required(fn (Get $get) => (int) $get('billtype') === HedgeFixing::FIX || HedgeFixing::raises($get('billtype'), $get('billhedgetype')))
                            ->default(fn (string $operation, $livewire) => $operation === 'create' ? BillMetalRate::default(self::nonGoldMetal($livewire)) : null)
                            ->live(onBlur: true)
                            ->afterStateUpdated(fn (Get $get, Set $set, string $operation) => self::recomputeAllLines($get, $set, $variant, $operation)),

                        // legacy: visibility:hidden but posted; computed from the ounce rate (and vice versa)
                        TextInput::make('metalgrate')
                            ->label('Rate (g)')
                            ->numeric()
                            ->minValue(0)
                            ->step(1 / (10 ** $ra))
                            ->suffix('AED')
                            ->hidden(fn ($livewire) => self::nonGoldMetal($livewire) !== null)
                            ->dehydratedWhenHidden()
                            ->default(function (string $operation) {
                                $goldrate = $operation === 'create' ? fetchgoldrate() : 0;

                                return $goldrate != 0 ? BillMath::gramRateFromOzRate($goldrate, cfg('usd_aed_rate')) : null;
                            })
                            ->live(onBlur: true)
                            ->afterStateUpdated(function ($state, Get $get, Set $set, string $operation) use ($variant) {
                                $set('metalozrate', BillMath::ozRateFromGramRate($state, $get('metalexchangerate')));
                                self::recomputeAllLines($get, $set, $variant, $operation);
                            }),

                        Hidden::make('metalexchangerate')
                            ->default(fn () => BillMath::r((float) cfg('usd_aed_rate')))
                            ->dehydrated(),

                        DatePicker::make('date')
                            ->label('Date')
                            ->native(false)
                            ->displayFormat('d/m/Y')
                            ->default(fn (string $operation) => $operation === 'create' ? now()->format('Y-m-d') : null)
                            ->required(),

                        AddPartyOption::on(Select::make('party')
                            ->label('Party')
                            ->searchable()
                            ->getSearchResultsUsing(fn (string $search, Get $get) => BillItemPicker::partySearch($search, $get('branch')))
                            ->getOptionLabelUsing(fn ($value) => BillItemPicker::partyOptionLabel($value))
                            ->required()
                            ->live()
                            ->columnSpan(2)
                            ->afterStateUpdated(function ($state, Get $get, Set $set, string $operation) use ($variant) {
                                // legacy ajaxgetpartybal: currency + exchange rate follow the party
                                $bal = BillItemPicker::partyBalance($state);
                                $set('currency', $bal[3] ?? null);
                                $set('exchangerate', $bal ? BillMath::r((float) $bal[5]) : 1);
                                self::recomputeAllLines($get, $set, $variant, $operation);
                            })),

                        Hidden::make('currency')->dehydrated(),

                        Placeholder::make('currency_display')
                            ->label('Currency')
                            ->content(fn (Get $get) => fetchcurrencyabb($get('currency')) ?? '-'),

                        TextInput::make('exchangerate')
                            ->label('Exchange Rate')
                            ->numeric()
                            ->minValue(0)
                            ->step(1 / (10 ** $ra))
                            ->default(1)
                            ->required()
                            ->live(onBlur: true)
                            ->afterStateUpdated(fn (Get $get, Set $set, string $operation) => self::recomputeAllLines($get, $set, $variant, $operation)),

                        // includes/partybalance.php is the page's PartyBalance widget (ShowsPartyBalance):
                        // one card per metal + the currency, never a lumped metal total

                        // the customer message of the hedge voucher (only while Hedge is chosen)
                        HedgeVoucherMessageField::make('billhedgetype'),
                    ]),

                // FTA plan F5 (App\Support\BillImport): the customs details of an imported purchase
                Section::make('Import details (customs)')
                    ->description('Only for goods imported through UAE customs: the declaration number goes into the FTA Audit File, the VAT paid at customs into the VAT return.')
                    ->columns(3)
                    ->collapsible()
                    ->collapsed(fn (Get $get): bool => blank($get('customs_declaration_no')))
                    ->components([
                        TextInput::make('customs_declaration_no')
                            ->label('Customs Declaration / Permit No.')
                            // no maxlength (it cut the number silently): the rule refuses a longer one with its reason
                            ->helperText('At most 20 characters.')
                            ->rule(fn (): Closure => function (string $attribute, $value, Closure $fail) {
                                if (mb_strlen(trim((string) $value)) > 20) {
                                    $fail('The customs declaration number may be at most 20 characters.');
                                }
                            })
                            ->live(onBlur: true)
                            ->required(fn (Get $get): bool => (float) $get('import_vat_paid') > 0)
                            ->validationMessages(['required' => 'Import VAT paid at customs needs the customs declaration number.']),
                        TextInput::make('import_vat_paid')
                            ->label('Import VAT Paid at Customs (AED)')
                            ->numeric()
                            // no min attribute (the browser stopped the save without the reason): the rule says why
                            ->rule(fn (): Closure => function (string $attribute, $value, Closure $fail) {
                                if (is_numeric($value) && (float) $value < 0) {
                                    $fail('The import VAT must be a number of 0 or more.');
                                }
                            })
                            ->step(0.01)
                            ->live(onBlur: true),
                        Select::make('country_of_origin')
                            ->label('Country of Origin')
                            ->options(Countries::LIST)
                            ->searchable(),
                    ]),

                self::linesRepeater($variant),

                Section::make('Totals')
                    ->columns(['default' => 2, 'lg' => 4])
                    ->components(array_filter([
                        self::totalPlaceholder('totalquantity', 'Total Quantity', fn ($t) => number_format($t['totalquantity']).' Pcs'),
                        self::totalPlaceholder('totalgweight', 'Total Gross Weight', fn ($t) => BillMath::fmt($t['totalgweight'], $wa).' g'),
                        self::totalPlaceholder('totalpweight', 'Total Pure Weight', fn ($t) => BillMath::fmt($t['totalpweight'], $wa).' g'),
                        // stones (App\Support\Stones): only while a line has some
                        self::totalPlaceholder('totalstoneweight', 'Total Stone Weight', fn ($t) => BillMath::fmt($t['totalstoneweight'], $wa).' g')
                            ->visible(fn (Get $get) => self::hasStones($get('details'))),
                        self::totalPlaceholder('totalstonevalue', 'Total Stone Value', fn ($t, $cur) => BillMath::fmt($t['totalstonevalue'], $aa).' '.$cur)
                            ->visible(fn (Get $get) => self::hasStones($get('details'))),
                        $wholesale ? self::totalPlaceholder('subtotalmaking', 'Subtotal Making', fn ($t, $cur) => BillMath::fmt($t['subtotalmaking'], $aa).' '.$cur) : null,
                        self::totalPlaceholder('subtotal', 'Subtotal', fn ($t, $cur) => BillMath::fmt($t['subtotal'], $aa).' '.$cur),
                        self::totalPlaceholder('vat', 'VAT', fn ($t, $cur) => BillMath::fmt($t['vat'], $aa).' '.$cur),
                        TextInput::make('roundoff')
                            ->label('Rounding')
                            ->numeric()
                            ->step(1 / (10 ** $aa))
                            ->default(0)
                            ->live(onBlur: true)
                            ->suffix(fn (Get $get) => fetchcurrencyabb($get('currency'))),
                        self::totalPlaceholder('total', 'Total', fn ($t, $cur) => new HtmlString('<b>'.BillMath::fmt($t['total'], $aa).' '.e((string) $cur).'</b>')),
                    ])),

                Section::make('Payment')
                    ->components([
                        Repeater::make('payments')
                            ->hiddenLabel()
                            ->defaultItems(0)
                            ->addActionLabel('Add payment')
                            ->reorderable(false)
                            ->table([
                                TableColumn::make('Method'),
                                TableColumn::make('Bank'),
                                TableColumn::make('Amount'),
                            ])
                            ->components([
                                Select::make('method')
                                    ->options(BillItemPicker::PAYMENT_METHODS)
                                    ->required(),
                                Select::make('bank_account')
                                    ->options(fn (Get $get) => BillItemPicker::bankAccountOptions($get('../../branch')))
                                    ->searchable()
                                    ->required(),
                                TextInput::make('amount')
                                    ->numeric()
                                    ->step(1 / (10 ** $aa))
                                    ->required()
                                    ->live(onBlur: true),
                            ]),

                        self::totalPlaceholder('totalpayment', 'Total Payment', fn ($t, $cur) => BillMath::fmt($t['totalpayment'], $aa).' '.$cur),
                    ]),

                self::supplierCreditSection($aa),
            ]);
    }

    // ---- supplier credit (App\Support\SupplierCredit) ------------------------

    /**
     * QuickBooks "Apply credits": part of the bill settled from money the supplier already owes us.
     * No cash or bank moves; the server refuses more than the credit or than the bill still owes.
     */
    protected static function supplierCreditSection(int $aa): Section
    {
        $available = fn (Get $get, ?Model $record): float => SupplierCredit::available((int) $get('party'), $record?->getKey() ? (int) $record->getKey() : null);

        return Section::make('Supplier credit')
            ->description('Settle the bill, fully or partly, from credit the supplier already owes you (an advance, a purchase return, an overpayment, an opening balance in your favour). No cash or bank moves.')
            ->columns(['default' => 1, 'md' => 3])
            ->visible(fn (Get $get) => filled($get('party')))
            ->components([
                Placeholder::make('supplier_credit_available')
                    ->label('Credit available')
                    ->content(fn (Get $get, ?Model $record) => BillMath::fmt($available($get, $record), $aa).' '.fetchcurrencyabb($get('currency'))),

                TextInput::make('supplier_credit')
                    ->label('Paid by supplier credit')
                    ->numeric()
                    ->minValue(0)
                    ->step(1 / (10 ** $aa))
                    ->default(0)
                    ->live(onBlur: true)
                    ->suffix(fn (Get $get) => fetchcurrencyabb($get('currency')))
                    ->helperText('At most the credit available and what the bill still owes after its payments.')
                    ->disabled(fn (Get $get, ?Model $record) => $available($get, $record) <= 0 && BillMath::n($get('supplier_credit')) <= 0)
                    ->hintAction(
                        Action::make('useSupplierCredit')
                            ->label('Use credit')
                            ->icon(Heroicon::OutlinedArrowDownTray)
                            ->visible(fn (Get $get, ?Model $record) => $available($get, $record) > 0)
                            ->action(function (Get $get, Set $set, ?Model $record) use ($available, $aa) {
                                $set('supplier_credit', round(max(0.0, min($available($get, $record), self::owedAfterPayments($get))), $aa));
                            })
                    ),

                Placeholder::make('supplier_credit_balance_due')
                    ->label('Still to pay')
                    ->content(fn (Get $get) => BillMath::fmt(max(0.0, self::owedAfterPayments($get) - BillMath::n($get('supplier_credit'))), $aa).' '.fetchcurrencyabb($get('currency'))),
            ]);
    }

    /** The bill's money (Fix and Unfix + Hedge = total, Fix + Hedge = total making = making + VAT, Unfix = total making) less its payment rows, from the form. */
    protected static function owedAfterPayments(Get $get): float
    {
        $totals = BillMath::totals((array) ($get('details') ?? []), $get('roundoff'), (array) ($get('payments') ?? []));
        // an Unfix bill's VAT on the making follows each line's tax code: none on a zero-rated line (App\Support\MakingVat)
        $totalmaking = MakingVat::total($get('billtype'), $get('billtax'), array_filter((array) ($get('details') ?? []), 'is_array'), (float) $totals['subtotalmaking'],
            BillMath::headerTotalMaking($totals['subtotalmaking'], $get('billtax')), $get('billhedgetype'));
        $amount = SupplierCredit::amountOf((int) $get('billtype'), $totals['total'], $totalmaking, $get('billhedgetype'));

        return max(0.0, $amount - $totals['totalpayment']);
    }

    // ---- lines --------------------------------------------------------------

    protected static function linesRepeater(string $variant): Repeater
    {
        $wholesale = $variant === BillMath::WHOLESALE;
        $wa = BillMath::weightAccuracy();
        $aa = BillMath::amountAccuracy();

        $recompute = fn (Get $get, Set $set, string $operation) => self::recomputeLine($get, $set, $variant, $operation);

        return Repeater::make('details')
            ->label('Items')
            ->defaultItems(1)
            ->minItems(1)
            ->reorderable(false)
            // legacy wholesale "duplicate last row" button (create only: an edited row carries barcode ids)
            ->cloneable(fn (string $operation) => $wholesale && $operation === 'create')
            ->deleteAction(fn (Action $action) => $action
                // legacy edit wholesale: a line with sold / layaway / Shopify pieces cannot be removed
                ->disabled(fn (array $arguments, Repeater $component) => (int) ($component->getRawItemState($arguments['item'])['tid'] ?? 0) > 0))
            ->itemLabel(fn (array $state) => ($code = fetchitemcode($state['item_id'] ?? null)) ? $code.' - '.($state['description'] ?? '') : 'New item')
            // FTA plan R1.1: change the tax code of one line (with a reason)
            ->extraItemActions([
                LineTaxCode::action('bill', function (array $items, Get $get, Repeater $component) use ($variant) {
                    $header = self::lineHeader($get);
                    $divide = self::dividesMetalByExchangeRate($variant, (string) $component->getContainer()->getOperation());
                    foreach ($items as $key => $line) {
                        if (is_array($line)) {
                            $items[$key] = array_merge($line, array_intersect_key(self::computeLine($line, $header, $variant, $divide), array_flip(self::COMPUTED)));
                        }
                    }

                    return $items;
                }),
                // WinGold's "Item Details" pop-up of the line (App\Filament\Support\ItemDetailsAction)
                self::itemDetailsAction($variant),
            ])
            ->columns(['default' => 2, 'lg' => 6])
            ->components(array_values(array_filter([
                BillItemPicker::itemSelect(function (Get $get, Set $set, string $operation) use ($variant) {
                    $set('standard_purity', null); // the new item's own (standardPurity())
                    $set('pweight', BillMath::pureWeight($get('gweight'), $get('purity')));
                    self::syncPieces($get, $set);
                    self::recomputeLine($get, $set, $variant, $operation);
                })
                    // like WinGold, entering the item opens the line's Item Details pop-up
                    ->afterStateUpdated(function ($state, Component $component, mixed $livewire): void {
                        if (filled($state)) {
                            ItemDetailsAction::open($component, $livewire);
                        }
                    })
                    // legacy locked the item once picked on edit (existing rows) — pieces depend on it
                    ->disabled(fn (Get $get) => filled($get('indetailsid')))
                    ->dehydrated(),

                TextInput::make('description')
                    ->label('Description')
                    ->required()
                    ->maxLength(1000)
                    ->columnSpan(2),

                TextInput::make('purity')
                    ->label('Purity')
                    ->numeric()
                    ->minValue(0)
                    ->step(1 / (10 ** $wa))
                    ->required()
                    // App\Support\PurityDifference: the stock is held at the item's standard purity
                    ->helperText(fn (Get $get) => self::purityHint($get))
                    ->live(onBlur: true)
                    ->afterStateUpdated($recompute),

                // an edited line's standard purity (PurityDifference::billStandards()); null = the item's own
                Hidden::make('standard_purity')->dehydrated(false),

                TextInput::make('quantity')
                    ->label('Quantity')
                    ->numeric()
                    ->integer()
                    ->required()
                    // barcodeable items need at least one piece; edit wholesale: never below the sold pieces
                    ->minValue(fn (Get $get) => (int) $get('barcodeable') === 1 ? max(1, (int) $get('tid')) : 0)
                    ->live(onBlur: true)
                    ->afterStateUpdated(fn (Get $get, Set $set) => self::syncPieces($get, $set)),

                TextInput::make('gweight')
                    ->label('Gross Weight')
                    ->numeric()
                    ->minValue(0)
                    ->step(1 / (10 ** $wa))
                    ->suffix('g')
                    ->required()
                    ->live(onBlur: true)
                    ->afterStateUpdated(function (Get $get, Set $set, string $operation) use ($variant) {
                        if ($variant === BillMath::WHOLESALE) {
                            $set('totalmaking', BillMath::wholesaleTotalMaking($get('unitmaking'), $get('gweight')));
                        }
                        self::recomputeLine($get, $set, $variant, $operation);
                        self::syncPieces($get, $set);
                    }),

                // stones (App\Support\Stones): their grams come off the gross weight, their value is apart from the
                // metal and the making and never taxed
                TextInput::make('stone_weight')
                    ->label('Stone Wt')
                    ->numeric()
                    ->minValue(0)
                    ->step(1 / (10 ** $wa))
                    ->suffix('g')
                    ->default(0)
                    ->live(onBlur: true)
                    // the stone rate and value are typed / shown in the Item Details pop-up
                    ->helperText(fn (Get $get) => BillMath::n($get('stone_weight')) > 0
                        ? 'Net Wt '.BillMath::fmt(max(0.0, BillMath::n($get('gweight')) - BillMath::n($get('stone_weight'))), $wa).' g'
                            .' · Stones '.BillMath::fmt(BillMath::n($get('stone_value')), $aa)
                        : null)
                    ->rule(fn (Get $get): Closure => function (string $attribute, $value, Closure $fail) use ($get) {
                        if (BillMath::n($value) > BillMath::n($get('gweight'))) {
                            $fail('The stone weight cannot be more than the gross weight.');
                        }
                    })
                    ->afterStateUpdated(function (Get $get, Set $set, string $operation) use ($variant) {
                        if ($variant === BillMath::WHOLESALE) {
                            // the making per gram is on the gross weight, stones included (App\Support\Stones)
                            $set('totalmaking', BillMath::wholesaleTotalMaking($get('unitmaking'), $get('gweight')));
                        }
                        self::recomputeLine($get, $set, $variant, $operation);
                        self::syncPieces($get, $set);
                    }),

                // the stone rate (per gram, base currency) and value live in the Item Details pop-up; the line keeps them
                Hidden::make('stone_rate')
                    ->default(0)
                    ->dehydrated()
                    ->afterStateUpdated($recompute),

                Hidden::make('stone_value')
                    ->dehydrated(),

                TextInput::make('pweight')
                    ->label('Pure Weight')
                    ->numeric()
                    ->suffix('g')
                    ->helperText(fn (Get $get) => BillMath::n($get('stone_weight')) > 0 ? 'Net weight × purity' : null)
                    ->readOnly()
                    ->dehydrated(),

                $wholesale
                    ? TextInput::make('unitmaking')
                        ->label('Unit Making')
                        ->numeric()
                        ->step(1 / (10 ** $aa))
                        ->required()
                        ->live(onBlur: true)
                        ->afterStateUpdated(function ($state, Get $get, Set $set, string $operation) use ($variant) {
                            $set('totalmaking', BillMath::wholesaleTotalMaking($state, $get('gweight')));
                            self::recomputeLine($get, $set, $variant, $operation);
                        })
                    : Hidden::make('unitmaking')->dehydrated(),

                TextInput::make('totalmaking')
                    ->label($wholesale ? 'Total Making' : 'Subtotal Making')
                    ->numeric()
                    ->step(1 / (10 ** $aa))
                    ->required($wholesale)
                    ->readOnly(! $wholesale)
                    ->dehydrated()
                    ->live(onBlur: $wholesale)
                    ->afterStateUpdated(function ($state, Get $get, Set $set, string $operation) use ($variant, $wholesale) {
                        if ($wholesale) {
                            $set('unitmaking', BillMath::wholesaleUnitMaking($state, $get('gweight')));
                            self::recomputeLine($get, $set, $variant, $operation);
                        }
                    }),

                TextInput::make('subtotal')
                    ->label('Subtotal')
                    ->numeric()
                    ->step(1 / (10 ** $aa))
                    ->readOnly($wholesale)
                    ->dehydrated()
                    ->live(onBlur: ! $wholesale)
                    ->afterStateUpdated(function (Get $get, Set $set, string $operation) use ($variant, $wholesale) {
                        if (! $wholesale) {
                            self::recomputeLine($get, $set, $variant, $operation);
                        }
                    }),

                TextInput::make('vat')
                    ->label('VAT')
                    ->numeric()
                    ->readOnly()
                    ->dehydrated(),

                TextInput::make('total')
                    ->label('Total')
                    ->numeric()
                    ->step(1 / (10 ** $aa))
                    ->readOnly($wholesale)
                    ->dehydrated()
                    ->live(onBlur: ! $wholesale)
                    ->afterStateUpdated(function ($state, Get $get, Set $set, string $operation) use ($variant, $wholesale) {
                        if ($wholesale) {
                            return;
                        }
                        // legacy .ptotal handler: subtotal = total / (1 + rate/100), vat = total - subtotal
                        // (Hedge: solved with the VAT on the making only, BillMath::recomputeLine)
                        self::recomputeLine($get, $set, $variant, $operation, 'total');
                    }),

                Hidden::make('taxable')->dehydrated(),
                // the item's karat, so a line can be priced from its own karat rate (KaratPricing)
                Hidden::make('karat')->dehydrated(),
                // FTA plan R1.1: a tax code chosen for the line (blank: the rules decide)
                ...LineTaxCode::fields(),
                Hidden::make('barcodeable')->dehydrated(),
                Hidden::make('indetailsid')->dehydrated(),
                Hidden::make('tid')->default(0)->dehydrated(),

                self::piecesRepeater(),
            ])));
    }

    /** modals/modalentersubdetails.php — one row per piece of a barcodeable line. */
    protected static function piecesRepeater(): Repeater
    {
        $wa = BillMath::weightAccuracy();
        $locked = fn (Get $get) => ($get('dnotavailable') ?? '') === 'readonly';

        return Repeater::make('pieces')
            ->label('Pieces (barcodes)')
            ->helperText(fn (Get $get) => 'Line gross weight '.BillMath::fmt(BillMath::n($get('gweight')), $wa).' g — pieces total '
                .BillMath::fmt(array_reduce($get('pieces') ?? [], fn ($c, $p) => $c + BillMath::n($p['dgweight'] ?? 0), 0.0), $wa).' g'
                // stones (App\Support\BillStones): each piece its own, adding up to the line's
                .(BillMath::n($get('stone_weight')) > 0 || self::hasStones($get('pieces'), 'dstoneweight')
                    ? '; line stones '.BillMath::fmt(BillMath::n($get('stone_weight')), $wa).' g — pieces stones '
                        .BillMath::fmt(array_reduce($get('pieces') ?? [], fn ($c, $p) => $c + BillMath::n($p['dstoneweight'] ?? 0), 0.0), $wa).' g'
                    : ''))
            ->visible(fn (Get $get) => (int) $get('barcodeable') === 1)
            ->columnSpanFull()
            ->defaultItems(0)
            ->addable(false)
            ->reorderable(false)
            // legacy: pieces could only be removed while the row count exceeds the quantity; sold ones never
            ->deletable(fn (Get $get) => count($get('pieces') ?? []) > (int) BillMath::n($get('quantity')))
            ->deleteAction(fn (Action $action) => $action
                ->disabled(fn (array $arguments, Repeater $component) => ($component->getRawItemState($arguments['item'])['dnotavailable'] ?? '') === 'readonly'))
            ->rule(fn (Get $get) => function (string $attribute, $value, Closure $fail) use ($get) {
                if ((int) $get('barcodeable') === 1 && count((array) $value) !== (int) BillMath::n($get('quantity'))) {
                    $fail('The number of pieces must match the quantity ('.(int) BillMath::n($get('quantity')).').');
                }
            })
            // the pieces' stone weights add up to the line's (App\Support\BillStones; a one-piece line takes the line's)
            ->rule(fn (Get $get) => function (string $attribute, $value, Closure $fail) use ($get) {
                $pieces = array_filter((array) $value, 'is_array');
                if ((int) $get('barcodeable') !== 1 || $pieces === []) {
                    return;
                }
                $stones = BillStones::pieceWeights(array_map(fn (array $piece) => $piece['dstoneweight'] ?? null, $pieces), BillMath::n($get('stone_weight')));
                if (($error = BillStones::pieceError(1, BillMath::n($get('stone_weight')), $stones, array_map(fn (array $piece) => $piece['dgweight'] ?? 0, $pieces))) !== null) {
                    $fail(str_replace('Line 1: ', '', $error));
                }
            })
            ->table([
                TableColumn::make('Barcode'),
                TableColumn::make('G.Weight (g)'),
                TableColumn::make('G.Weight Tag (g)'),
                TableColumn::make('Stone Wt (g)'),
                TableColumn::make('Remarks'),
                TableColumn::make('Location'),
            ])
            ->components([
                TextInput::make('dbarcode')
                    ->default('NEW')
                    ->readOnly()
                    ->dehydrated(),
                TextInput::make('dgweight')
                    ->numeric()
                    ->minValue(0)
                    ->step(1 / (10 ** $wa))
                    ->required()
                    ->disabled($locked)
                    ->dehydrated()
                    ->live(onBlur: true)
                    // legacy: the tag weight followed the gross weight
                    ->afterStateUpdated(fn ($state, Set $set) => $set('dgweighttag', $state)),
                TextInput::make('dgweighttag')
                    ->numeric()
                    ->minValue(0)
                    ->step(1 / (10 ** $wa))
                    ->disabled($locked)
                    ->dehydrated(),
                TextInput::make('dstoneweight')
                    ->numeric()
                    ->minValue(0)
                    ->step(1 / (10 ** $wa))
                    ->disabled($locked)
                    ->dehydrated()
                    ->live(onBlur: true),
                TextInput::make('dremarks')
                    ->maxLength(200)
                    ->disabled($locked)
                    ->dehydrated(),
                Select::make('dlocation')
                    ->options(fn () => BillItemPicker::locationOptions())
                    ->default(0)
                    ->selectablePlaceholder(false)
                    // legacy enter modal rendered the location select read-only (pointer-events:none); edit allowed it
                    ->disabled(fn (string $operation) => $operation === 'create')
                    ->dehydrated(),
                Hidden::make('did')->dehydrated(),
                Hidden::make('dnotavailable')->dehydrated(),
            ]);
    }

    // ---- reactive helpers ---------------------------------------------------

    /** The bill pages carry the bill's metal (CreateBill / EditBill $billMetal, billMetalLabel()). */
    protected static function showsBillMetal(mixed $livewire): bool
    {
        return is_object($livewire) && property_exists($livewire, 'billMetal') && method_exists($livewire, 'billMetalLabel');
    }

    /**
     * The page's metal when it is not Gold (CreateBill / EditBill $billMetal): its bill is priced by its own
     * metal rate (App\Support\BillMetalRate) and shows no ounce rate. Null on a Gold or Mixed bill, or while
     * the metal is still to be chosen.
     */
    public static function nonGoldMetal(mixed $livewire): ?int
    {
        $metal = self::showsBillMetal($livewire) ? $livewire->billMetal : null;

        return BillMetalRate::applies($metal) ? (int) $metal : null;
    }

    /** The form's metal_rate as the line maths read it: null while there is none (a Gold / Mixed bill). */
    protected static function metalRateState(mixed $state): mixed
    {
        return $state === null || $state === '' ? null : $state;
    }

    /** The note under Hedge: Rate (Ounce) on a Gold bill, the metal's own rate on another metal's. */
    public static function hedgeHint(bool $fix, ?int $nonGoldMetal): string
    {
        if ($nonGoldMetal !== null) {
            $metal = Metal::label($nonGoldMetal);

            return $fix
                ? 'Hedge sells the '.strtolower($metal).' back at the '.$metal.' rate: the supplier is owed the grams instead of its price'
                : 'Hedge fixes the '.strtolower($metal).' at the '.$metal.' rate: the supplier is owed its price instead of grams';
        }

        return $fix
            ? 'Hedge sells the metal back at the Rate (Ounce): the supplier is owed the grams instead of its price'
            : 'Hedge fixes the gold at the Rate (Ounce): the supplier is owed its price instead of grams';
    }

    /** Whether a line of the form on the page already has its item. */
    protected static function hasPickedItems(mixed $livewire): bool
    {
        return collect((array) ($livewire->data['details'] ?? []))->pluck('item_id')->filter()->isNotEmpty();
    }

    /** The number the next bill of a branch gets (legacy $rowbillid->branch_N, skipping used ones). */
    public static function nextBillNumber(int|string|null $branch): ?int
    {
        return BillNumber::next($branch);
    }

    /**
     * Recompute the derived columns of the current line (called from inside the item,
     * so plain names address the line and "/name" the header).
     */
    /**
     * The header the line maths read (BillMath::recomputeLine()), from the form; $path = '../../' from inside a line.
     *
     * @return array<string, mixed>
     */
    public static function lineHeader(Get $get, string $path = ''): array
    {
        return [
            'billtax' => $get($path.'billtax'),
            'metalozrate' => $get($path.'metalozrate'),
            'exchangerate' => $get($path.'exchangerate'),
            'karatrates' => (bool) ($get($path.'karatrates') ?? true),
            'fix' => (int) $get($path.'billtype') === HedgeFixing::FIX, // a purity difference has a price (App\Support\PurityDifference)
            'hedged' => HedgeFixing::vatOnMaking($get($path.'billtype'), $get($path.'billhedgetype')),
            NoGoldValue::FIELD => NoGoldValue::active($get($path.NoGoldValue::FIELD), $get($path.'billtype'), $get($path.'billhedgetype')),
            // a non-gold bill: its lines at its own metal rate (App\Support\BillMetalRate; null on Gold / Mixed)
            'metalrate' => self::metalRateState($get($path.BillMetalRate::INPUT)),
        ];
    }

    public static function recomputeLine(Get $get, Set $set, string $variant, string $operation, ?string $trigger = null): void
    {
        $line = self::computeLine([
            // the item decides the metal: a silver line is priced at its own rate, never by the gold formula (KaratPricing)
            'item_id' => $get('item_id'),
            'total' => $get('total'),
            'purity' => $get('purity'),
            'quantity' => $get('quantity'),
            'gweight' => $get('gweight'),
            'stone_weight' => $get('stone_weight'),
            'stone_rate' => $get('stone_rate'),
            'subtotal' => $get('subtotal'),
            'totalmaking' => $get('totalmaking'),
            'taxable' => $get('taxable'),
            'karat' => $get('karat'),
            'tax_code' => $get('tax_code'),
        ], self::lineHeader($get, '../../'), $variant, self::dividesMetalByExchangeRate($variant, $operation), $trigger);

        foreach (self::COMPUTED as $key) {
            $set($key, $line[$key]);
        }
    }

    /**
     * Header change (rates, tax, party): recompute every line from the root.
     *
     * @param  bool  $keepMaking  the normal edit of a bill saved without its gold value changed to Fix / Hedge (or back): the
     *                            lines keep their making and the subtotals take the gold value in (or out)
     */
    public static function recomputeAllLines(Get $get, Set $set, string $variant, string $operation, bool $keepMaking = false): void
    {
        $header = self::lineHeader($get);
        $divide = self::dividesMetalByExchangeRate($variant, $operation);

        foreach ((array) $get('details') as $key => $line) {
            if (! is_array($line)) {
                continue;
            }
            if ($keepMaking) {
                $priced = self::computeLine($line, $header, $variant, $divide);
                $line['subtotal'] = BillMath::n($line['totalmaking'] ?? 0) + BillMath::n($priced['subtotal']) - BillMath::n($priced['totalmaking']);
            }
            $line = self::computeLine($line, $header, $variant, $divide);
            foreach (self::COMPUTED as $field) {
                $set("details.{$key}.{$field}", $line[$field]);
            }
        }
    }

    /**
     * The enter (retail) page divided the metal value by the exchange rate, the retail
     * edit page did not; the wholesale pages never did.
     */
    public static function dividesMetalByExchangeRate(string $variant, string $operation): bool
    {
        return $variant !== BillMath::WHOLESALE && $operation === 'create';
    }

    /** @return array<string, mixed> */
    public static function computeLine(array $line, array $header, string $variant, bool $divide, ?string $trigger = null): array
    {
        return BillMath::recomputeLine($line, $header, $variant, $divide, $trigger);
    }

    /**
     * Keep the piece rows in step with the quantity (the legacy modal rebuilt one row per
     * piece; on edit it showed max(existing, quantity) rows and let extra ones be deleted).
     */
    public static function syncPieces(Get $get, Set $set): void
    {
        $set('pieces', self::syncedPieces([
            'barcodeable' => $get('barcodeable'),
            'quantity' => $get('quantity'),
            'gweight' => $get('gweight'),
            'stone_weight' => $get('stone_weight'),
            'pieces' => $get('pieces'),
        ]));
    }

    /**
     * syncPieces() on a line array: its piece rows in step with its quantity, gross weight and stones.
     *
     * @param  array<string, mixed>  $line
     * @return array<string, array<string, mixed>>
     */
    public static function syncedPieces(array $line): array
    {
        if ((int) ($line['barcodeable'] ?? 0) !== 1) {
            return [];
        }

        $quantity = max(0, (int) BillMath::n($line['quantity'] ?? 0));
        $pieces = (array) ($line['pieces'] ?? []);

        // drop trailing NEW rows above the quantity; existing barcodes stay until deleted by hand (legacy)
        while (count($pieces) > $quantity) {
            $lastKey = array_key_last($pieces);
            if (filled($pieces[$lastKey]['did'] ?? null)) {
                break;
            }
            unset($pieces[$lastKey]);
        }

        while (count($pieces) < $quantity) {
            $pieces[(string) Str::uuid()] = self::blankPiece();
        }

        // legacy: a single piece is pre-filled with the line gross weight
        if ($quantity === 1 && count($pieces) === 1) {
            $key = array_key_first($pieces);
            if (blank($pieces[$key]['did'] ?? null)) {
                $pieces[$key]['dgweight'] = BillMath::n($line['gweight'] ?? 0) ?: null;
                $pieces[$key]['dgweighttag'] = $pieces[$key]['dgweight'];
                // its stones are the line's (App\Support\BillStones)
                $pieces[$key]['dstoneweight'] = BillMath::n($line['stone_weight'] ?? 0) ?: null;
            }
        }

        return $pieces;
    }

    /**
     * The line's Item Details pop-up (App\Filament\Support\ItemDetailsAction): the bill's own line maths, retail lines
     * typed by their subtotal / total, wholesale ones by their making.
     */
    protected static function itemDetailsAction(string $variant): Action
    {
        $wholesale = $variant === BillMath::WHOLESALE;

        return ItemDetailsAction::make(
            header: fn (Get $get): array => self::lineHeader($get),
            compute: fn (array $line, array $header, ?string $trigger, string $operation): array => self::itemDetailsLine($line, $header, $variant, $operation, $trigger),
            save: function (array $line, array $header, string $operation) use ($variant): array {
                $line = array_merge($line, array_intersect_key(self::computeLine($line, $header, $variant, self::dividesMetalByExchangeRate($variant, $operation)), array_flip(self::COMPUTED)));
                $line['pieces'] = self::syncedPieces($line);

                return $line;
            },
            editable: fn (array $line, string $operation): array => [
                'description', 'purity', 'quantity', 'gweight', 'stone_weight', 'stone_rate',
                ...($wholesale ? ['unitmaking', 'totalmaking'] : ['subtotal', 'total']),
            ],
            vatRate: fn (array $line, array $header): float => BillMath::effectiveVatRate($header['billtax'] ?? 2, $line['taxable'] ?? 1, $line['tax_code'] ?? null),
            currency: fn (Get $get): string => (string) (fetchcurrencyabb($get('currency')) ?: ''),
            makingInBaseCurrency: $wholesale,
            standardPurity: fn (array $line): float => self::standardPurity($line['item_id'] ?? null, $line['standard_purity'] ?? null),
        );
    }

    /** A line's standard purity (App\Support\PurityDifference): the one an edited bill gives it, else its item's. */
    public static function standardPurity(mixed $itemId, mixed $stored): float
    {
        return $stored !== null && $stored !== '' ? BillMath::n($stored) : max(0.0, (float) (BillItemPicker::item($itemId)->standard_purity ?? 0));
    }

    /** "Standard 0.880 · difference 1.000 g" under a line's purity, when the two are not the same. */
    protected static function purityHint(Get $get): ?string
    {
        $standard = self::standardPurity($get('item_id'), $get('standard_purity'));
        $purity = BillMath::n($get('purity'));
        if ($standard <= 0 || $purity <= 0 || PurityDifference::same($standard, $purity)) {
            return null;
        }
        $line = PurityDifference::line([
            'purity' => $purity, 'gweight' => $get('gweight'), 'stone_weight' => $get('stone_weight'), 'pweight' => $get('pweight'),
        ], $standard, false);

        return 'Standard '.PurityDifference::format($standard).' · difference '.BillMath::fmt($line['purity_diff'], BillMath::weightAccuracy()).' g';
    }

    /**
     * One line through the bill's maths as its own inputs do it ($trigger = the field typed): on a wholesale line the
     * gross weight, stones or unit making set the making (unit making × gross weight), the making sets the unit making;
     * a retail line's typed total solves its subtotal.
     *
     * @param  array<string, mixed>  $line
     * @param  array<string, mixed>  $header
     * @return array<string, mixed>
     */
    public static function itemDetailsLine(array $line, array $header, string $variant, string $operation, ?string $trigger): array
    {
        if ($variant === BillMath::WHOLESALE && in_array($trigger, ['gweight', 'stone_weight', 'unitmaking'], true)) {
            $line['totalmaking'] = BillMath::wholesaleTotalMaking($line['unitmaking'] ?? 0, $line['gweight'] ?? 0);
        }

        return self::computeLine($line, $header, $variant, self::dividesMetalByExchangeRate($variant, $operation), $trigger === 'total' ? 'total' : null);
    }

    /** @return array<string, mixed> */
    public static function blankPiece(): array
    {
        return ['did' => null, 'dbarcode' => 'NEW', 'dgweight' => null, 'dgweighttag' => null, 'dstoneweight' => null, 'dremarks' => null, 'dlocation' => 0, 'dnotavailable' => ''];
    }

    /**
     * Whether some lines (or pieces, $field = 'dstoneweight') carry stones (App\Support\Stones).
     *
     * @param  mixed  $rows  the repeater's state
     */
    public static function hasStones(mixed $rows, string $field = 'stone_weight'): bool
    {
        foreach ((array) $rows as $row) {
            if (is_array($row) && BillMath::n($row[$field] ?? 0) > 0) {
                return true;
            }
        }

        return false;
    }

    protected static function totalPlaceholder(string $name, string $label, Closure $format): Placeholder
    {
        return Placeholder::make($name)
            ->label($label)
            ->content(function (Get $get) use ($format) {
                $totals = BillMath::totals((array) ($get('details') ?? []), $get('roundoff'), (array) ($get('payments') ?? []));

                return $format($totals, fetchcurrencyabb($get('currency')) ?? '');
            });
    }
}

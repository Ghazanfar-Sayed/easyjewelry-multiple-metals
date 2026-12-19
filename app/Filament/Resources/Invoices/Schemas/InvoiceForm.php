<?php

namespace App\Filament\Resources\Invoices\Schemas;

use App\Filament\Resources\Invoices\Pages\CreateInvoice;
use App\Filament\Resources\Invoices\Pages\EditInvoice;
use App\Filament\Resources\Invoices\Support\InvoiceSaver;
use App\Filament\Resources\Parties\Support\AddPartyOption;
use App\Filament\Support\HedgeVoucherMessageField;
use App\Filament\Support\InvoiceMath;
use App\Filament\Support\ItemDetailsAction;
use App\Filament\Support\ItemPicker;
use App\Filament\Support\KaratPricing;
use App\Filament\Support\KaratRatesToggle;
use App\Filament\Support\LineTaxCode;
use App\Filament\Support\NoGoldValueToggle;
use App\Models\Account;
use App\Support\AccountCodes;
use App\Support\DocumentMetal;
use App\Support\EInvoiceSettings;
use App\Support\HedgeFixing;
use App\Support\InvoiceMetalRate;
use App\Support\Legacy;
use App\Support\Metal;
use App\Support\NoGoldValue;
use App\Support\RequestMemo;
use App\Support\Stones;
use App\Support\StoneStock;
use Closure;
use Filament\Actions\Action;
use Filament\Forms\Components\DatePicker;
use Filament\Forms\Components\Hidden;
use Filament\Forms\Components\Placeholder;
use Filament\Forms\Components\Repeater;
use Filament\Forms\Components\Repeater\TableColumn;
use Filament\Forms\Components\Select;
use Filament\Forms\Components\Textarea;
use Filament\Forms\Components\TextInput;
use Filament\Infolists\Components\TextEntry;
use Filament\Notifications\Notification;
use Filament\Schemas\Components\Actions;
use Filament\Schemas\Components\Component;
use Filament\Schemas\Components\Grid;
use Filament\Schemas\Components\Group;
use Filament\Schemas\Components\Section;
use Filament\Schemas\Components\Utilities\Get;
use Filament\Schemas\Components\Utilities\Set;
use Filament\Schemas\Schema;
use Filament\Support\Enums\Alignment;
use Filament\Support\Enums\FontWeight;
use Filament\Support\Enums\TextSize;
use Filament\Support\Icons\Heroicon;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\HtmlString;
use Illuminate\Support\Str;

/**
 * The invoice entry form in its three legacy flavours:
 *
 *   retail     createinvoice.php          (Metal Sales > Create Invoice)
 *   wholesale  createinvoicewholesale.php (Metal Sales > Create Invoice Wholesale)
 *   edit       editinvoice.php
 *
 * Layout follows the legacy page top to bottom: header selects (type, hedge, tax, salesman,
 * branch), invoice number / ref / metal rate, date / party / currency, the line-item table,
 * the totals block and — retail and edit only — the payment rows with "Apply Credit" and
 * "Total Payment". The party balance strip of includes/partybalance.php is the page's
 * Widgets\PartyBalance.
 *
 * Every JavaScript formula of the old pages lives in App\Filament\Support\InvoiceMath and is
 * wired here through live() + afterStateUpdated(). Field names keep the legacy $_POST names
 * where they existed (invoicetype, invoicehedgetype, invoicetax, invoicerefnumber,
 * metalozrate, metalgrate, metalexchangerate, party, currency, roundingamount, credit …).
 */
class InvoiceForm
{
    public const RETAIL = 'retail';

    public const WHOLESALE = 'wholesale';

    public const EDIT = 'edit';

    public const PAYMENT_METHODS = [1 => 'Cash', 2 => 'Credit/Debit Card', 3 => 'Zelle', 4 => 'Cheque', 5 => 'Bank Wire'];

    /** Retail/edit "invoiceterm" (hidden, always 1 = Cash). */
    public const RETAIL_TERMS = [1 => 'Cash', 2 => 'Credit/Debit Card', 3 => 'Zelle', 4 => 'Cheque', 5 => 'Bank Wire'];

    /** Wholesale "invoiceterm" (hidden, always 1 = Cash). */
    public const WHOLESALE_TERMS = [1 => 'Cash', 2 => '3 Days', 3 => '7 Days', 4 => '15 Days', 5 => '21 Days', 6 => '30 Days'];

    /** Legacy: in branch 1 picking "Cash" preselects bank account 10, any other method 11. */
    public const BRANCH1_CASH_BANK = 10;

    public const BRANCH1_OTHER_BANK = 11;

    /**
     * QuickBooks-style layout:
     *   customer + balance due  |  dates & terms  |  line table  |  message + totals stack  |  footer actions
     */
    public static function configure(Schema $schema, string $mode): Schema
    {
        $wholesale = $mode === self::WHOLESALE;
        $f = self::invoiceComponents($mode);

        $top = Grid::make(['default' => 1, 'lg' => 3])->components([
            Group::make([
                $f['party'],
                Grid::make(['default' => 1, 'md' => 2, 'xl' => 4])->components([
                    $f['branch'], $f['date'], $f['salesman'], $f['invoicerefnumber'],
                ]),
                Grid::make(['default' => 1, 'md' => 2, 'xl' => 4])->components(array_values(array_filter([
                    $f['invoicetype'], $f['invoicehedgetype'], $f['invoicetax'], $f['metalozrate'], $f['karatrates'], $f['metal_rate'], $wholesale ? $f['exchangerate'] : null,
                    $f[NoGoldValue::FIELD],
                ]))),
            ])->columnSpan(['default' => 1, 'lg' => 2]),

            // the invoice's metal (one metal per invoice, App\Support\DocumentMetal) under its number, with "Change"
            Group::make([...self::asideComponents($mode), $f['invoice_metal']])->columnSpan(['default' => 1, 'lg' => 1]),
        ]);

        $lines = Group::make([
            self::itemsRepeater($mode),
            Actions::make([
                Action::make('clearLines')
                    ->label('Clear all lines')
                    ->color('gray')
                    ->link()
                    ->requiresConfirmation()
                    ->modalHeading('Clear all lines?')
                    ->action(fn (Set $set) => $set('items', self::defaultItems(null, $mode))),
            ])->alignment(Alignment::Start),
        ]);

        $bottomLeft = [
            Grid::make(['default' => 1, 'md' => 2])->components([
                // FTA plan F6: the date of supply prints on the tax invoice when it is not the invoice date
                DatePicker::make('supply_date')
                    ->label('Date of supply')
                    ->native(false)
                    ->displayFormat('d/m/Y')
                    ->helperText('Only when the goods are delivered on another day than the invoice date (e.g. an order delivered later).'),
                // E-invoicing W0: the payment due date (IBT-009); blank = date + Settings › Tax › E-invoicing payment terms
                DatePicker::make('due_date')
                    ->label('Due date')
                    ->native(false)
                    ->displayFormat('d/m/Y')
                    ->afterOrEqual('date')
                    ->validationMessages(['after_or_equal' => 'The due date cannot be before the invoice date.'])
                    ->helperText(fn (): string => 'Blank = the invoice date + '.EInvoiceSettings::paymentTerms().' days. Not printed.'),
            ]),
            Textarea::make('memo')
                ->label('Message on invoice')
                ->placeholder('Optional note printed on the invoice')
                ->rows(3)
                ->maxLength(1000)
                ->default(''),
            // the customer message of the hedge voucher (only while Hedge is chosen)
            HedgeVoucherMessageField::make('invoicehedgetype'),
        ];
        if (! $wholesale) {
            $bottomLeft[] = Section::make('Payments received')
                ->description('Cash, card, cheque or bank wire received against this invoice.')
                ->compact()
                ->components([self::paymentsRepeater($mode)]);
        }

        $bottom = Grid::make(['default' => 1, 'lg' => 3])->components([
            Group::make($bottomLeft)->columnSpan(['default' => 1, 'lg' => 2]),
            Group::make(self::totalsComponents($mode))->columnSpan(['default' => 1, 'lg' => 1]),
        ]);

        return $schema
            ->columns(1)
            ->components([
                Section::make()->compact()->components([$top]),
                Section::make()->compact()->components([$lines]),
                Section::make()->compact()->components([$bottom]),
                // hidden legacy inputs
                $f['invoiceterm'], $f['metalgrate'], $f['metalexchangerate'], $f['currency'], $f['metal_type_id'],
                $wholesale ? Hidden::make('_')->dehydrated(false) : $f['exchangerate'],
            ]);
    }

    // ---------------------------------------------------------------- fields

    /** All header fields keyed by name so the layout can place them freely. */
    protected static function invoiceComponents(string $mode): array
    {
        $wholesale = $mode === self::WHOLESALE;
        $edit = $mode === self::EDIT;
        $math = self::math($mode);

        return [
            'party' => AddPartyOption::on(Select::make('party')
                ->label('Customer')
                ->placeholder('Select a customer')
                ->options(fn (Get $get, $record) => self::partyOptions($get('branch'), $record?->party))
                ->searchable()
                ->required()
                ->live()
                ->default(fn ($livewire) => self::pageProperty($livewire, 'presetParty'))
                ->afterStateUpdated(fn ($state, Get $get, Set $set, $record) => self::applyParty($state, $get, $set, $mode, $record))),

            'branch' => Select::make('branch')
                ->label('Branch')
                ->options(fn () => Legacy::visibleBranches()->pluck('name', 'id')->all())
                ->required()
                ->live()
                // Branch users (and the edit page) cannot change the branch; the value is still saved.
                // NEW: the create pages choose the branch together with the invoice's metal (ChoosesBranchFirst::
                // choosesMetal()), so it is locked here too; "Change" on the metal goes back to the cards.
                ->disabled(fn ($livewire) => $edit || Legacy::branch() !== 0
                    || (method_exists($livewire, 'choosesMetal') && $livewire->choosesMetal()))
                ->dehydrated()
                ->default(fn ($livewire) => self::pageBranch($livewire))
                ->afterStateUpdated(fn ($state, Get $get, Set $set) => self::applyBranch($state, $get, $set, $mode)),

            'date' => DatePicker::make('date')
                ->label('Invoice date')
                ->native(false)
                ->displayFormat('d/m/Y')
                ->required()
                ->default(fn () => date('Y-m-d')),

            'salesman' => Select::make('salesman')
                ->label('Salesman')
                ->options(fn ($record) => self::salesmanOptions($record?->salesman))
                ->required()
                ->searchable()
                // the salesman with the logged-in user's e-mail, if any (tbl_salesman, not a user)
                ->default(fn () => defaultsalesman(Legacy::sessionBranch())),

            'invoicerefnumber' => TextInput::make('invoicerefnumber')
                ->label('Reference')
                ->placeholder('Optional')
                ->maxLength(200)
                ->default(''),

            'invoicetype' => Select::make('invoicetype')
                ->label('Type')
                ->options([1 => 'Unfix', 2 => 'Fix'])
                ->required()
                ->helperText('Fix = priced now · Unfix = metal weight owed')
                ->default(fn ($livewire) => $wholesale ? self::wholesaleType(self::pageBranch($livewire)) : 2)
                ->live()
                // a hedged invoice's VAT (Unfix or Fix) is on the making only, a Fix one W/O Hedge on its
                // subtotal (App\Support\HedgeFixing): the lines follow the type
                ->afterStateUpdated(function (Get $get, Set $set, $old) use ($math, $wholesale) {
                    if ($wholesale) {
                        NoGoldValueToggle::follow($get, $set, 'invoicetype', 'invoicehedgetype');
                    }
                    $flips = ! $wholesale && NoGoldValue::active($get(NoGoldValue::FIELD), $old, $get('invoicehedgetype')) !== NoGoldValue::active($get(NoGoldValue::FIELD), $get('invoicetype'), $get('invoicehedgetype'));
                    self::recomputeAll($get, $set, $math, $flips);
                }),

            'invoicehedgetype' => Select::make('invoicehedgetype')
                ->label('Hedge')
                ->options([1 => 'Hedge', 2 => 'W/O Hedge'])
                ->required()
                ->live()
                // Hedge turns the invoice to the other side (App\Support\HedgeFixing::type()): Unfix → a Sell fixing,
                // Fix → a Buy fixing (as the legacy page did)
                ->helperText(fn (Get $get, $livewire) => self::hedgeHint((int) $get('invoicetype') === HedgeFixing::FIX, self::nonGoldMetal($livewire)))
                ->default(fn ($livewire) => $wholesale ? self::wholesaleHedge(self::pageBranch($livewire)) : 2)
                // Hedge (Unfix or Fix): the VAT of every line on its making only (InvoiceMath, header 'hedged')
                ->afterStateUpdated(function (Get $get, Set $set, $old) use ($math, $wholesale) {
                    if ($wholesale) {
                        NoGoldValueToggle::follow($get, $set, 'invoicetype', 'invoicehedgetype');
                    }
                    $flips = ! $wholesale && NoGoldValue::active($get(NoGoldValue::FIELD), $get('invoicetype'), $old) !== NoGoldValue::active($get(NoGoldValue::FIELD), $get('invoicetype'), $get('invoicehedgetype'));
                    self::recomputeAll($get, $set, $math, $flips);
                }),

            'invoicetax' => Select::make('invoicetax')
                ->label('Taxation')
                ->options([1 => 'Tax', 2 => 'Tax-Free'])
                ->required()
                ->live()
                ->helperText(fn () => 'VAT '.rtrim(rtrim(number_format((float) cfg('vat_rate', 0), 2), '0'), '.').'% on taxable items')
                ->default(fn ($livewire) => $wholesale ? self::wholesaleFlag(self::pageBranch($livewire)) : 1)
                ->afterStateUpdated(fn (Get $get, Set $set) => self::recomputeAll($get, $set, $math)),

            // an invoice of a metal other than Gold has no ounce rate: Rate (Ounce) and the Karat Rates switch are
            // hidden there but still saved with what they hold (App\Support\InvoiceMetalRate), and the invoice's own
            // metal rate (metal_rate, below) prices its lines
            'metalozrate' => TextInput::make('metalozrate')
                ->label('Rate (Ounce)')
                ->numeric()
                ->prefix('$')
                ->required(fn ($livewire) => self::nonGoldMetal($livewire) === null)
                ->hidden(fn ($livewire) => self::nonGoldMetal($livewire) !== null)
                ->dehydratedWhenHidden()
                // Retail: read-only, preset from the 22K metal rate (fetchgoldrate()) — unless the
                // "Karat Rates" switch is off, when the lines price from a rate typed here by hand.
                ->readOnly(fn (Get $get) => $mode === self::RETAIL && KaratPricing::linked([KaratPricing::SWITCH => $get(KaratPricing::SWITCH)]))
                ->helperText(fn (Get $get) => 'Rate (g) '.number_format((float) $get('metalgrate'), InvoiceMath::rateAccuracy()).' · $/AED '.number_format((float) $get('metalexchangerate'), InvoiceMath::rateAccuracy()))
                ->default(fn () => InvoiceMath::fmtRate(fetchgoldrate()))
                ->live(onBlur: true)
                ->afterStateUpdated(function ($state, Get $get, Set $set) use ($math) {
                    $set('metalgrate', InvoiceMath::fmtRate(InvoiceMath::ounceRateToGramRate($state, $get('metalexchangerate'))));
                    self::recomputeAll($get, $set, $math);
                }),

            // Added after the port, as on the bill form: connect / disconnect the navbar karat rates
            // (typed by hand or synced from the online feed) for this invoice only. Off ("Manual"),
            // every line prices from Rate (Ounce) above. Not stored on tbl_invoice.
            // wholesale, Unfix W/O Hedge: leave the gold value out of the lines (App\Support\NoGoldValue); the normal
            // edit of an invoice saved so has no switch, but prices its lines the same way
            NoGoldValue::FIELD => $wholesale
                ? NoGoldValueToggle::make('invoicetype', 'invoicehedgetype', fn (Get $get, Set $set) => self::recomputeAll($get, $set, $math))
                : Hidden::make(NoGoldValue::FIELD)->default(0),

            'karatrates' => KaratRatesToggle::make(fn (Get $get, Set $set) => self::recomputeAll($get, $set, $math))
                ->hidden(fn ($livewire) => self::nonGoldMetal($livewire) !== null)
                ->dehydratedWhenHidden(),

            // NEW: the price of a non-gold invoice's metal, one pure gram in the base currency, pre-filled from
            // Metal Types and editable per invoice (tbl_invoice.metal_rate, App\Support\InvoiceMetalRate)
            'metal_rate' => TextInput::make(InvoiceMetalRate::INPUT)
                ->label(fn ($livewire) => InvoiceMetalRate::label(self::nonGoldMetal($livewire)))
                ->numeric()
                ->minValue(0)
                ->step(1 / (10 ** InvoiceMath::rateAccuracy()))
                ->suffix(fn () => InvoiceMetalRate::currency().'/g')
                ->visible(fn ($livewire) => self::nonGoldMetal($livewire) !== null)
                // a Fix invoice prices its metal at it, a hedged one fixes it at it
                ->required(fn (Get $get) => (int) $get('invoicetype') === HedgeFixing::FIX || HedgeFixing::raises($get('invoicetype'), $get('invoicehedgetype')))
                ->default(fn ($livewire) => $edit ? null : self::pageMetalRate($livewire))
                ->live(onBlur: true)
                ->afterStateUpdated(fn (Get $get, Set $set) => self::recomputeAll($get, $set, $math)),

            // App\Support\DocumentMetal: the invoice's one metal, read-only ("Mixed" for an old invoice of several)
            'invoice_metal' => Placeholder::make('invoice_metal')
                ->label('Metal')
                ->visible(fn ($livewire) => self::showsInvoiceMetal($livewire))
                ->content(fn ($livewire) => new HtmlString('<b>'.e($livewire->invoiceMetalLabel()).'</b>'))
                ->hintAction(
                    Action::make('changeInvoiceMetal')
                        ->label('Change')
                        ->icon(Heroicon::OutlinedArrowPath)
                        ->visible(fn ($livewire) => ! $edit
                            && method_exists($livewire, 'openMetalChoice') && $livewire->choosesMetal()
                            && (Legacy::branch() === 0 || count(DocumentMetal::choices(self::pageBranch($livewire))) > 1))
                        // another metal reloads the page: the lines already picked would be lost
                        ->modal(fn ($livewire) => self::hasPickedItems($livewire))
                        ->requiresConfirmation(fn ($livewire) => self::hasPickedItems($livewire))
                        ->modalHeading('Change the metal?')
                        ->modalDescription('The invoice starts again for the metal you choose: the lines entered so far are cleared.')
                        ->modalSubmitActionLabel('Choose the metal')
                        ->action(fn ($livewire) => $livewire->openMetalChoice())
                ),

            // the invoice's metal in the form state, for the line maths (InvoiceMath::header() 'metalrate'): the page's
            // ?metal= on create, the record's on edit; never posted (the pages set metal_type_id themselves)
            'metal_type_id' => Hidden::make('metal_type_id')
                ->default(fn ($livewire) => $edit ? null : self::pageProperty($livewire, 'invoiceMetal'))
                ->dehydrated(false),

            'exchangerate' => $wholesale
                ? TextInput::make('exchangerate')
                    ->label('Exchange Rate')
                    ->numeric()
                    ->required()
                    ->default('1')
                    ->live(onBlur: true)
                    ->afterStateUpdated(fn (Get $get, Set $set) => self::recomputeAll($get, $set, $math))
                // Retail/edit kept the exchange rate in a hidden input fed by the party's currency.
                : Hidden::make('exchangerate')->default('1')->dehydrated(),

            // -- hidden legacy inputs
            'invoiceterm' => Hidden::make('invoiceterm')->default(1)->dehydrated(),
            // "Rate (g)" and "Exchange Rate ($/AED)" were invisible inputs on the legacy page.
            'metalgrate' => Hidden::make('metalgrate')
                // Derived from the *displayed* (rounded) rates, like the legacy JS did on load.
                ->default(fn () => InvoiceMath::fmtRate(InvoiceMath::ounceRateToGramRate(InvoiceMath::fmtRate(fetchgoldrate()), InvoiceMath::fmtRate(InvoiceMath::usdAedRate()))))
                ->dehydrated(),
            'metalexchangerate' => Hidden::make('metalexchangerate')
                ->default(fn () => InvoiceMath::fmtRate(InvoiceMath::usdAedRate()))
                ->dehydrated(),
            'currency' => Hidden::make('currency')
                ->default(fn ($livewire) => ($party = self::pageProperty($livewire, 'presetParty')) ? self::partyBalance((int) $party)[3] : null)
                ->dehydrated(),
        ];
    }

    // ---------------------------------------------------------------- items

    protected static function itemsRepeater(string $mode): Repeater
    {
        $wholesale = $mode === self::WHOLESALE;
        $edit = $mode === self::EDIT;
        $math = self::math($mode);

        $columns = [TableColumn::make('Product / Service')->width('18%'), TableColumn::make('Description')->width('16%'), TableColumn::make('Purity')];
        if (! $wholesale) {
            $columns[] = TableColumn::make('Quantity');
        }
        $columns[] = TableColumn::make('Gross Weight');
        // stones inside the gross weight (App\Support\Stones)
        $columns[] = TableColumn::make('Stone Wt');
        $columns[] = TableColumn::make('Pure Weight');
        $columns[] = TableColumn::make('Unit Making');
        $columns[] = TableColumn::make($mode === self::RETAIL ? 'Total Making' : 'Subtotal Making');
        $columns[] = TableColumn::make('Subtotal');
        $columns[] = TableColumn::make('VAT');
        $columns[] = TableColumn::make('Total');

        $recompute = fn (?string $trigger) => fn (Get $get, Set $set) => self::recomputeRow($get, $set, $math, $trigger);

        $schema = [
            ItemPicker::make('pid')
                ->getSearchResultsUsing(fn (string $search, Get $get, $livewire) => ItemPicker::search(
                    $search,
                    $get('../../branch'),
                    ItemPicker::TYPE_DEFAULT,
                    exclude: ItemPicker::values($get('../../items') ?? []),
                    includeBarcodeIds: $livewire instanceof EditInvoice ? $livewire->ownBarcodeIds() : [],
                    // App\Support\DocumentMetal: only the invoice's metal (null = Mixed / not chosen: no filter)
                    metal: self::documentMetal($livewire),
                ) + ($livewire instanceof CreateInvoice || $livewire instanceof EditInvoice ? ItemPicker::searchOtherBranches(
                    $search,
                    $get('../../branch'),
                    ItemPicker::values($get('../../items') ?? [], kind: ItemPicker::OTHER_BRANCH),
                    self::documentMetal($livewire),
                ) : []))
                ->afterStateUpdated(fn ($state, Get $get, Set $set) => self::applyItem($state, $get, $set, $mode))
                // like WinGold, entering a non-barcode item opens the line's Item Details pop-up; a scanned / picked
                // barcode does not (scanning many pieces stays fast)
                ->afterStateUpdated(function ($state, Get $get, Component $component, mixed $livewire): void {
                    if (filled($state) && filled($get('pid')) && filled($get('item_id')) && (int) $get('barcodeable') !== 1
                        && ! in_array(ItemPicker::kind($state), [ItemPicker::BARCODE, ItemPicker::OTHER_BRANCH], true)) {
                        ItemDetailsAction::open($component, $livewire);
                    }
                })
                ->rules([
                    fn (Get $get): Closure => function (string $attribute, $value, Closure $fail) use ($get) {
                        if (ItemPicker::isDuplicate($get('../../items') ?? [], $value)) {
                            $fail('Item Already Selected');
                        }
                    },
                ]),

            Hidden::make('item_id')->dehydrated(),
            Hidden::make('item_details_id')->dehydrated(),
            Hidden::make('barcodeable')->dehydrated(),
            Hidden::make('taxable')->dehydrated(),
            // the item's karat, so a line can be priced from its own karat rate (KaratPricing)
            Hidden::make('karat')->dehydrated(),
            // FTA plan R1.1: a tax code chosen for the line (blank: the rules decide)
            ...LineTaxCode::fields(),

            TextInput::make('description')
                ->label('Description')
                ->required()
                ->maxLength(1000),

            TextInput::make('purity')
                ->label('Purity')
                ->numeric()
                ->required()
                ->readOnly(! $wholesale)
                ->live(onBlur: true)
                ->afterStateUpdated($recompute('purity')),
        ];

        if ($wholesale) {
            // The wholesale page kept quantity in a hidden input (0, or 1 for a barcode).
            $schema[] = Hidden::make('quantity')->default(0)->dehydrated();
        } else {
            $schema[] = TextInput::make('quantity')
                ->label('Quantity')
                ->numeric()
                ->minValue(0)
                ->step(1)
                ->required()
                ->readOnly(fn (Get $get) => (int) $get('barcodeable') === 1)
                ->live(onBlur: true);
        }

        $schema[] = TextInput::make('gweight')
            ->label('Gross Weight')
            ->numeric()
            ->minValue(0)
            ->required()
            ->readOnly(fn (Get $get) => ! $wholesale && (int) $get('barcodeable') === 1)
            ->live(onBlur: true)
            ->afterStateUpdated($recompute('gweight'));

        // stones (App\Support\Stones): their grams come off the gross weight (the gold is valued on the net), their value
        // (grams × rate per gram in the base currency) is part of the subtotal, apart from the gold and the making, untaxed
        $schema[] = TextInput::make('stone_weight')
            ->label('Stone Wt')
            ->numeric()
            ->minValue(0)
            // a barcode's stones are the piece's, like its gross weight (the wholesale page may change both)
            ->readOnly(fn (Get $get) => ! $wholesale && (int) $get('barcodeable') === 1)
            // the stone rate and value are typed / shown in the Item Details pop-up
            ->helperText(fn (Get $get) => InvoiceMath::num($get('stone_weight')) > 0
                ? 'Net '.InvoiceMath::fmtWeight(Stones::netWeight($get('gweight'), $get('stone_weight'))).' g'
                    .' · Stones '.number_format(InvoiceMath::num($get('stone_value')), InvoiceMath::amountAccuracy())
                : null)
            ->rules([
                fn (Get $get): Closure => function (string $attribute, $value, Closure $fail) use ($get) {
                    if (InvoiceMath::num($value) > InvoiceMath::num($get('gweight'))) {
                        $fail('The stone weight is more than the gross weight.');
                    }
                },
            ])
            ->live(onBlur: true)
            ->afterStateUpdated($recompute('stone_weight'));

        // the stone rate (per gram, base currency) and value live in the Item Details pop-up; the line keeps them
        $schema[] = Hidden::make('stone_rate')
            ->dehydrated()
            ->afterStateUpdated($recompute('stone_rate'));

        $schema[] = Hidden::make('stone_value')
            ->dehydrated();

        $schema[] = TextInput::make('pweight')
            ->label('Pure Weight')
            ->numeric()
            ->readOnly();

        // PORT-ERA ADDITION: the edit page may change a line's making per gram too (InvoiceMath::recomputeLine
        // trigger 'unitmaking' on a retail-maths line: the subtotal becomes the metal value + unit making × gross weight)
        $schema[] = TextInput::make('unitmaking')
            ->label('Unit Making')
            ->numeric()
            ->readOnly(! $wholesale && ! $edit)
            ->required($wholesale)
            ->live(onBlur: true)
            ->afterStateUpdated($recompute('unitmaking'));

        $schema[] = TextInput::make('totalmaking')
            ->label($mode === self::RETAIL ? 'Total Making' : 'Subtotal Making')
            ->numeric()
            ->readOnly(! $wholesale)
            ->required($wholesale)
            ->live(onBlur: true)
            ->afterStateUpdated($recompute('totalmaking'));

        $schema[] = TextInput::make('subtotal')
            ->label('Subtotal')
            ->numeric()
            ->readOnly($wholesale)
            ->required(! $wholesale)
            ->live(onBlur: true)
            ->afterStateUpdated($recompute('subtotal'));

        $schema[] = TextInput::make('vat')
            ->label('VAT')
            ->numeric()
            ->readOnly();

        $schema[] = TextInput::make('total')
            ->label('Total')
            ->numeric()
            ->readOnly($wholesale)
            ->required(! $wholesale)
            ->live(onBlur: true)
            ->afterStateUpdated($recompute('total'));

        return Repeater::make('items')
            ->hiddenLabel()
            ->table($columns)
            ->schema($schema)
            ->default(fn ($livewire) => self::defaultItems($livewire, $mode))
            ->minItems(1)
            ->reorderable(false)
            ->addActionLabel('Add lines')
            ->addActionAlignment(Alignment::Start)
            // FTA plan R1.1: change the tax code of one line (with a reason)
            ->extraItemActions([
                LineTaxCode::action('invoice', fn (array $items, Get $get) => InvoiceMath::recomputeLines($items, self::lineHeader($get), $math)),
                // WinGold's "Item Details" pop-up of the line (App\Filament\Support\ItemDetailsAction)
                self::itemDetailsAction($mode),
            ])
            ->columnSpanFull();
    }

    // ---------------------------------------------------------------- aside & totals

    protected static function money(): Closure
    {
        $amountAccuracy = InvoiceMath::amountAccuracy();

        return fn (float $value, Get $get): string => number_format($value, $amountAccuracy).' '.(fetchcurrencyabb($get('currency')) ?: fetchcurrencyabb(1));
    }

    protected static function due(string $mode): Closure
    {
        $math = self::math($mode);

        return function (Get $get) use ($math, $mode): float {
            $total = InvoiceMath::totals($get('items') ?? [], $get('roundingamount'), $math)['total'];
            if ($mode === self::WHOLESALE) {
                return $total;
            }

            return $total - InvoiceMath::paymentsTotal($get('payments') ?? [], $get('credit'));
        };
    }

    /** Top-right block: BALANCE DUE (like QuickBooks), invoice number, currency. */
    protected static function asideComponents(string $mode): array
    {
        $money = self::money();
        $due = self::due($mode);
        $tolerance = 0.5 / (10 ** InvoiceMath::amountAccuracy());

        return [
            TextEntry::make('balanceduetop')
                ->label($mode === self::WHOLESALE ? 'TOTAL' : 'BALANCE DUE')
                ->alignEnd()
                ->size(TextSize::Large)
                ->weight(FontWeight::Bold)
                ->color(fn (Get $get) => $mode === self::WHOLESALE ? 'primary' : (abs($due($get)) <= $tolerance ? 'success' : ($due($get) < 0 ? 'warning' : 'danger')))
                ->state(fn (Get $get) => $money($due($get), $get)),

            Grid::make(2)->components([
                TextEntry::make('invoicenumber')
                    ->label('Invoice no.')
                    ->alignEnd()
                    ->weight(FontWeight::SemiBold)
                    ->state(fn (Get $get, $record) => (string) ($record?->id ?? InvoiceSaver::nextNumber($get('branch')) ?? '—')),
                TextEntry::make('currencyabb')
                    ->label('Currency')
                    ->alignEnd()
                    ->badge()
                    ->state(fn (Get $get) => (string) (fetchcurrencyabb($get('currency')) ?: '—')),
            ]),
        ];
    }

    /** Bottom-right stack: subtotal … total … balance due, right aligned like QuickBooks. */
    protected static function totalsComponents(string $mode): array
    {
        $wholesale = $mode === self::WHOLESALE;
        $math = self::math($mode);
        $weightAccuracy = InvoiceMath::weightAccuracy();
        $amountAccuracy = InvoiceMath::amountAccuracy();
        $money = self::money();
        $due = self::due($mode);
        $totals = fn (Get $get): array => InvoiceMath::totals($get('items') ?? [], $get('roundingamount'), $math);
        $tolerance = 0.5 / (10 ** $amountAccuracy);

        $row = fn (string $name, string $label, Closure $state, bool $bold = false, ?string $color = null) => TextEntry::make($name)
            ->label($label)
            ->inlineLabel()
            ->alignEnd()
            ->weight($bold ? FontWeight::Bold : FontWeight::Normal)
            ->color($color)
            ->state($state);

        $components = [
            $row('totalquantityshow', 'Quantity', fn (Get $get) => number_format($totals($get)['quantity']).' Pcs'),
            $row('totalgweightshow', 'Gross weight', fn (Get $get) => number_format($totals($get)['gweight'], $weightAccuracy).' g'),
            $row('totalpweightshow', 'Pure weight', fn (Get $get) => number_format($totals($get)['pweight'], $weightAccuracy).' g'),
            // stones (App\Support\Stones): only while a line has some
            $row('totalstoneweightshow', 'Stone weight', fn (Get $get) => number_format($totals($get)['totalstoneweight'], $weightAccuracy).' g')
                ->visible(fn (Get $get) => $totals($get)['totalstoneweight'] > 0),
            $row('totalstonevalueshow', 'Stone value', fn (Get $get) => $money($totals($get)['totalstonevalue'], $get))
                ->visible(fn (Get $get) => $totals($get)['totalstoneweight'] > 0),
            $row('subtotalamountshow', 'Subtotal', fn (Get $get) => $money($totals($get)['subtotal'], $get)),
            $row('vatamountshow', 'VAT', fn (Get $get) => $money($totals($get)['vat'], $get)),

            TextInput::make('roundingamount')
                ->label('Rounding')
                ->inlineLabel()
                ->numeric()
                ->default('0.00')
                ->extraInputAttributes(['class' => 'text-end'])
                ->suffix(fn (Get $get) => (string) (fetchcurrencyabb($get('currency')) ?: fetchcurrencyabb(1)))
                ->live(onBlur: true)
                ->helperText($wholesale ? 'Added to the total' : 'Subtracted from the total'),

            $row('totalamountshow', 'Total', fn (Get $get) => $money($totals($get)['total'], $get), true, 'primary'),
        ];

        if ($wholesale) {
            return $components;
        }

        $components[] = $row('totalpaymentshow', 'Payments', fn (Get $get) => $money(InvoiceMath::paymentsTotal($get('payments') ?? [], 0), $get));

        $components[] = TextInput::make('credit')
            ->label('Apply credit')
            ->inlineLabel()
            ->numeric()
            ->minValue(0)
            ->default('0.00')
            ->extraInputAttributes(['class' => 'text-end'])
            // Only a party with a negative currency balance may apply credit, up to that balance.
            ->readOnly(fn (Get $get, $record) => self::creditAvailable($get, $record) <= 0)
            ->maxValue(fn (Get $get, $record) => self::creditAvailable($get, $record))
            ->suffix(fn (Get $get) => (string) (fetchcurrencyabb($get('currency')) ?: fetchcurrencyabb(1)))
            ->helperText(function (Get $get, $record) use ($amountAccuracy) {
                $available = self::creditAvailable($get, $record);

                return $available > 0 ? 'Customer credit available: '.number_format($available, $amountAccuracy) : 'No customer credit available';
            })
            ->live(onBlur: true);

        $components[] = $row('balancedueshow', 'Balance due', fn (Get $get) => $money($due($get), $get), true)
            ->size(TextSize::Large)
            ->color(fn (Get $get) => abs($due($get)) <= $tolerance ? 'success' : ($due($get) < 0 ? 'warning' : 'danger'));

        return $components;
    }

    // ---------------------------------------------------------------- payments

    protected static function paymentsRepeater(string $mode): Repeater
    {
        return Repeater::make('payments')
            ->hiddenLabel()
            ->table([
                TableColumn::make('Method')->width('25%'),
                TableColumn::make('Bank')->width('50%'),
                TableColumn::make('Amount'),
            ])
            ->schema([
                Select::make('method')
                    ->label('Method')
                    ->options(self::PAYMENT_METHODS)
                    ->placeholder('Select Method')
                    ->required()
                    ->live()
                    ->afterStateUpdated(function ($state, Get $get, Set $set) {
                        // Legacy: branch 1 preselects account 10 for cash, 11 otherwise.
                        if ((int) $get('../../branch') !== 1 || blank($state)) {
                            return;
                        }
                        $bank = (int) $state === 1 ? self::BRANCH1_CASH_BANK : self::BRANCH1_OTHER_BANK;
                        if (array_key_exists($bank, self::bankOptions($get('../../branch')))) {
                            $set('bank_account', $bank);
                        }
                    }),

                Select::make('bank_account')
                    ->label('Bank')
                    ->options(fn (Get $get) => self::bankOptions($get('../../branch')))
                    ->placeholder('Select Bank')
                    ->searchable()
                    ->required(),

                TextInput::make('amount')
                    ->label('Amount')
                    ->numeric()
                    ->required()
                    ->suffix(fn (Get $get) => (string) (fetchcurrencyabb($get('../../currency')) ?: ''))
                    ->live(onBlur: true),
            ])
            ->defaultItems($mode === self::EDIT ? 0 : 1)
            ->reorderable(false)
            ->addActionLabel('Add payment')
            ->addActionAlignment(Alignment::Start)
            ->columnSpanFull();
    }

    // ---------------------------------------------------------------- reactions

    /** Branch changed (create pages): party, items and payments belong to the branch. */
    protected static function applyBranch(mixed $branch, Get $get, Set $set, string $mode): void
    {
        $branch = (int) $branch;

        $set('party', null);
        $set('currency', null);
        $set('exchangerate', '1');
        $set('items', self::defaultItems(null, $mode));

        if ($mode === self::WHOLESALE) {
            // The wholesale page derived type / hedge / tax from the branch on load.
            $set('invoicetype', self::wholesaleType($branch));
            $set('invoicehedgetype', self::wholesaleHedge($branch));
            $set('invoicetax', self::wholesaleFlag($branch));
        } else {
            $set('credit', '0.00');
            $set('payments', [(string) Str::uuid() => []]);
        }
    }

    /** Party changed: currency, exchange rate, credit allowance (legacy ajaxgetpartybal). */
    protected static function applyParty(mixed $party, Get $get, Set $set, string $mode, $record = null): void
    {
        if (blank($party)) {
            return;
        }

        $balance = self::partyBalance((int) $party);

        $set('currency', $balance[3]);
        $set('exchangerate', InvoiceMath::fmtRate($balance[5]));

        if ($mode !== self::WHOLESALE && self::creditAvailable($get, $record) <= 0) {
            $set('credit', '0.00');
        }

        self::recomputeAll($get, $set, self::math($mode));
    }

    /** Item picked on a line: reject duplicates, fill the line from the barcode / item. */
    protected static function applyItem(mixed $value, Get $get, Set $set, string $mode): void
    {
        if (blank($value)) {
            return;
        }

        if (ItemPicker::isDuplicate($get('../../items') ?? [], $value)) {
            $set('pid', null);
            Notification::make()->danger()->title('Please try again !')->body('Item Already Selected')->send();

            return;
        }

        // a barcode of another branch: filled like one of this branch, transferred here when the invoice is
        // saved (CreateInvoice::transferOnSaveAction())
        $otherId = ItemPicker::otherBranchId($value);
        $info = ItemPicker::describe($otherId !== null ? ItemPicker::encode(ItemPicker::BARCODE, $otherId) : $value);
        if (! $info) {
            return;
        }
        if ($otherId !== null) {
            Notification::make()
                ->warning()
                ->title((string) ItemPicker::label($value))
                ->body('It is transferred to '.fetchbranchname($get('../../branch')).' when you save the invoice.')
                ->send();
        }

        $set('item_id', $info['item_id']);
        $set('item_details_id', $info['item_details_id']);
        $set('barcodeable', $info['barcodeable']);
        $set('taxable', $info['taxable']);
        $set('description', $info['description']);
        $set('karat', $info['karat']);
        $set('purity', InvoiceMath::fmtWeight($info['purity']));

        if ($info['barcodeable'] === 1) {
            $set('quantity', 1);
            $set('gweight', InvoiceMath::fmtWeight($info['gweight']));
            $set('pweight', InvoiceMath::fmtWeight($info['pweight']));
            if ($mode === self::WHOLESALE) {
                $set('unitmaking', InvoiceMath::fmtAmount($info['unitmaking']));
            }
        }

        // the piece's stones (its stone cost per gram as the selling rate, the user may change it); a non-barcode
        // item starts without stones, at the average cost of the stones in stock
        foreach (self::itemStones($info, $get('../../branch')) as $field => $stoneValue) {
            $set($field, $stoneValue);
        }

        self::recomputeRow($get, $set, self::math($mode));
    }

    /** Recompute the derived fields of the current repeater row. */
    public static function recomputeRow(Get $get, Set $set, string $math, ?string $trigger = null): void
    {
        $row = [];
        foreach (['pid', 'item_id', 'barcodeable', 'taxable', 'karat', 'tax_code', 'description', 'purity', 'quantity', 'gweight', 'stone_weight', 'stone_rate', 'pweight', 'unitmaking', 'totalmaking', 'subtotal', 'vat', 'total'] as $field) {
            $row[$field] = $get($field);
        }

        $row = InvoiceMath::recomputeLine($row, self::headerFromRow($get), $math, $trigger);

        foreach (InvoiceMath::COMPUTED_LINE_FIELDS as $field) {
            $set($field, $row[$field]);
        }
    }

    /**
     * Recompute every row after a header change (rate, tax, exchange rate, party).
     *
     * @param  bool  $keepMaking  the normal edit of an invoice saved without its gold value changed to Fix / Hedge (or back): InvoiceMath::keepMaking()
     */
    public static function recomputeAll(Get $get, Set $set, string $math, bool $keepMaking = false): void
    {
        $header = self::lineHeader($get);

        $set('items', $keepMaking
            ? InvoiceMath::keepMaking($get('items') ?? [], $header)
            : InvoiceMath::recomputeLines($get('items') ?? [], $header, $math));
    }

    protected static function headerFromRow(Get $get): array
    {
        return self::lineHeader($get, '../../');
    }

    /**
     * The header the line maths read (InvoiceMath::header()), from the form; $path = '../../' from inside a line.
     *
     * @return array<string, mixed>
     */
    public static function lineHeader(Get $get, string $path = ''): array
    {
        return InvoiceMath::header([
            // a non-gold invoice: its lines at its own metal rate (App\Support\InvoiceMetalRate; null on Gold / Mixed)
            'metal_type_id' => $get($path.'metal_type_id'),
            InvoiceMetalRate::INPUT => $get($path.InvoiceMetalRate::INPUT),
            'metalozrate' => $get($path.'metalozrate'),
            'metalexchangerate' => $get($path.'metalexchangerate'),
            'exchangerate' => $get($path.'exchangerate'),
            'invoicetax' => $get($path.'invoicetax'),
            KaratPricing::SWITCH => $get($path.KaratPricing::SWITCH),
            'invoicetype' => $get($path.'invoicetype'),
            'invoicehedgetype' => $get($path.'invoicehedgetype'),
            NoGoldValue::FIELD => $get($path.NoGoldValue::FIELD),
        ]);
    }

    /**
     * The line's Item Details pop-up (App\Filament\Support\ItemDetailsAction): the invoice's own line maths
     * (InvoiceMath::recomputeLine), with what the line itself lets the user type — retail lines by their subtotal /
     * total (a barcode's weights and stones are the piece's; Edit Invoice also takes the making per gram), wholesale
     * lines by their making.
     */
    protected static function itemDetailsAction(string $mode): Action
    {
        $wholesale = $mode === self::WHOLESALE;
        $math = self::math($mode);

        return ItemDetailsAction::make(
            header: fn (Get $get): array => self::lineHeader($get),
            compute: fn (array $line, array $header, ?string $trigger): array => InvoiceMath::recomputeLine($line, $header, $math, $trigger),
            // a wholesale line keeps the making the pop-up shows (its unit making is worked out from it)
            save: fn (array $line, array $header): array => InvoiceMath::recomputeLine($line, $header, $math, $wholesale ? 'totalmaking' : null),
            editable: function (array $line) use ($mode, $wholesale): array {
                $barcode = (int) ($line['barcodeable'] ?? 0) === 1;

                return array_values(array_filter([
                    'description',
                    $wholesale ? 'purity' : null,
                    ! $wholesale && ! $barcode ? 'quantity' : null,
                    $wholesale || ! $barcode ? 'gweight' : null,
                    $wholesale || ! $barcode ? 'stone_weight' : null,
                    'stone_rate',
                    $wholesale || $mode === self::EDIT ? 'unitmaking' : null,
                    $wholesale ? 'totalmaking' : null,
                    $wholesale ? null : 'subtotal',
                    $wholesale ? null : 'total',
                ]));
            },
            vatRate: fn (array $line, array $header): float => InvoiceMath::lineVatRate($header['invoicetax'] ?? 1, $line['taxable'] ?? null, $line['tax_code'] ?? null),
            currency: fn (Get $get): string => (string) (fetchcurrencyabb($get('currency')) ?: ''),
            makingInBaseCurrency: $wholesale,
            hidden: $wholesale ? ['quantity'] : [],
        );
    }

    // ---------------------------------------------------------------- defaults

    /** The first line the legacy page added on load (prefilled when ?barcode= was given). */
    public static function defaultItems($livewire, string $mode): array
    {
        $row = [];

        $barcode = (int) self::pageProperty($livewire, 'presetBarcode');
        if ($barcode > 0 && ($info = ItemPicker::describe(ItemPicker::encode(ItemPicker::BARCODE, $barcode)))
            // App\Support\DocumentMetal: a ?barcode= of another metal than the invoice's is not preset
            && DocumentMetal::foreignItems(self::documentMetal($livewire), [$info['item_id']]) === []) {
            $row = [
                'pid' => ItemPicker::encode(ItemPicker::BARCODE, $barcode),
                'item_id' => $info['item_id'],
                'item_details_id' => $info['item_details_id'],
                'barcodeable' => 1,
                'taxable' => $info['taxable'],
                'karat' => $info['karat'],
                'description' => $info['description'],
                'purity' => InvoiceMath::fmtWeight($info['purity']),
                'quantity' => 1,
                'gweight' => InvoiceMath::fmtWeight($info['gweight']),
                'pweight' => InvoiceMath::fmtWeight($info['pweight']),
                'unitmaking' => $mode === self::WHOLESALE ? InvoiceMath::fmtAmount($info['unitmaking']) : null,
            ] + self::itemStones($info);
        }

        if ($mode === self::WHOLESALE) {
            $row['quantity'] = $row['quantity'] ?? 0;
        }

        return [(string) Str::uuid() => $row];
    }

    /**
     * The stones a picked item brings to its line (App\Support\Stones): a barcode's own stone weight, priced at its
     * stone cost per gram (tbl_item_barcode.stone_value ÷ stone_weight); a non-barcode item none, its rate the
     * average cost of the stones in the branch's stock (App\Support\StoneStock), 0 without any.
     *
     * @param  array<string, mixed>  $info  ItemPicker::describe()
     * @return array{stone_weight: string, stone_rate: string}
     */
    public static function itemStones(array $info, int|string|null $branch = null): array
    {
        if ((int) ($info['barcodeable'] ?? 0) === 1) {
            $piece = DB::table('tbl_item_barcode')->where('id', (int) ($info['item_details_id'] ?? 0))->first(['stone_weight', 'stone_value']);
            $weight = (float) ($piece->stone_weight ?? 0);

            return [
                'stone_weight' => InvoiceMath::fmtWeight($weight),
                'stone_rate' => (string) ($weight > 0 ? round((float) $piece->stone_value / $weight, 8) : 0),
            ];
        }

        $rate = $branch === null ? 0.0 : StoneStock::averageRate((int) ($info['item_id'] ?? 0), (int) $branch);

        return ['stone_weight' => InvoiceMath::fmtWeight(0), 'stone_rate' => (string) round($rate, 8)];
    }

    public static function wholesaleType(int|string|null $branch): int
    {
        return match ((int) $branch) {
            1 => 2,
            2 => 1,
            default => 2,
        };
    }

    /**
     * The wholesale page set its hedge select to the branch id, like its tax select (legacy
     * createinvoicewholesale.php: branch 1 opens Fix + Hedge, branch 2 Unfix + W/O Hedge). Restored
     * 2026-11-29 with Hedge on Fix documents (App\Support\HedgeFixing).
     */
    public static function wholesaleHedge(int|string|null $branch): ?int
    {
        return self::wholesaleFlag($branch);
    }

    /** Wholesale set hedge and tax selects to the branch id (only 1 and 2 are valid options). */
    public static function wholesaleFlag(int|string|null $branch): ?int
    {
        return in_array((int) $branch, [1, 2], true) ? (int) $branch : null;
    }

    /** The invoice pages carry the invoice's metal (CreateInvoice / EditInvoice $invoiceMetal, invoiceMetalLabel()). */
    protected static function showsInvoiceMetal(mixed $livewire): bool
    {
        return is_object($livewire) && property_exists($livewire, 'invoiceMetal') && method_exists($livewire, 'invoiceMetalLabel');
    }

    /** The metal of the invoice on the page (App\Support\DocumentMetal); null for a Mixed invoice, one still to be chosen or another page. */
    public static function documentMetal(mixed $livewire): ?int
    {
        $metal = self::pageProperty($livewire, 'invoiceMetal');

        return $metal === null ? null : (int) $metal;
    }

    /**
     * The page's metal when it is not Gold: its invoice is priced by its own metal rate (App\Support\InvoiceMetalRate)
     * and shows no ounce rate. Null on a Gold or Mixed invoice, or while the metal is still to be chosen.
     */
    public static function nonGoldMetal(mixed $livewire): ?int
    {
        $metal = self::documentMetal($livewire);

        return InvoiceMetalRate::applies($metal) ? $metal : null;
    }

    /** The metal rate a new invoice of the page's metal starts from (CreateInvoice::invoiceMetalRate()). */
    protected static function pageMetalRate(mixed $livewire): ?float
    {
        return is_object($livewire) && method_exists($livewire, 'invoiceMetalRate') ? $livewire->invoiceMetalRate() : null;
    }

    /** The note under Hedge: Rate (Ounce) on a Gold invoice, the metal's own rate on another metal's. */
    public static function hedgeHint(bool $fix, ?int $nonGoldMetal): string
    {
        if ($nonGoldMetal !== null) {
            $metal = Metal::label($nonGoldMetal);

            return $fix
                ? 'Hedge buys the '.strtolower($metal).' back at the '.$metal.' rate: the customer owes the grams instead of its price'
                : 'Hedge fixes the '.strtolower($metal).' at the '.$metal.' rate: the customer owes its price instead of grams';
        }

        return $fix
            ? 'Hedge buys the metal back at the Rate (Ounce): the customer owes the grams instead of its price'
            : 'Hedge fixes the gold at the Rate (Ounce): the customer owes its price instead of grams';
    }

    /** Whether a line of the form on the page already has its item. */
    protected static function hasPickedItems(mixed $livewire): bool
    {
        return collect((array) ($livewire->data['items'] ?? []))->pluck('item_id')->filter()->isNotEmpty();
    }

    protected static function math(string $mode): string
    {
        return $mode === self::WHOLESALE ? InvoiceMath::WHOLESALE : InvoiceMath::RETAIL;
    }

    protected static function pageBranch($livewire): ?int
    {
        $branch = self::pageProperty($livewire, 'pageBranch');

        return $branch === null ? null : (int) $branch;
    }

    protected static function pageProperty($livewire, string $property): mixed
    {
        return ($livewire && property_exists($livewire, $property)) ? $livewire->{$property} : null;
    }

    // ---------------------------------------------------------------- options

    /** @return array{0: string, 1: float, 2: float, 3: int, 4: string, 5: float, 6: float} fetchpartbal(), cached per request */
    public static function partyBalance(int $party): array
    {
        return RequestMemo::remember('invoice.partyBalance.'.$party, fn () => fetchpartbal($party));
    }

    /**
     * Legacy: credit may be applied when the party's currency balance is negative, up to
     * |balance| (edit page: when balance + current credit < 0, up to |balance| + credit).
     */
    public static function creditAvailable(Get $get, $record = null): float
    {
        $party = (int) $get('party');
        if ($party <= 0) {
            return 0.0;
        }

        $balance = (float) self::partyBalance($party)[2];
        $current = $record ? (float) $record->credit : 0.0;

        if ($balance + $current < 0) {
            return abs($balance) + $current;
        }

        return 0.0;
    }

    /** fetchselectparty($branch): "party_name contact_number (CUR)". */
    public static function partyOptions(int|string|null $branch, int|string|null $current = null): array
    {
        $options = RequestMemo::remember('invoice.partyOptions.'.$branch, function () use ($branch) {
            $query = DB::table('tbl_party');
            Legacy::scope($query, 'branch', $branch);

            $options = [];
            foreach ($query->orderBy('party_name')->get(['id', 'party_name', 'contact_number', 'currency']) as $row) {
                $options[$row->id] = trim($row->party_name.' '.$row->contact_number).' ('.fetchcurrencyabb($row->currency).')';
            }

            return $options;
        });
        if ($current && ! isset($options[(int) $current])) {
            $options[(int) $current] = fetchpartyname($current);
        }

        return $options;
    }

    /** Active salesmen (tbl_salesman) of the session branch, see salesmanoptions(). */
    public static function salesmanOptions(int|string|null $current = null): array
    {
        return salesmanoptions(Legacy::sessionBranch(), $current);
    }

    /** fetchselectaccount($branch, 1): bank-type accounts of the branch with their balance. */
    public static function bankOptions(int|string|null $branch): array
    {
        return RequestMemo::remember('invoice.bankOptions.'.$branch, function () use ($branch) {
            $query = DB::table('tbl_account')->whereNotIn('type', [2, 3, 4, Account::SHAREHOLDERS]);
            Legacy::scope($query, 'branch', $branch);

            $options = [];
            foreach ($query->orderBy('name')->get() as $row) {
                $path = ($row->type == $row->parentcategory)
                    ? accounttypename($row->type).' > '.AccountCodes::label($row->code ?? null, $row->name)
                    : accounttypename($row->type).' > '.fetchsubaccountname($row->parentcategory).' > '.AccountCodes::label($row->code ?? null, $row->name);

                $options[$row->id] = $path.' ('.number_format((float) fetchaccountbal($row->id)[1], 2).' '.fetchcurrencyabb($row->currency).')';
            }

            return $options;
        });
    }
}

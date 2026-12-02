<?php

namespace App\Filament\Resources\SalesReturns\Schemas;

use App\Filament\Resources\SalesReturns\InvoicedItemPicker;
use App\Filament\Resources\SalesReturns\SalesReturnWriter;
use App\Filament\Support\KaratPricing;
use App\Filament\Support\LegacyOptions;
use App\Filament\Support\LineTaxCode;
use App\Filament\Support\ReturnItemPicker;
use App\Filament\Support\ReturnMath;
use App\Support\DocumentMetal;
use App\Support\EInvoiceCodes;
use App\Support\Legacy;
use App\Support\PrintLocale;
use App\Support\ReturnMetal;
use App\Support\ReturnNote;
use App\Support\SalesReturnMetalRate;
use App\Support\TaxProfile;
use App\Support\VoidedDocument;
use Closure;
use Filament\Actions\Action;
use Filament\Forms\Components\CheckboxList;
use Filament\Forms\Components\DatePicker;
use Filament\Forms\Components\Hidden;
use Filament\Forms\Components\Placeholder;
use Filament\Forms\Components\Repeater;
use Filament\Forms\Components\Repeater\TableColumn;
use Filament\Forms\Components\Select;
use Filament\Forms\Components\TextInput;
use Filament\Forms\Components\Toggle;
use Filament\Schemas\Components\Actions;
use Filament\Schemas\Components\Section;
use Filament\Schemas\Components\Utilities\Get;
use Filament\Schemas\Components\Utilities\Set;
use Filament\Schemas\Schema;
use Filament\Support\Icons\Heroicon;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\HtmlString;
use Illuminate\Support\Str;

/**
 * Enter / Edit Sales Return (legacy entersalesreturn.php, editsalesreturn.php +
 * the modals/modalentersubdetails.php piece rows, entersubdetailstype 7 / 77).
 *
 * State names follow the tbl_sales_return columns (so EditRecord's default fill
 * works) and the legacy input names for the line / piece arrays:
 *   details[]  item_id description purity quantity gweight pweight unitmaking totalmaking subtotal vat total
 *              taxable barcodeable indetailsid pieces[]
 *   pieces[]   did dbarcode dgweight dgweighttag dremarks dlocation dnotavailable
 *
 * Every JavaScript formula lives in App\Filament\Support\ReturnMath.
 */
class SalesReturnForm
{
    /** tbl_item_barcode.in_type of barcodes created by a sales return. */
    public const IN_TYPE = 7;

    public static function configure(Schema $schema): Schema
    {
        $wa = ReturnMath::weightAccuracy();
        $aa = ReturnMath::amountAccuracy();
        $ra = ReturnMath::rateAccuracy();

        return $schema
            ->columns(1)
            ->components([
                Section::make(fn (string $operation) => $operation === 'create' ? 'Enter Sales Return Credit Note' : 'Edit Sales Return Credit Note')
                    ->description(fn (Get $get, $livewire) => 'Branch: '.(fetchbranchname($get('branch')) ?? '-')
                        .(self::showsMetal($livewire) ? ' · Metal: '.$livewire->salesReturnMetalLabel() : ''))
                    ->columns(['default' => 2, 'lg' => 6])
                    ->components([
                        Select::make('branch')
                            ->label('Branch')
                            ->options(fn () => ReturnItemPicker::branchOptions())
                            ->default(fn (string $operation) => $operation === 'create' ? (((int) request()->query('branch', Legacy::branch())) ?: null) : null)
                            ->required()
                            ->live()
                            // legacy: a branch user cannot pick another branch; the return's branch cannot change on edit.
                            // NEW: the create page chooses the branch together with the return's metal (ChoosesBranchFirst::
                            // choosesMetal()), so it is locked here too; "Change" on the metal goes back to the cards.
                            ->disabled(fn (string $operation, $livewire) => $operation === 'edit' || Legacy::branch() !== 0
                                || (method_exists($livewire, 'choosesMetal') && $livewire->choosesMetal()))
                            ->dehydrated()
                            ->afterStateUpdated(function (Set $set) {
                                $set('party', null);
                                $set('currency', null);
                                $set('original_invoice_id', null);
                            }),

                        // App\Support\ReturnMetal: the return's one metal, read-only ("Mixed" for an old return of several)
                        Placeholder::make('sales_return_metal')
                            ->label('Metal')
                            ->visible(fn ($livewire) => self::showsMetal($livewire))
                            ->content(fn ($livewire) => new HtmlString('<b>'.e($livewire->salesReturnMetalLabel()).'</b>'))
                            ->hintAction(
                                Action::make('changeSalesReturnMetal')
                                    ->label('Change')
                                    ->icon(Heroicon::OutlinedArrowPath)
                                    ->visible(fn (string $operation, $livewire) => self::canChangeMetal($operation, $livewire))
                                    // another metal reloads the page: the lines already picked would be lost
                                    ->modal(fn ($livewire) => self::hasPickedItems($livewire))
                                    ->requiresConfirmation(fn ($livewire) => self::hasPickedItems($livewire))
                                    ->modalHeading('Change the metal?')
                                    ->modalDescription('The return starts again for the metal you choose: the lines entered so far are cleared.')
                                    ->modalSubmitActionLabel('Choose the metal')
                                    ->action(fn ($livewire) => $livewire->openMetalChoice())
                            ),

                        // the return's metal in the form state, for the line maths (header() 'metalrate'): the page's ?metal= on
                        // create, the record's on edit; never posted (the pages set metal_type_id themselves)
                        Hidden::make('metal_type_id')
                            ->default(fn (string $operation, $livewire) => $operation === 'create' ? self::documentMetal($livewire) : null)
                            ->dehydrated(false),

                        TextInput::make('id')
                            ->label('Sales Return #')
                            ->default(fn (string $operation) => $operation === 'create' ? self::nextNumber() : null)
                            ->disabled()
                            ->dehydrated(false),

                        Select::make('salesreturntype')
                            ->label('Type')
                            ->options([1 => 'Unfix', 2 => 'Fix'])
                            ->default(1)
                            ->required(),

                        Select::make('salesreturntax')
                            ->label('Taxation')
                            ->options([1 => 'Tax', 2 => 'Tax-Free'])
                            ->default(1)
                            ->required()
                            ->live()
                            ->afterStateUpdated(fn (Get $get, Set $set) => self::recomputeAllLines($get, $set)),

                        TextInput::make('salesreturnrefnumber')
                            ->label('Sales Return Ref')
                            ->maxLength(200),

                        // legacy entersalesreturn2.php: the making is typed and the subtotal worked out from it.
                        // A form switch only (not stored); ?making=1 opens the page with it on.
                        Toggle::make('making_entry')
                            ->label('Enter making')
                            ->helperText('Type Unit / Total Making; the subtotal is worked out.')
                            ->default(fn () => (bool) request()->query('making'))
                            ->visible(fn (string $operation) => $operation === 'create')
                            ->dehydrated()
                            ->live()
                            ->afterStateUpdated(fn (Get $get, Set $set) => self::recomputeAllLines($get, $set)),

                        // a return of a metal other than Gold has no ounce rate: Rate (Ounce) is hidden there but still saved
                        // with what it holds (App\Support\SalesReturnMetalRate), and the return's own metal rate (metal_rate,
                        // below) prices its lines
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

                                return $goldrate != 0 ? ReturnMath::r($goldrate) : null;
                            })
                            ->live(onBlur: true)
                            ->afterStateUpdated(function ($state, Get $get, Set $set) {
                                $set('metalgrate', ReturnMath::gramRateFromOzRate($state, $get('metalexchangerate')));
                                self::recomputeAllLines($get, $set);
                            }),

                        // NEW: the price of a non-gold return's metal, one pure gram in the base currency, pre-filled from
                        // Metal Types and editable per return (tbl_sales_return.metal_rate, App\Support\SalesReturnMetalRate)
                        TextInput::make(SalesReturnMetalRate::INPUT)
                            ->label(fn ($livewire) => SalesReturnMetalRate::label(self::nonGoldMetal($livewire)))
                            ->numeric()
                            ->minValue(0)
                            ->step(1 / (10 ** $ra))
                            ->suffix(fn () => SalesReturnMetalRate::currency().'/g')
                            ->visible(fn ($livewire) => self::nonGoldMetal($livewire) !== null)
                            // a Fix return prices its metal at it (a return has no hedge)
                            ->required(fn (Get $get) => (int) $get('salesreturntype') === 2)
                            ->default(fn (string $operation, $livewire) => $operation === 'create' ? self::pageMetalRate($livewire) : null)
                            ->live(onBlur: true)
                            ->afterStateUpdated(fn (Get $get, Set $set) => self::recomputeAllLines($get, $set)),

                        // legacy: Rate (g) and Exchange Rate ($/AED) were visibility:hidden but posted
                        Hidden::make('metalgrate')
                            ->default(function (string $operation) {
                                $goldrate = $operation === 'create' ? fetchgoldrate() : 0;

                                return $goldrate != 0 ? ReturnMath::gramRateFromOzRate($goldrate, cfg('usd_aed_rate')) : null;
                            })
                            ->dehydrated(),

                        Hidden::make('metalexchangerate')
                            ->default(fn () => ReturnMath::r((float) cfg('usd_aed_rate')))
                            ->dehydrated(),

                        DatePicker::make('date')
                            ->label('Date')
                            ->native(false)
                            ->displayFormat('d/m/Y')
                            ->default(fn (string $operation) => $operation === 'create' ? now()->format('Y-m-d') : null)
                            ->required(),

                        Select::make('party')
                            ->label('Party')
                            ->options(fn (Get $get) => LegacyOptions::parties($get('branch')))
                            ->searchable()
                            ->required()
                            ->live()
                            ->columnSpan(2)
                            ->afterStateUpdated(function ($state, Get $get, Set $set) {
                                // legacy ajaxgetpartybal: currency + exchange rate follow the party
                                $bal = ReturnItemPicker::partyBalance($state);
                                $set('currency', $bal[3] ?? null);
                                $set('exchangerate', $bal ? ReturnMath::r((float) $bal[5]) : 1);
                                $set('original_invoice_id', null);
                                self::recomputeAllLines($get, $set);
                            }),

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
                            ->afterStateUpdated(fn (Get $get, Set $set) => self::recomputeAllLines($get, $set)),

                        // includes/partybalance.php
                        Placeholder::make('party_metal_balance')
                            ->label('Party Metal Balance')
                            ->content(fn (Get $get) => ($b = ReturnItemPicker::partyBalance($get('party'))) ? ReturnMath::fmt((float) $b[1], $wa).' g' : '-'),

                        Placeholder::make('party_currency_balance')
                            ->label('Party Currency Balance')
                            ->content(fn (Get $get) => ($b = ReturnItemPicker::partyBalance($get('party'))) ? ReturnMath::fmt((float) $b[2], $aa).' '.$b[4] : '-'),
                    ]),

                self::creditNoteSection(),

                self::invoicedItemsActions(),

                self::linesRepeater(),

                Section::make('Totals')
                    ->columns(['default' => 2, 'lg' => 4])
                    ->components([
                        self::totalPlaceholder('totalquantity', 'Total Quantity', fn ($t) => number_format($t['totalquantity']).' Pcs'),
                        self::totalPlaceholder('totalgweight', 'Total Gross Weight', fn ($t) => ReturnMath::fmt($t['totalgweight'], $wa).' g'),
                        self::totalPlaceholder('totalpweight', 'Total Pure Weight', fn ($t) => ReturnMath::fmt($t['totalpweight'], $wa).' g'),
                        self::totalPlaceholder('subtotal', 'Subtotal', fn ($t, $cur) => ReturnMath::fmt($t['subtotal'], $aa).' '.$cur),
                        self::totalPlaceholder('vat', 'VAT', fn ($t, $cur) => ReturnMath::fmt($t['vat'], $aa).' '.$cur),
                        TextInput::make('roundoff')
                            ->label('Rounding')
                            ->numeric()
                            ->step(1 / (10 ** $aa))
                            ->default(0)
                            ->live(onBlur: true)
                            ->suffix(fn (Get $get) => fetchcurrencyabb($get('currency'))),
                        self::totalPlaceholder('total', 'Total', fn ($t, $cur) => new HtmlString('<b>'.ReturnMath::fmt($t['total'], $aa).' '.e((string) $cur).'</b>')),
                    ]),
            ]);
    }

    /** The original invoice and the reason, printed on the credit note (App\Support\ReturnNote). */
    protected static function creditNoteSection(): Section
    {
        return Section::make('Credit Note')
            ->description('Printed on the credit note given to the customer.')
            ->columns(['default' => 1, 'lg' => 5])
            ->components([
                Select::make('original_invoice_id')
                    ->label('Original Invoice')
                    ->placeholder(fn (Get $get) => blank($get('party')) ? 'Choose the party first' : 'Search by number or reference')
                    ->searchable()
                    ->getSearchResultsUsing(fn (string $search, Get $get) => ReturnNote::invoiceOptions($get('party'), $search))
                    ->getOptionLabelUsing(fn ($value) => ReturnNote::invoiceLabel($value))
                    // list the party's latest invoices as soon as the dropdown opens
                    ->options(fn (Select $component): array => $component->getSearchResults(''))
                    ->disabled(fn (Get $get) => blank($get('party')))
                    // FTA plan F7: a tax credit note names the tax invoice it corrects (ReturnNote::salesReturnError)
                    ->required(fn (Get $get): bool => (int) $get('salesreturntax') === 1
                        && PrintLocale::vat()
                        && preg_match(TaxProfile::TRN_PATTERN, trim((string) cfg('trn'))) === 1)
                    ->validationMessages(['required' => 'A tax credit note must name the original tax invoice it corrects.'])
                    ->rule(fn (Get $get) => function (string $attribute, $value, Closure $fail) use ($get) {
                        if (filled($value) && ! ReturnNote::invoiceBelongsTo($value, $get('party'))) {
                            $fail('The original invoice must belong to the selected party.');
                        }
                    })
                    ->columnSpan(['lg' => 2]),

                Select::make('reason')
                    ->label('Reason')
                    ->options(ReturnNote::reasonOptions(ReturnNote::SALES_REASONS))
                    ->default(fn (string $operation) => $operation === 'create' ? ReturnNote::SALES_REASONS[0] : null)
                    ->required()
                    ->live()
                    // E-invoicing W0: the reason code follows the reason until one is chosen
                    ->afterStateUpdated(function ($state, Get $get, Set $set) {
                        if (blank($get('credit_note_reason_code')) || $get('credit_note_reason_code') === EInvoiceCodes::suggestedReason($get('reason_previous'))) {
                            $set('credit_note_reason_code', EInvoiceCodes::suggestedReason($state));
                        }
                        $set('reason_previous', $state);
                    }),

                // E-invoicing W0: the credit note reason code (BTAE-03, PINT-AE IBR-158-AE), required while
                // e-invoicing is on; the free-text reason stays the note
                Select::make('credit_note_reason_code')
                    ->label('Credit Note Reason Code')
                    ->options(EInvoiceCodes::CREDIT_NOTE_REASONS)
                    ->native(false)
                    ->default(fn (string $operation) => $operation === 'create' ? EInvoiceCodes::suggestedReason(ReturnNote::SALES_REASONS[0]) : null)
                    ->required(fn (Get $get): bool => ReturnNote::reasonCodeRequired($get('date'), $get('party')))
                    ->validationMessages(['required' => 'Choose the credit note reason code (e-invoicing is on).'])
                    ->columnSpan(['lg' => 2]),

                Hidden::make('reason_previous')
                    ->default(fn (string $operation) => $operation === 'create' ? ReturnNote::SALES_REASONS[0] : null)
                    ->dehydrated(false),

                TextInput::make('reason_details')
                    ->label('Reason Details')
                    ->maxLength(500)
                    ->columnSpan(['lg' => 2]),
            ]);
    }

    // ---- lines --------------------------------------------------------------

    /**
     * Legacy entersalesreturn1.php ("Select Item"): add lines for items already invoiced to the party at
     * this branch (App\Filament\Resources\SalesReturns\InvoicedItemPicker). Create page only.
     */
    protected static function invoicedItemsActions(): Actions
    {
        return Actions::make([
            Action::make('addInvoicedItems')
                ->label('Add from invoiced items')
                ->icon('heroicon-o-document-text')
                ->color('gray')
                ->disabled(fn (Get $get) => blank($get('party')))
                ->tooltip(fn (Get $get) => blank($get('party')) ? 'Choose the party first' : null)
                ->modalHeading('Select Item')
                ->modalDescription(fn ($livewire) => 'Barcoded items invoiced to this party at this branch'
                    .(($metal = self::documentMetal($livewire)) !== null ? ' ('.DocumentMetal::label($metal).' only)' : '')
                    .'. A picked line is priced from its making (none) at the '.(($nonGold = self::nonGoldMetal($livewire)) !== null ? SalesReturnMetalRate::label($nonGold) : 'Rate (Ounce)')
                    .' of this return; the invoiced total is shown for reference.')
                ->modalSubmitActionLabel('Add')
                ->modalWidth('3xl')
                // App\Support\ReturnMetal: only the invoiced pieces of the return's metal (null = Mixed: every metal)
                ->schema(fn (Get $get, $livewire) => [
                    CheckboxList::make('lines')
                        ->hiddenLabel()
                        ->options(InvoicedItemPicker::options($get('party'), $get('branch'), self::pickedInvoiceLines((array) $get('details')), self::documentMetal($livewire)))
                        ->descriptions(InvoicedItemPicker::descriptions($get('party'), $get('branch'), self::documentMetal($livewire)))
                        ->helperText(fn (CheckboxList $component) => $component->getOptions() === [] ? 'No barcoded items invoiced to this party at this branch are left to pick.' : null)
                        ->searchable()
                        ->bulkToggleable()
                        ->required(),
                ])
                ->action(function (array $data, Get $get, Set $set, $livewire) {
                    $picked = InvoicedItemPicker::lines((array) ($data['lines'] ?? []), $get('party'), $get('branch'), self::header($get, ''), self::documentMetal($livewire));
                    if ($picked === []) {
                        return;
                    }

                    // the empty line the form opens with goes; lines already entered stay
                    $details = array_filter((array) $get('details'), fn ($line) => is_array($line) && filled($line['item_id'] ?? null));
                    $set('details', $details + $picked);

                    // the credit note names the original invoice when every picked line comes from one
                    $invoices = array_values(array_unique(array_column($picked, 'previousinvoiceid')));
                    if (blank($get('original_invoice_id')) && count($invoices) === 1 && ! VoidedDocument::isVoided('invoice', (int) $invoices[0])) {
                        $set('original_invoice_id', (int) $invoices[0]);
                    }
                }),
        ])
            ->key('invoiced-items-actions')
            ->visible(fn (string $operation) => $operation === 'create');
    }

    /** @return list<int> the invoice lines (item_details_id) already picked on this form */
    protected static function pickedInvoiceLines(array $details): array
    {
        $out = [];
        foreach ($details as $line) {
            if (is_array($line) && (int) ($line['previousinvoiceid'] ?? 0) > 0) {
                $out[] = (int) ($line['previousbarcode'] ?? 0);
            }
        }

        return $out;
    }

    protected static function linesRepeater(): Repeater
    {
        $wa = ReturnMath::weightAccuracy();
        $aa = ReturnMath::amountAccuracy();
        // a line picked from the party's invoices (legacy entersalesreturn1.php): read-only, priced from its (blank) making
        $fromInvoice = fn (Get $get): bool => (int) $get('previousinvoiceid') > 0;
        // the subtotal is worked out from the making (entersalesreturn2.php, and the picked lines)
        $makingDriven = fn (Get $get): bool => SalesReturnWriter::makingDriven(['previousinvoiceid' => $get('previousinvoiceid')], (bool) $get('../../making_entry'));
        // the making is typed (entersalesreturn2.php)
        $makingTyped = fn (Get $get): bool => (bool) $get('../../making_entry') && ! ((int) $get('previousinvoiceid') > 0);

        return Repeater::make('details')
            ->label('Items')
            // legacy clicked "add" once on load and disabled Next while the table was empty
            ->defaultItems(1)
            ->minItems(1)
            ->reorderable(false)
            ->itemLabel(fn (array $state) => ($code = fetchitemcode($state['item_id'] ?? null)) ? $code.' - '.($state['description'] ?? '') : 'New item')
            // FTA plan R1.1: change the tax code of one line (with a reason)
            ->extraItemActions([
                LineTaxCode::action('salesreturn', function (array $items, Get $get) {
                    $header = self::header($get, '');
                    foreach ($items as $key => $line) {
                        if (is_array($line)) {
                            $items[$key] = array_merge($line, array_intersect_key(SalesReturnWriter::recomputeLine($line, $header, (bool) $get('making_entry')), array_flip(['pweight', 'unitmaking', 'totalmaking', 'subtotal', 'vat', 'total'])));
                        }
                    }

                    return $items;
                }),
            ])
            ->columns(['default' => 2, 'lg' => 6])
            ->components([
                Select::make('item_id')
                    ->label('Item')
                    // App\Support\ReturnMetal: only the return's metal (null = Mixed / not chosen: no filter)
                    ->options(fn (Get $get, $state, $livewire) => ReturnItemPicker::itemOptions($get('../../branch'), $state, self::documentMetal($livewire)))
                    ->searchable()
                    ->required()
                    ->live()
                    ->disabled($fromInvoice)
                    ->dehydrated()
                    ->columnSpan(2)
                    ->afterStateUpdated(function ($state, Get $get, Set $set) {
                        // legacy ajaxedit type 7
                        $item = ReturnItemPicker::item($state);
                        if ($item) {
                            $set('description', (string) $item->description);
                            $set('purity', (float) $item->actual_purity);
                            $set('taxable', (int) $item->taxable);
                            $set('barcodeable', (int) $item->barcodeable);
                            // the line's own karat rate is looked up from this (KaratPricing)
                            $set('karat', (string) $item->karat);
                        } else {
                            $set('taxable', null);
                            $set('barcodeable', null);
                            $set('karat', null);
                        }
                        self::recomputeLine($get, $set);
                        self::syncPieces($get, $set);
                    }),

                TextInput::make('description')
                    ->label('Description')
                    ->required()
                    ->maxLength(1000)
                    ->readOnly($fromInvoice)
                    ->columnSpan(2),

                TextInput::make('purity')
                    ->label('Purity')
                    ->numeric()
                    ->minValue(0)
                    ->step(1 / (10 ** $wa))
                    ->required()
                    ->readOnly($fromInvoice)
                    ->live(onBlur: true)
                    ->afterStateUpdated(fn (Get $get, Set $set) => self::recomputeLine($get, $set)),

                TextInput::make('quantity')
                    ->label('Quantity')
                    ->numeric()
                    ->integer()
                    ->required()
                    // legacy: AutoNumeric minimumValue 1 for barcodeable items, else 0
                    ->minValue(fn (Get $get) => (int) $get('barcodeable') === 1 ? 1 : 0)
                    ->readOnly($fromInvoice)
                    ->live(onBlur: true)
                    ->afterStateUpdated(fn (Get $get, Set $set) => self::syncPieces($get, $set)),

                TextInput::make('gweight')
                    ->label('Gross Weight')
                    ->numeric()
                    ->minValue(0)
                    ->step(1 / (10 ** $wa))
                    ->suffix('g')
                    ->required()
                    ->readOnly($fromInvoice)
                    ->live(onBlur: true)
                    ->afterStateUpdated(fn (Get $get, Set $set) => self::recomputeLine($get, $set, 'gweight')),

                TextInput::make('pweight')
                    ->label('Pure Weight')
                    ->numeric()
                    ->suffix('g')
                    ->readOnly()
                    ->dehydrated(),

                TextInput::make('unitmaking')
                    ->label('Unit Making')
                    ->numeric()
                    ->step(1 / (10 ** $aa))
                    ->readOnly(fn (Get $get) => ! $makingTyped($get))
                    ->dehydrated()
                    ->live(onBlur: true)
                    ->afterStateUpdated(fn (Get $get, Set $set) => self::recomputeLine($get, $set, 'unitmaking')),

                TextInput::make('totalmaking')
                    ->label('Total Making')
                    ->numeric()
                    ->step(1 / (10 ** $aa))
                    ->readOnly(fn (Get $get) => ! $makingTyped($get))
                    ->dehydrated()
                    ->live(onBlur: true)
                    ->afterStateUpdated(fn (Get $get, Set $set) => self::recomputeLine($get, $set, 'totalmaking')),

                TextInput::make('subtotal')
                    ->label('Subtotal')
                    ->numeric()
                    ->step(1 / (10 ** $aa))
                    ->required()
                    ->readOnly($makingDriven)
                    ->live(onBlur: true)
                    ->afterStateUpdated(fn (Get $get, Set $set) => self::recomputeLine($get, $set)),

                TextInput::make('vat')
                    ->label('VAT')
                    ->numeric()
                    ->readOnly()
                    ->dehydrated(),

                TextInput::make('total')
                    ->label('Total')
                    ->numeric()
                    ->step(1 / (10 ** $aa))
                    ->required()
                    ->readOnly($makingDriven)
                    ->live(onBlur: true)
                    ->afterStateUpdated(fn (Get $get, Set $set) => self::recomputeLine($get, $set, 'total')),

                Hidden::make('taxable')->dehydrated(),
                // legacy entersalesreturn1.php: the invoice line (item_details_id) and invoice a picked line came from
                Hidden::make('previousbarcode')->dehydrated(),
                Hidden::make('previousinvoiceid')->dehydrated(),
                // the item's karat, so a line can be priced from its own karat rate (KaratPricing)
                Hidden::make('karat')->dehydrated(),
                // FTA plan R1.1: a tax code chosen for the line (blank: the rules decide)
                ...LineTaxCode::fields(),
                Hidden::make('barcodeable')->dehydrated(),
                Hidden::make('indetailsid')->dehydrated(),

                self::piecesRepeater(),
            ]);
    }

    /** modals/modalentersubdetails.php (type 7 / 77): one row per piece of a barcodeable line. */
    protected static function piecesRepeater(): Repeater
    {
        $wa = ReturnMath::weightAccuracy();
        $locked = fn (Get $get) => ($get('dnotavailable') ?? '') === 'readonly';

        return Repeater::make('pieces')
            ->label('Pieces (barcodes)')
            ->helperText(fn (Get $get) => 'Line gross weight '.ReturnMath::fmt(ReturnMath::n($get('gweight')), $wa).' g, pieces total '
                .ReturnMath::fmt(array_reduce($get('pieces') ?? [], fn ($c, $p) => $c + ReturnMath::n($p['dgweight'] ?? 0), 0.0), $wa).' g')
            ->visible(fn (Get $get) => (int) $get('barcodeable') === 1)
            ->columnSpanFull()
            ->defaultItems(0)
            ->addable(false)
            ->reorderable(false)
            // legacy: pieces could only be removed while the row count exceeds the quantity; sold ones never
            ->deletable(fn (Get $get) => count($get('pieces') ?? []) > (int) ReturnMath::n($get('quantity')))
            ->deleteAction(fn (Action $action) => $action
                ->disabled(fn (array $arguments, Repeater $component) => ($component->getRawItemState($arguments['item'])['dnotavailable'] ?? '') === 'readonly'))
            ->rule(fn (Get $get) => function (string $attribute, $value, Closure $fail) use ($get) {
                if ((int) $get('barcodeable') === 1 && count((array) $value) !== (int) ReturnMath::n($get('quantity'))) {
                    $fail('The number of pieces must match the quantity ('.(int) ReturnMath::n($get('quantity')).').');
                }
            })
            ->table([
                TableColumn::make('Barcode'),
                TableColumn::make('G.Weight (g)'),
                TableColumn::make('G.Weight Tag (g)'),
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
                TextInput::make('dremarks')
                    ->maxLength(200)
                    ->disabled($locked)
                    ->dehydrated(),
                Select::make('dlocation')
                    ->options(fn () => ReturnItemPicker::locationOptions())
                    ->default(0)
                    ->selectablePlaceholder(false)
                    ->disabled($locked)
                    ->dehydrated(),
                Hidden::make('did')->dehydrated(),
                Hidden::make('dnotavailable')->dehydrated(),
            ]);
    }

    // ---- the return's metal (App\Support\ReturnMetal) ------------------------

    /** The sales return pages carry the return's metal (CreateSalesReturn / EditSalesReturn $salesReturnMetal, salesReturnMetalLabel()). */
    protected static function showsMetal(mixed $livewire): bool
    {
        return is_object($livewire) && property_exists($livewire, 'salesReturnMetal') && method_exists($livewire, 'salesReturnMetalLabel');
    }

    /** The metal of the return on the page; null for a Mixed return, one still to be chosen or another page. */
    public static function documentMetal(mixed $livewire): ?int
    {
        $metal = self::showsMetal($livewire) ? $livewire->salesReturnMetal : null;

        return $metal === null ? null : (int) $metal;
    }

    /** The page's metal when it is not Gold: the return is priced at its own metal rate and shows no ounce rate. */
    public static function nonGoldMetal(mixed $livewire): ?int
    {
        $metal = self::documentMetal($livewire);

        return SalesReturnMetalRate::applies($metal) ? $metal : null;
    }

    /** The metal rate a new return of the page's metal starts from (CreateSalesReturn::salesReturnMetalRate()). */
    protected static function pageMetalRate(mixed $livewire): ?float
    {
        return is_object($livewire) && method_exists($livewire, 'salesReturnMetalRate') ? $livewire->salesReturnMetalRate() : null;
    }

    /** "Change" on the metal: a new return, on a page with the Branch → Metal wizard, when there is another metal to pick. */
    protected static function canChangeMetal(string $operation, mixed $livewire): bool
    {
        return $operation === 'create' && is_object($livewire) && method_exists($livewire, 'openMetalChoice') && $livewire->choosesMetal()
            && (Legacy::branch() === 0 || count(DocumentMetal::choices($livewire->pageBranch ?? null)) > 1);
    }

    /** Whether a line of the form on the page already has its item. */
    protected static function hasPickedItems(mixed $livewire): bool
    {
        return collect((array) ($livewire->data['details'] ?? []))->pluck('item_id')->filter()->isNotEmpty();
    }

    // ---- reactive helpers ---------------------------------------------------

    /** Legacy "Sales Return #": the table's next AUTO_INCREMENT value. */
    public static function nextNumber(): ?int
    {
        $row = DB::selectOne("SHOW TABLE STATUS LIKE 'tbl_sales_return'");

        return $row ? (int) $row->Auto_increment : null;
    }

    /**
     * @return array<string, mixed> tax, metalozrate, exchangerate as ReturnMath expects them; metalrate: a non-gold
     *                              return's own metal rate (the form's metal_type_id / metal_rate, App\Support\ReturnMetal::pricing())
     */
    public static function header(Get $get, string $prefix): array
    {
        return [
            'tax' => $get($prefix.'salesreturntax'),
            'metalozrate' => $get($prefix.'metalozrate'),
            'exchangerate' => $get($prefix.'exchangerate'),
            'metalrate' => ReturnMetal::pricing(ReturnMetal::SALES, $get($prefix.'metal_type_id'), $get($prefix.SalesReturnMetalRate::INPUT)),
        ];
    }

    /**
     * Recompute the derived columns of the current line (called from inside the item,
     * so plain names address the line and "../../name" the header: item -> details -> form).
     * $driver = 'total' reproduces the legacy .ptotal handler: subtotal and VAT derive
     * from the typed total.
     */
    public static function recomputeLine(Get $get, Set $set, string $driver = 'subtotal'): void
    {
        $header = self::header($get, '../../');

        // legacy entersalesreturn2.php (and the lines entersalesreturn1.php picks from invoices): the making drives
        if (SalesReturnWriter::makingDriven(['previousinvoiceid' => $get('previousinvoiceid')], (bool) $get('../../making_entry'))) {
            $unitmaking = $get('unitmaking');
            $totalmaking = $get('totalmaking');
            // .pgweight / .punitmaking: totalmaking = unitmaking × gweight; .ptotalmaking: unitmaking = totalmaking / gweight
            if ($driver === 'totalmaking') {
                $unitmaking = ReturnMath::purchaseUnitMaking($totalmaking, ReturnMath::w(ReturnMath::n($get('gweight'))));
            } elseif (in_array($driver, ['unitmaking', 'gweight'], true) && filled($unitmaking)) {
                $totalmaking = ReturnMath::purchaseTotalMaking($unitmaking, ReturnMath::w(ReturnMath::n($get('gweight'))));
            }

            $line = ReturnMath::recomputeSalesLineFromMaking([
                'item_id' => $get('item_id'),
                'purity' => $get('purity'),
                'quantity' => $get('quantity'),
                'gweight' => $get('gweight'),
                'unitmaking' => $unitmaking,
                'totalmaking' => $totalmaking,
                'taxable' => $get('taxable'),
                'karat' => $get('karat'),
                'tax_code' => $get('tax_code'),
            ], $header);

            foreach (['pweight', 'unitmaking', 'totalmaking', 'subtotal', 'vat', 'total'] as $key) {
                $set($key, $line[$key]);
            }

            return;
        }

        if ($driver === 'total') {
            $rate = ReturnMath::effectiveVatRate($header['tax'], $get('taxable'), $get('tax_code'));
            $fromTotal = ReturnMath::salesFromTotal($get('total'), $rate);
            $set('subtotal', $fromTotal['subtotal']);
            $set('vat', $fromTotal['vat']);

            $pweight = ReturnMath::pureWeight($get('gweight'), $get('purity'));
            $set('pweight', $pweight);
            $metalvalue = KaratPricing::metalValue(['item_id' => $get('item_id'), 'karat' => $get('karat'), 'gweight' => $get('gweight')], $header['metalozrate'], $header['exchangerate'], $pweight, $header['metalrate'] ?? null)
                ?? ReturnMath::salesMetalValue($pweight, $header['metalozrate'], $header['exchangerate']);
            $making = ReturnMath::salesMaking($fromTotal['subtotal'], $metalvalue, $get('gweight'));
            $set('unitmaking', $making['unitmaking']);
            $set('totalmaking', $making['totalmaking']);

            return;
        }

        $line = ReturnMath::recomputeSalesLine([
            // the item decides the metal: a silver line is priced at its own rate, never by the gold formula (KaratPricing)
            'item_id' => $get('item_id'),
            'purity' => $get('purity'),
            'quantity' => $get('quantity'),
            'gweight' => $get('gweight'),
            'subtotal' => $get('subtotal'),
            'taxable' => $get('taxable'),
            'karat' => $get('karat'),
            'tax_code' => $get('tax_code'),
        ], $header);

        foreach (['pweight', 'unitmaking', 'totalmaking', 'subtotal', 'vat', 'total'] as $key) {
            $set($key, $line[$key]);
        }
    }

    /** Header change (rates, tax, party): recompute every line from the root. */
    public static function recomputeAllLines(Get $get, Set $set): void
    {
        $header = self::header($get, '');
        $makingEntry = (bool) $get('making_entry');

        foreach ((array) $get('details') as $key => $line) {
            if (! is_array($line)) {
                continue;
            }
            $line = SalesReturnWriter::recomputeLine($line, $header, $makingEntry);
            foreach (['pweight', 'unitmaking', 'totalmaking', 'subtotal', 'vat', 'total'] as $field) {
                $set("details.{$key}.{$field}", $line[$field]);
            }
        }
    }

    /**
     * Keep the piece rows in step with the quantity (the legacy modal built one row per
     * piece; on edit it showed max(existing, quantity) rows and let extra ones be deleted).
     * The type 7 / 77 modal did not pre-fill piece weights.
     */
    public static function syncPieces(Get $get, Set $set): void
    {
        if ((int) $get('barcodeable') !== 1) {
            $set('pieces', []);

            return;
        }

        $quantity = max(0, (int) ReturnMath::n($get('quantity')));
        $pieces = (array) ($get('pieces') ?? []);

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

        $set('pieces', $pieces);
    }

    /** @return array<string, mixed> */
    public static function blankPiece(): array
    {
        return ['did' => null, 'dbarcode' => 'NEW', 'dgweight' => null, 'dgweighttag' => null, 'dremarks' => null, 'dlocation' => 0, 'dnotavailable' => ''];
    }

    protected static function totalPlaceholder(string $name, string $label, Closure $format): Placeholder
    {
        return Placeholder::make($name)
            ->label($label)
            ->content(function (Get $get) use ($format) {
                $totals = ReturnMath::totals((array) ($get('details') ?? []), $get('roundoff'), $get('salesreturntax'), $get('salesreturntype'));

                return $format($totals, fetchcurrencyabb($get('currency')) ?? '');
            });
    }
}

<?php

namespace App\Filament\Resources\PurchaseReturns\Schemas;

use App\Filament\Resources\Bills\Support\BillWriter;
use App\Filament\Support\LegacyOptions;
use App\Filament\Support\LineTaxCode;
use App\Filament\Support\ReturnItemPicker;
use App\Filament\Support\ReturnMath;
use App\Support\DocumentMetal;
use App\Support\EInvoiceCodes;
use App\Support\Legacy;
use App\Support\PurchaseReturnMetalRate;
use App\Support\ReturnMetal;
use App\Support\ReturnNote;
use Closure;
use Filament\Actions\Action;
use Filament\Forms\Components\DatePicker;
use Filament\Forms\Components\Hidden;
use Filament\Forms\Components\Placeholder;
use Filament\Forms\Components\Repeater;
use Filament\Forms\Components\Select;
use Filament\Forms\Components\TextInput;
use Filament\Notifications\Notification;
use Filament\Resources\Pages\EditRecord;
use Filament\Schemas\Components\Section;
use Filament\Schemas\Components\Utilities\Get;
use Filament\Schemas\Components\Utilities\Set;
use Filament\Schemas\Schema;
use Filament\Support\Icons\Heroicon;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\HtmlString;

/**
 * Enter / Edit Purchase Return (legacy enterpurchasereturn.php, editpurchasereturn.php).
 *
 * State names follow the tbl_purchase_return columns (so EditRecord's default fill
 * works) and the legacy input names for the line array:
 *   details[]  item_details (productdetailsid: barcode id or "00<item id>") item_id description purity
 *              quantity gweight pweight unitmaking totalmaking subtotal vat total taxable barcodeable
 *
 * Every JavaScript formula lives in App\Filament\Support\ReturnMath. The edit page
 * computed the line VAT on the making only (editpurchasereturn.php), the enter page
 * on the subtotal; both are kept, selected by the page operation.
 */
class PurchaseReturnForm
{
    /** tbl_item_barcode.out_type of barcodes returned to a supplier. */
    public const OUT_TYPE = 6;

    public static function configure(Schema $schema): Schema
    {
        $wa = ReturnMath::weightAccuracy();
        $aa = ReturnMath::amountAccuracy();
        $ra = ReturnMath::rateAccuracy();

        return $schema
            ->columns(1)
            ->components([
                Section::make(fn (string $operation) => $operation === 'create' ? 'Enter Purchase Return Debit Note' : 'Edit Purchase Return Debit Note')
                    ->description(fn (Get $get, $livewire) => 'Branch: '.(fetchbranchname($get('branch')) ?? '-')
                        .(self::showsMetal($livewire) ? ' · Metal: '.$livewire->purchaseReturnMetalLabel() : ''))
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
                                $set('original_bill_id', null);
                            }),

                        // App\Support\ReturnMetal: the return's one metal, read-only ("Mixed" for an old return of several)
                        Placeholder::make('purchase_return_metal')
                            ->label('Metal')
                            ->visible(fn ($livewire) => self::showsMetal($livewire))
                            ->content(fn ($livewire) => new HtmlString('<b>'.e($livewire->purchaseReturnMetalLabel()).'</b>'))
                            ->hintAction(
                                Action::make('changePurchaseReturnMetal')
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
                            ->label('Purchase Return #')
                            ->default(fn (string $operation) => $operation === 'create' ? self::nextNumber() : null)
                            ->disabled()
                            ->dehydrated(false),

                        Select::make('purchasereturntype')
                            ->label('Type')
                            ->options([1 => 'Unfix', 2 => 'Fix'])
                            ->default(1)
                            ->required(),

                        Select::make('purchasereturntax')
                            ->label('Taxation')
                            ->options([1 => 'Tax', 2 => 'Tax-Free'])
                            ->default(1)
                            ->required()
                            ->live()
                            ->afterStateUpdated(fn (Get $get, Set $set, string $operation) => self::recomputeAllLines($get, $set, $operation)),

                        TextInput::make('purchasereturnrefnumber')
                            ->label('Purchase Return Ref')
                            ->maxLength(200),

                        // a return of a metal other than Gold has no ounce rate: Rate (Ounce) is hidden there but still saved
                        // with what it holds (App\Support\PurchaseReturnMetalRate), and the return's own metal rate (metal_rate,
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
                            ->afterStateUpdated(function ($state, Get $get, Set $set, string $operation) {
                                $set('metalgrate', ReturnMath::gramRateFromOzRate($state, $get('metalexchangerate')));
                                self::recomputeAllLines($get, $set, $operation);
                            }),

                        // NEW: the price of a non-gold return's metal, one pure gram in the base currency, pre-filled from
                        // Metal Types and editable per return (tbl_purchase_return.metal_rate, App\Support\PurchaseReturnMetalRate)
                        TextInput::make(PurchaseReturnMetalRate::INPUT)
                            ->label(fn ($livewire) => PurchaseReturnMetalRate::label(self::nonGoldMetal($livewire)))
                            ->numeric()
                            ->minValue(0)
                            ->step(1 / (10 ** $ra))
                            ->suffix(fn () => PurchaseReturnMetalRate::currency().'/g')
                            ->visible(fn ($livewire) => self::nonGoldMetal($livewire) !== null)
                            // a Fix return prices its metal at it (a return has no hedge)
                            ->required(fn (Get $get) => (int) $get('purchasereturntype') === 2)
                            ->default(fn (string $operation, $livewire) => $operation === 'create' ? self::pageMetalRate($livewire) : null)
                            ->live(onBlur: true)
                            ->afterStateUpdated(fn (Get $get, Set $set, string $operation) => self::recomputeAllLines($get, $set, $operation)),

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
                            ->afterStateUpdated(function ($state, Get $get, Set $set, string $operation) {
                                // legacy ajaxgetpartybal: currency + exchange rate follow the party
                                $bal = ReturnItemPicker::partyBalance($state);
                                $set('currency', $bal[3] ?? null);
                                $set('exchangerate', $bal ? ReturnMath::r((float) $bal[5]) : 1);
                                $set('original_bill_id', null);
                                self::recomputeAllLines($get, $set, $operation);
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
                            ->afterStateUpdated(fn (Get $get, Set $set, string $operation) => self::recomputeAllLines($get, $set, $operation)),

                        // includes/partybalance.php
                        Placeholder::make('party_metal_balance')
                            ->label('Party Metal Balance')
                            ->content(fn (Get $get) => ($b = ReturnItemPicker::partyBalance($get('party'))) ? ReturnMath::fmt((float) $b[1], $wa).' g' : '-'),

                        Placeholder::make('party_currency_balance')
                            ->label('Party Currency Balance')
                            ->content(fn (Get $get) => ($b = ReturnItemPicker::partyBalance($get('party'))) ? ReturnMath::fmt((float) $b[2], $aa).' '.$b[4] : '-'),
                    ]),

                self::debitNoteSection(),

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

    /** The original bill and the reason, printed on the debit note (App\Support\ReturnNote). */
    protected static function debitNoteSection(): Section
    {
        return Section::make('Debit Note')
            ->description('Printed on the debit note sent to the supplier. Picking a barcode fills in the bill it was bought on.')
            ->columns(['default' => 1, 'lg' => 5])
            ->components([
                Select::make('original_bill_id')
                    ->label('Original Bill')
                    ->placeholder(fn (Get $get) => blank($get('party')) ? 'Choose the party first' : 'Search by number or supplier ref')
                    ->searchable()
                    ->getSearchResultsUsing(fn (string $search, Get $get) => ReturnNote::billOptions($get('party'), $search))
                    ->getOptionLabelUsing(fn ($value) => ReturnNote::billLabel($value))
                    // list the party's latest bills as soon as the dropdown opens
                    ->options(fn (Select $component): array => $component->getSearchResults(''))
                    ->disabled(fn (Get $get) => blank($get('party')))
                    ->rule(fn (Get $get) => function (string $attribute, $value, Closure $fail) use ($get) {
                        if (filled($value) && ! ReturnNote::billBelongsTo($value, $get('party'))) {
                            $fail('The original bill must belong to the selected party.');
                        }
                    })
                    ->columnSpan(['lg' => 2]),

                Select::make('reason')
                    ->label('Reason')
                    ->options(ReturnNote::reasonOptions(ReturnNote::PURCHASE_REASONS))
                    ->default(fn (string $operation) => $operation === 'create' ? ReturnNote::PURCHASE_REASONS[0] : null)
                    ->required()
                    ->live()
                    // E-invoicing W0b: the reason code follows the reason until one is chosen
                    ->afterStateUpdated(function ($state, Get $get, Set $set) {
                        if (blank($get('credit_note_reason_code')) || $get('credit_note_reason_code') === EInvoiceCodes::suggestedReason($get('reason_previous'))) {
                            $set('credit_note_reason_code', EInvoiceCodes::suggestedReason($state));
                        }
                        $set('reason_previous', $state);
                    }),

                // E-invoicing W0b: the credit note reason code (BTAE-03, PINT-AE IBR-158-AE) of the self-billed
                // credit note, required while e-invoicing is on and the supplier's self-billing agreement covers
                // the date; the free-text reason stays the note
                Select::make('credit_note_reason_code')
                    ->label('Credit Note Reason Code')
                    ->options(EInvoiceCodes::CREDIT_NOTE_REASONS)
                    ->native(false)
                    ->default(fn (string $operation) => $operation === 'create' ? EInvoiceCodes::suggestedReason(ReturnNote::PURCHASE_REASONS[0]) : null)
                    ->required(fn (Get $get): bool => ReturnNote::reasonCodeRequired($get('date'), $get('party'), 'bill'))
                    ->validationMessages(['required' => 'Choose the credit note reason code (e-invoicing is on and the supplier has a self-billing agreement).'])
                    ->columnSpan(['lg' => 2]),

                Hidden::make('reason_previous')
                    ->default(fn (string $operation) => $operation === 'create' ? ReturnNote::PURCHASE_REASONS[0] : null)
                    ->dehydrated(false),

                TextInput::make('reason_details')
                    ->label('Reason Details')
                    ->maxLength(500)
                    ->columnSpan(['lg' => 2]),
            ]);
    }

    // ---- lines --------------------------------------------------------------

    protected static function linesRepeater(): Repeater
    {
        $wa = ReturnMath::weightAccuracy();
        $aa = ReturnMath::amountAccuracy();

        return Repeater::make('details')
            ->label('Items')
            // legacy clicked "add" once on load and disabled Save while the table was empty
            ->defaultItems(1)
            ->minItems(1)
            ->reorderable(false)
            ->itemLabel(fn (array $state) => ReturnItemPicker::optionLabel($state['item_details'] ?? null) ?? 'New item')
            // FTA plan R1.1: change the tax code of one line (with a reason)
            ->extraItemActions([
                LineTaxCode::action('purchasereturn', function (array $items, Get $get, Repeater $component) {
                    $header = self::header($get, '');
                    $vatOnMaking = self::vatOnMaking((string) $component->getContainer()->getOperation());
                    foreach ($items as $key => $line) {
                        if (is_array($line)) {
                            $items[$key] = array_merge($line, array_intersect_key(ReturnMath::recomputePurchaseLine($line, $header, $vatOnMaking), array_flip(['pweight', 'unitmaking', 'subtotal', 'vat', 'total'])));
                        }
                    }

                    return $items;
                }),
            ])
            ->columns(['default' => 2, 'lg' => 6])
            ->components([
                Select::make('item_details')
                    ->label('Item')
                    ->searchable()
                    // App\Support\ReturnMetal: only the stock / items of the return's metal (null = Mixed / not chosen: no filter)
                    ->getSearchResultsUsing(fn (string $search, Get $get, $livewire) => ReturnItemPicker::searchAvailable(
                        $search,
                        $get('../../branch'),
                        $livewire instanceof EditRecord ? (int) $livewire->getRecord()->getKey() : null,
                        metal: self::documentMetal($livewire),
                    ))
                    ->getOptionLabelUsing(fn ($value) => ReturnItemPicker::optionLabel($value))
                    // list the barcodes and non-barcode items as soon as the dropdown opens, like the legacy <select>
                    ->options(fn (Select $component): array => $component->getSearchResults(''))
                    ->required()
                    ->live()
                    ->columnSpan(2)
                    ->afterStateUpdated(function ($state, Get $get, Set $set, string $operation) {
                        self::fillLineFromPick($state, $get, $set);
                        self::recomputeLine($get, $set, $operation);
                    }),

                Hidden::make('item_id')->dehydrated(),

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
                    ->live(onBlur: true)
                    ->afterStateUpdated(fn (Get $get, Set $set, string $operation) => self::recomputeLine($get, $set, $operation)),

                TextInput::make('quantity')
                    ->label('Quantity')
                    ->numeric()
                    ->integer()
                    ->minValue(0)
                    ->required()
                    // legacy: a barcode line is always 1 piece (readonly after the pick)
                    ->readOnly(fn (Get $get) => (int) $get('barcodeable') === 1)
                    ->live(onBlur: true),

                TextInput::make('gweight')
                    ->label('Gross Weight')
                    ->numeric()
                    ->minValue(0)
                    ->step(1 / (10 ** $wa))
                    ->suffix('g')
                    ->required()
                    ->live(onBlur: true)
                    ->afterStateUpdated(function (Get $get, Set $set, string $operation) {
                        // legacy .pgweight handler: totalmaking = unitmaking * gweight
                        $set('totalmaking', ReturnMath::purchaseTotalMaking($get('unitmaking'), $get('gweight')));
                        self::recomputeLine($get, $set, $operation);
                    }),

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
                    ->required()
                    ->live(onBlur: true)
                    ->afterStateUpdated(function ($state, Get $get, Set $set, string $operation) {
                        $set('totalmaking', ReturnMath::purchaseTotalMaking($state, $get('gweight')));
                        self::recomputeLine($get, $set, $operation);
                    }),

                TextInput::make('totalmaking')
                    ->label('Subtotal Making')
                    ->numeric()
                    ->step(1 / (10 ** $aa))
                    ->required()
                    ->live(onBlur: true)
                    ->afterStateUpdated(function ($state, Get $get, Set $set, string $operation) {
                        // legacy .ptotalmaking handler: unitmaking = totalmaking / gweight
                        $set('unitmaking', ReturnMath::purchaseUnitMaking($state, $get('gweight')));
                        self::recomputeLine($get, $set, $operation);
                    }),

                TextInput::make('subtotal')
                    ->label('Subtotal')
                    ->numeric()
                    ->readOnly()
                    ->dehydrated(),

                TextInput::make('vat')
                    ->label('VAT')
                    ->numeric()
                    ->readOnly()
                    ->dehydrated(),

                TextInput::make('total')
                    ->label('Total')
                    ->numeric()
                    ->readOnly()
                    ->dehydrated(),

                Hidden::make('taxable')->dehydrated(),
                // the item's karat, so a line can be priced from its own karat rate (KaratPricing)
                Hidden::make('karat')->dehydrated(),
                // FTA plan R1.1: a tax code chosen for the line (blank: the rules decide)
                ...LineTaxCode::fields(),
                Hidden::make('barcodeable')->dehydrated(),
            ]);
    }

    // ---- the return's metal (App\Support\ReturnMetal) ------------------------

    /** The purchase return pages carry the return's metal (CreatePurchaseReturn / EditPurchaseReturn $purchaseReturnMetal, purchaseReturnMetalLabel()). */
    protected static function showsMetal(mixed $livewire): bool
    {
        return is_object($livewire) && property_exists($livewire, 'purchaseReturnMetal') && method_exists($livewire, 'purchaseReturnMetalLabel');
    }

    /** The metal of the return on the page; null for a Mixed return, one still to be chosen or another page. */
    public static function documentMetal(mixed $livewire): ?int
    {
        $metal = self::showsMetal($livewire) ? $livewire->purchaseReturnMetal : null;

        return $metal === null ? null : (int) $metal;
    }

    /** The page's metal when it is not Gold: the return is priced at its own metal rate and shows no ounce rate. */
    public static function nonGoldMetal(mixed $livewire): ?int
    {
        $metal = self::documentMetal($livewire);

        return PurchaseReturnMetalRate::applies($metal) ? $metal : null;
    }

    /** The metal rate a new return of the page's metal starts from (CreatePurchaseReturn::purchaseReturnMetalRate()). */
    protected static function pageMetalRate(mixed $livewire): ?float
    {
        return is_object($livewire) && method_exists($livewire, 'purchaseReturnMetalRate') ? $livewire->purchaseReturnMetalRate() : null;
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

    /** Legacy "Purchase Return #": the table's next AUTO_INCREMENT value. */
    public static function nextNumber(): ?int
    {
        $row = DB::selectOne("SHOW TABLE STATUS LIKE 'tbl_purchase_return'");

        return $row ? (int) $row->Auto_increment : null;
    }

    /**
     * The legacy .pid change handler: reject a barcode already used by another line,
     * then fill the row from the barcode (ajaxedit type 8) or the item (type 7).
     */
    public static function fillLineFromPick(mixed $state, Get $get, Set $set): void
    {
        $decoded = ReturnItemPicker::decode($state);

        if ($decoded['kind'] === 'barcode') {
            $uses = 0;
            foreach ((array) $get('../../details') as $line) {
                if (is_array($line) && (string) ($line['item_details'] ?? '') === (string) $state) {
                    $uses++;
                }
            }
            if ($uses > 1) {
                $set('item_details', null);
                $set('item_id', null);
                $set('barcodeable', null);
                Notification::make()->danger()->title('Please try again !')->body('Item Already Selected')->send();

                return;
            }

            $barcode = ReturnItemPicker::barcode($decoded['id']);
            if ($barcode) {
                $set('description', (string) $barcode->description);
                $set('purity', (float) $barcode->purity);
                $set('quantity', 1);
                $set('gweight', (float) $barcode->gweight);
                $set('pweight', (float) $barcode->pweight);
                $set('unitmaking', (float) $barcode->unitmaking);
                $set('item_id', (int) $barcode->item_id);
                // legacy: tbl_item_barcode has no taxable column, so the row's taxable flag stayed empty (VAT applies)
                $set('taxable', 0);
                $set('barcodeable', 1);
                // the karat is on the item, not the barcode row — the line is priced from it (KaratPricing)
                $set('karat', (string) (ReturnItemPicker::item($barcode->item_id)->karat ?? ''));
                $set('totalmaking', ReturnMath::purchaseTotalMaking($barcode->unitmaking, $barcode->gweight));

                // the debit note's original bill: the bill this piece came in on, if it is the party's
                if (blank($get('../../original_bill_id')) && (int) $barcode->in_type === BillWriter::IN_TYPE
                    && ReturnNote::billBelongsTo($barcode->in_ref_id, $get('../../party'))) {
                    $set('../../original_bill_id', (int) $barcode->in_ref_id);
                }
            }

            return;
        }

        if ($decoded['kind'] === 'nonbarcode') {
            $item = ReturnItemPicker::item($decoded['id']);
            if ($item) {
                $set('description', (string) $item->description);
                $set('purity', (float) $item->actual_purity);
                $set('taxable', (int) $item->taxable);
                $set('item_id', (int) $item->id);
                $set('barcodeable', 2);
                $set('karat', (string) $item->karat);
            }

            return;
        }

        $set('item_id', null);
        $set('taxable', null);
        $set('barcodeable', null);
        $set('karat', null);
    }

    /** editpurchasereturn.php taxed the making only; enterpurchasereturn.php the subtotal. */
    public static function vatOnMaking(string $operation): bool
    {
        return $operation === 'edit';
    }

    /**
     * @return array<string, mixed> tax, metalozrate, exchangerate as ReturnMath expects them; metalrate: a non-gold
     *                              return's own metal rate (the form's metal_type_id / metal_rate, App\Support\ReturnMetal::pricing())
     */
    public static function header(Get $get, string $prefix): array
    {
        return [
            'tax' => $get($prefix.'purchasereturntax'),
            'metalozrate' => $get($prefix.'metalozrate'),
            'exchangerate' => $get($prefix.'exchangerate'),
            'metalrate' => ReturnMetal::pricing(ReturnMetal::PURCHASE, $get($prefix.'metal_type_id'), $get($prefix.PurchaseReturnMetalRate::INPUT)),
        ];
    }

    /**
     * Recompute the derived columns of the current line (called from inside the item,
     * so plain names address the line and "../../name" the header: item -> details -> form).
     */
    public static function recomputeLine(Get $get, Set $set, string $operation): void
    {
        $line = ReturnMath::recomputePurchaseLine([
            // the item decides the metal: a silver line is priced at its own rate, never by the gold formula (KaratPricing)
            'item_id' => $get('item_id'),
            'purity' => $get('purity'),
            'quantity' => $get('quantity'),
            'gweight' => $get('gweight'),
            'totalmaking' => $get('totalmaking'),
            'taxable' => $get('taxable'),
            'karat' => $get('karat'),
            'tax_code' => $get('tax_code'),
        ], self::header($get, '../../'), self::vatOnMaking($operation));

        foreach (['pweight', 'unitmaking', 'subtotal', 'vat', 'total'] as $key) {
            $set($key, $line[$key]);
        }
    }

    /** Header change (rates, tax, party): recompute every line from the root. */
    public static function recomputeAllLines(Get $get, Set $set, string $operation): void
    {
        $header = self::header($get, '');
        $vatOnMaking = self::vatOnMaking($operation);

        foreach ((array) $get('details') as $key => $line) {
            if (! is_array($line)) {
                continue;
            }
            $line = ReturnMath::recomputePurchaseLine($line, $header, $vatOnMaking);
            foreach (['pweight', 'unitmaking', 'subtotal', 'vat', 'total'] as $field) {
                $set("details.{$key}.{$field}", $line[$field]);
            }
        }
    }

    protected static function totalPlaceholder(string $name, string $label, Closure $format): Placeholder
    {
        return Placeholder::make($name)
            ->label($label)
            ->content(function (Get $get) use ($format) {
                $totals = ReturnMath::totals((array) ($get('details') ?? []), $get('roundoff'), $get('purchasereturntax'), $get('purchasereturntype'));

                return $format($totals, fetchcurrencyabb($get('currency')) ?? '');
            });
    }
}

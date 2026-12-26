<?php

namespace App\Filament\Resources\Bills\Pages;

use App\Exceptions\SupplierCreditException;
use App\Filament\Pages\Barcodes\PrintBatch;
use App\Filament\Resources\BillAudits\BillAuditResource;
use App\Filament\Resources\Bills\BillResource;
use App\Filament\Resources\Bills\Tables\BillsTable;
use App\Filament\Resources\Invoices\Schemas\InvoiceForm;
use App\Filament\Resources\Support\DocumentViewActions;
use App\Filament\Resources\Support\LegacyList;
use App\Filament\Support\ClosingDateFields;
use App\Filament\Support\EInvoiceActions;
use App\Filament\Support\PurityDifferenceSection;
use App\Filament\Support\VoidActions;
use App\Models\Bill;
use App\Services\Deletion\LegacyDeleter;
use App\Support\BillMetalRate;
use App\Support\BillStones;
use App\Support\ClosingDate;
use App\Support\DocumentMetal;
use App\Support\Legacy;
use App\Support\LegacyAccess;
use App\Support\PostedDocument;
use App\Support\SupplierCredit;
use App\Support\TaxInvoice;
use App\Support\VoidedDocument;
use Filament\Actions\Action;
use Filament\Forms\Components\TextInput;
use Filament\Infolists\Components\RepeatableEntry;
use Filament\Infolists\Components\RepeatableEntry\TableColumn;
use Filament\Infolists\Components\TextEntry;
use Filament\Notifications\Notification;
use Filament\Resources\Pages\ViewRecord;
use Filament\Schemas\Components\Section;
use Filament\Schemas\Schema;
use Filament\Support\Enums\Alignment;
use Filament\Support\Icons\Heroicon;
use Illuminate\Contracts\Support\Htmlable;
use Illuminate\Support\Facades\DB;

/**
 * Read-only "View Bill" (legacy viewbill.php, ViewbillController) — the retail edit form of
 * editbill.php with every input disabled.
 *
 * ViewBillWholesale (viewbillwholesale.php) extends this page: it adds the "Unit Making" line
 * column, the "Subtotal Making" total and the per-line count of pieces that can no longer be
 * touched (sold / layaway / listed on Shopify — the legacy $rownotavailable->tid).
 *
 * The legacy sub-details modal (modals/modalentersubdetails.php, type 11) listed the barcodes the
 * bill created; it is the "Pieces" section here.
 */
class ViewBill extends ViewRecord
{
    protected static string $resource = BillResource::class;

    /** viewbillwholesale.php flavour (Unit Making column, Subtotal Making total, locked count). */
    protected static bool $wholesale = false;

    /** Legacy pages this view replaces (canAccess). */
    protected static array $legacyPages = ['viewbill', 'viewbills'];

    public static function canAccess(array $parameters = []): bool
    {
        return LegacyAccess::allows(static::$legacyPages);
    }

    /** validatepermission($sessionbranch, $branch) of the legacy page. */
    protected function authorizeAccess(): void
    {
        parent::authorizeAccess();

        abort_unless(static::canAccess(), 403);

        validatepermission(Legacy::sessionBranch(), $this->getRecord()->branch);
    }

    public function getTitle(): string|Htmlable
    {
        return (static::$wholesale ? 'View Bill Wholesale #' : 'View Bill #').$this->getRecord()->getKey();
    }

    public function getSubheading(): string|Htmlable|null
    {
        // e-invoicing register (B2): the branch and the Draft / Due in N days / OVERDUE / Posted badge
        return EInvoiceActions::subheading('bill', $this->getRecord());
    }

    protected function getHeaderActions(): array
    {
        $record = $this->getRecord();
        $locked = BillsTable::locked($record);
        $lockedTip = 'Items of this bill have been sold, put on layaway or listed on Shopify';

        return [
            EInvoiceActions::viewPageAction('bill'), // e-invoicing register (B2): Post a draft (einvoice_post)
            DocumentViewActions::print(url('/admin/print/bill/'.$record->getKey())),
            // a bill under a self-billing agreement: the Self-Billed Tax Invoice (SBI-n, ?format=fta)
            DocumentViewActions::ftaPrint(url('/admin/print/bill/'.$record->getKey()), 'bill')
                ->visible(TaxInvoice::billSelfBilled((object) $record->getAttributes())),
            // the RCM (reverse charge) sheet, its hedging as page 2 (?format=rcm)
            DocumentViewActions::rcmPrint(url('/admin/print/bill/'.$record->getKey()), 'bill', $record),
            // the Sales / Purchase Fixing Hedge Voucher of the fixings this bill's hedge raised
            DocumentViewActions::hedgeVoucher('bill', (int) $record->getKey()),
            Action::make('edit')
                ->label('Edit')
                ->icon(Heroicon::OutlinedPencilSquare)
                ->color('warning')
                ->url(fn () => BillResource::getUrl('edit', ['record' => $this->getRecord()]))
                ->visible(fn () => LegacyAccess::allows('editbill') && ! VoidedDocument::rowVoided($this->getRecord()) && ! PostedDocument::rowPosted($this->getRecord()))
                ->disabled($locked)
                ->tooltip($locked ? $lockedTip.' - use Edit Wholesale' : null),
            Action::make('edit_wholesale')
                ->label('Edit Wholesale')
                ->icon(Heroicon::OutlinedPencilSquare)
                ->color('warning')
                ->url(fn () => BillResource::getUrl('edit-wholesale', ['record' => $this->getRecord()]))
                ->visible(fn () => LegacyAccess::allows('editbillwholesale') && ! VoidedDocument::rowVoided($this->getRecord()) && ! PostedDocument::rowPosted($this->getRecord())),
            VoidActions::void(LegacyDeleter::BILL, 'bill')->after(fn ($livewire) => $livewire->redirect(url()->previous()))
                ->disabled($locked)->tooltip($locked ? $lockedTip : null),
            Action::make(static::$wholesale ? 'view_retail' : 'view_wholesale')
                ->label(static::$wholesale ? 'View Retail' : 'View Wholesale')
                ->icon(Heroicon::OutlinedEye)
                ->color('info')
                ->url(fn () => static::$wholesale
                    ? BillResource::getUrl('view', ['record' => $this->getRecord()])
                    : BillResource::getUrl('view-wholesale', ['record' => $this->getRecord()])),
            Action::make('barcodes')
                ->label('Barcode Items')
                ->icon(Heroicon::OutlinedQrCode)
                ->color('gray')
                ->url(fn () => PrintBatch::getUrl(['type' => BillsTable::IN_TYPE, 'id' => $this->getRecord()->getKey()]), shouldOpenInNewTab: true),
            DocumentViewActions::attachments(3, $record->getKey()),
            $this->applySupplierCreditAction(),
            Action::make('log')
                ->label('Audit Log')
                ->icon(Heroicon::OutlinedClock)
                ->color('info')
                ->url(fn () => BillAuditResource::urlForDocument((int) $this->getRecord()->getKey()))
                ->visible(fn () => Legacy::role() === 1),
        ];
    }

    /**
     * QuickBooks "Apply credits" on an open bill: settle what it still owes from the supplier's
     * credit (App\Support\SupplierCredit::applyToBill()). Needs the edit permission, and the
     * closing-date password when the bill is in a closed period.
     */
    protected function applySupplierCreditAction(): Action
    {
        $aa = (int) cfg('amount_accuracy');
        // the credit the supplier has beyond what this bill already uses, and what the bill can still take
        $spare = fn (): float => max(0.0, SupplierCredit::available((int) $this->getRecord()->party, (int) $this->getRecord()->getKey()) - $this->settlement()['credit']);
        $room = fn (): float => min($this->settlement()['unpaid'], $spare());

        return Action::make('applySupplierCredit')
            ->label('Apply supplier credit')
            ->icon(Heroicon::OutlinedReceiptRefund)
            ->color('success')
            ->visible(fn () => LegacyAccess::allows('editbill') && $room() > 0)
            ->modalHeading(fn () => 'Apply supplier credit to Bill #'.$this->getRecord()->getKey())
            ->modalDescription(fn () => trim((string) fetchpartyname($this->getRecord()->party)).' has '.number_format($spare(), $aa).' '.fetchcurrencyabb($this->getRecord()->currency)
                .' of credit you can use; the bill still owes '.number_format($this->settlement()['unpaid'], $aa).'. No cash or bank moves.')
            ->schema([
                TextInput::make('amount')
                    ->label('Credit to apply')
                    ->numeric()
                    ->minValue(0)
                    ->step(1 / (10 ** $aa))
                    ->default(fn () => round($room(), $aa))
                    ->required(),
                ClosingDateFields::passwordField(),
            ])
            ->action(function (array $data, Action $action) {
                $record = $this->getRecord();
                if (! ClosingDateFields::authorize(ClosingDate::instance()->documentChecks('bill', $record->getKey()), $data['closing_password'] ?? null)) {
                    $action->halt();
                }

                try {
                    SupplierCredit::applyToBill((int) $record->getKey(), (float) $data['amount'], Legacy::userId());
                } catch (SupplierCreditException $e) {
                    Notification::make()->danger()->title(SupplierCreditException::TITLE)->body($e->getMessage())->send();
                    $action->halt();
                }

                $record->refresh();
                Notification::make()->success()->title('Supplier credit applied to Bill #'.$record->getKey())->send();
            });
    }

    // ---------------------------------------------------------------- data

    /**
     * The bill lines, like the legacy page's JavaScript prefill filled the table.
     *
     * @return array<int, array<string, string>>
     */
    public function lines(): array
    {
        $weight = (int) cfg('weight_accuracy');
        $currency = $this->getRecord()->currency;

        $lines = [];
        foreach (DB::table('tbl_bill_details')->where('bill_id', $this->getRecord()->getKey())->orderBy('id')->get() as $row) {
            $item = DB::table('tbl_item')->where('id', $row->item_id)->first();

            // legacy viewbillwholesale.php: how many pieces of this line can no longer be touched
            $locked = 0;
            if ((int) ($item->barcodeable ?? 0) === 1) {
                $locked = (int) DB::table('tbl_item_barcode')
                    ->where('in_type', BillsTable::IN_TYPE)
                    ->where('in_ref_details_id', $row->id)
                    ->where(fn ($q) => $q->where('layaway', 1)->orWhere('available', 1)->orWhere('soldtoshopify', 1))
                    ->count('id');
            }

            $lines[] = [
                'item' => (string) ($item->item_code ?? ''),
                'description' => (string) $row->description,
                'purity' => number_format((float) $row->purity, $weight),
                'quantity' => (string) (int) $row->quantity,
                'gweight' => number_format((float) $row->gweight, $weight).' g',
                'stone_weight' => number_format((float) $row->stone_weight, $weight).' g',
                'stone_value' => DocumentViewActions::money($row->stone_value, $currency),
                'pweight' => number_format((float) $row->pweight, $weight).' g',
                'unitmaking' => DocumentViewActions::money($row->unitmaking, $currency),
                'totalmaking' => DocumentViewActions::money($row->totalmaking, $currency),
                'subtotal' => DocumentViewActions::money($row->subtotal, $currency),
                'vat' => DocumentViewActions::money($row->vat, $currency),
                'total' => DocumentViewActions::money($row->total, $currency),
                'locked' => $locked === 0 ? '-' : $locked.' Pc(s)',
            ];
        }

        return $lines;
    }

    /**
     * The barcodes the bill created (legacy sub-details modal, type 11).
     *
     * @return array<int, array<string, string>>
     */
    public function pieces(): array
    {
        $weight = (int) cfg('weight_accuracy');

        $pieces = [];
        $barcodes = DB::table('tbl_item_barcode')
            ->where('in_type', BillsTable::IN_TYPE)
            ->where('in_ref_id', $this->getRecord()->getKey())
            ->orderBy('id')
            ->get();

        foreach ($barcodes as $b) {
            $available = (int) $b->available === 0 && (int) $b->layaway === 0 && (int) $b->soldtoshopify === 0;

            $pieces[] = [
                'barcode' => (string) $b->barcode,
                'item' => (string) fetchitemcode($b->item_id),
                'gweight' => number_format((float) $b->gweight, $weight).' g',
                'gweighttag' => number_format((float) $b->gweighttag, $weight).' g',
                'stone_weight' => number_format((float) $b->stone_weight, $weight).' g',
                'location' => (string) (fetchlocationcode($b->location) ?: '-'),
                'remarks' => (string) ($b->remarks ?: '-'),
                'status' => $available ? 'In stock' : 'Sold / Layaway / Shopify',
            ];
        }

        return $pieces;
    }

    /**
     * The payment rows (tbl_transaction_currency.billidpaid).
     *
     * @return array<int, array<string, string>>
     */
    public function payments(): array
    {
        $payments = [];
        foreach (DB::table('tbl_transaction_currency')->where('billidpaid', $this->getRecord()->getKey())->orderBy('id')->get() as $row) {
            $payments[] = [
                'method' => InvoiceForm::PAYMENT_METHODS[(int) $row->method] ?? '',
                'bank' => strip_tags(LegacyList::accountPath($row->bank_account, withCurrency: true)),
                'amount' => DocumentViewActions::money($row->amount, $row->currency),
            ];
        }

        return $payments;
    }

    /**
     * Amount, payments, supplier credit, still to pay and status (App\Support\SupplierCredit).
     *
     * @return array{amount: float, payments: float, credit: float, unpaid: float, status: string}
     */
    public function settlement(): array
    {
        return SupplierCredit::summary($this->getRecord());
    }

    /** Whether the bill carries stones (App\Support\Stones): only then do its stone columns show. */
    public function hasStones(): bool
    {
        return BillStones::shown($this->getRecord()->getAttributes(), DB::table('tbl_bill_details')->where('bill_id', $this->getRecord()->getKey())->get(['stone_weight']));
    }

    public function totalPayment(): float
    {
        return (float) DB::table('tbl_transaction_currency')->where('billidpaid', $this->getRecord()->getKey())->sum('amount');
    }

    // ---------------------------------------------------------------- infolist

    /** @return array<int, TableColumn> */
    protected function lineTableColumns(): array
    {
        $columns = [
            TableColumn::make('Item'),
            TableColumn::make('Description'),
            TableColumn::make('Purity')->alignment(Alignment::End),
            TableColumn::make('Quantity')->alignment(Alignment::End),
            TableColumn::make('Gross Weight')->alignment(Alignment::End),
        ];

        if ($this->hasStones()) {
            $columns[] = TableColumn::make('Stone Wt')->alignment(Alignment::End);
            $columns[] = TableColumn::make('Stone Value')->alignment(Alignment::End);
        }

        $columns[] = TableColumn::make('Pure Weight')->alignment(Alignment::End);

        if (static::$wholesale) {
            $columns[] = TableColumn::make('Unit Making')->alignment(Alignment::End);
        }

        $columns[] = TableColumn::make('Subtotal Making')->alignment(Alignment::End);
        $columns[] = TableColumn::make('Subtotal')->alignment(Alignment::End);
        $columns[] = TableColumn::make('VAT')->alignment(Alignment::End);
        $columns[] = TableColumn::make('Total')->alignment(Alignment::End);

        if (static::$wholesale) {
            $columns[] = TableColumn::make('Locked')->alignment(Alignment::End);
        }

        return $columns;
    }

    /** @return array<int, TextEntry> */
    protected function lineEntries(): array
    {
        $entries = [
            TextEntry::make('item')->hiddenLabel(),
            TextEntry::make('description')->hiddenLabel(),
            TextEntry::make('purity')->hiddenLabel()->alignEnd(),
            TextEntry::make('quantity')->hiddenLabel()->alignEnd(),
            TextEntry::make('gweight')->hiddenLabel()->alignEnd(),
        ];

        if ($this->hasStones()) {
            $entries[] = TextEntry::make('stone_weight')->hiddenLabel()->alignEnd();
            $entries[] = TextEntry::make('stone_value')->hiddenLabel()->alignEnd();
        }

        $entries[] = TextEntry::make('pweight')->hiddenLabel()->alignEnd();

        if (static::$wholesale) {
            $entries[] = TextEntry::make('unitmaking')->hiddenLabel()->alignEnd();
        }

        $entries[] = TextEntry::make('totalmaking')->hiddenLabel()->alignEnd();
        $entries[] = TextEntry::make('subtotal')->hiddenLabel()->alignEnd();
        $entries[] = TextEntry::make('vat')->hiddenLabel()->alignEnd();
        $entries[] = TextEntry::make('total')->hiddenLabel()->alignEnd();

        if (static::$wholesale) {
            $entries[] = TextEntry::make('locked')->hiddenLabel()->alignEnd();
        }

        return $entries;
    }

    public function infolist(Schema $schema): Schema
    {
        $weight = (int) cfg('weight_accuracy');
        $rate = (int) cfg('exchange_rate_accuracy');

        $totals = [
            TextEntry::make('totalquantity')->label('Total Quantity')
                ->formatStateUsing(fn ($state) => (int) $state.' Pc(s)'),
            TextEntry::make('totalgweight')->label('Total Gross Weight')
                ->formatStateUsing(fn ($state) => number_format((float) $state, $weight).' g'),
            TextEntry::make('totalpweight')->label('Total Pure Weight')
                ->formatStateUsing(fn ($state) => number_format((float) $state, $weight).' g'),
        ];

        if ($this->hasStones()) {
            // stones (App\Support\Stones): inside the gross weight, their value apart from the metal and the making
            $totals[] = TextEntry::make('totalstoneweight')->label('Total Stone Weight')
                ->formatStateUsing(fn ($state) => number_format((float) $state, $weight).' g');
            $totals[] = TextEntry::make('totalstonevalue')->label('Total Stone Value')
                ->state(fn (Bill $record) => DocumentViewActions::money($record->totalstonevalue, $record->currency));
        }

        if (static::$wholesale) {
            $totals[] = TextEntry::make('subtotalmaking')->label('Subtotal Making')
                ->state(fn (Bill $record) => DocumentViewActions::money($record->subtotalmaking, $record->currency));
        }

        $totals[] = TextEntry::make('totalmaking')->label('Total Making')
            ->state(fn (Bill $record) => DocumentViewActions::money($record->totalmaking, $record->currency));
        $totals[] = TextEntry::make('subtotal')->label('Subtotal')
            ->state(fn (Bill $record) => DocumentViewActions::money($record->subtotal, $record->currency));
        $totals[] = TextEntry::make('vat')->label('VAT')
            ->state(fn (Bill $record) => DocumentViewActions::money($record->vat, $record->currency));
        $totals[] = TextEntry::make('roundoff')->label('Rounding')
            ->state(fn (Bill $record) => DocumentViewActions::money($record->roundoff, $record->currency));
        $totals[] = TextEntry::make('total')->label('Total')->weight('bold')->size('lg')
            ->state(fn (Bill $record) => DocumentViewActions::money($record->total, $record->currency));

        return $schema
            ->columns(1)
            ->components([
                VoidActions::callout('bill', $this->getRecord()), // FTA plan R1.6
                Section::make('Bill')
                    ->columns(['md' => 2, 'xl' => 4])
                    ->components([
                        TextEntry::make('id')->label('Bill #')->weight('bold'),
                        TextEntry::make('billrefnumber')->label('Bill Ref')->placeholder('-'),
                        // App\Support\DocumentMetal: the bill's one metal, "Mixed" for an old bill of several
                        TextEntry::make('metal_type_id')->label('Metal')->badge()->color('gray')
                            ->state(fn (Bill $record) => DocumentMetal::label($record->metal_type_id)),
                        TextEntry::make('billtype')->label('Type')->badge()
                            ->formatStateUsing(fn ($state) => (int) $state === 2 ? 'Fix' : 'Unfix')
                            ->color(fn ($state) => (int) $state === 2 ? 'success' : 'danger'),
                        TextEntry::make('billhedgetype')->label('Hedge')->badge()
                            ->formatStateUsing(fn ($state) => (int) $state === 1 ? 'Hedge' : 'W/O Hedge')
                            ->color(fn ($state) => (int) $state === 1 ? 'info' : 'gray'),
                        TextEntry::make('billtax')->label('Taxation')->badge()
                            ->formatStateUsing(fn ($state) => (int) $state === 2 ? 'Tax-Free' : 'Tax')
                            ->color(fn ($state) => (int) $state === 2 ? 'gray' : 'success'),
                        TextEntry::make('purchaser')->label('Purchaser')->weight('bold')
                            ->state(fn (Bill $record) => fetchusername($record->purchaser)),
                        TextEntry::make('date')->label('Date')
                            ->formatStateUsing(fn ($state) => DocumentViewActions::date($state)),
                        TextEntry::make('party')->label('Party')->weight('bold')->columnSpan(2)
                            ->state(fn (Bill $record) => fetchpartyname($record->party)),
                        TextEntry::make('currency')->label('Currency')
                            ->state(fn (Bill $record) => fetchcurrencyabb($record->currency)),
                        TextEntry::make('exchangerate')->label('Exchange Rate')
                            ->formatStateUsing(fn ($state) => number_format((float) $state, $rate)),
                        // a bill of a metal other than Gold shows its own metal rate instead of the gold rates (App\Support\BillMetalRate)
                        TextEntry::make('metal_rate')->label(fn (Bill $record) => BillMetalRate::label($record->metal_type_id))
                            ->visible(fn (Bill $record) => BillMetalRate::applies($record->metal_type_id))
                            ->state(fn (Bill $record) => number_format((float) BillMetalRate::of($record), $rate).' '.BillMetalRate::currency().'/g'),
                        TextEntry::make('metalozrate')->label('Rate (Ounce)')
                            ->hidden(fn (Bill $record) => BillMetalRate::applies($record->metal_type_id))
                            ->formatStateUsing(fn ($state) => number_format((float) $state, $rate).' $'),
                        TextEntry::make('metalgrate')->label('Rate (g)')
                            ->hidden(fn (Bill $record) => BillMetalRate::applies($record->metal_type_id))
                            ->formatStateUsing(fn ($state) => number_format((float) $state, $rate).' AED'),
                        TextEntry::make('metalexchangerate')->label('Exchange Rate ($/AED)')
                            ->hidden(fn (Bill $record) => BillMetalRate::applies($record->metal_type_id))
                            ->formatStateUsing(fn ($state) => number_format((float) $state, $rate)),
                        TextEntry::make('barcoding')->label('Barcoding Status')->badge()
                            ->state(fn (Bill $record) => str_contains(checkbarcodingstatusbyinid(BillsTable::IN_TYPE, $record->getKey()), 'In-complete') ? 'In-complete' : 'Complete')
                            ->color(fn ($state) => $state === 'Complete' ? 'success' : 'danger'),
                    ]),

                Section::make('Items')
                    ->components([
                        RepeatableEntry::make('lines')
                            ->hiddenLabel()
                            ->state(fn () => $this->lines())
                            ->placeholder('No items.')
                            ->table($this->lineTableColumns())
                            ->schema($this->lineEntries()),
                    ]),

                // the lines bought at another purity than the item's standard one, only when there is one
                PurityDifferenceSection::make('bill'),

                Section::make('Totals')
                    ->columns(['md' => 3, 'xl' => 4])
                    ->components($totals),

                Section::make('Pieces')
                    ->description('The barcodes this bill created (legacy sub-details modal).')
                    ->collapsed()
                    ->components([
                        RepeatableEntry::make('piece_rows')
                            ->hiddenLabel()
                            ->state(fn () => $this->pieces())
                            ->placeholder('No barcode(s).')
                            ->table([
                                TableColumn::make('Barcode'),
                                TableColumn::make('Item'),
                                TableColumn::make('Gross Weight')->alignment(Alignment::End),
                                TableColumn::make('Tag Weight')->alignment(Alignment::End),
                                ...($this->hasStones() ? [TableColumn::make('Stone Wt')->alignment(Alignment::End)] : []),
                                TableColumn::make('Location'),
                                TableColumn::make('Remarks'),
                                TableColumn::make('Status'),
                            ])
                            ->schema([
                                TextEntry::make('barcode')->hiddenLabel(),
                                TextEntry::make('item')->hiddenLabel(),
                                TextEntry::make('gweight')->hiddenLabel()->alignEnd(),
                                TextEntry::make('gweighttag')->hiddenLabel()->alignEnd(),
                                ...($this->hasStones() ? [TextEntry::make('stone_weight')->hiddenLabel()->alignEnd()] : []),
                                TextEntry::make('location')->hiddenLabel(),
                                TextEntry::make('remarks')->hiddenLabel(),
                                TextEntry::make('status')->hiddenLabel(),
                            ]),
                    ]),

                Section::make('Payment')
                    ->columns(['md' => 3])
                    ->components([
                        RepeatableEntry::make('payment_rows')
                            ->hiddenLabel()
                            ->state(fn () => $this->payments())
                            ->placeholder('No payment(s).')
                            ->table([
                                TableColumn::make('Method'),
                                TableColumn::make('Bank'),
                                TableColumn::make('Amount')->alignment(Alignment::End),
                            ])
                            ->schema([
                                TextEntry::make('method')->hiddenLabel(),
                                TextEntry::make('bank')->hiddenLabel(),
                                TextEntry::make('amount')->hiddenLabel()->alignEnd(),
                            ]),

                        TextEntry::make('total_payment')->label('Total Payment')->weight('bold')
                            ->state(fn () => DocumentViewActions::money($this->totalPayment(), 1)),

                        // App\Support\SupplierCredit: the part settled from the supplier's credit (no cash or bank)
                        TextEntry::make('supplier_credit')->label('Paid by supplier credit')->weight('bold')
                            ->state(fn (Bill $record) => DocumentViewActions::money($this->settlement()['credit'], $record->currency)),
                        TextEntry::make('still_to_pay')->label('Still to pay')
                            ->state(fn (Bill $record) => DocumentViewActions::money($this->settlement()['unpaid'], $record->currency)),
                        TextEntry::make('payment_status')->label('Status')->badge()
                            ->state(fn () => $this->settlement()['status'])
                            ->color(fn ($state) => str_starts_with((string) $state, 'Paid') ? 'success' : ($state === 'Unpaid' ? 'danger' : 'warning')),
                    ]),

                Section::make('Record')
                    ->columns(['md' => 2, 'xl' => 4])
                    ->collapsed()
                    ->components([
                        TextEntry::make('creator')->label('Creator')
                            ->state(fn (Bill $record) => fetchusername($record->creator)),
                        TextEntry::make('branch')->label('Branch')
                            ->state(fn (Bill $record) => fetchbranchname($record->branch)),
                        TextEntry::make('created_at')->label('Created')
                            ->state(fn (Bill $record) => LegacyList::fmtDate($record->created_at, 'd/M/Y h:i A') ?: '-'),
                        TextEntry::make('edited_at')->label('Edited')
                            ->state(fn (Bill $record) => LegacyList::fmtDate($record->edited_at, 'd/M/Y h:i A') ?: '-'),
                    ]),
            ]);
    }
}

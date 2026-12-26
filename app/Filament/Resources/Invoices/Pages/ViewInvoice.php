<?php

namespace App\Filament\Resources\Invoices\Pages;

use App\Filament\Resources\InvoiceAudits\InvoiceAuditResource;
use App\Filament\Resources\Invoices\InvoiceResource;
use App\Filament\Resources\Invoices\Schemas\InvoiceForm;
use App\Filament\Resources\Support\DocumentViewActions;
use App\Filament\Resources\Support\LegacyList;
use App\Filament\Support\ClosingDateFields;
use App\Filament\Support\EInvoiceActions;
use App\Filament\Support\VoidActions;
use App\Models\Invoice;
use App\Services\Deletion\LegacyDeleter;
use App\Support\ClosingDate;
use App\Support\DebitNote;
use App\Support\DocumentMetal;
use App\Support\InvoiceMetalRate;
use App\Support\Legacy;
use App\Support\LegacyAccess;
use App\Support\PostedDocument;
use App\Support\ReturnNote;
use App\Support\TaxInvoice;
use App\Support\VoidedDocument;
use Filament\Actions\Action;
use Filament\Actions\EditAction;
use Filament\Forms\Components\DatePicker;
use Filament\Forms\Components\Repeater;
use Filament\Forms\Components\Textarea;
use Filament\Forms\Components\TextInput;
use Filament\Forms\Components\Toggle;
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
 * Read-only "View Invoice" (legacy viewinvoice.php, ViewinvoiceController) — the edit form of
 * editinvoice.php with every input disabled.
 *
 * Header of the legacy card: type (Unfix/Fix), hedge type, taxation, salesman, branch, invoice
 * number / ref, rate (ounce), date, party, currency and exchange rate; then the line items, the
 * totals block (quantity, gross / pure weight, subtotal, VAT, rounding, total), the payment rows
 * with "Apply Credit" and "Total Payment", and the memo.
 *
 * The memo is the one editable field the legacy UI offered for a posted invoice — invoice.php
 * (the print page) wrote it through ajax/ajaxupdateinvoicememo.php. The "Memo" header action does
 * exactly the same: update tbl_invoice.memo and record the "Edited" invoice-audit event with the
 * captureInvoiceState() before/after snapshots.
 */
class ViewInvoice extends ViewRecord
{
    protected static string $resource = InvoiceResource::class;

    public static function canAccess(array $parameters = []): bool
    {
        return LegacyAccess::allows(['viewinvoice', 'viewinvoices']);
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
        return 'View Invoice #'.$this->getRecord()->getKey();
    }

    public function getSubheading(): string|Htmlable|null
    {
        // e-invoicing register (B2): the branch and the Draft / Due in N days / OVERDUE / Posted badge
        return EInvoiceActions::subheading('invoice', $this->getRecord());
    }

    protected function getHeaderActions(): array
    {
        $record = $this->getRecord();
        $taxFree = (int) $record->invoicetax === 2;
        $isDebitNote = DebitNote::isDebitNote((object) $record->getAttributes());
        $voided = VoidedDocument::rowVoided($record); // FTA plan R1.6
        $posted = PostedDocument::rowPosted($record); // e-invoicing register: posted is final (a debit note on it stays allowed)

        return [
            EInvoiceActions::viewPageAction('invoice'), // e-invoicing register (B2): Post a draft (einvoice_post)
            // FTA plan F8: a debit note prints as a Tax Debit Note and is never edited
            $isDebitNote
                ? DocumentViewActions::print(route('admin.print.tax-debit-note', $record->getKey()))
                : DocumentViewActions::print(url('/admin/print/invoice/'.$record->getKey()))
                    ->disabled($taxFree)
                    ->tooltip($taxFree ? 'Tax-free invoices cannot be printed' : null),
            // the same invoice in the full FTA tax-invoice format (?format=fta); a debit note has its own print
            DocumentViewActions::ftaPrint(url('/admin/print/invoice/'.$record->getKey()), 'invoice')
                ->visible(! $isDebitNote)
                ->disabled($taxFree)
                ->tooltip($taxFree ? 'Tax-free invoices cannot be printed' : TaxInvoice::FTA_PRINT_TOOLTIP),
            // the RCM (reverse charge) sheet, its hedging as page 2 (?format=rcm)
            DocumentViewActions::rcmPrint(url('/admin/print/invoice/'.$record->getKey()), 'invoice', $record),
            // the Sales / Purchase Fixing Hedge Voucher of the fixings this invoice's hedge raised
            DocumentViewActions::hedgeVoucher('invoice', (int) $record->getKey()),
            EditAction::make()->color('warning')->visible(! $isDebitNote && ! $voided && ! $posted),
            VoidActions::void(LegacyDeleter::INVOICE, $isDebitNote ? 'debit note' : 'invoice')->after(fn ($livewire) => $livewire->redirect(url()->previous())),
            $this->debitNoteAction()->visible(! $isDebitNote && ! $voided),
            $this->memoAction()->visible(! $posted),
            DocumentViewActions::attachments(7, $record->getKey()),
            Action::make('log')
                ->label('Audit Log')
                ->icon(Heroicon::OutlinedClock)
                ->color('info')
                ->url(fn () => InvoiceAuditResource::urlForInvoice((int) $this->getRecord()->getKey()))
                // the legacy page showed the "Audit Log" button to role 1 only
                ->visible(fn () => Legacy::role() === 1),
        ];
    }

    /**
     * FTA plan F8: issue a tax debit note on this invoice (App\Support\DebitNote) — an extra charge, its
     * own number, printed as a Tax Debit Note. The classic /debitnote?invoice= does the same.
     */
    protected function debitNoteAction(): Action
    {
        $taxable = (int) $this->getRecord()->invoicetax === 1;

        return Action::make('debitNote')
            ->label('Debit note')
            ->icon(Heroicon::OutlinedDocumentPlus)
            ->color('gray')
            ->authorize(fn () => LegacyAccess::allows('createinvoice'))
            ->modalHeading('Debit note on invoice '.ReturnNote::invoiceNumber((object) $this->getRecord()->getAttributes()))
            ->modalDescription('An extra charge on this invoice (a price agreed later, a charge left off). It takes the invoice\'s customer, currency and branch, prints as a Tax Debit Note and counts as a sale of its own date.'
                .($taxable ? '' : ' The invoice is tax-free, so it carries no VAT.'))
            ->schema([
                DatePicker::make('date')->label('Date')->native(false)->displayFormat('d/m/Y')->default(date('Y-m-d'))->required(),
                TextInput::make('reason')->label('Reason')->required()->maxLength(255),
                Repeater::make('lines')->label('Charges')
                    ->schema([
                        TextInput::make('description')->label('Charge')->required()->maxLength(255)->columnSpan(3),
                        TextInput::make('amount')->label('Amount (before VAT)')->numeric()->minValue(0.01)->required(),
                        Toggle::make('taxable')->label('VAT')->default($taxable)->disabled(! $taxable)->inline(false),
                    ])
                    ->columns(5)->defaultItems(1)->minItems(1)->maxItems(DebitNote::MAX_LINES),
                ClosingDateFields::passwordField(),
            ])
            ->action(function (array $data, Action $action): void {
                $invoice = DB::table('tbl_invoice')->where('id', $this->getRecord()->getKey())->first();
                $data['lines'] = array_values($data['lines'] ?? []);
                if (($error = DebitNote::error($invoice, $data)) !== null) {
                    Notification::make()->danger()->title('Not issued')->body($error)->send();
                    $action->halt();
                }
                if (! ClosingDateFields::authorize(ClosingDate::at($data['date'], (int) $invoice->branch), $data['closing_password'] ?? null)) {
                    $action->halt();
                }
                try {
                    $id = DebitNote::create((int) $invoice->id, $data, (int) Legacy::userId());
                } catch (\RuntimeException $e) {
                    Notification::make()->danger()->title('Not issued')->body($e->getMessage())->send();
                    $action->halt();
                }
                Notification::make()->success()->title('Debit note '.DebitNote::number((object) ['id' => $id]).' issued')
                    ->actions([Action::make('print')->label('Print')->url(route('admin.print.tax-debit-note', $id), shouldOpenInNewTab: true)])
                    ->persistent()->send();
            });
    }

    /** ajax/ajaxupdateinvoicememo.php: update the memo and record the "Edited" audit event. */
    protected function memoAction(): Action
    {
        return Action::make('memo')
            ->label('Memo')
            ->icon(Heroicon::OutlinedPencilSquare)
            ->color('gray')
            ->modalHeading('Memo')
            ->modalSubmitActionLabel('Save memo')
            ->fillForm(fn () => ['memo' => (string) ($this->getRecord()->memo ?? '')])
            ->schema([
                Textarea::make('memo')
                    ->label('Memo')
                    ->hint('Printed on the invoice')
                    ->rows(3)
                    ->maxLength(1000),
            ])
            ->action(function (array $data, Action $action) {
                $id = (int) $this->getRecord()->getKey();
                // e-invoicing register: the memo of a posted invoice is part of it — final
                if (($error = PostedDocument::editError(PostedDocument::INVOICE, $id)) !== null) {
                    Notification::make()->danger()->title('Not allowed')->body($error)->send();
                    $action->halt();
                }

                $before = captureInvoiceState($id);
                DB::table('tbl_invoice')->where('id', $id)->update(['memo' => (string) ($data['memo'] ?? '')]);
                recordInvoiceAudit($id, 'Edited', Legacy::userId(), $before);

                $this->getRecord()->refresh();

                Notification::make()->success()->title('Memo saved')->send();
            });
    }

    // ---------------------------------------------------------------- data

    /**
     * The invoice lines, exactly like the legacy page's JavaScript prefill filled the table.
     *
     * @return array<int, array<string, string>>
     */
    public function lines(): array
    {
        $weight = (int) cfg('weight_accuracy');
        $amount = (int) cfg('amount_accuracy');
        $currency = $this->getRecord()->currency;

        $lines = [];
        foreach (DB::table('tbl_invoice_details')->where('invoice_id', $this->getRecord()->getKey())->orderBy('id')->get() as $row) {
            $lines[] = [
                'item' => self::itemLabel($row->item_id, $row->item_details_id),
                'description' => (string) $row->description,
                'purity' => number_format((float) $row->purity, $weight),
                'quantity' => (string) (int) $row->quantity,
                'gweight' => number_format((float) $row->gweight, $weight).' g',
                'stone_weight' => number_format((float) ($row->stone_weight ?? 0), $weight).' g',
                'stone_value' => DocumentViewActions::money($row->stone_value ?? 0, $currency),
                'pweight' => number_format((float) $row->pweight, $weight).' g',
                'totalmaking' => DocumentViewActions::money($row->totalmaking, $currency),
                'subtotal' => DocumentViewActions::money($row->subtotal, $currency),
                'vat' => DocumentViewActions::money($row->vat, $currency),
                'total' => DocumentViewActions::money($row->total, $currency),
            ];
        }

        return $lines;
    }

    /** Whether the invoice carries stones (App\Support\Stones): only then the view shows their columns and totals. */
    public function hasStones(): bool
    {
        return (float) $this->getRecord()->totalstoneweight > 0
            || DB::table('tbl_invoice_details')->where('invoice_id', $this->getRecord()->getKey())->where('stone_weight', '>', 0)->exists();
    }

    /**
     * The label the legacy item <select> showed: the barcode of the piece for a barcodeable item,
     * "*item code*" for a non-barcode item (getavailableitemseditinvoice()).
     */
    public static function itemLabel(int|string|null $itemId, int|string|null $itemDetailsId): string
    {
        $item = DB::table('tbl_item')->where('id', (int) $itemId)->first();

        if ((int) ($item->barcodeable ?? 0) === 1) {
            $barcode = DB::table('tbl_item_barcode')->where('id', (int) $itemDetailsId)->value('barcode');

            if (filled($barcode)) {
                return (string) $barcode;
            }
        }

        return '*'.($item->item_code ?? '').'*';
    }

    /**
     * The payment rows (tbl_transaction_currency.invoiceidpaid) and their total.
     *
     * @return array<int, array<string, string>>
     */
    public function payments(): array
    {
        $payments = [];
        foreach (DB::table('tbl_transaction_currency')->where('invoiceidpaid', $this->getRecord()->getKey())->orderBy('id')->get() as $row) {
            $payments[] = [
                'method' => InvoiceForm::PAYMENT_METHODS[(int) $row->method] ?? '',
                'bank' => strip_tags(LegacyList::accountPath($row->bank_account, withCurrency: true)),
                'amount' => DocumentViewActions::money($row->amount, $row->currency),
            ];
        }

        return $payments;
    }

    public function totalPayment(): float
    {
        return (float) DB::table('tbl_transaction_currency')->where('invoiceidpaid', $this->getRecord()->getKey())->sum('amount');
    }

    // ---------------------------------------------------------------- infolist

    public function infolist(Schema $schema): Schema
    {
        $weight = (int) cfg('weight_accuracy');
        $rate = (int) cfg('exchange_rate_accuracy');
        $stones = $this->hasStones();

        // the line table: Stone Wt / Stone Value after the gross weight, only on an invoice with stones
        $columns = [
            TableColumn::make('Item'),
            TableColumn::make('Description'),
            TableColumn::make('Purity')->alignment(Alignment::End),
            TableColumn::make('Quantity')->alignment(Alignment::End),
            TableColumn::make('Gross Weight')->alignment(Alignment::End),
            ...($stones ? [TableColumn::make('Stone Wt')->alignment(Alignment::End), TableColumn::make('Stone Value')->alignment(Alignment::End)] : []),
            TableColumn::make('Pure Weight')->alignment(Alignment::End),
            TableColumn::make('Subtotal Making')->alignment(Alignment::End),
            TableColumn::make('Subtotal')->alignment(Alignment::End),
            TableColumn::make('VAT')->alignment(Alignment::End),
            TableColumn::make('Total')->alignment(Alignment::End),
        ];
        $cells = [
            TextEntry::make('item')->hiddenLabel(),
            TextEntry::make('description')->hiddenLabel(),
            TextEntry::make('purity')->hiddenLabel()->alignEnd(),
            TextEntry::make('quantity')->hiddenLabel()->alignEnd(),
            TextEntry::make('gweight')->hiddenLabel()->alignEnd(),
            ...($stones ? [TextEntry::make('stone_weight')->hiddenLabel()->alignEnd(), TextEntry::make('stone_value')->hiddenLabel()->alignEnd()] : []),
            TextEntry::make('pweight')->hiddenLabel()->alignEnd(),
            TextEntry::make('totalmaking')->hiddenLabel()->alignEnd(),
            TextEntry::make('subtotal')->hiddenLabel()->alignEnd(),
            TextEntry::make('vat')->hiddenLabel()->alignEnd(),
            TextEntry::make('total')->hiddenLabel()->alignEnd(),
        ];

        return $schema
            ->columns(1)
            ->components([
                VoidActions::callout('invoice', $this->getRecord()), // FTA plan R1.6
                Section::make('Invoice')
                    ->columns(['md' => 2, 'xl' => 4])
                    ->components([
                        TextEntry::make('id')->label('Invoice #')->weight('bold'),
                        TextEntry::make('invoicerefnumber')->label('Invoice Ref')->placeholder('-'),
                        // App\Support\DocumentMetal: the invoice's one metal, "Mixed" for an old invoice of several
                        TextEntry::make('metal_type_id')->label('Metal')->badge()->color('gray')
                            ->state(fn (Invoice $record) => DocumentMetal::label($record->metal_type_id)),
                        TextEntry::make('invoicetype')->label('Type')->badge()
                            ->formatStateUsing(fn ($state) => (int) $state === 2 ? 'Fix' : 'Unfix')
                            ->color(fn ($state) => (int) $state === 2 ? 'success' : 'danger'),
                        TextEntry::make('invoicehedgetype')->label('Hedge')->badge()
                            ->formatStateUsing(fn ($state) => (int) $state === 1 ? 'Hedge' : 'W/O Hedge')
                            ->color(fn ($state) => (int) $state === 1 ? 'info' : 'gray'),
                        TextEntry::make('invoicetax')->label('Taxation')->badge()
                            ->formatStateUsing(fn ($state) => (int) $state === 2 ? 'Tax-Free' : 'Tax')
                            ->color(fn ($state) => (int) $state === 2 ? 'gray' : 'success'),
                        TextEntry::make('invoiceterm')->label('Term')
                            ->formatStateUsing(fn ($state) => InvoiceForm::RETAIL_TERMS[(int) $state] ?? '-'),
                        TextEntry::make('salesman')->label('Salesman')->weight('bold')
                            ->state(fn (Invoice $record) => fetchsalesmanname($record->salesman)),
                        TextEntry::make('date')->label('Date')
                            ->formatStateUsing(fn ($state) => DocumentViewActions::date($state)),
                        TextEntry::make('party')->label('Party')->weight('bold')->columnSpan(2)
                            ->state(fn (Invoice $record) => fetchpartyname($record->party)),
                        TextEntry::make('currency')->label('Currency')
                            ->state(fn (Invoice $record) => fetchcurrencyabb($record->currency)),
                        TextEntry::make('exchangerate')->label('Exchange Rate')
                            ->formatStateUsing(fn ($state) => number_format((float) $state, $rate)),
                        // an invoice of a metal other than Gold shows its own metal rate instead of the gold rates (App\Support\InvoiceMetalRate)
                        TextEntry::make('metal_rate')->label(fn (Invoice $record) => InvoiceMetalRate::label($record->metal_type_id))
                            ->visible(fn (Invoice $record) => InvoiceMetalRate::applies($record->metal_type_id))
                            ->state(fn (Invoice $record) => number_format((float) InvoiceMetalRate::of($record), $rate).' '.InvoiceMetalRate::currency().'/g'),
                        TextEntry::make('metalozrate')->label('Rate (Ounce)')
                            ->hidden(fn (Invoice $record) => InvoiceMetalRate::applies($record->metal_type_id))
                            ->formatStateUsing(fn ($state) => number_format((float) $state, $rate).' $'),
                        TextEntry::make('metalgrate')->label('Rate (g)')
                            ->hidden(fn (Invoice $record) => InvoiceMetalRate::applies($record->metal_type_id))
                            ->formatStateUsing(fn ($state) => number_format((float) $state, $rate).' AED'),
                        TextEntry::make('metalexchangerate')->label('Exchange Rate ($/AED)')
                            ->hidden(fn (Invoice $record) => InvoiceMetalRate::applies($record->metal_type_id))
                            ->formatStateUsing(fn ($state) => number_format((float) $state, $rate)),
                    ]),

                Section::make('Items')
                    ->components([
                        RepeatableEntry::make('lines')
                            ->hiddenLabel()
                            ->state(fn () => $this->lines())
                            ->placeholder('No items.')
                            ->table($columns)
                            ->schema($cells),
                    ]),

                Section::make('Totals')
                    ->columns(['md' => 3, 'xl' => 4])
                    ->components([
                        TextEntry::make('totalquantity')->label('Total Quantity')
                            ->formatStateUsing(fn ($state) => (int) $state.' Pc(s)'),
                        TextEntry::make('totalgweight')->label('Total Gross Weight')
                            ->formatStateUsing(fn ($state) => number_format((float) $state, $weight).' g'),
                        TextEntry::make('totalpweight')->label('Total Pure Weight')
                            ->formatStateUsing(fn ($state) => number_format((float) $state, $weight).' g'),
                        TextEntry::make('totalstoneweight')->label('Total Stone Weight')->visible($stones)
                            ->formatStateUsing(fn ($state) => number_format((float) $state, $weight).' g'),
                        TextEntry::make('totalstonevalue')->label('Total Stone Value')->visible($stones)
                            ->state(fn (Invoice $record) => DocumentViewActions::money($record->totalstonevalue, $record->currency)),
                        TextEntry::make('totalmaking')->label('Total Making')
                            ->state(fn (Invoice $record) => DocumentViewActions::money($record->totalmaking, $record->currency)),
                        TextEntry::make('subtotal')->label('Subtotal')
                            ->state(fn (Invoice $record) => DocumentViewActions::money($record->subtotal, $record->currency)),
                        TextEntry::make('vat')->label('VAT')
                            ->state(fn (Invoice $record) => DocumentViewActions::money($record->vat, $record->currency)),
                        TextEntry::make('roundoff')->label('Rounding')
                            ->state(fn (Invoice $record) => DocumentViewActions::money($record->roundoff, $record->currency)),
                        TextEntry::make('total')->label('Total')->weight('bold')->size('lg')
                            ->state(fn (Invoice $record) => DocumentViewActions::money($record->total, $record->currency)),
                    ]),

                Section::make('Payment')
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

                        TextEntry::make('credit')->label('Apply Credit')
                            ->state(fn (Invoice $record) => DocumentViewActions::money($record->credit, 1)),
                        TextEntry::make('total_payment')->label('Total Payment')->weight('bold')
                            ->state(fn () => DocumentViewActions::money($this->totalPayment(), 1)),
                        TextEntry::make('paid')->label('Paid')->badge()
                            ->formatStateUsing(fn ($state) => (int) $state === 1 ? 'Paid' : 'Unpaid')
                            ->color(fn ($state) => (int) $state === 1 ? 'success' : 'warning'),
                    ])
                    ->columns(['md' => 3]),

                Section::make('Memo')
                    ->components([
                        TextEntry::make('memo')->hiddenLabel()->placeholder('-'),
                    ]),

                Section::make('Record')
                    ->columns(['md' => 2, 'xl' => 4])
                    ->collapsed()
                    ->components([
                        TextEntry::make('creator')->label('Creator')
                            ->state(fn (Invoice $record) => fetchusername($record->creator)),
                        TextEntry::make('branch')->label('Branch')
                            ->state(fn (Invoice $record) => fetchbranchname($record->branch)),
                        TextEntry::make('created_at')->label('Created')
                            ->state(fn (Invoice $record) => LegacyList::fmtDate($record->created_at, 'd/M/Y h:i A') ?: '-'),
                        TextEntry::make('edited_at')->label('Edited')
                            ->state(fn (Invoice $record) => LegacyList::fmtDate($record->edited_at, 'd/M/Y h:i A') ?: '-'),
                    ]),
            ]);
    }
}

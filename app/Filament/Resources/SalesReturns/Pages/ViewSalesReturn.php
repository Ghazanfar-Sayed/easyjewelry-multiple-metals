<?php

namespace App\Filament\Resources\SalesReturns\Pages;

use App\Filament\Resources\SalesReturnAudits\SalesReturnAuditResource;
use App\Filament\Resources\SalesReturns\SalesReturnResource;
use App\Filament\Resources\SalesReturns\Schemas\SalesReturnForm;
use App\Filament\Resources\SalesReturns\Tables\SalesReturnsTable;
use App\Filament\Resources\Support\DocumentViewActions;
use App\Filament\Resources\Support\LegacyList;
use App\Filament\Support\EInvoiceActions;
use App\Filament\Support\VoidActions;
use App\Models\SalesReturn;
use App\Services\Deletion\LegacyDeleter;
use App\Support\DocumentMetal;
use App\Support\Legacy;
use App\Support\LegacyAccess;
use App\Support\PostedDocument;
use App\Support\SalesReturnMetalRate;
use App\Support\ReturnNote;
use App\Support\VoidedDocument;
use Filament\Actions\Action;
use Filament\Actions\EditAction;
use Filament\Infolists\Components\RepeatableEntry;
use Filament\Infolists\Components\RepeatableEntry\TableColumn;
use Filament\Infolists\Components\TextEntry;
use Filament\Resources\Pages\ViewRecord;
use Filament\Schemas\Components\Section;
use Filament\Schemas\Schema;
use Filament\Support\Enums\Alignment;
use Filament\Support\Icons\Heroicon;
use Illuminate\Contracts\Support\Htmlable;
use Illuminate\Support\Facades\DB;

/**
 * Read-only "View Sales Return" (legacy viewsalesreturn.php, ViewsalesreturnController) — the
 * edit form of editsalesreturn.php with every input disabled.
 *
 * Header of the legacy card: sales return number / ref, type (Unfix/Fix), rate (ounce), rate (g),
 * exchange rate ($/AED), date, party, currency and exchange rate; then the returned lines (item
 * code, description, purity, quantity, gross / pure weight, unit and subtotal making, subtotal,
 * VAT, total) and the totals block. The legacy page had no payment table.
 *
 * The barcodes the return puts back into stock (in_type 7, the legacy sub-details modal type 77)
 * are the "Pieces" section.
 */
class ViewSalesReturn extends ViewRecord
{
    protected static string $resource = SalesReturnResource::class;

    public static function canAccess(array $parameters = []): bool
    {
        return LegacyAccess::allows(['viewsalesreturn', 'viewsalesreturns']);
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
        return 'View Sales Return Credit Note #'.$this->getRecord()->getKey();
    }

    public function getSubheading(): string|Htmlable|null
    {
        // e-invoicing register (B2): the branch and the Draft / Due in N days / OVERDUE / Posted badge
        return EInvoiceActions::subheading('salesreturn', $this->getRecord());
    }

    protected function getHeaderActions(): array
    {
        $record = $this->getRecord();
        $locked = SalesReturnsTable::locked($record);
        $tip = $locked ? 'Returned items have been sold, put on layaway or listed on Shopify' : null;

        return [
            EInvoiceActions::viewPageAction('salesreturn'), // e-invoicing register (B2): Post a draft (einvoice_post)
            DocumentViewActions::print(url('/admin/print/credit-note/'.$record->getKey()), 'Print Credit Note'),
            DocumentViewActions::ftaPrint(url('/admin/print/credit-note/'.$record->getKey()), 'salesreturn'),
            EditAction::make()->color('warning')
                ->visible(! VoidedDocument::rowVoided($record) && ! PostedDocument::rowPosted($record))
                ->disabled($locked)
                ->tooltip($tip),
            VoidActions::void(LegacyDeleter::SALES_RETURN, 'sales return')->after(fn ($livewire) => $livewire->redirect(url()->previous()))
                ->disabled($locked)->tooltip($tip),
            // own folder (attachment type 8): the legacy app had no sales-return attachments, and type 7
            // (invoices) would show the files of the invoice with the same id
            DocumentViewActions::attachments(8, $record->getKey()),
            Action::make('log')
                ->label('Audit Log')
                ->icon(Heroicon::OutlinedClock)
                ->color('info')
                ->url(fn () => SalesReturnAuditResource::urlForDocument((int) $this->getRecord()->getKey()))
                ->visible(fn () => Legacy::role() === 1),
        ];
    }

    // ---------------------------------------------------------------- data

    /** @return array<int, array<string, string>> */
    public function lines(): array
    {
        $weight = (int) cfg('weight_accuracy');
        $currency = $this->getRecord()->currency;

        $lines = [];
        foreach (DB::table('tbl_sales_return_details')->where('salesreturn_id', $this->getRecord()->getKey())->orderBy('id')->get() as $row) {
            $item = DB::table('tbl_item')->where('id', $row->item_id)->first();

            $lines[] = [
                'item' => (string) ($item->item_code ?? ''),
                'description' => (string) $row->description,
                'purity' => number_format((float) $row->purity, $weight),
                'quantity' => (string) (int) $row->quantity,
                'gweight' => number_format((float) $row->gweight, $weight).' g',
                'pweight' => number_format((float) $row->pweight, $weight).' g',
                'unitmaking' => DocumentViewActions::money($row->unitmaking, $currency),
                'totalmaking' => DocumentViewActions::money($row->totalmaking, $currency),
                'subtotal' => DocumentViewActions::money($row->subtotal, $currency),
                'vat' => DocumentViewActions::money($row->vat, $currency),
                'total' => DocumentViewActions::money($row->total, $currency),
            ];
        }

        return $lines;
    }

    /** The barcodes this return created (in_type 7). @return array<int, array<string, string>> */
    public function pieces(): array
    {
        $weight = (int) cfg('weight_accuracy');

        $pieces = [];
        $barcodes = DB::table('tbl_item_barcode')
            ->where('in_type', SalesReturnForm::IN_TYPE)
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
                'location' => (string) (fetchlocationcode($b->location) ?: '-'),
                'remarks' => (string) ($b->remarks ?: '-'),
                'status' => $available ? 'In stock' : 'Sold / Layaway / Shopify',
            ];
        }

        return $pieces;
    }

    // ---------------------------------------------------------------- infolist

    public function infolist(Schema $schema): Schema
    {
        $weight = (int) cfg('weight_accuracy');
        $rate = (int) cfg('exchange_rate_accuracy');

        return $schema
            ->columns(1)
            ->components([
                VoidActions::callout('salesreturn', $this->getRecord()), // FTA plan R1.6
                Section::make('Sales Return Credit Note')
                    ->columns(['md' => 2, 'xl' => 4])
                    ->components([
                        TextEntry::make('id')->label('Sales Return #')->weight('bold'),
                        TextEntry::make('salesreturnrefnumber')->label('Sales Return Ref')->placeholder('-'),
                        // App\Support\ReturnMetal: the return's one metal, "Mixed" for an old return of several
                        TextEntry::make('metal_type_id')->label('Metal')->badge()->color('gray')
                            ->state(fn (SalesReturn $record) => DocumentMetal::label($record->metal_type_id)),
                        TextEntry::make('salesreturntype')->label('Type')->badge()
                            ->formatStateUsing(fn ($state) => (int) $state === 2 ? 'Fix' : 'Unfix')
                            ->color(fn ($state) => (int) $state === 2 ? 'success' : 'danger'),
                        TextEntry::make('salesreturntax')->label('Taxation')->badge()
                            ->formatStateUsing(fn ($state) => (int) $state === 2 ? 'Tax-Free' : 'Tax')
                            ->color(fn ($state) => (int) $state === 2 ? 'gray' : 'success'),
                        TextEntry::make('date')->label('Date')
                            ->formatStateUsing(fn ($state) => DocumentViewActions::date($state)),
                        TextEntry::make('party')->label('Party')->weight('bold')->columnSpan(2)
                            ->state(fn (SalesReturn $record) => fetchpartyname($record->party)),
                        TextEntry::make('currency')->label('Currency')
                            ->state(fn (SalesReturn $record) => fetchcurrencyabb($record->currency)),
                        TextEntry::make('exchangerate')->label('Exchange Rate')
                            ->formatStateUsing(fn ($state) => number_format((float) $state, $rate)),
                        // a return of a metal other than Gold shows its own metal rate instead of the gold rates (App\Support\SalesReturnMetalRate)
                        TextEntry::make('metal_rate')->label(fn (SalesReturn $record) => SalesReturnMetalRate::label($record->metal_type_id))
                            ->visible(fn (SalesReturn $record) => SalesReturnMetalRate::applies($record->metal_type_id))
                            ->state(fn (SalesReturn $record) => number_format((float) SalesReturnMetalRate::of($record), $rate).' '.SalesReturnMetalRate::currency().'/g'),
                        TextEntry::make('metalozrate')->label('Rate (Ounce)')
                            ->hidden(fn (SalesReturn $record) => SalesReturnMetalRate::applies($record->metal_type_id))
                            ->formatStateUsing(fn ($state) => number_format((float) $state, $rate).' $'),
                        TextEntry::make('metalgrate')->label('Rate (g)')
                            ->hidden(fn (SalesReturn $record) => SalesReturnMetalRate::applies($record->metal_type_id))
                            ->formatStateUsing(fn ($state) => number_format((float) $state, $rate).' AED'),
                        TextEntry::make('metalexchangerate')->label('Exchange Rate ($/AED)')
                            ->hidden(fn (SalesReturn $record) => SalesReturnMetalRate::applies($record->metal_type_id))
                            ->formatStateUsing(fn ($state) => number_format((float) $state, $rate)),
                        TextEntry::make('original_invoice_id')->label('Original Invoice')->columnSpan(2)->placeholder('-')
                            ->formatStateUsing(fn ($state) => ReturnNote::invoiceLabel($state) ?? '#'.$state),
                        TextEntry::make('reason')->label('Reason')->columnSpan(2)->placeholder('-')
                            ->state(fn (SalesReturn $record) => ReturnNote::reasonText($record) ?: null),
                        // E-invoicing W0: the credit note reason code (BTAE-03)
                        TextEntry::make('credit_note_reason_code')->label('Credit Note Reason Code')->columnSpan(2)->placeholder('-')
                            ->formatStateUsing(fn ($state) => \App\Support\EInvoiceCodes::reasonLabel($state) ?: $state),
                    ]),

                Section::make('Items')
                    ->components([
                        RepeatableEntry::make('lines')
                            ->hiddenLabel()
                            ->state(fn () => $this->lines())
                            ->placeholder('No items.')
                            ->table([
                                TableColumn::make('Item'),
                                TableColumn::make('Description'),
                                TableColumn::make('Purity')->alignment(Alignment::End),
                                TableColumn::make('Quantity')->alignment(Alignment::End),
                                TableColumn::make('Gross Weight')->alignment(Alignment::End),
                                TableColumn::make('Pure Weight')->alignment(Alignment::End),
                                TableColumn::make('Unit Making')->alignment(Alignment::End),
                                TableColumn::make('Subtotal Making')->alignment(Alignment::End),
                                TableColumn::make('Subtotal')->alignment(Alignment::End),
                                TableColumn::make('VAT')->alignment(Alignment::End),
                                TableColumn::make('Total')->alignment(Alignment::End),
                            ])
                            ->schema([
                                TextEntry::make('item')->hiddenLabel(),
                                TextEntry::make('description')->hiddenLabel(),
                                TextEntry::make('purity')->hiddenLabel()->alignEnd(),
                                TextEntry::make('quantity')->hiddenLabel()->alignEnd(),
                                TextEntry::make('gweight')->hiddenLabel()->alignEnd(),
                                TextEntry::make('pweight')->hiddenLabel()->alignEnd(),
                                TextEntry::make('unitmaking')->hiddenLabel()->alignEnd(),
                                TextEntry::make('totalmaking')->hiddenLabel()->alignEnd(),
                                TextEntry::make('subtotal')->hiddenLabel()->alignEnd(),
                                TextEntry::make('vat')->hiddenLabel()->alignEnd(),
                                TextEntry::make('total')->hiddenLabel()->alignEnd(),
                            ]),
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
                        TextEntry::make('totalmaking')->label('Total Making')
                            ->state(fn (SalesReturn $record) => DocumentViewActions::money($record->totalmaking, $record->currency)),
                        TextEntry::make('subtotal')->label('Subtotal')
                            ->state(fn (SalesReturn $record) => DocumentViewActions::money($record->subtotal, $record->currency)),
                        TextEntry::make('vat')->label('VAT')
                            ->state(fn (SalesReturn $record) => DocumentViewActions::money($record->vat, $record->currency)),
                        TextEntry::make('roundoff')->label('Rounding')
                            ->state(fn (SalesReturn $record) => DocumentViewActions::money($record->roundoff, $record->currency)),
                        TextEntry::make('total')->label('Total')->weight('bold')->size('lg')
                            ->state(fn (SalesReturn $record) => DocumentViewActions::money($record->total, $record->currency)),
                    ]),

                Section::make('Pieces')
                    ->description('The barcodes this sales return put back into stock.')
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
                                TableColumn::make('Location'),
                                TableColumn::make('Remarks'),
                                TableColumn::make('Status'),
                            ])
                            ->schema([
                                TextEntry::make('barcode')->hiddenLabel(),
                                TextEntry::make('item')->hiddenLabel(),
                                TextEntry::make('gweight')->hiddenLabel()->alignEnd(),
                                TextEntry::make('gweighttag')->hiddenLabel()->alignEnd(),
                                TextEntry::make('location')->hiddenLabel(),
                                TextEntry::make('remarks')->hiddenLabel(),
                                TextEntry::make('status')->hiddenLabel(),
                            ]),
                    ]),

                Section::make('Record')
                    ->columns(['md' => 2, 'xl' => 4])
                    ->collapsed()
                    ->components([
                        TextEntry::make('creator')->label('Creator')
                            ->state(fn (SalesReturn $record) => fetchusername($record->creator)),
                        TextEntry::make('branch')->label('Branch')
                            ->state(fn (SalesReturn $record) => fetchbranchname($record->branch)),
                        TextEntry::make('created_at')->label('Created')
                            ->state(fn (SalesReturn $record) => LegacyList::fmtDate($record->created_at, 'd/M/Y h:i A') ?: '-'),
                        TextEntry::make('edited_at')->label('Edited')
                            ->state(fn (SalesReturn $record) => LegacyList::fmtDate($record->edited_at, 'd/M/Y h:i A') ?: '-'),
                    ]),
            ]);
    }
}

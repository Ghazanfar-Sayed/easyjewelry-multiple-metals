<?php

namespace App\Filament\Resources\PurchaseReturns\Pages;

use App\Filament\Resources\PurchaseReturnAudits\PurchaseReturnAuditResource;
use App\Filament\Resources\PurchaseReturns\PurchaseReturnResource;
use App\Filament\Resources\PurchaseReturns\Schemas\PurchaseReturnForm;
use App\Filament\Resources\Support\DocumentViewActions;
use App\Filament\Resources\Support\LegacyList;
use App\Filament\Support\EInvoiceActions;
use App\Filament\Support\PurityDifferenceSection;
use App\Filament\Support\VoidActions;
use App\Models\PurchaseReturn;
use App\Services\Deletion\LegacyDeleter;
use App\Support\DocumentMetal;
use App\Support\EInvoiceCodes;
use App\Support\Legacy;
use App\Support\LegacyAccess;
use App\Support\PostedDocument;
use App\Support\PurchaseReturnMetalRate;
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
 * Read-only "View Purchase Return" (legacy viewpurchasereturn.php,
 * ViewpurchasereturnController) — the edit form of editpurchasereturn.php with every input
 * disabled.
 *
 * Header of the legacy card: purchase return number / ref, type (Unfix/Fix), rate (ounce),
 * rate (g), exchange rate ($/AED), date, party, currency and exchange rate; then the returned
 * lines and the totals block. The legacy page had no payment table.
 *
 * The line "Item" is the barcode of the returned piece (getavailableitemseditpurchasereturn()
 * offered barcodes plus "*item code*" for non-barcode items), so the barcode is shown when the
 * line carries an item_details_id.
 */
class ViewPurchaseReturn extends ViewRecord
{
    protected static string $resource = PurchaseReturnResource::class;

    public static function canAccess(array $parameters = []): bool
    {
        return LegacyAccess::allows(['viewpurchasereturn', 'viewpurchasereturns']);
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
        return 'View Purchase Return Debit Note #'.$this->getRecord()->getKey();
    }

    public function getSubheading(): string|Htmlable|null
    {
        // e-invoicing register (B2): the branch and the Draft / Due in N days / OVERDUE / Posted badge
        return EInvoiceActions::subheading('purchasereturn', $this->getRecord());
    }

    protected function getHeaderActions(): array
    {
        $record = $this->getRecord();

        return [
            EInvoiceActions::viewPageAction('purchasereturn'), // e-invoicing register (B2): Post a draft (einvoice_post)
            DocumentViewActions::print(url('/admin/print/debit-note/'.$record->getKey()), 'Print Debit Note'),
            DocumentViewActions::ftaPrint(url('/admin/print/debit-note/'.$record->getKey()), 'purchasereturn'),
            EditAction::make()->color('warning')->visible(! VoidedDocument::rowVoided($record) && ! PostedDocument::rowPosted($record)),
            VoidActions::void(LegacyDeleter::PURCHASE_RETURN, 'purchase return')->after(fn ($livewire) => $livewire->redirect(url()->previous())),
            Action::make('log')
                ->label('Audit Log')
                ->icon(Heroicon::OutlinedClock)
                ->color('info')
                ->url(fn () => PurchaseReturnAuditResource::urlForDocument((int) $this->getRecord()->getKey()))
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
        foreach (DB::table('tbl_purchase_return_details')->where('purchasereturn_id', $this->getRecord()->getKey())->orderBy('id')->get() as $row) {
            $lines[] = [
                'item' => self::itemLabel($row->item_id, $row->item_details_id),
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

    /**
     * The label the legacy item <select> showed: the barcode of the returned piece, or
     * "*item code*" for a non-barcode item.
     */
    public static function itemLabel(int|string|null $itemId, int|string|null $itemDetailsId): string
    {
        $barcode = DB::table('tbl_item_barcode')->where('id', (int) $itemDetailsId)->value('barcode');

        if (filled($barcode)) {
            return (string) $barcode;
        }

        return '*'.fetchitemcode($itemId).'*';
    }

    // ---------------------------------------------------------------- infolist

    public function infolist(Schema $schema): Schema
    {
        $weight = (int) cfg('weight_accuracy');
        $rate = (int) cfg('exchange_rate_accuracy');

        return $schema
            ->columns(1)
            ->components([
                VoidActions::callout('purchasereturn', $this->getRecord()), // FTA plan R1.6
                Section::make('Purchase Return Debit Note')
                    ->columns(['md' => 2, 'xl' => 4])
                    ->components([
                        TextEntry::make('id')->label('Purchase Return #')->weight('bold'),
                        TextEntry::make('purchasereturnrefnumber')->label('Purchase Return Ref')->placeholder('-'),
                        // App\Support\ReturnMetal: the return's one metal, "Mixed" for an old return of several
                        TextEntry::make('metal_type_id')->label('Metal')->badge()->color('gray')
                            ->state(fn (PurchaseReturn $record) => DocumentMetal::label($record->metal_type_id)),
                        TextEntry::make('purchasereturntype')->label('Type')->badge()
                            ->formatStateUsing(fn ($state) => (int) $state === 2 ? 'Fix' : 'Unfix')
                            ->color(fn ($state) => (int) $state === 2 ? 'success' : 'danger'),
                        TextEntry::make('purchasereturntax')->label('Taxation')->badge()
                            ->formatStateUsing(fn ($state) => (int) $state === 2 ? 'Tax-Free' : 'Tax')
                            ->color(fn ($state) => (int) $state === 2 ? 'gray' : 'success'),
                        TextEntry::make('date')->label('Date')
                            ->formatStateUsing(fn ($state) => DocumentViewActions::date($state)),
                        TextEntry::make('party')->label('Party')->weight('bold')->columnSpan(2)
                            ->state(fn (PurchaseReturn $record) => fetchpartyname($record->party)),
                        TextEntry::make('currency')->label('Currency')
                            ->state(fn (PurchaseReturn $record) => fetchcurrencyabb($record->currency)),
                        TextEntry::make('exchangerate')->label('Exchange Rate')
                            ->formatStateUsing(fn ($state) => number_format((float) $state, $rate)),
                        // a return of a metal other than Gold shows its own metal rate instead of the gold rates (App\Support\PurchaseReturnMetalRate)
                        TextEntry::make('metal_rate')->label(fn (PurchaseReturn $record) => PurchaseReturnMetalRate::label($record->metal_type_id))
                            ->visible(fn (PurchaseReturn $record) => PurchaseReturnMetalRate::applies($record->metal_type_id))
                            ->state(fn (PurchaseReturn $record) => number_format((float) PurchaseReturnMetalRate::of($record), $rate).' '.PurchaseReturnMetalRate::currency().'/g'),
                        TextEntry::make('metalozrate')->label('Rate (Ounce)')
                            ->hidden(fn (PurchaseReturn $record) => PurchaseReturnMetalRate::applies($record->metal_type_id))
                            ->formatStateUsing(fn ($state) => number_format((float) $state, $rate).' $'),
                        TextEntry::make('metalgrate')->label('Rate (g)')
                            ->hidden(fn (PurchaseReturn $record) => PurchaseReturnMetalRate::applies($record->metal_type_id))
                            ->formatStateUsing(fn ($state) => number_format((float) $state, $rate).' AED'),
                        TextEntry::make('metalexchangerate')->label('Exchange Rate ($/AED)')
                            ->hidden(fn (PurchaseReturn $record) => PurchaseReturnMetalRate::applies($record->metal_type_id))
                            ->formatStateUsing(fn ($state) => number_format((float) $state, $rate)),
                        TextEntry::make('paid')->label('Paid')->badge()
                            ->formatStateUsing(fn ($state) => (int) $state === 1 ? 'Paid' : 'Unpaid')
                            ->color(fn ($state) => (int) $state === 1 ? 'success' : 'warning'),
                        TextEntry::make('original_bill_id')->label('Original Bill')->columnSpan(2)->placeholder('-')
                            ->formatStateUsing(fn ($state) => ReturnNote::billLabel($state) ?? '#'.$state),
                        TextEntry::make('reason')->label('Reason')->columnSpan(2)->placeholder('-')
                            ->state(fn (PurchaseReturn $record) => ReturnNote::reasonText($record) ?: null),
                        // E-invoicing W0b: the credit note reason code (BTAE-03) of the self-billed credit note, when set
                        TextEntry::make('credit_note_reason_code')->label('Credit Note Reason Code')->columnSpan(2)
                            ->visible(fn (PurchaseReturn $record) => filled($record->credit_note_reason_code))
                            ->formatStateUsing(fn ($state) => EInvoiceCodes::reasonLabel($state) ?: $state),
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

                // the lines returned at another purity than the stock was held at, only when there is one
                PurityDifferenceSection::make('purchase_return'),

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
                            ->state(fn (PurchaseReturn $record) => DocumentViewActions::money($record->totalmaking, $record->currency)),
                        TextEntry::make('subtotal')->label('Subtotal')
                            ->state(fn (PurchaseReturn $record) => DocumentViewActions::money($record->subtotal, $record->currency)),
                        TextEntry::make('vat')->label('VAT')
                            ->state(fn (PurchaseReturn $record) => DocumentViewActions::money($record->vat, $record->currency)),
                        TextEntry::make('roundoff')->label('Rounding')
                            ->state(fn (PurchaseReturn $record) => DocumentViewActions::money($record->roundoff, $record->currency)),
                        TextEntry::make('total')->label('Total')->weight('bold')->size('lg')
                            ->state(fn (PurchaseReturn $record) => DocumentViewActions::money($record->total, $record->currency)),
                    ]),

                Section::make('Pieces')
                    ->description('The barcodes this purchase return took out of stock (out_type '.PurchaseReturnForm::OUT_TYPE.').')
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
                                TableColumn::make('Pure Weight')->alignment(Alignment::End),
                            ])
                            ->schema([
                                TextEntry::make('barcode')->hiddenLabel(),
                                TextEntry::make('item')->hiddenLabel(),
                                TextEntry::make('gweight')->hiddenLabel()->alignEnd(),
                                TextEntry::make('pweight')->hiddenLabel()->alignEnd(),
                            ]),
                    ]),

                Section::make('Record')
                    ->columns(['md' => 2, 'xl' => 4])
                    ->collapsed()
                    ->components([
                        TextEntry::make('creator')->label('Creator')
                            ->state(fn (PurchaseReturn $record) => fetchusername($record->creator)),
                        TextEntry::make('branch')->label('Branch')
                            ->state(fn (PurchaseReturn $record) => fetchbranchname($record->branch)),
                        TextEntry::make('created_at')->label('Created')
                            ->state(fn (PurchaseReturn $record) => LegacyList::fmtDate($record->created_at, 'd/M/Y h:i A') ?: '-'),
                        TextEntry::make('edited_at')->label('Edited')
                            ->state(fn (PurchaseReturn $record) => LegacyList::fmtDate($record->edited_at, 'd/M/Y h:i A') ?: '-'),
                    ]),
            ]);
    }

    /** The barcodes this return took out of stock. @return array<int, array<string, string>> */
    public function pieces(): array
    {
        $weight = (int) cfg('weight_accuracy');

        $pieces = [];
        $barcodes = DB::table('tbl_item_barcode')
            ->where('out_type', PurchaseReturnForm::OUT_TYPE)
            ->where('out_ref_id', $this->getRecord()->getKey())
            ->orderBy('id')
            ->get();

        foreach ($barcodes as $b) {
            $pieces[] = [
                'barcode' => (string) $b->barcode,
                'item' => (string) fetchitemcode($b->item_id),
                'gweight' => number_format((float) $b->gweight, $weight).' g',
                'pweight' => number_format((float) $b->pweight, $weight).' g',
            ];
        }

        return $pieces;
    }
}

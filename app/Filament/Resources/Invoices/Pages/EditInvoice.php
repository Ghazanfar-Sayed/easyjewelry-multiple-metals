<?php

namespace App\Filament\Resources\Invoices\Pages;

use App\Filament\Resources\Invoices\InvoiceResource;
use App\Filament\Resources\Invoices\Schemas\InvoiceForm;
use App\Filament\Resources\Invoices\Support\InvoiceSaver;
use App\Filament\Resources\Invoices\Support\ShowsPartyBalance;
use App\Filament\Resources\Invoices\Support\TransfersOtherBranchLines;
use App\Filament\Support\GuardsClosingDateOnEdit;
use App\Filament\Support\GuardsEditConflict;
use App\Filament\Support\InvoiceMath;
use App\Filament\Support\ItemPicker;
use App\Filament\Support\KaratPricing;
use App\Filament\Support\RefusesVoidedEdit;
use App\Support\DebitNote;
use App\Support\DocumentMetal;
use App\Support\HedgeVoucherMessage;
use App\Support\InvoiceMetalRate;
use App\Support\Legacy;
use App\Support\LegacyAccess;
use App\Support\NoGoldValue;
use Filament\Actions\Action;
use Filament\Facades\Filament;
use Filament\Notifications\Notification;
use Filament\Resources\Pages\EditRecord;
use Filament\Schemas\Schema;
use Illuminate\Contracts\Support\Htmlable;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Facades\DB;

/**
 * Metal Sales > Edit Invoice (legacy editinvoice.php).
 *
 * Loads the lines and payment rows like the old page's JavaScript prefill, and on save
 * reverses the old stock effects before re-applying the new lines (InvoiceSaver::update),
 * recording an "Edited" audit entry with the before/after state.
 */
class EditInvoice extends EditRecord
{
    use GuardsClosingDateOnEdit;
    use GuardsEditConflict;
    use RefusesVoidedEdit;
    use ShowsPartyBalance;
    use TransfersOtherBranchLines;

    /** Closing date: the document kind of App\Support\ClosingDate::DOCUMENTS. */
    protected static string $closingDocument = 'invoice';

    protected static string $resource = InvoiceResource::class;

    /** Keep Save/Cancel visible while scrolling long item lists. */
    public static bool $formActionsAreSticky = true;

    /** "Save and close" returns to the list instead of the print page. */
    public bool $closeAfterSave = false;

    protected ?array $ownBarcodeIds = null;

    /** The invoice's metal (tbl_invoice.metal_type_id, App\Support\DocumentMetal); null = Mixed, an old invoice of several metals. Never changed by an edit. */
    public ?int $invoiceMetal = null;

    public static function canAccess(array $parameters = []): bool
    {
        return LegacyAccess::allows('editinvoice');
    }

    public function mount(int|string $record): void
    {
        $invoice = $this->resolveRecord($record);

        // validatepermission(): a branch user may not edit another branch's invoice.
        if (Legacy::branch() !== 0 && Legacy::branch() !== (int) $invoice->branch) {
            $this->redirect(Filament::getUrl());

            return;
        }

        parent::mount($record);
        $this->refuseVoided('invoice'); // FTA plan R1.6
        $this->invoiceMetal = DocumentMetal::stored($this->getRecord()->metal_type_id);

        // FTA plan F8: a debit note is not edited — it is voided and issued again (its save is refused too)
        if (DebitNote::isDebitNote((object) $invoice->getAttributes())) {
            Notification::make()->warning()->title('A debit note cannot be edited')->body('Void it and issue a new one.')->send();
            $this->redirect(InvoiceResource::getUrl('view', ['record' => $invoice->getKey()]));
        }
    }

    public function getTitle(): string|Htmlable
    {
        return 'Edit Invoice #'.$this->getRecord()->id;
    }

    /** "Gold", "Silver", … or "Mixed" (DocumentMetal::label()). */
    public function invoiceMetalLabel(): string
    {
        return DocumentMetal::label($this->invoiceMetal);
    }

    /** A non-gold invoice's metal rate: its stored one, else its metal's Metal Types rate (App\Support\InvoiceMetalRate); null on Gold / Mixed. */
    public function invoiceMetalRate(): ?float
    {
        return InvoiceMetalRate::of($this->getRecord());
    }

    public function form(Schema $schema): Schema
    {
        return InvoiceForm::configure($schema, InvoiceForm::EDIT);
    }

    protected function getHeaderActions(): array
    {
        return [];
    }

    /** Barcodes already on this invoice stay selectable although they are no longer "available". */
    public function ownBarcodeIds(): array
    {
        return $this->ownBarcodeIds ??= DB::table('tbl_invoice_details as d')
            ->join('tbl_item as i', 'i.id', '=', 'd.item_id')
            ->where('d.invoice_id', $this->getRecord()->id)
            ->where('i.barcodeable', 1)
            ->pluck('d.item_details_id')
            ->map(fn ($id) => (int) $id)
            ->all();
    }

    /** The legacy page's JavaScript prefill: header values, the lines and the payment rows. */
    protected function mutateFormDataBeforeFill(array $data): array
    {
        $id = (int) $data['id'];

        $data['roundingamount'] = InvoiceMath::fmtAmount($data['roundoff'] ?? 0);
        $data['credit'] = InvoiceMath::fmtAmount($data['credit'] ?? 0);
        $data['metalozrate'] = InvoiceMath::fmtRate($data['metalozrate'] ?? 0);
        $data[HedgeVoucherMessage::FIELD] = HedgeVoucherMessage::fill($data[HedgeVoucherMessage::FIELD] ?? null);
        $data['metalgrate'] = InvoiceMath::fmtRate($data['metalgrate'] ?? 0);
        $data['metalexchangerate'] = InvoiceMath::fmtRate($data['metalexchangerate'] ?? 0);
        $data['exchangerate'] = InvoiceMath::fmtRate($data['exchangerate'] ?? 1);
        // a non-gold invoice's metal rate: the stored one, else its metal's Metal Types rate (App\Support\InvoiceMetalRate)
        $data[InvoiceMetalRate::INPUT] = InvoiceMetalRate::of($this->getRecord());
        // the "Karat Rates" switch is not stored: a saved invoice opens connected, as every invoice
        // was priced before the switch existed (set here because the toggle's boolean cast turns a
        // missing value into false before its afterStateHydrated hook can see it)
        $data[KaratPricing::SWITCH] = true;
        if (str_starts_with((string) ($data['date'] ?? ''), '0000-00-00')) {
            $data['date'] = null;
        }

        $items = [];
        foreach (DB::table('tbl_invoice_details')->where('invoice_id', $id)->orderBy('id')->get() as $row) {
            $item = DB::table('tbl_item')->where('id', $row->item_id)->first();
            $barcodeable = (int) ($item->barcodeable ?? 0);
            $detailsId = (int) $row->item_details_id ?: (int) $row->item_id;

            $items[] = [
                'pid' => $barcodeable === 1
                    ? ItemPicker::encode(ItemPicker::BARCODE, $detailsId)
                    : ItemPicker::encode(ItemPicker::NONBARCODE, $detailsId),
                'item_id' => (int) $row->item_id,
                'item_details_id' => $detailsId,
                'barcodeable' => $barcodeable,
                'taxable' => (int) ($item->taxable ?? 1),
                // not stored on the line: the karat comes back from the item, for KaratPricing
                'karat' => (string) ($item->karat ?? ''),
                'description' => (string) $row->description,
                'purity' => InvoiceMath::fmtWeight($row->purity),
                'quantity' => (int) $row->quantity,
                'gweight' => InvoiceMath::fmtWeight($row->gweight),
                // the line's stones (App\Support\Stones)
                'stone_weight' => InvoiceMath::fmtWeight($row->stone_weight ?? 0),
                'stone_rate' => (string) (float) ($row->stone_rate ?? 0),
                'stone_value' => InvoiceMath::fmtAmount($row->stone_value ?? 0),
                'pweight' => InvoiceMath::fmtWeight($row->pweight),
                'unitmaking' => InvoiceMath::fmtAmount($row->unitmaking),
                'totalmaking' => InvoiceMath::fmtAmount($row->totalmaking),
                'subtotal' => InvoiceMath::fmtAmount($row->subtotal),
                'vat' => InvoiceMath::fmtAmount($row->vat),
                'total' => InvoiceMath::fmtAmount($row->total),
                // FTA plan R1.1: a tax code a user chose stays on the line
                'tax_code' => (int) ($row->vat_code_override ?? 0) === 1 ? (string) $row->vat_code : null,
                'tax_code_reason' => (int) ($row->vat_code_override ?? 0) === 1 ? (string) $row->vat_code_reason : null,
            ];
        }
        $data['items'] = $items;

        $payments = [];
        foreach (DB::table('tbl_transaction_currency')->where('invoiceidpaid', $id)->orderBy('id')->get() as $row) {
            $payments[] = [
                'method' => (int) $row->method,
                'bank_account' => (int) $row->bank_account,
                'amount' => InvoiceMath::fmtAmount($row->amount),
            ];
        }
        $data['payments'] = $payments;

        return $data;
    }

    /** Recompute every line and the totals on the server (the browser only previews them). */
    protected function mutateFormDataBeforeSave(array $data): array
    {
        // the invoice's metal (never changed by an edit): a non-gold invoice's lines are priced at its metal rate
        $data['metal_type_id'] = $this->getRecord()->metal_type_id;
        // this page has no "Don't use gold value" switch: an invoice saved with it keeps it (App\Support\NoGoldValue)
        $data[NoGoldValue::FIELD] = NoGoldValue::stored($this->getRecord());

        return InvoiceMath::recompute($data, InvoiceMath::RETAIL);
    }

    protected function resumeAfterTransferConfirmed(): void
    {
        $this->save();
    }

    /** No edit page moves an invoice to another branch. */
    protected function invoiceBranch(array $data): int
    {
        return (int) $this->getRecord()->branch;
    }

    protected function handleRecordUpdate(Model $record, array $data): Model
    {
        $this->refuseVoided('invoice', open: false);
        // FTA plan F8: a debit note is never saved through the invoice form
        if (DebitNote::isDebitNote((object) $record->getAttributes())) {
            Notification::make()->danger()->title('A debit note cannot be edited')->body('Void it and issue a new one.')->send();
            $this->halt();
        }

        // PORT-ERA ADDITION: barcodes of another branch are transferred here first, once the user agrees
        $this->saveTransferringOtherBranchLines($data, function (array $data) use ($record) {
            InvoiceSaver::update($record, $data);
            HedgeVoucherMessage::storeFromState('tbl_invoice', $record->getKey(), $this->data); // only print_message
        });

        return $record->refresh();
    }

    protected function getSavedNotificationTitle(): ?string
    {
        return 'Invoice #'.$this->getRecord()->id.' saved';
    }

    /** Legacy: header("Location: invoice.php?id=…") — the print page. */
    /** QuickBooks-style footer: Save and print · Save and close · Cancel. */
    protected function getFormActions(): array
    {
        return [
            $this->getSaveFormAction()->label(InvoiceResource::canPrint() ? 'Save and print' : 'Save'),
            Action::make('saveAndClose')
                ->visible(fn () => InvoiceResource::canPrint())
                ->disabled(fn (): bool => $this->editLocked)
                ->label('Save and close')
                ->color('gray')
                ->keyBindings(['mod+shift+s'])
                ->action(function () {
                    $this->closeAfterSave = true;
                    $this->save();
                }),
            $this->getCancelFormAction(),
        ];
    }

    protected function getRedirectUrl(): string
    {
        if ($this->closeAfterSave || ! InvoiceResource::canPrint()) {
            return $this->getResource()::getUrl('index');
        }

        return url('/admin/print/invoice/'.$this->getRecord()->id);
    }
}

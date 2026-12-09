<?php

namespace App\Filament\Resources\PurchaseReturns\Pages;

use App\Filament\Resources\Invoices\Support\ShowsPartyBalance;
use App\Filament\Resources\PurchaseReturns\PurchaseReturnResource;
use App\Filament\Resources\PurchaseReturns\PurchaseReturnWriter;
use App\Filament\Resources\PurchaseReturns\Schemas\PurchaseReturnForm;
use App\Filament\Support\GuardsClosingDateOnEdit;
use App\Filament\Support\GuardsEditConflict;
use App\Filament\Support\RefusesVoidedEdit;
use App\Support\DocumentMetal;
use App\Support\Legacy;
use App\Support\PurchaseReturnMetalRate;
use App\Support\TaxInvoice;
use Filament\Actions\Action;
use Filament\Resources\Pages\EditRecord;
use Filament\Support\Icons\Heroicon;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Facades\DB;

/**
 * "Edit Purchase Return" (legacy editpurchasereturn.php).
 */
class EditPurchaseReturn extends EditRecord
{
    use GuardsClosingDateOnEdit;
    use GuardsEditConflict;
    use RefusesVoidedEdit;
    use ShowsPartyBalance;

    /** The party balance widget (ShowsPartyBalance) calls a debit note's party the supplier. */
    protected function partyBalanceRole(): string
    {
        return 'supplier';
    }

    /** Closing date: the document kind of App\Support\ClosingDate::DOCUMENTS. */
    protected static string $closingDocument = 'purchase_return';

    protected static string $resource = PurchaseReturnResource::class;

    protected static ?string $title = 'Edit Purchase Return Debit Note';

    /** The return's metal (metal_type_id, App\Support\ReturnMetal); null = Mixed, an old return of several metals. Never changed by an edit. */
    public ?int $purchaseReturnMetal = null;

    /** "Gold", "Silver", … or "Mixed" (DocumentMetal::label()). */
    public function purchaseReturnMetalLabel(): string
    {
        return DocumentMetal::label($this->purchaseReturnMetal);
    }

    /** A non-gold return's metal rate: its stored one, else its metal's Metal Types rate (App\Support\PurchaseReturnMetalRate); null on Gold / Mixed. */
    public function purchaseReturnMetalRate(): ?float
    {
        return PurchaseReturnMetalRate::of($this->getRecord());
    }

    protected function authorizeAccess(): void
    {
        // purchase_return.edit (the legacy list never offered Edit to salesmen, role 2)
        parent::authorizeAccess();

        // legacy validatepermission($sessionbranch, $roweditpurchasereturn->branch)
        validatepermission(Legacy::sessionBranch(), (int) $this->getRecord()->branch);
        $this->refuseVoided('purchasereturn'); // FTA plan R1.6
        $this->purchaseReturnMetal = DocumentMetal::stored($this->getRecord()->metal_type_id);
    }

    protected function mutateFormDataBeforeFill(array $data): array
    {
        $date = (string) ($data['date'] ?? '');
        $data['date'] = ($date === '' || str_starts_with($date, '0000-00-00')) ? null : $date;

        $data['details'] = PurchaseReturnWriter::loadDetails((int) $data['id']);
        // a non-gold return's metal rate: the stored one, else its metal's Metal Types rate (App\Support\PurchaseReturnMetalRate)
        $data[PurchaseReturnMetalRate::INPUT] = PurchaseReturnMetalRate::of($this->getRecord());

        return $data;
    }

    protected function mutateFormDataBeforeSave(array $data): array
    {
        // the return's metal (never changed by an edit): a non-gold return's lines are priced at its metal rate
        $data['metal_type_id'] = $this->getRecord()->metal_type_id;

        return PurchaseReturnWriter::recompute($data, PurchaseReturnForm::vatOnMaking('edit'));
    }

    protected function handleRecordUpdate(Model $record, array $data): Model
    {
        $this->refuseVoided('purchasereturn', open: false);

        return DB::transaction(fn () => PurchaseReturnWriter::update($record, $data));
    }

    protected function getSavedNotificationTitle(): ?string
    {
        return 'Purchase return debit note saved';
    }

    /** Legacy: bill.php?type=2&id= (print, now the Debit Note) for Unfix returns, else the list. */
    protected function getRedirectUrl(): ?string
    {
        $record = $this->getRecord();

        if ((int) $record->purchasereturntype === 1 && PurchaseReturnResource::canPrint()) {
            return url('/admin/print/debit-note/'.$record->getKey());
        }

        return $this->getResource()::getUrl('index');
    }

    protected function getHeaderActions(): array
    {
        return [
            Action::make('view')->label('View')->icon(Heroicon::OutlinedEye)->color('info')
                ->url(fn () => PurchaseReturnResource::getUrl('view', ['record' => $this->getRecord()])),
            Action::make('print')->label('Print Debit Note')->icon(Heroicon::OutlinedPrinter)->color('success')
                ->authorize(fn () => PurchaseReturnResource::canPrint())
                ->url(fn () => url('/admin/print/debit-note/'.$this->getRecord()->getKey()))->openUrlInNewTab(),
            Action::make('printFta')->label(TaxInvoice::ftaPrintLabel('purchasereturn'))->icon(Heroicon::OutlinedDocumentCheck)->color('success')->outlined()
                ->tooltip(TaxInvoice::FTA_PRINT_TOOLTIP)
                ->authorize(fn () => PurchaseReturnResource::canPrint())
                ->url(fn () => TaxInvoice::ftaUrl(url('/admin/print/debit-note/'.$this->getRecord()->getKey())))->openUrlInNewTab(),
        ];
    }
}

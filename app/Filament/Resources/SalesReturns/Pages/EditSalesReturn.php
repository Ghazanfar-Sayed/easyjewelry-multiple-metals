<?php

namespace App\Filament\Resources\SalesReturns\Pages;

use App\Filament\Pages\Barcodes\PrintBatch;
use App\Filament\Resources\Invoices\Support\ShowsPartyBalance;
use App\Filament\Resources\SalesReturns\SalesReturnResource;
use App\Filament\Resources\SalesReturns\SalesReturnWriter;
use App\Filament\Resources\SalesReturns\Schemas\SalesReturnForm;
use App\Filament\Support\GuardsClosingDateOnEdit;
use App\Filament\Support\GuardsEditConflict;
use App\Filament\Support\RefusesVoidedEdit;
use App\Support\DocumentMetal;
use App\Support\Legacy;
use App\Support\SalesReturnMetalRate;
use App\Support\TaxInvoice;
use Filament\Actions\Action;
use Filament\Notifications\Notification;
use Filament\Resources\Pages\EditRecord;
use Filament\Support\Icons\Heroicon;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Http\Exceptions\HttpResponseException;
use Illuminate\Support\Facades\DB;

/**
 * "Edit Sales Return" (legacy editsalesreturn.php + modalentersubdetails type 77).
 */
class EditSalesReturn extends EditRecord
{
    use GuardsClosingDateOnEdit;
    use GuardsEditConflict;
    use RefusesVoidedEdit;
    use ShowsPartyBalance;

    /** Closing date: the document kind of App\Support\ClosingDate::DOCUMENTS. */
    protected static string $closingDocument = 'sales_return';

    protected static string $resource = SalesReturnResource::class;

    protected static ?string $title = 'Edit Sales Return Credit Note';

    protected int $createdBarcodes = 0;

    /** The return's metal (metal_type_id, App\Support\ReturnMetal); null = Mixed, an old return of several metals. Never changed by an edit. */
    public ?int $salesReturnMetal = null;

    /** "Gold", "Silver", … or "Mixed" (DocumentMetal::label()). */
    public function salesReturnMetalLabel(): string
    {
        return DocumentMetal::label($this->salesReturnMetal);
    }

    /** A non-gold return's metal rate: its stored one, else its metal's Metal Types rate (App\Support\SalesReturnMetalRate); null on Gold / Mixed. */
    public function salesReturnMetalRate(): ?float
    {
        return SalesReturnMetalRate::of($this->getRecord());
    }

    protected function authorizeAccess(): void
    {
        parent::authorizeAccess();

        $record = $this->getRecord();
        $this->refuseVoided('salesreturn'); // FTA plan R1.6
        $this->salesReturnMetal = DocumentMetal::stored($record->metal_type_id);

        // legacy validatepermission($sessionbranch, $roweditsalesreturn->branch)
        validatepermission(Legacy::sessionBranch(), (int) $record->branch);

        // the list disabled Edit once a returned barcode was sold / on layaway / on Shopify
        if (validateeditanddeletein(SalesReturnForm::IN_TYPE, (int) $record->getKey())) {
            Notification::make()->danger()
                ->title('Sales return cannot be edited')
                ->body('Returned items have been sold, put on layaway or listed on Shopify.')
                ->send();

            throw new HttpResponseException(redirect()->to($this->getResource()::getUrl('index')));
        }
    }

    protected function mutateFormDataBeforeFill(array $data): array
    {
        $date = (string) ($data['date'] ?? '');
        $data['date'] = ($date === '' || str_starts_with($date, '0000-00-00')) ? null : $date;

        $data['details'] = SalesReturnWriter::loadDetails((int) $data['id']);
        // a non-gold return's metal rate: the stored one, else its metal's Metal Types rate (App\Support\SalesReturnMetalRate)
        $data[SalesReturnMetalRate::INPUT] = SalesReturnMetalRate::of($this->getRecord());

        return $data;
    }

    protected function mutateFormDataBeforeSave(array $data): array
    {
        // the return's metal (never changed by an edit): a non-gold return's lines are priced at its metal rate
        $data['metal_type_id'] = $this->getRecord()->metal_type_id;

        return SalesReturnWriter::recompute($data);
    }

    protected function handleRecordUpdate(Model $record, array $data): Model
    {
        $this->refuseVoided('salesreturn', open: false);

        return DB::transaction(function () use ($record, $data) {
            [$record, $this->createdBarcodes] = SalesReturnWriter::update($record, $data);

            return $record;
        });
    }

    protected function getSavedNotificationTitle(): ?string
    {
        return 'Sales return credit note saved';
    }

    /** Legacy: barcodeitemsshow.php?type=7&id= when pieces were created, else the list. */
    protected function getRedirectUrl(): ?string
    {
        if ($this->createdBarcodes > 0) {
            return PrintBatch::getUrl(['type' => SalesReturnForm::IN_TYPE, 'id' => $this->getRecord()->getKey()]);
        }

        return $this->getResource()::getUrl('index');
    }

    protected function getHeaderActions(): array
    {
        return [
            Action::make('view')->label('View')->icon(Heroicon::OutlinedEye)->color('info')
                ->url(fn () => SalesReturnResource::getUrl('view', ['record' => $this->getRecord()])),
            Action::make('print')->label('Print Credit Note')->icon(Heroicon::OutlinedPrinter)->color('success')
                ->authorize(fn () => SalesReturnResource::canPrint())
                ->url(fn () => url('/admin/print/credit-note/'.$this->getRecord()->getKey()))->openUrlInNewTab(),
            Action::make('printFta')->label(TaxInvoice::ftaPrintLabel('salesreturn'))->icon(Heroicon::OutlinedDocumentCheck)->color('success')->outlined()
                ->tooltip(TaxInvoice::FTA_PRINT_TOOLTIP)
                ->authorize(fn () => SalesReturnResource::canPrint())
                ->url(fn () => TaxInvoice::ftaUrl(url('/admin/print/credit-note/'.$this->getRecord()->getKey())))->openUrlInNewTab(),
        ];
    }
}

<?php

namespace App\Filament\Resources\SalesReturns\Pages;

use App\Filament\Resources\SalesReturns\SalesReturnResource;
use App\Filament\Resources\SalesReturns\SalesReturnWriter;
use App\Filament\Resources\SalesReturns\Schemas\SalesReturnForm;
use App\Filament\Support\ChoosesBranchFirst;
use App\Filament\Support\CreatesFromReceivedEInvoice;
use App\Filament\Support\GuardsClosingDateOnCreate;
use App\Support\Legacy;
use App\Support\LegacyAccess;
use App\Support\Metal;
use Filament\Actions\Action;
use Filament\Resources\Pages\CreateRecord;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Facades\DB;

/**
 * "Enter Sales Return" (legacy entersalesreturn.php + modalentersubdetails type 7).
 * Takes the branch from ?branch= like the legacy page (a branch-0 user picks it
 * in the "Choose Branch" modal first).
 */
class CreateSalesReturn extends CreateRecord
{
    use ChoosesBranchFirst;
    use CreatesFromReceivedEInvoice; // e-invoicing W3: ?einvoice_inbound= (banner, header, linked on save)
    use GuardsClosingDateOnCreate;

    protected static string $resource = SalesReturnResource::class;

    protected static function receivedEInvoiceType(): string
    {
        return 'salesreturn';
    }

    protected static ?string $title = 'Enter Sales Return Credit Note';

    protected static bool $canCreateAnother = false;

    /** Barcodes created by the last save (drives the legacy redirect). */
    protected int $createdBarcodes = 0;

    public static function canAccess(array $parameters = []): bool
    {
        return LegacyAccess::allows('entersalesreturn');
    }

    public function mount(): void
    {
        // legacy validatepermission($sessionbranch, $_GET['branch'])
        validatepermission(Legacy::sessionBranch(), (int) request()->query('branch', Legacy::branch()));

        parent::mount();
    }

    protected function authorizeAccess(): void
    {
        abort_unless(static::canAccess(), 403);

        parent::authorizeAccess();
    }

    protected function mutateFormDataBeforeCreate(array $data): array
    {
        // App\Support\Metal: a branch only takes the items of the metals it trades
        Metal::assertTradedAt($data['branch'] ?? null, array_column((array) ($data['details'] ?? []), 'item_id'));

        return SalesReturnWriter::recompute($data);
    }

    protected function handleRecordCreation(array $data): Model
    {
        return DB::transaction(function () use ($data) {
            [$record, $this->createdBarcodes] = SalesReturnWriter::create($data);

            return $record;
        });
    }

    protected function getCreatedNotificationTitle(): ?string
    {
        return 'Sales return credit note saved';
    }

    /** Legacy: barcodeitemsshow.php?type=7&id= when pieces were created, else the list. */
    protected function getRedirectUrl(): string
    {
        if ($this->createdBarcodes > 0) {
            return \App\Filament\Pages\Barcodes\PrintBatch::getUrl(['type' => SalesReturnForm::IN_TYPE, 'id' => $this->getRecord()->getKey()]);
        }

        return $this->getResource()::getUrl('index');
    }

    protected function getCreateFormAction(): Action
    {
        return parent::getCreateFormAction()->label('Save');
    }
}

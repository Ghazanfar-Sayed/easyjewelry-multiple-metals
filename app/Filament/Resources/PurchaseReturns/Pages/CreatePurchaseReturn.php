<?php

namespace App\Filament\Resources\PurchaseReturns\Pages;

use App\Filament\Resources\PurchaseReturns\PurchaseReturnResource;
use App\Filament\Resources\PurchaseReturns\PurchaseReturnWriter;
use App\Filament\Resources\PurchaseReturns\Schemas\PurchaseReturnForm;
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
 * "Enter Purchase Return" (legacy enterpurchasereturn.php).
 * Takes the branch from ?branch= like the legacy page (a branch-0 user picks it
 * in the "Choose Branch" modal first).
 */
class CreatePurchaseReturn extends CreateRecord
{
    use ChoosesBranchFirst;
    use CreatesFromReceivedEInvoice; // e-invoicing W3: ?einvoice_inbound= (banner, header, linked on save)
    use GuardsClosingDateOnCreate;

    protected static string $resource = PurchaseReturnResource::class;

    protected static function receivedEInvoiceType(): string
    {
        return 'purchasereturn';
    }

    protected static ?string $title = 'Enter Purchase Return Debit Note';

    protected static bool $canCreateAnother = false;

    public static function canAccess(array $parameters = []): bool
    {
        return LegacyAccess::allows('enterpurchasereturn');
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
        $data = PurchaseReturnWriter::recompute($data, PurchaseReturnForm::vatOnMaking('create'));

        // App\Support\Metal: a branch only takes the items of the metals it trades
        Metal::assertTradedAt($data['branch'] ?? null, array_column((array) ($data['details'] ?? []), 'item_id'));

        return $data;
    }

    protected function handleRecordCreation(array $data): Model
    {
        return DB::transaction(fn () => PurchaseReturnWriter::create($data));
    }

    protected function getCreatedNotificationTitle(): ?string
    {
        return 'Purchase return debit note saved';
    }

    /** Legacy: bill.php?type=2&id= (print, now the Debit Note) for Unfix returns, else the list. */
    protected function getRedirectUrl(): string
    {
        $record = $this->getRecord();

        if ((int) $record->purchasereturntype === 1 && PurchaseReturnResource::canPrint()) {
            return url('/admin/print/debit-note/'.$record->getKey());
        }

        return $this->getResource()::getUrl('index');
    }

    protected function getCreateFormAction(): Action
    {
        return parent::getCreateFormAction()->label('Save');
    }
}

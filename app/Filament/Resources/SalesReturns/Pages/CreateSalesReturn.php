<?php

namespace App\Filament\Resources\SalesReturns\Pages;

use App\Filament\Pages\Barcodes\PrintBatch;
use App\Filament\Resources\SalesReturns\SalesReturnResource;
use App\Filament\Resources\SalesReturns\SalesReturnWriter;
use App\Filament\Resources\SalesReturns\Schemas\SalesReturnForm;
use App\Filament\Support\ChoosesBranchFirst;
use App\Filament\Support\CreatesFromReceivedEInvoice;
use App\Filament\Support\GuardsClosingDateOnCreate;
use App\Filament\Support\LegacyOptions;
use App\Filament\Support\ReturnItemPicker;
use App\Filament\Support\ReturnMath;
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
 *
 * The two legacy variants are modes of this page (SalesReturnForm):
 *  - entersalesreturn1.php?party= — "Add from invoiced items" above the lines; ?party= picks the party;
 *  - entersalesreturn2.php — the "Enter making" switch (?making=1 opens with it on).
 */
class CreateSalesReturn extends CreateRecord
{
    use ChoosesBranchFirst;
    use CreatesFromReceivedEInvoice { // e-invoicing W3: ?einvoice_inbound= (banner, header, linked on save)
        afterFill as protected fillFromReceivedEInvoice;
    }
    use GuardsClosingDateOnCreate;

    /** CreateRecord::fillForm() hook: the received e-invoice's header, then the ?party= of a legacy entersalesreturn1 link. */
    protected function afterFill(): void
    {
        $this->fillFromReceivedEInvoice();

        $party = (int) request()->query('party', 0);
        if ($party > 0 && blank($this->data['party'] ?? null)
            && array_key_exists($party, LegacyOptions::parties($this->data['branch'] ?? null))) {
            // as picking the party in the form does (legacy ajaxgetpartybal): currency + exchange rate follow it
            $balance = ReturnItemPicker::partyBalance($party);
            $this->data['party'] = $party;
            $this->data['currency'] = $balance[3] ?? null;
            $this->data['exchangerate'] = $balance ? ReturnMath::r((float) $balance[5]) : 1;
        }
    }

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
            return PrintBatch::getUrl(['type' => SalesReturnForm::IN_TYPE, 'id' => $this->getRecord()->getKey()]);
        }

        return $this->getResource()::getUrl('index');
    }

    protected function getCreateFormAction(): Action
    {
        return parent::getCreateFormAction()->label('Save');
    }
}

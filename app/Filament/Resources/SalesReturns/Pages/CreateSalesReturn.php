<?php

namespace App\Filament\Resources\SalesReturns\Pages;

use App\Filament\Pages\Barcodes\PrintBatch;
use App\Filament\Resources\Invoices\Support\ShowsPartyBalance;
use App\Filament\Resources\SalesReturns\SalesReturnResource;
use App\Filament\Resources\SalesReturns\SalesReturnWriter;
use App\Filament\Resources\SalesReturns\Schemas\SalesReturnForm;
use App\Filament\Support\ChoosesBranchFirst;
use App\Filament\Support\CreatesFromReceivedEInvoice;
use App\Filament\Support\GuardsClosingDateOnCreate;
use App\Filament\Support\LegacyOptions;
use App\Filament\Support\ReturnItemPicker;
use App\Filament\Support\ReturnMath;
use App\Support\DocumentMetal;
use App\Support\Legacy;
use App\Support\LegacyAccess;
use App\Support\Metal;
use App\Support\ReturnMetal;
use App\Support\SalesReturnMetalRate;
use Filament\Actions\Action;
use Filament\Resources\Pages\CreateRecord;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Facades\DB;
use Livewire\Attributes\Locked;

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
    use ShowsPartyBalance;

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

    /**
     * The return's one metal (App\Support\ReturnMetal) from ?metal=: a metal the branch trades, the branch's only
     * metal, or null while it is still to be chosen ($salesReturnMetalNeeded). Saved as metal_type_id (SalesReturnWriter::create()
     * checks it again, so a tampered value is refused there).
     */
    public ?int $salesReturnMetal = null;

    /** True while the branch trades several metals and ?metal= named none of them (the page asks). */
    public bool $salesReturnMetalNeeded = false;

    /** The page's branch from ?branch= (a branch user: their own), kept for the Branch → Metal wizard (ChoosesBranchFirst). */
    #[Locked]
    public ?int $pageBranch = null;

    /** @return array<int, string> id => name of the metals the page's branch trades (DocumentMetal::choices()) */
    public function salesReturnMetalOptions(): array
    {
        return DocumentMetal::choices($this->data['branch'] ?? request()->query('branch', Legacy::branch()));
    }

    /** "Gold", "Silver", ... for the form; "-" while the metal is still to be chosen. */
    public function salesReturnMetalLabel(): string
    {
        return $this->salesReturnMetal === null ? '-' : DocumentMetal::label($this->salesReturnMetal);
    }

    /** ChoosesBranchFirst: the "Choose Branch" modal goes on to the metal cards (one metal per return, App\Support\ReturnMetal). */
    public function choosesMetal(): bool
    {
        return true;
    }

    /** ChoosesBranchFirst: the page keeps its branch in $pageBranch. */
    protected function choiceBranch(): ?int
    {
        return $this->pageBranch ?: null;
    }

    protected function choiceMetal(): ?int
    {
        return $this->salesReturnMetal;
    }

    /** A non-gold return's metal rate to start from (its metal's Metal Types rate, App\Support\SalesReturnMetalRate); null on Gold. */
    public function salesReturnMetalRate(): ?float
    {
        return SalesReturnMetalRate::default($this->salesReturnMetal);
    }

    public static function canAccess(array $parameters = []): bool
    {
        return LegacyAccess::allows('entersalesreturn');
    }

    public function mount(): void
    {
        // legacy validatepermission($sessionbranch, $_GET['branch'])
        validatepermission(Legacy::sessionBranch(), (int) request()->query('branch', Legacy::branch()));

        $branch = request()->query('branch', Legacy::branch());
        $this->pageBranch = ((int) $branch) ?: null;
        $this->salesReturnMetal = DocumentMetal::resolve($branch, request()->query('metal'));
        $this->salesReturnMetalNeeded = DocumentMetal::needsChoosing($branch, request()->query('metal'));

        parent::mount();
    }

    protected function authorizeAccess(): void
    {
        abort_unless(static::canAccess(), 403);

        parent::authorizeAccess();
    }

    protected function mutateFormDataBeforeCreate(array $data): array
    {
        // the branch is chosen with the metal in the modal and locked on the form (ChoosesBranchFirst::choosesMetal())
        if (Legacy::branch() === 0 && $this->pageBranch !== null) {
            $data['branch'] = $this->pageBranch;
        }

        // App\Support\Metal: a branch only takes the items of the metals it trades
        Metal::assertTradedAt($data['branch'] ?? null, array_column((array) ($data['details'] ?? []), 'item_id'));

        // App\Support\ReturnMetal: the page's metal (null = the branch's / the lines' one), worked out before the lines are
        // priced: a non-gold return's lines at its metal rate (ReturnMath header 'metalrate'); SalesReturnWriter::create() checks it again
        $data['metal_type_id'] ??= $this->salesReturnMetal;
        [$data['metal_type_id']] = ReturnMetal::assert(ReturnMetal::SALES, $data, $data['branch'] ?? null, SalesReturnWriter::itemIds($data));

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

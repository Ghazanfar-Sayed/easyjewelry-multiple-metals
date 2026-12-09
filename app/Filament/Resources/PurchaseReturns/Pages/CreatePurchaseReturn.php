<?php

namespace App\Filament\Resources\PurchaseReturns\Pages;

use App\Filament\Resources\Invoices\Support\ShowsPartyBalance;
use App\Filament\Resources\PurchaseReturns\PurchaseReturnResource;
use App\Filament\Resources\PurchaseReturns\PurchaseReturnWriter;
use App\Filament\Resources\PurchaseReturns\Schemas\PurchaseReturnForm;
use App\Filament\Support\ChoosesBranchFirst;
use App\Filament\Support\CreatesFromReceivedEInvoice;
use App\Filament\Support\GuardsClosingDateOnCreate;
use App\Support\DocumentMetal;
use App\Support\Legacy;
use App\Support\LegacyAccess;
use App\Support\Metal;
use App\Support\PurchaseReturnMetalRate;
use App\Support\ReturnMetal;
use Filament\Actions\Action;
use Filament\Resources\Pages\CreateRecord;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Facades\DB;
use Livewire\Attributes\Locked;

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
    use ShowsPartyBalance;

    /** The party balance widget (ShowsPartyBalance) calls a debit note's party the supplier. */
    protected function partyBalanceRole(): string
    {
        return 'supplier';
    }

    protected static string $resource = PurchaseReturnResource::class;

    /**
     * The return's one metal (App\Support\ReturnMetal) from ?metal=: a metal the branch trades, the branch's only
     * metal, or null while it is still to be chosen ($purchaseReturnMetalNeeded). Saved as metal_type_id (PurchaseReturnWriter::create()
     * checks it again, so a tampered value is refused there).
     */
    public ?int $purchaseReturnMetal = null;

    /** True while the branch trades several metals and ?metal= named none of them (the page asks). */
    public bool $purchaseReturnMetalNeeded = false;

    /** The page's branch from ?branch= (a branch user: their own), kept for the Branch → Metal wizard (ChoosesBranchFirst). */
    #[Locked]
    public ?int $pageBranch = null;

    /** @return array<int, string> id => name of the metals the page's branch trades (DocumentMetal::choices()) */
    public function purchaseReturnMetalOptions(): array
    {
        return DocumentMetal::choices($this->data['branch'] ?? request()->query('branch', Legacy::branch()));
    }

    /** "Gold", "Silver", ... for the form; "-" while the metal is still to be chosen. */
    public function purchaseReturnMetalLabel(): string
    {
        return $this->purchaseReturnMetal === null ? '-' : DocumentMetal::label($this->purchaseReturnMetal);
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
        return $this->purchaseReturnMetal;
    }

    /** A non-gold return's metal rate to start from (its metal's Metal Types rate, App\Support\PurchaseReturnMetalRate); null on Gold. */
    public function purchaseReturnMetalRate(): ?float
    {
        return PurchaseReturnMetalRate::default($this->purchaseReturnMetal);
    }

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

        $branch = request()->query('branch', Legacy::branch());
        $this->pageBranch = ((int) $branch) ?: null;
        $this->purchaseReturnMetal = DocumentMetal::resolve($branch, request()->query('metal'));
        $this->purchaseReturnMetalNeeded = DocumentMetal::needsChoosing($branch, request()->query('metal'));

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

        // App\Support\ReturnMetal: the page's metal (null = the branch's / the lines' one), worked out before the lines are
        // priced: a non-gold return's lines at its metal rate (ReturnMath header 'metalrate'); PurchaseReturnWriter::create() checks it again
        $data['metal_type_id'] ??= $this->purchaseReturnMetal;
        [$data['metal_type_id']] = ReturnMetal::assert(ReturnMetal::PURCHASE, $data, $data['branch'] ?? null, PurchaseReturnWriter::itemIds($data));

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

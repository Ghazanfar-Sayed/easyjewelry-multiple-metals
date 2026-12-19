<?php

namespace App\Filament\Resources\Invoices\Pages;

use App\Filament\Resources\Invoices\InvoiceResource;
use App\Filament\Resources\Invoices\Schemas\InvoiceForm;
use App\Filament\Resources\Invoices\Support\DuplicateInvoiceNumberException;
use App\Filament\Resources\Invoices\Support\InvoiceSaver;
use App\Filament\Resources\Invoices\Support\ShowsPartyBalance;
use App\Filament\Resources\Invoices\Support\TransfersOtherBranchLines;
use App\Filament\Support\ChoosesBranchFirst;
use App\Filament\Support\CreatesFromReceivedEInvoice;
use App\Filament\Support\GuardsClosingDateOnCreate;
use App\Filament\Support\InvoiceMath;
use App\Filament\Support\ItemPicker;
use App\Services\Ai\AiDrafts;
use App\Support\DocumentMetal;
use App\Support\HedgeVoucherMessage;
use App\Support\InvoiceMetalRate;
use App\Support\Legacy;
use App\Support\LegacyAccess;
use App\Support\Metal;
use Filament\Actions\Action;
use Filament\Facades\Filament;
use Filament\Notifications\Notification;
use Filament\Resources\Pages\CreateRecord;
use Filament\Schemas\Schema;
use Illuminate\Contracts\Support\Htmlable;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Str;

/**
 * Metal Sales > Create Invoice (legacy createinvoice.php).
 *
 * Query parameters kept from the legacy page: ?branch= (the branch of the invoice; a user
 * with branch 0 picks it in the "Choose Branch" modal first), ?party= (preselected party)
 * and ?barcode= (tbl_item_barcode id preselected on the first line).
 * After saving the user lands on the print page /invoice?id=… like before.
 */
class CreateInvoice extends CreateRecord
{
    use ChoosesBranchFirst;
    use CreatesFromReceivedEInvoice; // e-invoicing W3: ?einvoice_inbound= (banner, header, linked on save)
    use GuardsClosingDateOnCreate;
    use ShowsPartyBalance;
    use TransfersOtherBranchLines;

    protected static string $resource = InvoiceResource::class;

    protected static function receivedEInvoiceType(): string
    {
        return 'invoice';
    }

    /** Keep Save/Cancel visible while scrolling long item lists. */
    public static bool $formActionsAreSticky = true;

    protected const LEGACY_PAGE = 'createinvoice';

    protected const MODE = InvoiceForm::RETAIL;

    public ?int $pageBranch = null;

    public ?int $presetParty = null;

    public ?int $presetBarcode = null;

    /** "Save and close" returns to the list instead of the print page. */
    public bool $closeAfterSave = false;

    /** PORT-ERA ADDITION: the AI Assistant draft this form was opened with (?ai_draft=), linked on save. */
    public ?string $aiDraft = null;

    /**
     * The invoice's one metal (App\Support\DocumentMetal) from ?metal=: a metal the branch trades, the branch's
     * only metal, or null while it is still to be chosen ($invoiceMetalNeeded). Saved as tbl_invoice.metal_type_id
     * (InvoiceSaver::create() checks it again, so a tampered value is refused there).
     */
    public ?int $invoiceMetal = null;

    /** True while the branch trades several metals and ?metal= named none of them (the page asks). */
    public bool $invoiceMetalNeeded = false;

    public static function canAccess(array $parameters = []): bool
    {
        return LegacyAccess::allows(static::LEGACY_PAGE);
    }

    public function mount(): void
    {
        $query = request()->query('branch');
        $this->pageBranch = ($query === null || $query === '') ? (Legacy::branch() ?: null) : (int) $query;
        $this->presetParty = ((int) request()->query('party')) ?: null;
        $this->presetBarcode = ((int) request()->query('barcode')) ?: null;

        // PORT-ERA ADDITION: a sales invoice the AI Assistant prepared (App\Services\Ai\AiDrafts)
        $draft = static::MODE === InvoiceForm::RETAIL ? AiDrafts::open(request()->query('ai_draft'), ['sales_invoice']) : null;
        if ($draft !== null) {
            $this->aiDraft = (string) request()->query('ai_draft');
            $this->pageBranch = (int) $draft['branch'];
            $this->presetParty = (int) $draft['party'];
        }

        // validatepermission(): a branch user may not open another branch's page.
        if ($this->pageBranch !== null && Legacy::branch() !== 0 && Legacy::branch() !== $this->pageBranch) {
            $this->redirect(Filament::getUrl());

            return;
        }

        $this->invoiceMetal = DocumentMetal::resolve($this->pageBranch, request()->query('metal'));
        $this->invoiceMetalNeeded = DocumentMetal::needsChoosing($this->pageBranch, request()->query('metal'));

        parent::mount();

        if ($draft !== null) {
            $this->fillFromAiDraft($draft);
        }
    }

    /**
     * The draft's header and lines on top of the form's own defaults; then every line and total is
     * computed by InvoiceMath exactly as when a person types them (the assistant never sets a price).
     */
    protected function fillFromAiDraft(array $draft): void
    {
        $state = $this->form->getRawState();
        $balance = fetchpartbal((int) $draft['party']);

        $state['party'] = (int) $draft['party'];
        $state['currency'] = $balance[3];
        $state['exchangerate'] = InvoiceMath::fmtRate($balance[5]);
        $state['date'] = $draft['date'];
        $state['invoicetype'] = (int) $draft['invoicetype'];
        $state['invoicerefnumber'] = (string) ($draft['invoicerefnumber'] ?? '');
        $state['memo'] = (string) ($draft['memo'] ?? '');
        if (! empty($draft['salesman'])) {
            $state['salesman'] = (int) $draft['salesman'];
        }

        $items = [];
        foreach ((array) ($draft['lines'] ?? []) as $line) {
            $info = ItemPicker::describe($line['pid'] ?? null);
            if ($info === null) {
                continue;
            }
            $barcoded = $info['barcodeable'] === 1;
            $items[(string) Str::uuid()] = [
                'pid' => $line['pid'],
                'item_id' => $info['item_id'],
                'item_details_id' => $info['item_details_id'],
                'barcodeable' => $info['barcodeable'],
                'taxable' => $info['taxable'],
                'karat' => $info['karat'],
                'description' => $info['description'],
                'purity' => InvoiceMath::fmtWeight($info['purity']),
                'quantity' => $barcoded ? 1 : ($line['quantity'] ?? 0),
                'gweight' => InvoiceMath::fmtWeight($barcoded ? $info['gweight'] : ($line['gross_g'] ?? 0)),
                'pweight' => InvoiceMath::fmtWeight($barcoded ? $info['pweight'] : ((float) ($line['gross_g'] ?? 0)) * $info['purity'] / 1000),
                // a retail line is priced by its selling price (the making follows from it): only a price
                // the user said is filled in, otherwise the salesperson types it
                'subtotal' => ($line['price'] ?? 0) > 0 ? InvoiceMath::fmtAmount($line['price']) : null,
                // a barcode's own stones, like picking it on the form (App\Support\Stones)
            ] + InvoiceForm::itemStones($info, $state['branch'] ?? null);
        }
        if ($items !== []) {
            $state['items'] = $items;
        }

        $state = InvoiceMath::recompute($state, $this->mathMode());
        $this->form->fill($state);
        // fill() rebuilds the repeater from its default row; the lines go into the state as they are
        if ($items !== []) {
            $this->data['items'] = $state['items'];
        }

        Notification::make()
            ->info()
            ->title('Filled in by the AI Assistant')
            ->body('Check the customer, every line, the making and the payment, complete what is empty, then save. Nothing is saved until you do.')
            ->persistent()
            ->send();
    }

    public function getTitle(): string|Htmlable
    {
        $number = $this->pageBranch ? InvoiceSaver::nextNumber($this->pageBranch) : null;

        return 'Create Invoice'.($number ? ' #'.$number : '');
    }

    /** @return array<int, string> id => name of the metals the page's branch trades (DocumentMetal::choices()) */
    public function invoiceMetalOptions(): array
    {
        return DocumentMetal::choices($this->pageBranch);
    }

    /** "Gold", "Silver", ... for the form; "-" while the metal is still to be chosen. */
    public function invoiceMetalLabel(): string
    {
        return $this->invoiceMetal === null ? '-' : DocumentMetal::label($this->invoiceMetal);
    }

    /** ChoosesBranchFirst: the "Choose Branch" modal goes on to the metal cards (one metal per invoice). */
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
        return $this->invoiceMetal;
    }

    /** A non-gold invoice's metal rate to start from (its metal's Metal Types rate, App\Support\InvoiceMetalRate); null on Gold. */
    public function invoiceMetalRate(): ?float
    {
        return InvoiceMetalRate::default($this->invoiceMetal);
    }

    public function form(Schema $schema): Schema
    {
        return InvoiceForm::configure($schema, static::MODE);
    }

    public function canCreateAnother(): bool
    {
        return false;
    }

    /** QuickBooks-style footer: Save and print · Save and close · Cancel. */
    protected function getFormActions(): array
    {
        return [
            $this->getCreateFormAction()->label(InvoiceResource::canPrint() ? 'Save and print' : 'Save'),
            Action::make('saveAndClose')
                ->visible(fn () => InvoiceResource::canPrint())
                ->label('Save and close')
                ->color('gray')
                ->keyBindings(['mod+shift+s'])
                ->action(function () {
                    $this->closeAfterSave = true;
                    $this->create();
                }),
            $this->getCancelFormAction(),
        ];
    }

    /** Recompute every line and the totals on the server (the browser only previews them). */
    protected function mutateFormDataBeforeCreate(array $data): array
    {
        // App\Support\DocumentMetal: the page's metal (null = InvoiceSaver falls back to the branch's / the lines' one);
        // a non-gold invoice's lines are priced at its metal rate (App\Support\InvoiceMetalRate, InvoiceMath header 'metalrate')
        $data['metal_type_id'] ??= $this->invoiceMetal;
        // the branch is chosen with the metal in the modal and locked on the form (InvoiceForm)
        if (Legacy::branch() === 0 && $this->pageBranch !== null) {
            $data['branch'] = $this->pageBranch;
        }
        $data = InvoiceMath::recompute($data, $this->mathMode());

        // App\Support\Metal: a branch only takes the items of the metals it trades
        Metal::assertTradedAt($data['branch'] ?? null, array_column((array) ($data['items'] ?? []), 'item_id'));

        return $data;
    }

    protected function resumeAfterTransferConfirmed(): void
    {
        $this->create();
    }

    protected function handleRecordCreation(array $data): Model
    {
        $this->guardBeforeSave($data);

        try {
            // PORT-ERA ADDITION: barcodes of another branch are transferred here first, once the user agrees
            $id = $this->saveTransferringOtherBranchLines($data, function (array $data) {
                $id = InvoiceSaver::create($data, $this->mathMode());
                AiDrafts::saved($this->aiDraft, 'tbl_invoice', $id);
                HedgeVoucherMessage::storeFromState('tbl_invoice', $id, $this->data); // only print_message

                return $id;
            });
        } catch (DuplicateInvoiceNumberException $e) {
            Notification::make()
                ->danger()
                ->title('Invoice #'.$e->invoiceId.' already exists')
                ->body('The invoice number was used by someone else meanwhile. Please save again.')
                ->send();

            $this->halt(shouldRollbackDatabaseTransaction: true);
        }

        return $this->getModel()::query()->findOrFail($id);
    }

    /** Legacy validatebutton(): a salesman (role 2) can only save a fully paid invoice. */
    protected function guardBeforeSave(array $data): void
    {
        if (Legacy::role() !== 2) {
            return;
        }

        $tolerance = 0.5 / (10 ** InvoiceMath::amountAccuracy());
        if (abs(InvoiceMath::num($data['totalpayment'] ?? 0) - InvoiceMath::num($data['total'] ?? 0)) > $tolerance) {
            Notification::make()
                ->danger()
                ->title('Payment incomplete')
                ->body('The total payment (payments + applied credit) must equal the invoice total.')
                ->send();

            $this->halt(shouldRollbackDatabaseTransaction: true);
        }
    }

    protected function mathMode(): string
    {
        return static::MODE === InvoiceForm::WHOLESALE ? InvoiceMath::WHOLESALE : InvoiceMath::RETAIL;
    }

    protected function getCreatedNotificationTitle(): ?string
    {
        return 'Invoice #'.$this->getRecord()->id.' saved';
    }

    /** Legacy: header("Location: invoice.php?id=…") — the print page. */
    protected function getRedirectUrl(): string
    {
        if ($this->closeAfterSave || ! InvoiceResource::canPrint()) {
            return $this->getResource()::getUrl('index');
        }

        return url('/admin/print/invoice/'.$this->getRecord()->id);
    }
}

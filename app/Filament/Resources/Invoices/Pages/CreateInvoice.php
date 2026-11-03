<?php

namespace App\Filament\Resources\Invoices\Pages;

use App\Exceptions\BranchStockPullException;
use App\Filament\Resources\Invoices\InvoiceResource;
use App\Filament\Resources\Invoices\Schemas\InvoiceForm;
use App\Filament\Resources\Invoices\Support\DuplicateInvoiceNumberException;
use App\Filament\Resources\Invoices\Support\InvoiceSaver;
use App\Filament\Resources\Invoices\Support\ShowsPartyBalance;
use App\Filament\Support\ChoosesBranchFirst;
use App\Filament\Support\GuardsClosingDateOnCreate;
use App\Filament\Support\InvoiceMath;
use App\Filament\Support\ItemPicker;
use App\Services\Ai\AiDrafts;
use App\Services\BranchStockPull;
use App\Support\Legacy;
use App\Support\LegacyAccess;
use Filament\Actions\Action;
use Filament\Notifications\Notification;
use Filament\Resources\Pages\CreateRecord;
use Filament\Schemas\Schema;
use Illuminate\Contracts\Support\Htmlable;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Facades\DB;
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
    use GuardsClosingDateOnCreate;
    use ShowsPartyBalance;

    protected static string $resource = InvoiceResource::class;

    /** Keep Save/Cancel visible while scrolling long item lists. */
    public static bool $formActionsAreSticky = true;

    protected const LEGACY_PAGE = 'createinvoice';

    protected const MODE = InvoiceForm::RETAIL;

    public ?int $pageBranch = null;

    public ?int $presetParty = null;

    public ?int $presetBarcode = null;

    /** "Save and close" returns to the list instead of the print page. */
    public bool $closeAfterSave = false;

    /** PORT-ERA ADDITION: the user agreed to transfer the lines of other branches (transferOnSaveAction()). */
    public bool $transferConfirmed = false;

    /** PORT-ERA ADDITION: the AI Assistant draft this form was opened with (?ai_draft=), linked on save. */
    public ?string $aiDraft = null;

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
            $this->redirect(url('/'));

            return;
        }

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
            ];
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

    /**
     * PORT-ERA ADDITION: the save found lines whose barcode is in another branch (picked as
     * "… · transfer on save", App\Services\BranchStockPull). Agreed: saved again, recording one
     * multiple transfer of them to the invoice branch together with the invoice.
     */
    public function transferOnSaveAction(): Action
    {
        return Action::make('transferOnSave')
            ->requiresConfirmation()
            ->icon('heroicon-o-arrows-right-left')
            ->modalHeading(fn () => 'Transfer '.count($this->foreignLines($this->data ?? [])).' item(s) to '.fetchbranchname($this->data['branch'] ?? 0).'?')
            ->modalDescription(fn () => 'Not in this branch: '.BranchStockPull::summary($this->foreignLines($this->data ?? []))
                .'. Saving records a transfer of them to '.fetchbranchname($this->data['branch'] ?? 0).', dated like the invoice, and sells them on this invoice.')
            ->modalSubmitActionLabel('Transfer and save')
            ->action(function () {
                $this->transferConfirmed = true;
                $this->create();
            });
    }

    /**
     * The lines' barcodes that are not in the invoice branch, by id.
     *
     * @return array<int, object>
     */
    protected function foreignLines(array $data): array
    {
        $ids = [];
        foreach ((array) ($data['items'] ?? []) as $line) {
            if ((int) ($line['barcodeable'] ?? 0) === 1) {
                $ids[] = $line['item_details_id'] ?? null;
            }
        }

        return BranchStockPull::foreign($ids, $data['branch'] ?? null);
    }

    /** The lines of the transferred barcodes sell their new copies in the invoice branch. */
    protected function withTransferred(array $data, array $map): array
    {
        foreach ((array) ($data['items'] ?? []) as $key => $line) {
            $old = (int) ($line['item_details_id'] ?? 0);
            if ((int) ($line['barcodeable'] ?? 0) === 1 && isset($map[$old])) {
                $data['items'][$key]['item_details_id'] = $map[$old];
                $data['items'][$key]['pid'] = ItemPicker::encode(ItemPicker::BARCODE, $map[$old]);
            }
        }

        return $data;
    }

    /** Recompute every line and the totals on the server (the browser only previews them). */
    protected function mutateFormDataBeforeCreate(array $data): array
    {
        return InvoiceMath::recompute($data, $this->mathMode());
    }

    protected function handleRecordCreation(array $data): Model
    {
        $this->guardBeforeSave($data);

        // PORT-ERA ADDITION: barcodes of another branch are transferred here first, once the user agrees
        $foreign = $this->foreignLines($data);
        $confirmed = $this->transferConfirmed;
        $this->transferConfirmed = false;
        if ($foreign !== [] && ! $confirmed) {
            filled($this->mountedActions) ? $this->replaceMountedAction('transferOnSave') : $this->mountAction('transferOnSave');
            $this->halt();
        }

        try {
            $id = DB::transaction(function () use ($data, $foreign) {
                if ($foreign !== []) {
                    $data = $this->withTransferred($data, BranchStockPull::pullMany(array_keys($foreign), (int) $data['branch'], $data['date'] ?? null));
                }
                $id = InvoiceSaver::create($data, $this->mathMode());
                AiDrafts::saved($this->aiDraft, 'tbl_invoice', $id);

                return $id;
            });
        } catch (DuplicateInvoiceNumberException $e) {
            Notification::make()
                ->danger()
                ->title('Invoice #'.$e->invoiceId.' already exists')
                ->body('The invoice number was used by someone else meanwhile. Please save again.')
                ->send();

            $this->halt(shouldRollbackDatabaseTransaction: true);
        } catch (BranchStockPullException $e) {
            // the transfer of the other branches' barcodes (no permission, closed period, sold meanwhile …)
            Notification::make()->danger()->title(BranchStockPullException::TITLE)->body($e->getMessage())->persistent()->send();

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

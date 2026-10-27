<?php

namespace App\Filament\Resources\Invoices\Pages;

use App\Filament\Resources\Invoices\InvoiceResource;
use App\Filament\Resources\Invoices\Schemas\InvoiceForm;
use App\Filament\Resources\Invoices\Support\DuplicateInvoiceNumberException;
use App\Filament\Resources\Invoices\Support\InvoiceSaver;
use App\Filament\Support\GuardsClosingDateOnCreate;
use App\Filament\Support\InvoiceMath;
use App\Support\Legacy;
use App\Support\LegacyAccess;
use App\Support\Metal;
use Filament\Actions\Action;
use Filament\Notifications\Notification;
use Filament\Resources\Pages\CreateRecord;
use Filament\Schemas\Schema;
use Illuminate\Contracts\Support\Htmlable;
use Illuminate\Database\Eloquent\Model;

/**
 * Metal Sales > Create Invoice (legacy createinvoice.php).
 *
 * Query parameters kept from the legacy page: ?branch= (the branch of the invoice; a user
 * with branch 0 picks it in the form instead of the old "choose branch" modal), ?party=
 * (preselected party) and ?barcode= (tbl_item_barcode id preselected on the first line).
 * After saving the user lands on the print page /invoice?id=… like before.
 */
class CreateInvoice extends CreateRecord
{
    use GuardsClosingDateOnCreate;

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

        // validatepermission(): a branch user may not open another branch's page.
        if ($this->pageBranch !== null && Legacy::branch() !== 0 && Legacy::branch() !== $this->pageBranch) {
            $this->redirect(url('/'));

            return;
        }

        parent::mount();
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

    /** Recompute every line and the totals on the server (the browser only previews them). */
    protected function mutateFormDataBeforeCreate(array $data): array
    {
        $data = InvoiceMath::recompute($data, $this->mathMode());

        // App\Support\Metal: a branch only takes the items of the metals it trades
        Metal::assertTradedAt($data['branch'] ?? null, array_column((array) ($data['items'] ?? []), 'item_id'));

        return $data;
    }

    protected function handleRecordCreation(array $data): Model
    {
        $this->guardBeforeSave($data);

        try {
            $id = InvoiceSaver::create($data, $this->mathMode());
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

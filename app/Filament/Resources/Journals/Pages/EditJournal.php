<?php

namespace App\Filament\Resources\Journals\Pages;

use App\Filament\Resources\Journals\JournalResource;
use App\Filament\Resources\Journals\Pages\Concerns\SavesJournalEntry;
use App\Filament\Resources\Journals\Schemas\JournalForm;
use App\Filament\Support\ExpenseMath;
use App\Filament\Support\GuardsClosingDateOnEdit;
use App\Filament\Support\GuardsEditConflict;
use App\Services\CorporateTaxService;
use App\Support\Legacy;
use App\Support\PurchaseFixingPremium;
use Filament\Actions\Action;
use Filament\Notifications\Notification;
use Filament\Resources\Pages\EditRecord;
use Illuminate\Contracts\Support\Htmlable;
use Illuminate\Database\Eloquent\Model;

/**
 * "Edit Journal" (legacy editjournal.php): the whole entry — header and every line — replaced through
 * App\Services\JournalEntryService::update(), which keeps the Journal # and the row ids it can.
 *
 * - The record is the entry's first row (any row id of the entry opens it, resolveRecord()), so the
 *   edit lock / token of GuardsEditConflict are the entry key's: EditGuard::token('journal', entry no).
 *   The service checks the same token again inside its transaction.
 * - Closing date: GuardsClosingDateOnEdit prompts for the password before the save; the stored
 *   checks are every row of the entry (closingStoredChecks()).
 * - The Corporate Tax provision and a Fixing & Premium premium (PurchaseFixingPremium) are refused
 *   on open (mount) and on save (the service).
 */
class EditJournal extends EditRecord
{
    use GuardsClosingDateOnEdit;
    use GuardsEditConflict;
    use SavesJournalEntry;

    /** Closing date: the document kind of App\Support\ClosingDate::DOCUMENTS. */
    protected static string $closingDocument = 'journal';

    protected static string $resource = JournalResource::class;

    /**
     * The Corporate Tax provision journal is changed only from the Corporate Tax page: opening its
     * Edit URL goes back to the list with the notification.
     */
    public function mount(int|string $record): void
    {
        if (($year = $this->journalService()->lockedYear($record)) !== null) {
            // the record only (no form fill, so no edit lock is claimed), then away
            $this->record = $this->resolveRecord($record);
            CorporateTaxService::notifyLocked($year);
            $this->redirect($this->getResource()::getUrl('index'));

            return;
        }
        // the premium of a Fixing & Premium voucher changes only with the voucher: back to its page
        if (($voucher = $this->journalService()->purchaseFixing($record)) !== null) {
            $this->record = $this->resolveRecord($record);
            Notification::make()->warning()->title('Locked journal')
                ->body(PurchaseFixingPremium::lockMessage($voucher))->persistent()->send();
            $this->redirect(PurchaseFixingPremium::voucherUrl($voucher, panel: true));

            return;
        }

        parent::mount($record);
    }

    protected function resolveRecord(int|string $key): Model
    {
        return $this->resolveEntryRecord($key);
    }

    public function getTitle(): string|Htmlable
    {
        return 'Edit Journal #'.$this->getRecord()->getKey();
    }

    /** Legacy redirected to viewjournals.php. */
    protected function getRedirectUrl(): string
    {
        return $this->getResource()::getUrl('index');
    }

    protected function getSavedNotificationTitle(): ?string
    {
        return 'Journal saved';
    }

    /** "Save changes": read-only while someone else has the entry open, and until it balances. */
    protected function getSaveFormAction(): Action
    {
        return parent::getSaveFormAction()
            ->label('Save')
            ->disabled(fn (): bool => $this->editLocked || ! JournalForm::balanced($this->data['lines'] ?? []))
            ->tooltip(fn (): ?string => $this->editLocked || JournalForm::balanced($this->data['lines'] ?? []) ? null : 'Debits and credits must balance first');
    }

    /** The closing date looks at every stored row of the entry, not only the first. */
    protected function closingStoredChecks(): array
    {
        return $this->journalStoredChecks($this->getRecord()->getKey());
    }

    /** The form is the entry (JournalEntryService::load()), not the first row. */
    protected function mutateFormDataBeforeFill(array $data): array
    {
        $entry = $this->journalService()->load($this->getRecord()->getKey());
        $date = substr((string) ($entry['date'] ?? ''), 0, 10);
        $amount = fn ($v) => (float) $v > 0 ? ExpenseMath::money($v) : null;

        return [
            'date' => ($date === '' || str_starts_with($date, '0000')) ? null : $date,
            'branch' => $entry['branch'] ?? null,
            'currency' => $entry['currency'] ?? 1,
            'exchangerate' => $entry['exchangerate'] ?? 1,
            'memo' => $entry['memo'] ?? '',
            'lines' => array_map(fn (array $line) => [
                'account' => $line['account'],
                'debit' => $amount($line['debit']),
                'credit' => $amount($line['credit']),
            ], $entry['lines'] ?? []),
        ];
    }

    protected function handleRecordUpdate(Model $record, array $data): Model
    {
        $this->journalWrite(fn () => $this->journalService()->update(
            $record->getKey(),
            // the branch is kept (the legacy edit page had no branch field)
            $this->journalHeader($data, withBranch: false),
            $this->journalLines($data),
            Legacy::userId(),
            $this->editToken,
        ));

        return $record->refresh();
    }
}

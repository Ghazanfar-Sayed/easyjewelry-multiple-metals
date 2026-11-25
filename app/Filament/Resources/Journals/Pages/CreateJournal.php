<?php

namespace App\Filament\Resources\Journals\Pages;

use App\Filament\Resources\Expenses\ExpenseResource;
use App\Filament\Resources\Journals\JournalResource;
use App\Filament\Resources\Journals\Pages\Concerns\SavesJournalEntry;
use App\Filament\Resources\Journals\Schemas\JournalForm;
use App\Filament\Support\ChoosesBranchFirst;
use App\Filament\Support\GuardsClosingDateOnCreate;
use App\Filament\Support\SavesAndNew;
use App\Models\Journal;
use App\Support\Legacy;
use Filament\Actions\Action;
use Filament\Notifications\Notification;
use Filament\Resources\Pages\CreateRecord;
use Illuminate\Database\Eloquent\Model;

/**
 * "Enter Journal" (legacy enterjournal.php), now a multi-line general journal entry posted through
 * App\Services\JournalEntryService::create() (validation, branch, closing date, pairing into
 * tbl_journal rows and the audit are all the service's).
 *
 * Closing date: GuardsClosingDateOnCreate asks for the closing-date password before the save
 * (beforeCreate); once unlocked, the service's own closing-date guard passes in the same request.
 */
class CreateJournal extends CreateRecord
{
    use ChoosesBranchFirst;
    use GuardsClosingDateOnCreate;
    use SavesJournalEntry;
    // PORT-ERA ADDITION: Save & Close / Save & New, both disabled until the entry balances
    use SavesAndNew {
        getCreateFormAction as saveAndCloseFormAction;
        getCreateAnotherFormAction as saveAndNewFormAction;
    }

    protected static string $resource = JournalResource::class;

    protected static ?string $title = 'Enter Journal';

    /** Legacy redirected to viewjournals.php. */
    protected function getRedirectUrl(): string
    {
        return $this->getResource()::getUrl('index');
    }

    protected function getCreatedNotificationTitle(): ?string
    {
        return 'Journal #'.$this->getRecord()?->getKey().' saved';
    }

    /** "Save & Close", disabled until the debits equal the credits (the service refuses it anyway). */
    protected function getCreateFormAction(): Action
    {
        return $this->balancedOnly($this->saveAndCloseFormAction());
    }

    /** PORT-ERA ADDITION: "Save & New", the same save (JournalEntryService::create()) then an empty entry. */
    protected function getCreateAnotherFormAction(): Action
    {
        return $this->balancedOnly($this->saveAndNewFormAction());
    }

    protected function balancedOnly(Action $action): Action
    {
        return $action
            ->disabled(fn (): bool => ! JournalForm::balanced($this->data['lines'] ?? []))
            ->tooltip(fn (): ?string => JournalForm::balanced($this->data['lines'] ?? []) ? null : 'Debits and credits must balance first');
    }

    /** PORT-ERA ADDITION: Save & New keeps the branch (the page's ?branch= is gone in a Livewire call), currency and rate. */
    protected function preserveFormDataWhenCreatingAnother(array $data): array
    {
        return array_intersect_key($data, array_flip(['branch', 'currency', 'exchangerate']));
    }

    /** validatepermission(): a branch user only posts to their own branch. */
    protected function mutateFormDataBeforeCreate(array $data): array
    {
        if (ExpenseResource::branchForbidden($data['branch'] ?? null)) {
            Notification::make()->danger()->title('You cannot enter journals for another branch')->send();
            $this->halt();
        }

        return $data;
    }

    protected function handleRecordCreation(array $data): Model
    {
        $entryNo = $this->journalWrite(fn () => $this->journalService()->create(
            $this->journalHeader($data),
            $this->journalLines($data),
            Legacy::userId(),
        ));

        return Journal::query()->findOrFail($entryNo);
    }
}

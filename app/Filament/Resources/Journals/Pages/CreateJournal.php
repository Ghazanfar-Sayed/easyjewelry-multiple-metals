<?php

namespace App\Filament\Resources\Journals\Pages;

use App\Filament\Resources\Expenses\ExpenseResource;
use App\Filament\Resources\Journals\JournalResource;
use App\Filament\Resources\Journals\Pages\Concerns\SavesJournalEntry;
use App\Filament\Resources\Journals\Schemas\JournalForm;
use App\Filament\Support\ChoosesBranchFirst;
use App\Filament\Support\GuardsClosingDateOnCreate;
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

    protected static string $resource = JournalResource::class;

    protected static ?string $title = 'New general journal entry';

    protected static bool $canCreateAnother = false;

    /** Legacy redirected to viewjournals.php. */
    protected function getRedirectUrl(): string
    {
        return $this->getResource()::getUrl('index');
    }

    protected function getCreatedNotificationTitle(): ?string
    {
        return 'Journal posted';
    }

    /** "Post journal entry", disabled until the debits equal the credits (the service refuses it anyway). */
    protected function getCreateFormAction(): Action
    {
        return parent::getCreateFormAction()
            ->label('Post journal entry')
            ->disabled(fn (): bool => ! JournalForm::balanced($this->data['lines'] ?? []))
            ->tooltip(fn (): ?string => JournalForm::balanced($this->data['lines'] ?? []) ? null : 'Debits and credits must balance first');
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

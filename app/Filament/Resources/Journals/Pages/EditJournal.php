<?php

namespace App\Filament\Resources\Journals\Pages;

use App\Filament\Resources\Journals\JournalResource;
use App\Filament\Support\ExpenseMath;
use App\Filament\Support\GuardsClosingDateOnEdit;
use App\Filament\Support\GuardsEditConflict;
use App\Services\CorporateTaxService;
use App\Support\Legacy;
use Filament\Resources\Pages\EditRecord;
use Filament\Support\Exceptions\Halt;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Facades\DB;

/**
 * "Edit Journal" (legacy editjournal.php, ported EditjournalController).
 */
class EditJournal extends EditRecord
{
    use GuardsEditConflict;
    use GuardsClosingDateOnEdit;

    /** Closing date: the document kind of App\Support\ClosingDate::DOCUMENTS. */
    protected static string $closingDocument = 'journal';

    protected static string $resource = JournalResource::class;

    protected static ?string $title = 'Edit Journal';

    /**
     * The Corporate Tax provision journal is changed only from the Corporate Tax page: opening its
     * Edit URL goes back to the list with the notification.
     */
    public function mount(int|string $record): void
    {
        if (($year = CorporateTaxService::lockedJournal($record)) !== null) {
            // the record only (no form fill, so no edit lock is claimed), then away
            $this->record = $this->resolveRecord($record);
            CorporateTaxService::notifyLocked($year);
            $this->redirect($this->getResource()::getUrl('index'));

            return;
        }

        parent::mount($record);
    }

    /** Legacy redirected to viewjournals.php. */
    protected function getRedirectUrl(): string
    {
        return $this->getResource()::getUrl('index');
    }

    /** The legacy edit page's JavaScript prefill: from/to become "P-<id>" when the party flag is set. */
    protected function mutateFormDataBeforeFill(array $data): array
    {
        $data['from_account'] = JournalResource::sideValue($data['from_account'] ?? 0, $data['from_party'] ?? 0);
        $data['to_account'] = JournalResource::sideValue($data['to_account'] ?? 0, $data['to_party'] ?? 0);
        if (str_starts_with((string) ($data['date'] ?? ''), '0000-00-00')) {
            $data['date'] = null;
        }
        $data['amount'] = ExpenseMath::money($data['amount'] ?? 0);

        return $data;
    }

    protected function mutateFormDataBeforeSave(array $data): array
    {
        return CreateJournal::normalize($data);
    }

    /** Copy of EditjournalController::store(). */
    protected function handleRecordUpdate(Model $record, array $data): Model
    {
        // posted while this form was open
        if (($year = CorporateTaxService::lockedJournal($record->getKey())) !== null) {
            CorporateTaxService::notifyLocked($year, 'Not saved !');

            throw new Halt;
        }

        $edited_at = date('Y-m-d', strtotime(str_replace('/', '-', date('d/m/Y')))).' '.date('H:i:s');

        $before = captureJournalState((int) $record->id);

        DB::transaction(fn () => DB::table('tbl_journal')->where('id', (int) $record->id)->update([
            'date' => todbdate($data['date']),
            'from_account' => $data['from_account'],
            'to_account' => $data['to_account'],
            'from_party' => $data['from_party'],
            'to_party' => $data['to_party'],
            'currency' => $data['currency'],
            'exchangerate' => $data['exchangerate'],
            'memo' => $data['memo'],
            'amount' => $data['amount'],
            'editor' => Legacy::userId(),
            'edited_at' => $edited_at,
        ]));
        recordJournalAudit((int) $record->id, 'Edited', Legacy::userId(), $before);

        return $record->refresh();
    }
}

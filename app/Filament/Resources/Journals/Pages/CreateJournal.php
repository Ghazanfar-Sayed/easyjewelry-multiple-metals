<?php

namespace App\Filament\Resources\Journals\Pages;

use App\Filament\Resources\Expenses\ExpenseResource;
use App\Filament\Resources\Journals\JournalResource;
use App\Filament\Support\ChoosesBranchFirst;
use App\Filament\Support\ExpenseMath;
use App\Filament\Support\GuardsClosingDateOnCreate;
use App\Models\Journal;
use App\Support\Legacy;
use Filament\Notifications\Notification;
use Filament\Resources\Pages\CreateRecord;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Facades\DB;

/**
 * "Enter Journal" (legacy enterjournal.php, ported EnterjournalController::store()).
 */
class CreateJournal extends CreateRecord
{
    use ChoosesBranchFirst;
    use GuardsClosingDateOnCreate;

    protected static string $resource = JournalResource::class;

    protected static ?string $title = 'Enter Journal';

    protected static bool $canCreateAnother = false;

    /** Legacy redirected to viewjournals.php. */
    protected function getRedirectUrl(): string
    {
        return $this->getResource()::getUrl('index');
    }

    /** validatepermission() + the legacy "P-" parsing of the combined selects. */
    protected function mutateFormDataBeforeCreate(array $data): array
    {
        if (ExpenseResource::branchForbidden($data['branch'] ?? null)) {
            Notification::make()->danger()->title('You cannot enter journals for another branch')->send();
            $this->halt();
        }

        return self::normalize($data);
    }

    /**
     * Shared with EditJournal. Legacy:
     *   $from_party = strpos($from, 'P') !== false ? 1 : 0;  $from_account = str_replace('P-', '', $from);
     */
    public static function normalize(array $data): array
    {
        $from = (string) ($data['from_account'] ?? '');
        $to = (string) ($data['to_account'] ?? '');

        $data['from_party'] = JournalResource::isParty($from) ? 1 : 0;
        $data['to_party'] = JournalResource::isParty($to) ? 1 : 0;
        $data['from_account'] = JournalResource::sideId($from);
        $data['to_account'] = JournalResource::sideId($to);
        $data['currency'] = (int) ($data['currency'] ?? 0);
        $data['exchangerate'] = ExpenseMath::toFloat($data['exchangerate'] ?? 0);
        $data['memo'] = (string) ($data['memo'] ?? '');
        $data['amount'] = ExpenseMath::toFloat($data['amount'] ?? 0);

        return $data;
    }

    /** Copy of EnterjournalController::store(). */
    protected function handleRecordCreation(array $data): Model
    {
        $created_at = date('Y-m-d', strtotime(str_replace('/', '-', date('d/m/Y')))).' '.date('H:i:s');

        $id = DB::transaction(fn () => DB::table('tbl_journal')->insertGetId([
            'date' => todbdate($data['date']),
            'from_account' => $data['from_account'],
            'to_account' => $data['to_account'],
            'from_party' => $data['from_party'],
            'to_party' => $data['to_party'],
            'currency' => $data['currency'],
            'exchangerate' => $data['exchangerate'],
            'memo' => $data['memo'],
            'amount' => $data['amount'],
            'creator' => Legacy::userId(),
            'created_at' => $created_at,
            'branch' => (int) ($data['branch'] ?? 0),
        ]));
        recordJournalAudit($id, 'Added', Legacy::userId());

        return Journal::query()->findOrFail($id);
    }
}

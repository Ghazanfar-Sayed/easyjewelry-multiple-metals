<?php

namespace App\Filament\Resources\FixMetals\Pages;

use App\Filament\Resources\FixMetals\FixMetalResource;
use App\Filament\Resources\FixMetals\Schemas\FixMetalForm;
use App\Filament\Support\GuardsClosingDateOnEdit;
use App\Filament\Support\ReportsLedgerRefusal;
use App\Filament\Support\TransactionMath;
use App\Services\GoldLedger\GoldLedger;
use App\Support\GoldLedger\SourceType;
use App\Support\Legacy;
use Filament\Resources\Pages\EditRecord;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Facades\DB;

/**
 * Edit Fixing (legacy editfixing.php, EditfixingController::store()).
 */
class EditFixMetal extends EditRecord
{
    use GuardsClosingDateOnEdit;
    use ReportsLedgerRefusal;

    /** Closing date: the document kind of App\Support\ClosingDate::DOCUMENTS. */
    protected static string $closingDocument = 'fix_metal';

    protected static string $resource = FixMetalResource::class;

    protected static ?string $title = 'Edit Fixing';

    /** validatepermission(): a branch user cannot open another branch's fixing. */
    protected function authorizeAccess(): void
    {
        parent::authorizeAccess();

        validatepermission(Legacy::sessionBranch(), $this->getRecord()->branch);
    }

    protected function mutateFormDataBeforeFill(array $data): array
    {
        $data['date'] = TransactionMath::fillDate($data['date'] ?? null);
        $data['party'] = (int) ($data['party'] ?? 0);
        $data['type'] = (int) ($data['type'] ?? 0);

        return $data;
    }

    protected function handleRecordUpdate(Model $record, array $data): Model
    {
        return DB::transaction(function () use ($record, $data) {
            DB::statement("SET time_zone = '+04:00'");

            $before = captureFixMetalState($record->getKey());

            // Legacy re-stamped branch and creator on every edit.
            $record->update(FixMetalForm::columns($data) + [
                'branch' => (int) $record->branch,
                'creator' => Legacy::userId(),
            ]);
            recordFixMetalAudit($record->getKey(), 'Edited', Legacy::userId(), $before);

            GoldLedger::sync(SourceType::FIXING, (int) $record->getKey()); // gold ledger (README "Gold ledger")

            return $record;
        });
    }

    /** Legacy redirected to viewfixings.php. */
    protected function getRedirectUrl(): ?string
    {
        return $this->getResource()::getUrl('index');
    }
}

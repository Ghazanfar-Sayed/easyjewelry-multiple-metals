<?php

namespace App\Filament\Resources\FixMetals\Pages;

use App\Filament\Resources\FixMetals\FixMetalResource;
use App\Filament\Resources\FixMetals\Schemas\FixMetalForm;
use App\Filament\Support\ChoosesBranchFirst;
use App\Filament\Support\GuardsClosingDateOnCreate;
use App\Filament\Support\SavesAndNew;
use App\Filament\Support\TransactionMath;
use App\Support\Legacy;
use Filament\Resources\Pages\CreateRecord;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Facades\DB;

/**
 * Fix Metal (legacy fixmetal.php, FixmetalController::store()).
 */
class CreateFixMetal extends CreateRecord
{
    use ChoosesBranchFirst;
    use GuardsClosingDateOnCreate;
    use SavesAndNew; // PORT-ERA ADDITION: Save & Close (-> list, as before) / Save & New

    protected static string $resource = FixMetalResource::class;

    protected static ?string $title = 'Fix Metal';

    /** Legacy redirected to viewfixings.php. */
    protected function getRedirectUrl(): string
    {
        return $this->getResource()::getUrl('index');
    }

    /** PORT-ERA ADDITION: "Fixing #N saved" (the Save & New notice links to its view page). */
    protected function getCreatedNotificationTitle(): ?string
    {
        return 'Fixing #'.$this->getRecord()->getKey().' saved';
    }

    /**
     * PORT-ERA ADDITION: Save & New keeps the branch the fixing was saved in (the ?branch= default is
     * not there in a Livewire request); everything else starts again from its default (next number,
     * today, the live ounce rate).
     */
    protected function preserveFormDataWhenCreatingAnother(array $data): array
    {
        return array_key_exists('branch', $data) ? ['branch' => $data['branch']] : [];
    }

    protected function handleRecordCreation(array $data): Model
    {
        abort_unless(TransactionMath::branchAllowed($data['branch'] ?? null), 403);

        return DB::transaction(function () use ($data) {
            DB::statement("SET time_zone = '+04:00'");

            $record = new ($this->getModel())(FixMetalForm::columns($data) + [
                'branch' => (int) $data['branch'],
                'creator' => Legacy::userId(),
            ]);
            $record->save();
            recordFixMetalAudit($record->getKey(), 'Added', Legacy::userId());

            return $record;
        });
    }
}

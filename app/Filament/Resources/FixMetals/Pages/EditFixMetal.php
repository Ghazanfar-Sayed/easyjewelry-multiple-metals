<?php

namespace App\Filament\Resources\FixMetals\Pages;

use App\Filament\Resources\FixMetals\FixMetalResource;
use App\Filament\Resources\FixMetals\Schemas\FixMetalForm;
use App\Filament\Resources\Support\DocumentViewActions;
use App\Filament\Support\GuardsClosingDateOnEdit;
use App\Filament\Support\GuardsEditConflict;
use App\Filament\Support\TransactionMath;
use App\Support\DocumentFixing;
use App\Support\HedgeVoucherMessage;
use App\Support\Legacy;
use App\Support\Metal;
use Filament\Notifications\Notification;
use Filament\Resources\Pages\EditRecord;
use Filament\Support\Exceptions\Halt;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Facades\DB;

/**
 * Edit Fixing (legacy editfixing.php, EditfixingController::store()).
 */
class EditFixMetal extends EditRecord
{
    use GuardsEditConflict;
    use GuardsClosingDateOnEdit;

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

    /** A fixing raised by a bill / invoice / opening changes with that document only: its View page instead. */
    public function mount(int|string $record): void
    {
        parent::mount($record);

        if (($owner = DocumentFixing::owner($this->getRecord())) !== null) {
            Notification::make()->warning()->title('Not editable')->body(DocumentFixing::lockMessage($owner))->send();
            $this->redirect($this->getResource()::getUrl('view', ['record' => $this->getRecord()]));
        }
    }

    protected function mutateFormDataBeforeFill(array $data): array
    {
        $data['date'] = TransactionMath::fillDate($data['date'] ?? null);
        $data['party'] = (int) ($data['party'] ?? 0);
        $data['type'] = (int) ($data['type'] ?? 0);
        $data['metal_type_id'] = Metal::normalise($data['metal_type_id'] ?? null);
        $data[HedgeVoucherMessage::FIELD] = HedgeVoucherMessage::fill($data[HedgeVoucherMessage::FIELD] ?? null);

        return $data;
    }

    protected function handleRecordUpdate(Model $record, array $data): Model
    {
        if (($owner = DocumentFixing::owner($record)) !== null) {
            Notification::make()->danger()->title('Not saved !')->body(DocumentFixing::lockMessage($owner))->persistent()->send();

            throw new Halt;
        }

        return DB::transaction(function () use ($record, $data) {
            DB::statement("SET time_zone = '+04:00'");

            $before = captureFixMetalState($record->getKey());

            // Legacy re-stamped branch and creator on every edit.
            $record->update(FixMetalForm::columns($data) + [
                'branch' => (int) $record->branch,
                'creator' => Legacy::userId(),
            ]);
            recordFixMetalAudit($record->getKey(), 'Edited', Legacy::userId(), $before);

            return $record;
        });
    }

    protected function getHeaderActions(): array
    {
        return [
            DocumentViewActions::hedgeVoucher('fixing', (int) $this->getRecord()->getKey()),
        ];
    }

    /** Legacy redirected to viewfixings.php. */
    protected function getRedirectUrl(): ?string
    {
        return $this->getResource()::getUrl('index');
    }
}

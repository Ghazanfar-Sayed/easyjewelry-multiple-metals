<?php

namespace App\Filament\Resources\PurchaseFixings\Pages;

use App\Filament\Resources\PurchaseFixings\PurchaseFixingResource;
use App\Filament\Resources\PurchaseFixings\Support\PurchaseFixingWriter;
use App\Filament\Support\GuardsClosingDateOnEdit;
use App\Filament\Support\TransactionMath;
use App\Support\Legacy;
use App\Support\Metal;
use Filament\Resources\Pages\EditRecord;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Facades\DB;

/**
 * Edit Purchase Fixing (the Classic /editpurchasefixing, EditpurchasefixingController::store()).
 */
class EditPurchaseFixing extends EditRecord
{
    use GuardsClosingDateOnEdit;

    /** Closing date: the document kind of App\Support\ClosingDate::DOCUMENTS. */
    protected static string $closingDocument = 'purchase_fixing';

    protected static string $resource = PurchaseFixingResource::class;

    protected static ?string $title = 'Edit Fixing & Premium';

    /** validatepermission(): a branch user cannot open another branch's voucher. */
    protected function authorizeAccess(): void
    {
        parent::authorizeAccess();

        validatepermission(Legacy::sessionBranch(), $this->getRecord()->branch);
    }

    protected function mutateFormDataBeforeFill(array $data): array
    {
        $data['date'] = TransactionMath::fillDate($data['date'] ?? null);
        $data['reference_date'] = TransactionMath::fillDate($data['reference_date'] ?? null);
        $data['due_date'] = TransactionMath::fillDate($data['due_date'] ?? null);
        $data['party'] = (int) ($data['party'] ?? 0);
        $data['fixing_type'] = (int) ($data['fixing_type'] ?? 1);
        $data['position'] = (int) ($data['position'] ?? 1);
        $data['metal_type_id'] = Metal::normalise($data['metal_type_id'] ?? null);

        // the voucher's payments, in the repeater's shape (PurchaseFixingWriter)
        return $data + PurchaseFixingWriter::load((int) $this->getRecord()->getKey());
    }

    protected function handleRecordUpdate(Model $record, array $data): Model
    {
        return DB::transaction(function () use ($record, $data) {
            DB::statement("SET time_zone = '+04:00'");

            PurchaseFixingWriter::update((int) $record->getKey(), PurchaseFixingWriter::normalize($data, 'edit'), Legacy::userId());

            return $record->refresh();
        });
    }

    /** Legacy redirected to viewpurchasefixings. */
    protected function getRedirectUrl(): ?string
    {
        return $this->getResource()::getUrl('index');
    }
}

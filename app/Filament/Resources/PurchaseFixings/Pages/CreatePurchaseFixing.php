<?php

namespace App\Filament\Resources\PurchaseFixings\Pages;

use App\Filament\Resources\PurchaseFixings\PurchaseFixingResource;
use App\Filament\Resources\PurchaseFixings\Support\PurchaseFixingWriter;
use App\Filament\Support\ChoosesBranchFirst;
use App\Filament\Support\GuardsClosingDateOnCreate;
use App\Filament\Support\SavesAndNew;
use App\Filament\Support\TransactionMath;
use App\Models\PurchaseFixing;
use App\Support\Legacy;
use Filament\Resources\Pages\CreateRecord;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Facades\DB;

/**
 * Purchase Fixing (the Classic /purchasefixing, PurchasefixingController::store()).
 */
class CreatePurchaseFixing extends CreateRecord
{
    use ChoosesBranchFirst;
    use GuardsClosingDateOnCreate;
    use SavesAndNew; // PORT-ERA ADDITION: Save & Close (-> list) / Save & New

    protected static string $resource = PurchaseFixingResource::class;

    protected static ?string $title = 'Fixing & Premium';

    /** Legacy redirected to viewpurchasefixings. */
    protected function getRedirectUrl(): string
    {
        return $this->getResource()::getUrl('index');
    }

    /** PORT-ERA ADDITION: "Purchase Fixing PFS-N saved" (the Save & New notice links to its view page). */
    protected function getCreatedNotificationTitle(): ?string
    {
        return 'Fixing & Premium '.PurchaseFixing::number($this->getRecord()->getKey()).' saved';
    }

    /** Save & New keeps the branch the voucher was saved in; everything else starts fresh. */
    protected function preserveFormDataWhenCreatingAnother(array $data): array
    {
        return array_key_exists('branch', $data) ? ['branch' => $data['branch']] : [];
    }

    protected function handleRecordCreation(array $data): Model
    {
        abort_unless(TransactionMath::branchAllowed($data['branch'] ?? null), 403);

        return DB::transaction(function () use ($data) {
            DB::statement("SET time_zone = '+04:00'");

            $id = PurchaseFixingWriter::create(PurchaseFixingWriter::normalize($data, 'create'), Legacy::userId());

            return PurchaseFixing::findOrFail($id);
        });
    }
}

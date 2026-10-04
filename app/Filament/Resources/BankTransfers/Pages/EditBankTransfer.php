<?php

namespace App\Filament\Resources\BankTransfers\Pages;

use App\Filament\Resources\BankTransfers\BankTransferResource;
use App\Filament\Resources\BankTransfers\Schemas\BankTransferForm;
use App\Filament\Support\TransactionMath;
use Filament\Resources\Pages\EditRecord;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Facades\DB;

/**
 * Edit Bank Transfer (legacy edittransferbt.php, EdittransferbtController::store()).
 * No branch check, exactly like the legacy page.
 */
class EditBankTransfer extends EditRecord
{
    protected static string $resource = BankTransferResource::class;

    protected static ?string $title = 'Edit Bank Transfer';

    protected function mutateFormDataBeforeFill(array $data): array
    {
        $data['date'] = TransactionMath::fillDate($data['date'] ?? null);

        return $data;
    }

    protected function handleRecordUpdate(Model $record, array $data): Model
    {
        return DB::transaction(function () use ($record, $data) {
            DB::statement("SET time_zone = '+04:00'");

            $before = captureBankTransferState($record->getKey());
            $record->update(BankTransferForm::columns($data));
            recordBankTransferAudit($record->getKey(), 'Edited', \App\Support\Legacy::userId(), $before);

            return $record;
        });
    }

    /** Legacy redirected to viewtransfersbt.php. */
    protected function getRedirectUrl(): ?string
    {
        return $this->getResource()::getUrl('index');
    }
}

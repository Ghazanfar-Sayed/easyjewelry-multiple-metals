<?php

namespace App\Filament\Resources\BankTransfers\Pages;

use App\Filament\Resources\BankTransfers\BankTransferResource;
use App\Filament\Resources\BankTransfers\Schemas\BankTransferForm;
use App\Support\Legacy;
use Filament\Resources\Pages\CreateRecord;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Facades\DB;

/**
 * Enter Bank Transfer (legacy entertransferbt.php, EntertransferbtController::store()).
 */
class CreateBankTransfer extends CreateRecord
{
    protected static string $resource = BankTransferResource::class;

    protected static ?string $title = 'Enter Bank Transfer';

    public function canCreateAnother(): bool
    {
        return false;
    }

    /** Legacy redirected to viewtransfersbt.php. */
    protected function getRedirectUrl(): string
    {
        return $this->getResource()::getUrl('index');
    }

    protected function handleRecordCreation(array $data): Model
    {
        return DB::transaction(function () use ($data) {
            DB::statement("SET time_zone = '+04:00'");

            $record = new ($this->getModel())(BankTransferForm::columns($data) + [
                'creator' => Legacy::userId(),
            ]);
            $record->save();
            recordBankTransferAudit($record->getKey(), 'Added', Legacy::userId());

            return $record;
        });
    }
}

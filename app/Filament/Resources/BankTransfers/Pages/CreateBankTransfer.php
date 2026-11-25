<?php

namespace App\Filament\Resources\BankTransfers\Pages;

use App\Filament\Resources\BankTransfers\BankTransferResource;
use App\Filament\Resources\BankTransfers\Schemas\BankTransferForm;
use App\Filament\Support\GuardsClosingDateOnCreate;
use App\Filament\Support\SavesAndNew;
use App\Support\ClosingDate;
use App\Support\Legacy;
use Filament\Resources\Pages\CreateRecord;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Facades\DB;

/**
 * Enter Bank Transfer (legacy entertransferbt.php, EntertransferbtController::store()).
 *
 * PORT-ERA ADDITION: Save & Close (to the list, as the legacy Save) / Save & New (a fresh form: next
 * number, today's date, rate 1; the notification links to the transfer's view page) — SavesAndNew.
 */
class CreateBankTransfer extends CreateRecord
{
    use GuardsClosingDateOnCreate;
    use SavesAndNew;

    protected static string $resource = BankTransferResource::class;

    protected static ?string $title = 'Enter Bank Transfer';

    /** Closing date: a bank transfer's branch is the branch of its "from" account (tbl_bank_transfer.branch is never set). */
    protected function closingChecks(array $state, array $stored): array
    {
        return ClosingDate::at($state['date'] ?? null, ClosingDate::instance()->accountBranch($state['from_bank_account'] ?? null));
    }

    /** PORT-ERA ADDITION: "Bank Transfer #N saved" (Save & Close and Save & New). */
    protected function getCreatedNotificationTitle(): ?string
    {
        return 'Bank Transfer #'.$this->getRecord()?->getKey().' saved';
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

<?php

namespace App\Filament\Resources\BankTransfers\Pages;

use App\Filament\Resources\BankTransfers\BankTransferResource;
use App\Filament\Resources\BankTransfers\Schemas\BankTransferForm;
use App\Filament\Support\GuardsClosingDateOnEdit;
use App\Filament\Support\GuardsEditConflict;
use App\Filament\Support\TransactionMath;
use App\Support\ClosingDate;
use Filament\Resources\Pages\EditRecord;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Facades\DB;

/**
 * Edit Bank Transfer (legacy edittransferbt.php, EdittransferbtController::store()).
 * No branch check, exactly like the legacy page.
 */
class EditBankTransfer extends EditRecord
{
    use GuardsEditConflict;
    use GuardsClosingDateOnEdit;

    /** Closing date: the document kind of App\Support\ClosingDate::DOCUMENTS. */
    protected static string $closingDocument = 'bank_transfer';

    protected static string $resource = BankTransferResource::class;

    protected static ?string $title = 'Edit Bank Transfer';

    /** Closing date: a bank transfer's branch is the branch of its "from" account (tbl_bank_transfer.branch is never set). */
    protected function closingChecks(array $state, array $stored): array
    {
        return ClosingDate::at($state['date'] ?? null, ClosingDate::instance()->accountBranch($state['from_bank_account'] ?? null));
    }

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

<?php

namespace App\Filament\Resources\BankTransfers\Actions;

use App\Filament\Resources\BankTransfers\Schemas\BankTransferForm;
use App\Filament\Support\ClosingDateFields;
use App\Filament\Support\EditGuardField;
use App\Filament\Support\TransactionMath;
use App\Models\BankTransfer;
use App\Support\ClosingDate;
use App\Support\Legacy;
use Filament\Actions\Action;
use Filament\Actions\CreateAction;
use Filament\Actions\EditAction;
use Filament\Notifications\Notification;
use Filament\Support\Icons\Heroicon;
use Illuminate\Support\Facades\DB;

/**
 * PORT-ERA ADDITION: Enter / Edit Bank Transfer in a modal, like Enter Currency Transaction (legacy
 * entertransferbt.php / edittransferbt.php, EntertransferbtController::store() / EdittransferbtController::store()).
 *
 *  - Enter Transfer: header action of the list (links: ?action=create);
 *  - Edit: row action of the list and header action of the view page (links: the view page ?action=edit);
 *  - Save & Close (Ctrl+S) / Save & New (Ctrl+Shift+S: a fresh form, next number, today's date);
 *  - a date in a closed period needs the closing-date password field of the form (App\Support\ClosingDate);
 *    a bank transfer's branch is the branch of its "from" account (tbl_bank_transfer.branch is never set);
 *  - concurrent edits are refused (EditGuardField, document "bank_transfer");
 *  - the saved notification links to the printable voucher.
 */
class BankTransferActions
{
    public static function create(): CreateAction
    {
        return CreateAction::make()
            ->label('Enter Transfer')
            ->color('warning')
            ->model(BankTransfer::class)
            ->modalHeading('Enter Bank Transfer')
            ->modalWidth('4xl')
            ->modalSubmitAction(fn (Action $action) => $action->label('Save & Close')->keyBindings(['mod+s']))
            ->createAnother()
            ->createAnotherAction(fn (Action $action) => $action->label('Save & New')->keyBindings(['mod+shift+s']))
            ->using(function (array $data, CreateAction $action) {
                if (! ClosingDateFields::authorize(self::closingChecks($data), $data['closing_password'] ?? null)) {
                    $action->halt();
                }

                return self::store($data);
            })
            ->successNotification(fn (Notification $notification, BankTransfer $record) => self::saved($notification, $record));
    }

    public static function edit(): EditAction
    {
        return EditGuardField::configure(EditAction::make(), 'bank_transfer')
            ->color('warning')
            ->modalHeading(fn (BankTransfer $record) => 'Edit Bank Transfer #'.$record->getKey())
            ->modalSubmitActionLabel('Save')
            ->modalWidth('4xl')
            ->mutateRecordDataUsing(function (array $data) {
                $data['date'] = TransactionMath::fillDate($data['date'] ?? null);

                return EditGuardField::fill($data, 'bank_transfer', $data['id']);
            })
            ->using(function (BankTransfer $record, array $data, EditAction $action) {
                $checks = array_merge(ClosingDate::instance()->documentChecks('bank_transfer', $record->getKey()), self::closingChecks($data));
                if (! ClosingDateFields::authorize($checks, $data['closing_password'] ?? null)) {
                    $action->halt();
                }
                EditGuardField::guard($action, 'bank_transfer', $record->getKey(), $data);

                return self::update($record, $data);
            })
            ->successNotification(fn (Notification $notification, BankTransfer $record) => self::saved($notification, $record));
    }

    /** EntertransferbtController::store() and the "Added" audit row. */
    public static function store(array $data): BankTransfer
    {
        return DB::transaction(function () use ($data) {
            DB::statement("SET time_zone = '+04:00'");

            $record = new BankTransfer(BankTransferForm::columns($data) + ['creator' => Legacy::userId()]);
            $record->save();
            recordBankTransferAudit($record->getKey(), 'Added', Legacy::userId());

            return $record;
        });
    }

    /** EdittransferbtController::store() and the "Edited" audit row. */
    public static function update(BankTransfer $record, array $data): BankTransfer
    {
        return DB::transaction(function () use ($record, $data) {
            DB::statement("SET time_zone = '+04:00'");

            $before = captureBankTransferState($record->getKey());
            $record->update(BankTransferForm::columns($data));
            recordBankTransferAudit($record->getKey(), 'Edited', Legacy::userId(), $before);

            return $record;
        });
    }

    /** The new date in the branch of the "from" account. */
    private static function closingChecks(array $data): array
    {
        return ClosingDate::at($data['date'] ?? null, ClosingDate::instance()->accountBranch($data['from_bank_account'] ?? null));
    }

    /** "Bank Transfer #N saved", with the voucher. */
    private static function saved(Notification $notification, BankTransfer $record): Notification
    {
        return $notification
            ->title('Bank Transfer #'.$record->getKey().' saved')
            ->actions([
                Action::make('print')
                    ->label('Print voucher')
                    ->icon(Heroicon::OutlinedPrinter)
                    ->color('success')
                    ->url(route('admin.print.bank-transfer', ['id' => $record->getKey()]), shouldOpenInNewTab: true),
            ]);
    }
}

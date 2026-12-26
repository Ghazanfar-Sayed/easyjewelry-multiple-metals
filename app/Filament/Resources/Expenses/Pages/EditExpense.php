<?php

namespace App\Filament\Resources\Expenses\Pages;

use App\Filament\Resources\Expenses\ExpenseResource;
use App\Filament\Resources\Expenses\Tables\ExpensesTable;
use App\Filament\Support\ExpenseMath;
use App\Filament\Support\GuardsClosingDateOnEdit;
use App\Filament\Support\GuardsEditConflict;
use App\Filament\Support\RefusesVoidedEdit;
use App\Filament\Support\WarnsOfUsedChequeNumber;
use App\Models\ExpenseMain;
use App\Support\ChequePayment;
use App\Support\Legacy;
use Filament\Notifications\Notification;
use Filament\Resources\Pages\EditRecord;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Facades\DB;

/**
 * "Edit Cheque" (legacy editexpense.php, ported EditexpenseController).
 */
class EditExpense extends EditRecord
{
    use GuardsClosingDateOnEdit;
    use GuardsEditConflict;
    use RefusesVoidedEdit;
    use WarnsOfUsedChequeNumber;

    /** Closing date: the document kind of App\Support\ClosingDate::DOCUMENTS. */
    protected static string $closingDocument = 'expense';

    protected static string $resource = ExpenseResource::class;

    protected static ?string $title = 'Edit Cheque';

    /** The legacy list disabled Edit for cheques that closed a scheme. */
    public function mount(int|string $record): void
    {
        parent::mount($record);
        $this->refuseVoided('expense'); // e-invoicing register: a posted cheque is final

        if (ExpensesTable::locked($this->getRecord())) {
            Notification::make()->warning()->title(ExpensesTable::lockedTooltip($this->getRecord()))->send();
            $this->redirect($this->getResource()::getUrl('index'));
        }
    }

    /** Legacy redirected to viewexpenses.php. */
    protected function getRedirectUrl(): string
    {
        return $this->getResource()::getUrl('index');
    }

    /** The legacy edit page's JavaScript prefill: header values + one table row per tbl_expense line. */
    protected function mutateFormDataBeforeFill(array $data): array
    {
        $data['payment_mode'] = ChequePayment::mode($data['payment_mode'] ?? null);
        // an account or a party (App\Support\ChequePayment); the party of a cheque that an account pays is only named on it
        $account = (int) ($data['expense_account'] ?? 0);
        $party = (int) ($data['party'] ?? 0);
        $data['expense_account'] = ChequePayment::value($account, $party);
        $data['party'] = $account > 0 && $party > 0 ? $party : null;
        if (str_starts_with((string) ($data['date'] ?? ''), '0000-00-00')) {
            $data['date'] = null;
        }
        foreach (['subtotal', 'vat', 'total'] as $key) {
            $data[$key] = ExpenseMath::money($data[$key] ?? 0);
        }

        $data['lines'] = DB::table('tbl_expense')
            ->where('expense_id', (int) $this->getRecord()->id)
            ->orderBy('id')
            ->get()
            ->map(fn ($row) => [
                'bank_account' => ChequePayment::value($row->bank_account, $row->line_party),
                'memo' => (string) $row->memo,
                'subtotal' => ExpenseMath::money($row->subtotal),
                'vat_recoverable' => (int) ($row->vat_recoverable ?? 1) === 1,
            ])
            ->all();

        return $data;
    }

    protected function mutateFormDataBeforeSave(array $data): array
    {
        $data = CreateExpense::normalize($data);
        if (($error = CreateExpense::paymentError($data)) !== null) {
            Notification::make()->danger()->title($error)->send();
            $this->halt();
        }
        $this->guardChequeNumber($data, (int) $this->getRecord()->getKey());

        return $data;
    }

    /** Copy of EditexpenseController::store(): delete the lines, update the header, re-insert the lines. */
    protected function handleRecordUpdate(Model $record, array $data): Model
    {
        /** @var ExpenseMain $record */
        $this->refuseVoided('expense', open: false); // e-invoicing register: a posted cheque is final
        $id = (int) $record->id;
        $vat_rate = ExpenseMath::vatRate();
        $edited_at = date('Y-m-d', strtotime(str_replace('/', '-', date('d/m/Y')))).' '.date('H:i:s');
        $date = todbdate($data['date']);

        DB::transaction(function () use ($id, $data, $vat_rate, $edited_at, $date) {
            $before = captureChequeState($id);

            DB::table('tbl_expense')->where('expense_id', $id)->delete();

            DB::table('tbl_expense_main')->where('id', $id)->update([
                'date' => $date,
                'taxtype' => $data['taxtype'],
                'payment_mode' => $data['payment_mode'],
                'chequenumber' => $data['chequenumber'],
                'chequedate' => $data['chequedate'],
                'expense_account' => $data['expense_account'],
                'party' => $data['party'],
                'currency' => $data['currency'],
                'exchangerate' => $data['exchangerate'],
                'memo' => $data['memo'],
                'subtotal' => $data['subtotal'],
                'vat' => $data['vat'],
                'total' => $data['total'],
                'editor' => Legacy::userId(),
                'edited_at' => $edited_at,
            ]);

            CreateExpense::insertLines($id, $data, $date, $vat_rate);

            recordChequeAudit($id, 'Edited', Legacy::userId(), $before);
        });

        return $record->refresh();
    }
}

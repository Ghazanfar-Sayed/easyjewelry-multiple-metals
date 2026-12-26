<?php

namespace App\Filament\Resources\Expenses\Pages;

use App\Filament\Resources\Expenses\ExpenseResource;
use App\Filament\Support\ChoosesBranchFirst;
use App\Filament\Support\CreatesFromReceivedEInvoice;
use App\Filament\Support\ExpenseMath;
use App\Filament\Support\GuardsClosingDateOnCreate;
use App\Filament\Support\SavesAndNew;
use App\Filament\Support\WarnsOfUsedChequeNumber;
use App\Models\ExpenseMain;
use App\Support\ChequePayment;
use App\Support\ExpenseVat;
use App\Support\Legacy;
use App\Support\PostDatedCheque;
use Filament\Notifications\Notification;
use Filament\Resources\Pages\CreateRecord;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Facades\DB;

/**
 * "Enter Cheque" (legacy enterexpense.php, ported EnterexpenseController::store()).
 */
class CreateExpense extends CreateRecord
{
    use ChoosesBranchFirst;
    use CreatesFromReceivedEInvoice; // e-invoicing W3: ?einvoice_inbound= (banner, header, linked on save)
    use GuardsClosingDateOnCreate;
    use SavesAndNew; // PORT-ERA ADDITION: Save & Close / Save & New
    use WarnsOfUsedChequeNumber;

    protected static string $resource = ExpenseResource::class;

    protected static function receivedEInvoiceType(): string
    {
        return 'expense';
    }

    protected static ?string $title = 'Enter Cheque';

    /** Legacy redirected to viewexpenses.php. */
    protected function getRedirectUrl(): string
    {
        return $this->getResource()::getUrl('index');
    }

    /** PORT-ERA ADDITION: "Cheque #N saved" (Save & New links it to the view page). */
    protected function getCreatedNotificationTitle(): ?string
    {
        return 'Cheque #'.$this->getRecord()?->getKey().' saved';
    }

    /**
     * PORT-ERA ADDITION: Save & New keeps the branch (the ?branch= of the page load is gone in a Livewire call)
     * and the currency with its rate, like the Classic ?branch= / ?currency=; not the ones of a received e-invoice.
     */
    protected function preserveFormDataWhenCreatingAnother(array $data): array
    {
        $keep = $this->einvoiceInbound === null ? ['branch', 'currency', 'exchangerate'] : ['branch'];

        return array_intersect_key($data, array_flip($keep));
    }

    /** PORT-ERA ADDITION: the next cheque is a plain one, not linked to the received e-invoice again. */
    protected function afterSaveAndNew(): void
    {
        $this->einvoiceInbound = null;
        $this->receivedEInvoiceMemo = null;
        $this->chequeNumberAnyway = null;
    }

    /** Server-side recomputation of the totals (legacy JavaScript) + validatepermission(). */
    protected function mutateFormDataBeforeCreate(array $data): array
    {
        if (ExpenseResource::branchForbidden($data['branch'] ?? null)) {
            Notification::make()->danger()->title('You cannot enter cheques for another branch')->send();
            $this->halt();
        }

        $data = self::normalize($data);
        if (($error = self::paymentError($data)) !== null) {
            Notification::make()->danger()->title($error)->send();
            $this->halt();
        }
        $this->guardChequeNumber($data);

        return $data;
    }

    /** Shared with EditExpense: integer codes, float amounts, totals from ExpenseMath. */
    public static function normalize(array $data): array
    {
        $data['taxtype'] = (int) ($data['taxtype'] ?? ExpenseMath::TAX);
        $data['payment_mode'] = ChequePayment::mode($data['payment_mode'] ?? null);
        $data['chequenumber'] = ChequePayment::number($data['payment_mode'], $data['chequenumber'] ?? '');
        $data['chequedate'] = PostDatedCheque::date($data['payment_mode'], $data['chequedate'] ?? null);
        // an account or a party (App\Support\ChequePayment), as are the lines below
        [$data['expense_account'], $data['party']] = ChequePayment::source($data['expense_account'] ?? null, $data['party'] ?? 0);
        $data['currency'] = (int) ($data['currency'] ?? 0);
        $data['exchangerate'] = ExpenseMath::toFloat($data['exchangerate'] ?? 0);
        $data['memo'] = (string) ($data['memo'] ?? '');
        $vatFreeAccounts = ChequePayment::vatFreeAccounts();
        $data['lines'] = array_values(array_map(function ($line) use ($vatFreeAccounts) {
            $vatFree = ExpenseMath::vatFree($line, $vatFreeAccounts);
            [$account, $party] = ChequePayment::target($line['bank_account'] ?? null);

            return [
                'bank_account' => $account,
                'line_party' => $party,
                'memo' => (string) ($line['memo'] ?? ''),
                'subtotal' => ExpenseMath::toFloat($line['subtotal'] ?? 0),
                'vat_free' => $vatFree,
                // FTA plan R1.2: "VAT not recoverable" (a cost, not input VAT)
                'vat_recoverable' => $vatFree ? 1 : ExpenseVat::flag($line['vat_recoverable'] ?? true),
            ];
        }, (array) ($data['lines'] ?? [])));

        [$data['subtotal'], $data['vat'], $data['total']] = ExpenseMath::totals($data['lines'], $data['taxtype']);

        return $data;
    }

    /** What the cheque is paid from, what its lines charge and its cheque date, or null when they can be saved. */
    public static function paymentError(array $data): ?string
    {
        return ChequePayment::error($data['payment_mode'], $data['expense_account'], $data['party'],
            array_map(fn (array $line) => [$line['bank_account'], $line['line_party']], $data['lines']))
            ?? PostDatedCheque::error(ChequePayment::isPdc($data['payment_mode']), $data['chequedate'], todbdate($data['date'] ?? null));
    }

    /** Copy of EnterexpenseController::store(): tbl_expense_main header + one tbl_expense row per line. */
    protected function handleRecordCreation(array $data): Model
    {
        $vat_rate = ExpenseMath::vatRate();
        $created_at = date('Y-m-d', strtotime(str_replace('/', '-', date('d/m/Y')))).' '.date('H:i:s');
        $date = todbdate($data['date']);

        $expense_id = DB::transaction(function () use ($data, $vat_rate, $created_at, $date) {
            $expense_id = DB::table('tbl_expense_main')->insertGetId([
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
                'creator' => Legacy::userId(),
                'created_at' => $created_at,
                'branch' => (int) ($data['branch'] ?? 0),
            ]);

            self::insertLines($expense_id, $data, $date, $vat_rate);

            recordChequeAudit($expense_id, 'Added', Legacy::userId());

            return $expense_id;
        });

        return ExpenseMain::query()->findOrFail($expense_id);
    }

    /** The per-line loop of store(): VAT / total per line from the line amount and the header taxation. */
    public static function insertLines(int $expense_id, array $data, string $date, float $vat_rate): void
    {
        foreach ($data['lines'] as $line) {
            [$subtotal, $vat, $total] = ExpenseMath::line($line['subtotal'], $data['taxtype'], $vat_rate, $line['vat_free']);

            DB::table('tbl_expense')->insert([
                'expense_id' => $expense_id,
                'date' => $date,
                'memo' => $line['memo'],
                'taxtype' => $data['taxtype'],
                'payment_mode' => $data['payment_mode'],
                'chequedate' => $data['chequedate'],
                'expense_account' => $data['expense_account'],
                'party' => $data['party'],
                'currency' => $data['currency'],
                'exchangerate' => $data['exchangerate'],
                'bank_account' => $line['bank_account'],
                'line_party' => $line['line_party'],
                'subtotal' => $subtotal,
                'vat' => $vat,
                'total' => $total,
                'vat_recoverable' => (int) ($line['vat_recoverable'] ?? 1),
            ]);
        }
    }
}

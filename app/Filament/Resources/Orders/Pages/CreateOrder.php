<?php

namespace App\Filament\Resources\Orders\Pages;

use App\Filament\Resources\Expenses\ExpenseResource;
use App\Filament\Resources\Orders\OrderResource;
use App\Filament\Support\ChoosesBranchFirst;
use App\Filament\Support\ExpenseMath;
use App\Filament\Support\GuardsClosingDateOnCreate;
use App\Models\Order;
use App\Support\Legacy;
use Filament\Notifications\Notification;
use Filament\Resources\Pages\CreateRecord;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * "Enter Order" (legacy enterorder.php, ported EnterorderController::store()).
 *
 * Deposit rows: the legacy insert into tbl_transaction_currency named an `orderidpaid`
 * column that does not exist in the schema, and the legacy PDO connection ran in silent
 * error mode, so those rows were never written; the ported store() throws on the same
 * insert. Here the rows are written exactly like store() when the column exists and are
 * skipped with a warning when it does not.
 */
class CreateOrder extends CreateRecord
{
    use ChoosesBranchFirst;
    use GuardsClosingDateOnCreate;

    protected static string $resource = OrderResource::class;

    protected static ?string $title = 'Enter Order';

    protected static bool $canCreateAnother = false;

    /** Deposit rows the schema could not take (see class comment). */
    protected int $skippedPayments = 0;

    /** Legacy redirected to vieworders.php. */
    protected function getRedirectUrl(): string
    {
        return $this->getResource()::getUrl('index');
    }

    /** validatepermission() + integer codes; the currency follows the party (legacy ajaxgetpartybal -> #currency). */
    protected function mutateFormDataBeforeCreate(array $data): array
    {
        if (ExpenseResource::branchForbidden($data['branch'] ?? null)) {
            Notification::make()->danger()->title('You cannot enter orders for another branch')->send();
            $this->halt();
        }

        $data['party'] = (int) ($data['party'] ?? 0);
        $data['details'] = (string) ($data['details'] ?? '');
        $data['currency'] = (int) ($data['currency'] ?: (fetchpartycurrency($data['party']) ?? 0));
        $data['payments'] = array_values(array_map(fn ($row) => [
            'method' => (int) ($row['method'] ?? 0),
            'bank_account' => (int) ($row['bank_account'] ?? 0),
            'amount' => ExpenseMath::toFloat($row['amount'] ?? 0),
        ], (array) ($data['payments'] ?? [])));

        return $data;
    }

    /** Copy of EnterorderController::store(): tbl_order + one tbl_transaction_currency row per deposit. */
    protected function handleRecordCreation(array $data): Model
    {
        $date = todbdate($data['date']);
        $party = $data['party'];
        $enterorderbranch = (int) ($data['branch'] ?? 0);
        $userid = Legacy::userId();
        $canStorePayments = self::canStorePayments();

        $order_id = DB::transaction(function () use ($data, $date, $party, $enterorderbranch, $userid, $canStorePayments) {
            $order_id = DB::table('tbl_order')->insertGetId([
                'date' => $date,
                'party' => $party,
                'details' => $data['details'],
                'creator' => $userid,
                'branch' => $enterorderbranch,
                'status' => 0, // legacy omitted the column; MySQL (non-strict) filled 0 = Received
            ]);

            foreach ($data['payments'] as $payment) {
                if (! $canStorePayments) {
                    $this->skippedPayments++;

                    continue;
                }

                $two = 2;
                // legacy used the undefined $invoice_id here, so the memo was literally "Deposit Order #"
                $invoice_id = null;
                $memo = 'Deposit Order #'.$invoice_id;

                DB::table('tbl_transaction_currency')->insert([
                    'type' => $two,
                    'method' => $payment['method'],
                    'date' => $date,
                    'party' => $party,
                    'currency' => $data['currency'],
                    'memo' => $memo,
                    'transactionrefnumber' => $memo,
                    'bank_account' => $payment['bank_account'],
                    'amount' => $payment['amount'],
                    'orderidpaid' => $order_id,
                    'creator' => $userid,
                    'branch' => $enterorderbranch,
                ]);
            }

            return $order_id;
        });

        return Order::query()->findOrFail($order_id);
    }

    protected function afterCreate(): void
    {
        if ($this->skippedPayments > 0) {
            Notification::make()
                ->warning()
                ->title('Deposit payment(s) not saved')
                ->body('tbl_transaction_currency has no orderidpaid column, so the '.$this->skippedPayments.' deposit row(s) could not be stored (the legacy page silently dropped them too). The order itself was saved.')
                ->persistent()
                ->send();
        }
    }

    /** The legacy insert needs tbl_transaction_currency.orderidpaid. */
    public static function canStorePayments(): bool
    {
        static $can = null;

        return $can ??= Schema::hasColumn('tbl_transaction_currency', 'orderidpaid');
    }
}

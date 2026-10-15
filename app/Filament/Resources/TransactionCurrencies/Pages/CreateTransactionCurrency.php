<?php

namespace App\Filament\Resources\TransactionCurrencies\Pages;

use App\Filament\Resources\TransactionCurrencies\TransactionCurrencyResource;
use App\Filament\Support\GuardsClosingDateOnCreate;
use App\Filament\Support\TransactionMath;
use App\Support\Legacy;
use Filament\Resources\Pages\CreateRecord;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Facades\DB;

/**
 * Enter Currency Transaction (legacy entertransactionc.php, EntertransactioncController::store()).
 */
class CreateTransactionCurrency extends CreateRecord
{
    use GuardsClosingDateOnCreate;

    protected static string $resource = TransactionCurrencyResource::class;

    protected static ?string $title = 'Enter Currency Transaction';

    /** The legacy page went straight to the printable voucher. */
    public function canCreateAnother(): bool
    {
        return false;
    }

    protected function getRedirectUrl(): string
    {
        return url('/voucherc?id='.$this->getRecord()->getKey());
    }

    /** @return array<string, mixed> The legacy $_POST -> column mapping shared with the edit page. */
    public static function columns(array $data): array
    {
        return [
            'transactionrefnumber' => (string) ($data['transactionrefnumber'] ?? ''),
            'type' => (int) ($data['type'] ?? 0),
            'method' => (int) ($data['method'] ?? 0),
            'date' => todbdate($data['date'] ?? null, '1970-01-01'),
            'party' => (int) ($data['party'] ?? 0),
            'currency' => (int) ($data['currency'] ?? 0),
            'memo' => (string) ($data['memo'] ?? ''),
            'chequenumber' => (string) ($data['chequenumber'] ?? ''),
            'chequedate' => todbdate($data['chequedate'] ?? null, '1970-01-01'),
            'bank_account' => (int) ($data['bank_account'] ?? 0),
            'amount' => TransactionMath::roundAmount($data['amount'] ?? 0),
        ];
    }

    protected function handleRecordCreation(array $data): Model
    {
        abort_unless(TransactionMath::branchAllowed($data['branch'] ?? null), 403);

        return DB::transaction(function () use ($data) {
            DB::statement("SET time_zone = '+04:00'");

            $record = new ($this->getModel())(self::columns($data) + [
                'creator' => Legacy::userId(),
                'branch' => (int) $data['branch'],
            ]);
            $record->save();
            recordTransactionCurrencyAudit($record->getKey(), 'Added', Legacy::userId());

            return $record;
        });
    }
}

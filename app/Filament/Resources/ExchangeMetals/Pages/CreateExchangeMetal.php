<?php

namespace App\Filament\Resources\ExchangeMetals\Pages;

use App\Filament\Resources\ExchangeMetals\ExchangeMetalResource;
use App\Filament\Resources\ExchangeMetals\Schemas\ExchangeMetalForm;
use App\Filament\Support\ExchangeMath;
use App\Filament\Support\GuardsClosingDateOnCreate;
use App\Filament\Support\ReportsLedgerRefusal;
use App\Models\ExchangeMetal;
use App\Services\GoldLedger\GoldLedger;
use App\Support\GoldLedger\SourceType;
use App\Support\Legacy;
use Filament\Resources\Pages\CreateRecord;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Facades\DB;

/**
 * exchangemetal.php "saveexchangemetal" (ExchangemetalController::store()).
 */
class CreateExchangeMetal extends CreateRecord
{
    use GuardsClosingDateOnCreate;
    use ReportsLedgerRefusal;

    protected static string $resource = ExchangeMetalResource::class;

    protected static ?string $title = 'Exchange Metal';

    protected int $createdBarcodes = 0;

    protected function mutateFormDataBeforeCreate(array $data): array
    {
        ExchangeMetalForm::validate($data);

        return $data;
    }

    protected function handleRecordCreation(array $data): Model
    {
        $branch = (int) $data['branch'];

        return DB::transaction(function () use ($data, $branch) {
            DB::statement("SET time_zone = '+04:00'"); // legacy page: created_at is stored in Gulf time

            $id = DB::table('tbl_exchange_metal')->insertGetId([
                'date' => todbdate($data['date'] ?? null, date('Y-m-d')),
                'branch' => $branch,
                'creator' => Legacy::userId(),
                'memo' => (string) ($data['memo'] ?? ''),
            ]);

            foreach ((array) ($data['lines'] ?? []) as $line) {
                $this->createdBarcodes += ExchangeMath::applyExchangeLine($id, $branch, $line);
            }

            recordExchangeMetalAudit($id, 'Added', Legacy::userId());

            GoldLedger::sync(SourceType::EXCHANGE, $id); // gold ledger (README "Gold ledger")

            return ExchangeMetal::query()->findOrFail($id);
        });
    }

    /** Legacy: barcodes created -> barcodeitemsshow (print tags), otherwise the list. */
    protected function getRedirectUrl(): string
    {
        if ($this->createdBarcodes > 0) {
            return \App\Filament\Pages\Barcodes\PrintBatch::getUrl(['type' => ExchangeMath::EXCHANGE_IN_TYPE, 'id' => $this->getRecord()->getKey()]);
        }

        return $this->getResource()::getUrl('index');
    }
}

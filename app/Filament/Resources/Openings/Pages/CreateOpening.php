<?php

namespace App\Filament\Resources\Openings\Pages;

use App\Filament\Resources\Openings\OpeningResource;
use App\Filament\Resources\Openings\Schemas\OpeningForm;
use App\Filament\Support\ExchangeMath;
use App\Filament\Support\GuardsClosingDateOnCreate;
use App\Filament\Support\ReportsLedgerRefusal;
use App\Models\Opening;
use App\Services\GoldLedger\GoldLedger;
use App\Support\GoldLedger\SourceType;
use App\Support\Legacy;
use Filament\Resources\Pages\CreateRecord;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Facades\DB;

/**
 * openmetal.php "saveopenmetal" (OpenmetalController::store()).
 */
class CreateOpening extends CreateRecord
{
    use GuardsClosingDateOnCreate;
    use ReportsLedgerRefusal;

    protected static string $resource = OpeningResource::class;

    protected static ?string $title = 'Open Metal';

    protected int $createdBarcodes = 0;

    protected function mutateFormDataBeforeCreate(array $data): array
    {
        OpeningForm::validate($data);

        return $data;
    }

    protected function handleRecordCreation(array $data): Model
    {
        $branch = (int) $data['branch'];

        return DB::transaction(function () use ($data, $branch) {
            $id = DB::table('tbl_opening')->insertGetId(OpeningForm::headerTotals($data) + [
                'creator' => Legacy::userId(),
                'branch' => $branch,
            ]);

            foreach ((array) ($data['lines'] ?? []) as $line) {
                $this->createdBarcodes += ExchangeMath::applyOpeningLine($id, $branch, $line);
            }

            recordOpeningAudit($id, 'Added', Legacy::userId());

            GoldLedger::sync(SourceType::OPENING, (int) $id);

            return Opening::query()->findOrFail($id);
        });
    }

    /** Legacy: barcodes created -> barcodeitemsshow (print tags), otherwise the list. */
    protected function getRedirectUrl(): string
    {
        if ($this->createdBarcodes > 0) {
            return \App\Filament\Pages\Barcodes\PrintBatch::getUrl(['type' => ExchangeMath::OPENING_IN_TYPE, 'id' => $this->getRecord()->getKey()]);
        }

        return $this->getResource()::getUrl('index');
    }
}

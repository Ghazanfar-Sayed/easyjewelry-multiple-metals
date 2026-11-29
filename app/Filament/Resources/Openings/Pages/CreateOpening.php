<?php

namespace App\Filament\Resources\Openings\Pages;

use App\Support\HedgeVoucherMessage;
use App\Filament\Pages\Barcodes\PrintBatch;
use App\Filament\Resources\Openings\OpeningResource;
use App\Filament\Resources\Openings\Schemas\OpeningForm;
use App\Filament\Support\ChoosesBranchFirst;
use App\Filament\Support\ExchangeMath;
use App\Filament\Support\GuardsClosingDateOnCreate;
use App\Models\Opening;
use App\Support\Legacy;
use App\Support\OpeningPricing;
use Filament\Resources\Pages\CreateRecord;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Facades\DB;

/**
 * openmetal.php "saveopenmetal" (OpenmetalController::store()).
 */
class CreateOpening extends CreateRecord
{
    use ChoosesBranchFirst;
    use GuardsClosingDateOnCreate;

    protected static string $resource = OpeningResource::class;

    protected static ?string $title = 'Open Metal';

    protected int $createdBarcodes = 0;

    protected function mutateFormDataBeforeCreate(array $data): array
    {
        OpeningForm::validate($data, isNew: true);

        return $data;
    }

    protected function handleRecordCreation(array $data): Model
    {
        [$id, $this->createdBarcodes] = self::store($data);
        HedgeVoucherMessage::storeFromState('tbl_opening', $id, $this->data); // only print_message

        return Opening::query()->findOrFail($id);
    }

    /**
     * Write a new metal opening — the one write of Open Metal, shared with Openings > Opening Balances
     * (its Stock tab): the header (OpeningForm::headerTotals()), each line through
     * ExchangeMath::applyOpeningLine() (barcodes for the pieces, non-barcode stock blended in), the metal
     * value / hedge fixings of a Fix or hedged opening (OpeningPricing::sync()) and the "Added" audit
     * snapshot, in one transaction. The caller runs OpeningForm::validate($data, isNew: true)
     * and the closing-date guard first. Returns [opening id, barcodes created].
     *
     * @return array{0: int, 1: int}
     */
    public static function store(array $data): array
    {
        $branch = (int) $data['branch'];

        return DB::transaction(function () use ($data, $branch) {
            $id = DB::table('tbl_opening')->insertGetId(OpeningForm::headerTotals($data) + [
                'creator' => Legacy::userId(),
                'branch' => $branch,
            ]);

            $created = 0;
            foreach ((array) ($data['lines'] ?? []) as $line) {
                $created += ExchangeMath::applyOpeningLine($id, $branch, $line);
            }

            // Fix / Hedge: the metal value of the lines and the hedge fixings (App\Support\OpeningPricing)
            OpeningPricing::sync((int) $id);

            recordOpeningAudit($id, 'Added', Legacy::userId());

            return [(int) $id, $created];
        });
    }

    /** Legacy: barcodes created -> barcodeitemsshow (print tags), otherwise the list. */
    protected function getRedirectUrl(): string
    {
        if ($this->createdBarcodes > 0) {
            return PrintBatch::getUrl(['type' => ExchangeMath::OPENING_IN_TYPE, 'id' => $this->getRecord()->getKey()]);
        }

        return $this->getResource()::getUrl('index');
    }
}

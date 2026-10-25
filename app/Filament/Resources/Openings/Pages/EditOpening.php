<?php

namespace App\Filament\Resources\Openings\Pages;

use App\Filament\Resources\Openings\OpeningResource;
use App\Filament\Resources\Openings\Schemas\OpeningForm;
use App\Filament\Resources\Openings\Tables\OpeningsTable;
use App\Filament\Support\ExchangeMath;
use App\Filament\Support\GuardsClosingDateOnEdit;
use App\Filament\Support\ReportsLedgerRefusal;
use App\Services\GoldLedger\GoldLedger;
use App\Support\GoldLedger\SourceType;
use App\Support\Legacy;
use Filament\Notifications\Notification;
use Filament\Resources\Pages\EditRecord;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Facades\DB;

/**
 * editopening.php "saveeditopenning" (EditopeningController::store()): delete the barcodes of every
 * existing line, reverse non-barcode stock, delete the lines, update the header and re-insert.
 */
class EditOpening extends EditRecord
{
    use GuardsClosingDateOnEdit;
    use ReportsLedgerRefusal;

    /** Closing date: the document kind of App\Support\ClosingDate::DOCUMENTS. */
    protected static string $closingDocument = 'opening';

    protected static string $resource = OpeningResource::class;

    protected static ?string $title = 'Edit Opening';

    protected int $createdBarcodes = 0;

    public function mount(int|string $record): void
    {
        parent::mount($record);

        $model = $this->getRecord();

        // validatepermission(): a branch user cannot open another branch's opening.
        if (Legacy::branch() !== 0 && (int) $model->branch !== Legacy::branch()) {
            $this->redirect($this->getResource()::getUrl('index'));

            return;
        }

        if (OpeningsTable::locked($model)) {
            Notification::make()->danger()->title('Opened items have been sold, put on layaway or listed on Shopify')->send();
            $this->redirect($this->getResource()::getUrl('index'));
        }
    }

    /** The legacy edit page's JavaScript prefill of the item table. */
    protected function mutateFormDataBeforeFill(array $data): array
    {
        $id = (int) $data['id'];

        if (str_starts_with((string) ($data['date'] ?? ''), '0000-00-00')) {
            $data['date'] = null;
        }

        $lines = [];
        foreach (DB::table('tbl_opening_details')->where('opening_id', $id)->orderBy('id')->get() as $d) {
            $barcodeable = (int) DB::table('tbl_item')->where('id', $d->item_id)->value('barcodeable');

            $lines[] = [
                'item_id' => (int) $d->item_id,
                'description' => (string) $d->description,
                'purity' => (float) $d->purity,
                'quantity' => (int) $d->quantity,
                'gweight' => (float) $d->gweight,
                'pweight' => (float) $d->pweight,
                'unitmaking' => (float) $d->unitmaking,
                'totalmaking' => (float) $d->totalmaking,
                'barcodeable' => $barcodeable,
                'pieces' => $barcodeable === 1
                    ? array_values(ExchangeMath::existingPieces(ExchangeMath::OPENING_IN_TYPE, $id, (int) $d->id))
                    : [],
            ];
        }
        $data['lines'] = $lines;

        return $data;
    }

    protected function mutateFormDataBeforeSave(array $data): array
    {
        $data['branch'] = (int) $this->getRecord()->branch; // read-only on edit
        OpeningForm::validate($data);

        return $data;
    }

    protected function handleRecordUpdate(Model $record, array $data): Model
    {
        $id = (int) $record->getKey();
        $branch = (int) $record->branch;

        DB::transaction(function () use ($id, $branch, $data) {
            $before = captureOpeningState($id);

            ExchangeMath::reverseOpeningDetails($id);

            DB::table('tbl_opening')->where('id', $id)->update(OpeningForm::headerTotals($data));

            foreach ((array) ($data['lines'] ?? []) as $line) {
                $this->createdBarcodes += ExchangeMath::applyOpeningLine($id, $branch, $line);
            }

            recordOpeningAudit($id, 'Edited', Legacy::userId(), $before);

            GoldLedger::sync(SourceType::OPENING, $id);
        });

        return $record->refresh();
    }

    protected function getRedirectUrl(): string
    {
        if ($this->createdBarcodes > 0) {
            return \App\Filament\Pages\Barcodes\PrintBatch::getUrl(['type' => ExchangeMath::OPENING_IN_TYPE, 'id' => $this->getRecord()->getKey()]);
        }

        return $this->getResource()::getUrl('index');
    }
}

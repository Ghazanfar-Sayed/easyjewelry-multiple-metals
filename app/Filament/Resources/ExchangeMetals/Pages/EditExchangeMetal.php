<?php

namespace App\Filament\Resources\ExchangeMetals\Pages;

use App\Filament\Resources\ExchangeMetals\ExchangeMetalResource;
use App\Filament\Resources\ExchangeMetals\Schemas\ExchangeMetalForm;
use App\Filament\Resources\ExchangeMetals\Tables\ExchangeMetalsTable;
use App\Filament\Support\ExchangeItemPicker;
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
 * editexchangemetal.php "saveeditexchangemetal" (EditexchangemetalController::store()):
 * reverse the stock effect of every existing line, delete the lines, update the header and
 * re-insert everything (barcodes taken in are re-created with new numbers, like the legacy page).
 */
class EditExchangeMetal extends EditRecord
{
    use GuardsClosingDateOnEdit;
    use ReportsLedgerRefusal;

    /** Closing date: the document kind of App\Support\ClosingDate::DOCUMENTS. */
    protected static string $closingDocument = 'exchange_metal';

    protected static string $resource = ExchangeMetalResource::class;

    protected static ?string $title = 'Edit Exchange Metal';

    protected int $createdBarcodes = 0;

    public function mount(int|string $record): void
    {
        parent::mount($record);

        $model = $this->getRecord();

        // validatepermission(): a branch user cannot open another branch's exchange.
        if (Legacy::branch() !== 0 && (int) $model->branch !== Legacy::branch()) {
            $this->redirect($this->getResource()::getUrl('index'));

            return;
        }

        // Legacy list disabled Edit once exchanged items were sold / on layaway / on Shopify.
        if (ExchangeMetalsTable::locked($model)) {
            Notification::make()->danger()->title('Exchanged items have been sold, put on layaway or listed on Shopify')->send();
            $this->redirect($this->getResource()::getUrl('index'));
        }
    }

    /** The legacy edit page's JavaScript prefill of the item table. */
    protected function mutateFormDataBeforeFill(array $data): array
    {
        $id = (int) $data['id'];

        $data['party'] = (int) ($data['party'] ?? 0) ?: null;
        if (str_starts_with((string) ($data['date'] ?? ''), '0000-00-00')) {
            $data['date'] = null;
        }

        $lines = [];
        foreach (DB::table('tbl_exchange_metal_details')->where('exchange_metal_id', $id)->orderBy('id')->get() as $d) {
            $item = DB::table('tbl_item')->where('id', $d->item_id)->first();
            $barcodeable = (int) ($item->barcodeable ?? 0);
            $type = (int) $d->type;

            $value = match (true) {
                $barcodeable === 1 && $type === ExchangeMath::TYPE_OUT => ExchangeItemPicker::encode(ExchangeItemPicker::KIND_BARCODE, (int) $d->item_details_id),
                $barcodeable === 1 => ExchangeItemPicker::encode(ExchangeItemPicker::KIND_ITEM, (int) $d->item_id),
                $barcodeable === 2 => ExchangeItemPicker::encode(ExchangeItemPicker::KIND_NONBARCODE, (int) $d->item_id),
                default => null,
            };

            $lines[] = [
                'item' => $value,
                'description' => (string) $d->description,
                'purity' => (float) $d->purity,
                'quantity' => (int) $d->quantity,
                'gweight' => (float) $d->gweight,
                'pweight' => (float) $d->pweight,
                'unitmaking' => (float) $d->unitmaking,
                'totalmaking' => (float) $d->totalmaking,
                'type' => $type,
                'item_id' => (int) $d->item_id,
                'barcodeable' => $barcodeable,
                'item_details_id' => (int) $d->item_details_id,
                'pieces' => ($barcodeable === 1 && $type === ExchangeMath::TYPE_IN)
                    ? array_values(ExchangeMath::existingPieces(ExchangeMath::EXCHANGE_IN_TYPE, $id, (int) $d->id))
                    : [],
            ];
        }
        $data['lines'] = $lines;

        return $data;
    }

    protected function mutateFormDataBeforeSave(array $data): array
    {
        $data['branch'] = (int) $this->getRecord()->branch; // read-only on edit
        ExchangeMetalForm::validate($data);

        return $data;
    }

    protected function handleRecordUpdate(Model $record, array $data): Model
    {
        $id = (int) $record->getKey();
        $branch = (int) $record->branch;

        DB::transaction(function () use ($id, $branch, $data) {
            DB::statement("SET time_zone = '+04:00'");

            $before = captureExchangeMetalState($id);

            ExchangeMath::reverseExchangeDetails($id);

            DB::table('tbl_exchange_metal')->where('id', $id)->update([
                'date' => todbdate($data['date'] ?? null, date('Y-m-d')),
                'memo' => (string) ($data['memo'] ?? ''),
                'party' => (int) ($data['party'] ?? 0), // ajaxsetpartymetalexchange
            ]);

            foreach ((array) ($data['lines'] ?? []) as $line) {
                $this->createdBarcodes += ExchangeMath::applyExchangeLine($id, $branch, $line);
            }

            recordExchangeMetalAudit($id, 'Edited', Legacy::userId(), $before);

            GoldLedger::sync(SourceType::EXCHANGE, $id); // gold ledger (README "Gold ledger")
        });

        return $record->refresh();
    }

    protected function getRedirectUrl(): string
    {
        if ($this->createdBarcodes > 0) {
            return \App\Filament\Pages\Barcodes\PrintBatch::getUrl(['type' => ExchangeMath::EXCHANGE_IN_TYPE, 'id' => $this->getRecord()->getKey()]);
        }

        return $this->getResource()::getUrl('index');
    }
}

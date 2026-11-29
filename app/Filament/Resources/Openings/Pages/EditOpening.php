<?php

namespace App\Filament\Resources\Openings\Pages;

use App\Support\HedgeVoucherMessage;
use App\Filament\Pages\Barcodes\PrintBatch;
use App\Filament\Resources\Openings\OpeningResource;
use App\Filament\Resources\Openings\Schemas\OpeningForm;
use App\Filament\Resources\Openings\Schemas\OpeningPiecesForm;
use App\Filament\Resources\Openings\Tables\OpeningsTable;
use App\Filament\Support\ExchangeMath;
use App\Filament\Support\GuardsClosingDateOnEdit;
use App\Filament\Support\GuardsEditConflict;
use App\Services\OpeningPieceEditor;
use App\Support\Legacy;
use App\Support\OpeningPricing;
use Filament\Notifications\Notification;
use Filament\Resources\Pages\EditRecord;
use Filament\Schemas\Schema;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;
use Livewire\Attributes\Locked;

/**
 * editopening.php "saveeditopenning" (EditopeningController::store()): delete the barcodes of every
 * existing line, reverse non-barcode stock, delete the lines, update the header and re-insert.
 *
 * A LOCKED opening (the fresh-start stock) is refused, except that an administrator gets the pieces
 * form (OpeningPiecesForm) and the save corrects the in-stock pieces in place (OpeningPieceEditor).
 */
class EditOpening extends EditRecord
{
    use GuardsClosingDateOnEdit;
    use GuardsEditConflict;

    /** Closing date: the document kind of App\Support\ClosingDate::DOCUMENTS. */
    protected static string $closingDocument = 'opening';

    protected static string $resource = OpeningResource::class;

    protected static ?string $title = 'Edit Opening';

    protected int $createdBarcodes = 0;

    /** A locked opening opened by an administrator: only its pieces are edited. */
    #[Locked]
    public bool $piecesOnly = false;

    public function mount(int|string $record): void
    {
        // decided before the form is built and filled
        $this->piecesOnly = OpeningPieceEditor::allowed((int) $record);

        parent::mount($record);

        $model = $this->getRecord();

        // validatepermission(): a branch user cannot open another branch's opening.
        if (Legacy::branch() !== 0 && (int) $model->branch !== Legacy::branch()) {
            $this->redirect($this->getResource()::getUrl('index'));

            return;
        }

        if (OpeningsTable::locked($model) && ! $this->piecesOnly) {
            Notification::make()->danger()->title(OpeningsTable::lockedTip($model))->send();
            $this->redirect($this->getResource()::getUrl('index'));
        }
    }

    public function form(Schema $schema): Schema
    {
        return $this->piecesOnly ? OpeningPiecesForm::configure($schema) : parent::form($schema);
    }

    /** The legacy edit page's JavaScript prefill of the item table. */
    protected function mutateFormDataBeforeFill(array $data): array
    {
        $id = (int) $data['id'];

        if ($this->piecesOnly) {
            $data['lines'] = OpeningPiecesForm::fill($id);

            return $data;
        }

        if (str_starts_with((string) ($data['date'] ?? ''), '0000-00-00')) {
            $data['date'] = null;
        }
        $data[HedgeVoucherMessage::FIELD] = HedgeVoucherMessage::fill($data[HedgeVoucherMessage::FIELD] ?? null);

        // 0 = an opening from before "From" existed
        $data['from_party'] = (int) ($data['from_party'] ?? 0) ?: null;

        // Fix / Unfix, Hedge and the rates (an unpriced opening keeps no rate)
        $data['openingtype'] = OpeningPricing::type($data['openingtype'] ?? null);
        $data['openinghedgetype'] = OpeningPricing::hedge($data['openingtype'], $data['openinghedgetype'] ?? null);
        foreach (['metalozrate', 'metalgrate'] as $rate) {
            $data[$rate] = (float) ($data[$rate] ?? 0) > 0 ? (float) $data[$rate] : null;
        }
        $data['metalexchangerate'] = (float) ($data['metalexchangerate'] ?? 0) > 0 ? (float) $data['metalexchangerate'] : (float) cfg('usd_aed_rate');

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
        if ($this->piecesOnly) {
            return $data;
        }

        $data['branch'] = (int) $this->getRecord()->branch; // read-only on edit
        OpeningForm::validate($data);

        return $data;
    }

    protected function handleRecordUpdate(Model $record, array $data): Model
    {
        $id = (int) $record->getKey();
        $branch = (int) $record->branch;

        if ($this->piecesOnly) {
            try {
                $result = OpeningPieceEditor::save($id, OpeningPiecesForm::postedPieces($data), Legacy::userId());
            } catch (ValidationException $e) {
                Notification::make()->danger()->title('Please try again !')->body(implode(' ', $e->errors()['pieces'] ?? []))->persistent()->send();
                $this->halt();
            }
            if ($result['skipped'] !== []) {
                Notification::make()->warning()->title('Not changed: sold, layaway or Shopify pieces')->body(implode(', ', $result['skipped']))->persistent()->send();
            }

            return $record->refresh();
        }

        // never the re-creating edit on a locked opening
        if ((bool) $record->locked) {
            Notification::make()->danger()->title(OpeningsTable::LOCKED_REASON)->send();
            $this->halt();
        }

        DB::transaction(function () use ($id, $branch, $data) {
            $before = captureOpeningState($id);

            // as the classic edit: in-stock pieces come back under their own barcode numbers, sold /
            // layaway / Shopify pieces are left as they are, only new pieces get new barcodes
            $reusable = ExchangeMath::reverseOpeningDetails($id);

            DB::table('tbl_opening')->where('id', $id)->update(OpeningForm::headerTotals($data));

            foreach ((array) ($data['lines'] ?? []) as $line) {
                $this->createdBarcodes += ExchangeMath::applyOpeningLine($id, $branch, $line, $reusable);
            }

            if (($orphans = ExchangeMath::orphanedOpeningPieces($id)) !== []) {
                Notification::make()->danger()->title('Please try again !')
                    ->body('These pieces are sold, on layaway or on Shopify and cannot be removed: '.implode(', ', $orphans).'.')->send();

                throw ValidationException::withMessages(['data.lines' => 'Sold, layaway or Shopify pieces cannot be removed: '.implode(', ', $orphans).'.']);
            }

            // Fix / Hedge: price the lines again and re-raise the hedge fixings (App\Support\OpeningPricing)
            OpeningPricing::sync($id);

            recordOpeningAudit($id, 'Edited', Legacy::userId(), $before);
        });
        HedgeVoucherMessage::storeFromState('tbl_opening', $id, $this->data); // only print_message

        return $record->refresh();
    }

    protected function getRedirectUrl(): string
    {
        if ($this->createdBarcodes > 0) {
            return PrintBatch::getUrl(['type' => ExchangeMath::OPENING_IN_TYPE, 'id' => $this->getRecord()->getKey()]);
        }

        return $this->getResource()::getUrl('index');
    }
}

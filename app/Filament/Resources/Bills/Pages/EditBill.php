<?php

namespace App\Filament\Resources\Bills\Pages;

use App\Filament\Pages\Barcodes\PrintBatch;
use App\Filament\Resources\Bills\BillResource;
use App\Filament\Resources\Bills\Schemas\BillForm;
use App\Filament\Resources\Bills\Support\BillWriter;
use App\Filament\Resources\Invoices\Support\ShowsPartyBalance;
use App\Filament\Support\BillMath;
use App\Filament\Support\GuardsClosingDateOnEdit;
use App\Filament\Support\GuardsEditConflict;
use App\Filament\Support\RefusesVoidedEdit;
use App\Support\BillMetalRate;
use App\Support\DocumentMetal;
use App\Support\HedgeVoucherMessage;
use App\Support\Legacy;
use App\Support\LegacyAccess;
use App\Support\NoGoldValue;
use Filament\Notifications\Notification;
use Filament\Resources\Pages\EditRecord;
use Filament\Schemas\Schema;
use Filament\Support\Exceptions\Halt;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Facades\DB;

/**
 * "Metal Purchases > Edit Bill" (legacy editbill.php).
 *
 * The retail edit re-creates every barcode of the bill, so — like the legacy list,
 * which disabled the button — it is refused once a piece has been sold, put on
 * layaway or listed on Shopify (validateeditanddeletein(1, id)).
 */
class EditBill extends EditRecord
{
    use GuardsClosingDateOnEdit;
    use GuardsEditConflict;
    use RefusesVoidedEdit;
    use ShowsPartyBalance;

    /** The party balance widget (ShowsPartyBalance) calls a bill's party the supplier. */
    protected function partyBalanceRole(): string
    {
        return 'supplier';
    }

    /** Closing date: the document kind of App\Support\ClosingDate::DOCUMENTS. */
    protected static string $closingDocument = 'bill';

    protected static string $resource = BillResource::class;

    protected static ?string $title = 'Edit Bill';

    protected static string $variant = BillMath::RETAIL;

    protected static string $legacyPage = 'editbill';

    /** Set by handleRecordUpdate: legacy redirected to the barcode page when piece rows were posted. */
    public int $savedBarcodes = 0;

    /** The bill's metal (tbl_bill.metal_type_id, App\Support\DocumentMetal); null = Mixed, an old bill of several metals. Never changed by an edit. */
    public ?int $billMetal = null;

    public static function canAccess(array $parameters = []): bool
    {
        return LegacyAccess::allows(static::$legacyPage);
    }

    public function mount(int|string $record): void
    {
        parent::mount($record);
        $this->refuseVoided('bill'); // FTA plan R1.6

        validatepermission(Legacy::sessionBranch(), $this->getRecord()->branch);
        $this->billMetal = DocumentMetal::stored($this->getRecord()->metal_type_id);

        if ($this->isLocked()) {
            Notification::make()->danger()->title('Bill #'.$this->getRecord()->getKey().' cannot be edited')
                ->body('Items of this bill have been sold, put on layaway or listed on Shopify.')->send();

            $this->redirect($this->getResource()::getUrl('index'));
        }
    }

    /** validateeditanddeletein(1, id) — the retail page cannot keep sold pieces. */
    protected function isLocked(): bool
    {
        return validateeditanddeletein(BillWriter::IN_TYPE, (int) $this->getRecord()->getKey());
    }

    /** "Gold", "Silver", … or "Mixed" (DocumentMetal::label()). */
    public function billMetalLabel(): string
    {
        return DocumentMetal::label($this->billMetal);
    }

    public function form(Schema $schema): Schema
    {
        return BillForm::configure($schema, static::$variant);
    }

    protected function mutateFormDataBeforeFill(array $data): array
    {
        $data[HedgeVoucherMessage::FIELD] = HedgeVoucherMessage::fill($data[HedgeVoucherMessage::FIELD] ?? null);
        // a non-gold bill's metal rate: the stored one, else its metal's Metal Types rate (App\Support\BillMetalRate)
        $data[BillMetalRate::INPUT] = BillMetalRate::of($this->getRecord());

        return $data + BillWriter::load((int) $data['id']);
    }

    protected function mutateFormDataBeforeSave(array $data): array
    {
        $data['branch'] = (int) $this->getRecord()->branch;
        $data['id'] = (int) $this->getRecord()->getKey();
        // the bill's metal (never changed by an edit): a non-gold bill's lines are priced at its metal rate
        $data['metal_type_id'] = $this->getRecord()->metal_type_id;
        // the normal edit has no "Don't use gold value" switch: a bill saved with it keeps it (App\Support\NoGoldValue)
        if (static::$variant === BillMath::RETAIL) {
            $data[NoGoldValue::FIELD] = NoGoldValue::stored($this->getRecord());
        }

        return BillWriter::normalize($data, static::$variant, 'edit');
    }

    protected function handleRecordUpdate(Model $record, array $data): Model
    {
        $this->refuseVoided('bill', open: false);
        if ($this->isLocked()) {
            Notification::make()->danger()->title('Bill cannot be edited: items have been sold, put on layaway or listed on Shopify.')->send();

            throw new Halt;
        }

        $result = DB::transaction(fn () => BillWriter::update((int) $record->getKey(), $data, Legacy::userId()));
        HedgeVoucherMessage::storeFromState('tbl_bill', $record->getKey(), $this->data); // only print_message

        $this->savedBarcodes = $result['barcodes'];

        return $record->refresh();
    }

    protected function getSavedNotification(): ?Notification
    {
        return Notification::make()->success()->title('Bill #'.$this->getRecord()->getKey().' saved');
    }

    /** Legacy: barcodeitemsshow when piece rows were posted, otherwise the bills list. */
    protected function getRedirectUrl(): ?string
    {
        if ($this->savedBarcodes > 0) {
            return PrintBatch::getUrl(['type' => BillWriter::IN_TYPE, 'id' => $this->getRecord()->getKey()]);
        }

        return $this->getResource()::getUrl('index');
    }
}

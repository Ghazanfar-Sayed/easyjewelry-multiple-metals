<?php

namespace App\Filament\Resources\Bills\Pages;

use App\Filament\Resources\Bills\BillResource;
use App\Filament\Resources\Bills\Schemas\BillForm;
use App\Filament\Resources\Bills\Support\BillWriter;
use App\Filament\Support\BillMath;
use App\Filament\Support\GuardsClosingDateOnCreate;
use App\Models\Bill;
use App\Support\Legacy;
use App\Support\LegacyAccess;
use App\Support\Metal;
use Filament\Notifications\Notification;
use Filament\Resources\Pages\CreateRecord;
use Filament\Schemas\Schema;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Facades\DB;

/**
 * "Metal Purchases > Enter Bill" (legacy enterbill.php).
 *
 * The branch comes from ?branch= like the legacy sidebar link; a user whose own
 * branch is 0 picks it in the form (legacy "choose branch" modal), anyone else is
 * locked to their branch (validatepermission()).
 */
class CreateBill extends CreateRecord
{
    use GuardsClosingDateOnCreate;

    protected static string $resource = BillResource::class;

    protected static ?string $title = 'Enter Bill';

    protected static string $variant = BillMath::RETAIL;

    protected static string $legacyPage = 'enterbill';

    public int|string|null $branch = null;

    /** Set by handleRecordCreation: legacy redirected to the barcode page when piece rows were posted. */
    public int $createdBarcodes = 0;

    public static function canAccess(array $parameters = []): bool
    {
        return LegacyAccess::allows(static::$legacyPage);
    }

    public function mount(int|string|null $branch = null): void
    {
        $branch = $branch ?? request()->query('branch');
        $branch = ($branch === null || $branch === '' || (int) $branch === 0) ? null : (int) $branch;

        if (Legacy::branch() !== 0) {
            // legacy validatepermission(): a branch user cannot open another branch's page
            validatepermission(Legacy::sessionBranch(), $branch ?? Legacy::branch());
            $branch = Legacy::branch();
        }

        $this->branch = $branch;

        parent::mount();
    }

    protected function fillForm(): void
    {
        $this->callHook('beforeFill');

        $this->form->fill();

        if ($this->branch !== null) {
            $this->form->fill([
                ...$this->form->getRawState(),
                'branch' => $this->branch,
                'id' => BillForm::nextBillNumber($this->branch),
            ]);
        }

        $this->callHook('afterFill');
    }

    public function form(Schema $schema): Schema
    {
        return BillForm::configure($schema, static::$variant);
    }

    protected function mutateFormDataBeforeCreate(array $data): array
    {
        if (Legacy::branch() !== 0) {
            $data['branch'] = Legacy::branch();
        }
        validatepermission(Legacy::sessionBranch(), $data['branch'] ?? null);

        // App\Support\Metal: a branch only takes the items of the metals it trades
        Metal::assertTradedAt($data['branch'] ?? null, array_column((array) ($data['details'] ?? []), 'item_id'));

        return BillWriter::normalize($data, static::$variant, 'create');
    }

    protected function handleRecordCreation(array $data): Model
    {
        $result = DB::transaction(fn () => BillWriter::create($data, Legacy::userId()));

        $this->createdBarcodes = $result['barcodes'];

        return Bill::query()->findOrFail($result['id']);
    }

    protected function getCreatedNotification(): ?Notification
    {
        return Notification::make()->success()->title('Bill #'.$this->getRecord()->getKey().' saved');
    }

    /** Legacy: barcodeitemsshow when pieces were created, otherwise the bills list. */
    protected function getRedirectUrl(): string
    {
        if ($this->createdBarcodes > 0) {
            return \App\Filament\Pages\Barcodes\PrintBatch::getUrl(['type' => BillWriter::IN_TYPE, 'id' => $this->getRecord()->getKey()]);
        }

        return $this->getResource()::getUrl('index');
    }

    public function canCreateAnother(): bool
    {
        return false;
    }
}

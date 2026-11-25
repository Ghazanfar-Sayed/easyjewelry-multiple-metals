<?php

namespace App\Filament\Resources\ExchangeMetals\Pages;

use App\Filament\Pages\Barcodes\PrintBatch;
use App\Filament\Resources\ExchangeMetals\ExchangeMetalResource;
use App\Filament\Resources\ExchangeMetals\Schemas\ExchangeMetalForm;
use App\Filament\Support\ChoosesBranchFirst;
use App\Filament\Support\ExchangeMath;
use App\Filament\Support\GuardsClosingDateOnCreate;
use App\Filament\Support\SavesAndNew;
use App\Models\ExchangeMetal;
use App\Support\Legacy;
use Filament\Actions\Action;
use Filament\Notifications\Notification;
use Filament\Resources\Pages\CreateRecord;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Facades\DB;

/**
 * exchangemetal.php "saveexchangemetal" (ExchangemetalController::store()).
 */
class CreateExchangeMetal extends CreateRecord
{
    use ChoosesBranchFirst;
    use GuardsClosingDateOnCreate;
    use SavesAndNew; // PORT-ERA ADDITION: Save & Close (-> tags / list, as before) / Save & New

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

            return ExchangeMetal::query()->findOrFail($id);
        });
    }

    /** Legacy: barcodes created -> barcodeitemsshow (print tags), otherwise the list. */
    protected function getRedirectUrl(): string
    {
        if ($this->createdBarcodes > 0) {
            return $this->tagsUrl();
        }

        return $this->getResource()::getUrl('index');
    }

    protected function tagsUrl(): string
    {
        return PrintBatch::getUrl(['type' => ExchangeMath::EXCHANGE_IN_TYPE, 'id' => $this->getRecord()->getKey()]);
    }

    /** PORT-ERA ADDITION: "Exchange #N saved" (the Save & New notice links to the saved exchange). */
    protected function getCreatedNotificationTitle(): ?string
    {
        return 'Exchange #'.$this->getRecord()->getKey().' saved';
    }

    /**
     * PORT-ERA ADDITION: an exchange that created barcodes links to its tag print page (where Save &
     * Close goes, like the legacy Save) instead of the view page.
     */
    protected function getCreatedNotification(): ?Notification
    {
        $notification = $this->savedNotification(parent::getCreatedNotification());

        if ($notification !== null && $this->createdBarcodes > 0) {
            $notification->actions([
                Action::make('viewSaved')->label('Print tags')->url($this->tagsUrl(), shouldOpenInNewTab: true)->button()->size('sm'),
            ]);
        }

        return $notification;
    }

    /** PORT-ERA ADDITION: Save & New keeps the branch (no ?branch= in a Livewire request); lines and totals start empty. */
    protected function preserveFormDataWhenCreatingAnother(array $data): array
    {
        return array_key_exists('branch', $data) ? ['branch' => $data['branch']] : [];
    }

    /** PORT-ERA ADDITION: the next exchange counts its own barcodes. */
    protected function afterSaveAndNew(): void
    {
        $this->createdBarcodes = 0;
    }
}

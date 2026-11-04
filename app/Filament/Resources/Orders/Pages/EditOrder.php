<?php

namespace App\Filament\Resources\Orders\Pages;

use App\Filament\Resources\Orders\OrderResource;
use App\Filament\Support\GuardsClosingDateOnEdit;
use App\Filament\Support\GuardsEditConflict;
use App\Support\Legacy;
use Filament\Resources\Pages\EditRecord;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Facades\DB;

/**
 * Edit order (legacy editorder.php, ported EditorderController): date / party / details only.
 */
class EditOrder extends EditRecord
{
    use GuardsEditConflict;
    use GuardsClosingDateOnEdit;

    /** Closing date: the document kind of App\Support\ClosingDate::DOCUMENTS. */
    protected static string $closingDocument = 'order';

    protected static string $resource = OrderResource::class;

    protected static ?string $title = 'Edit Order';

    /** Legacy top-of-file: validatepermission($sessionbranch, $roweditorder->branch). */
    public function mount(int|string $record): void
    {
        parent::mount($record);

        validatepermission(Legacy::sessionBranch(), $this->getRecord()->branch);
    }

    /** Legacy redirected to vieworders.php. */
    protected function getRedirectUrl(): string
    {
        return $this->getResource()::getUrl('index');
    }

    protected function mutateFormDataBeforeFill(array $data): array
    {
        if (str_starts_with((string) ($data['date'] ?? ''), '0000-00-00')) {
            $data['date'] = null;
        }
        $data['currency'] = fetchpartycurrency($data['party'] ?? 0);

        return $data;
    }

    protected function mutateFormDataBeforeSave(array $data): array
    {
        $data['party'] = (int) ($data['party'] ?? 0);
        $data['details'] = (string) ($data['details'] ?? '');

        return $data;
    }

    /** Copy of EditorderController::store(). */
    protected function handleRecordUpdate(Model $record, array $data): Model
    {
        DB::transaction(fn () => DB::table('tbl_order')->where('id', (int) $record->id)->update([
            'date' => todbdate($data['date']),
            'party' => $data['party'],
            'details' => $data['details'],
        ]));

        return $record->refresh();
    }
}

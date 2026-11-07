<?php

namespace App\Filament\Resources\Reminders\Pages;

use App\Filament\Resources\Reminders\ReminderResource;
use App\Filament\Support\GuardsEditConflict;
use Filament\Resources\Pages\EditRecord;

/** Edit a reminder's date and memo (classic: modaleditreminder); creator / created_at stay. */
class EditReminder extends EditRecord
{
    use GuardsEditConflict;

    protected static string $resource = ReminderResource::class;

    protected function mutateFormDataBeforeSave(array $data): array
    {
        $data['memo'] = (string) ($data['memo'] ?? '');

        return $data;
    }

    /** Back to the list, like the classic modal. */
    protected function getRedirectUrl(): string
    {
        return $this->getResource()::getUrl('index');
    }
}

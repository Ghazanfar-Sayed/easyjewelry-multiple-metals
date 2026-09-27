<?php

namespace App\Filament\Resources\Reminders\Pages;

use App\Filament\Resources\Reminders\ReminderResource;
use App\Support\Legacy;
use Filament\Resources\Pages\CreateRecord;

class CreateReminder extends CreateRecord
{
    protected static string $resource = ReminderResource::class;

    /** Legacy modal: creator = $_SESSION['userid'], created_at = now (Y-m-d H:i:s). */
    protected function mutateFormDataBeforeCreate(array $data): array
    {
        $data['creator'] = Legacy::userId();
        $data['created_at'] = date('Y-m-d H:i:s');
        $data['memo'] = (string) ($data['memo'] ?? '');

        return $data;
    }

    /** The legacy modal reloaded the list after saving. */
    protected function getRedirectUrl(): string
    {
        return $this->getResource()::getUrl('index');
    }
}

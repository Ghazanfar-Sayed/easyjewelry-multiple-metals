<?php

namespace App\Filament\Resources\Users\Pages;

use App\Filament\Resources\Users\UserResource;
use Filament\Resources\Pages\CreateRecord;

class CreateUser extends CreateRecord
{
    protected static string $resource = UserResource::class;

    /** The legacy modals reloaded the list after saving. */
    protected function getRedirectUrl(): string
    {
        return $this->getResource()::getUrl('index');
    }

    /** modaladduser.php inserted username, useremail, password, color (#000000), branch, role. */
    protected function mutateFormDataBeforeCreate(array $data): array
    {
        $data['color'] = '#000000';
        $data['branch'] = (int) $data['branch'];
        $data['role'] = (int) $data['role'];

        return $data;
    }
}

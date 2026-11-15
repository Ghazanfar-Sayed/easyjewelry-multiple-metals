<?php

namespace App\Filament\Resources\Users\Pages;

use App\Filament\Resources\Users\UserResource;
use App\Support\PasswordPolicy;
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
        // FTA plan F18: hashed, dated, changed at the first sign-in
        $data = PasswordPolicy::columns((string) $data['password'], true) + $data;

        return $data;
    }
}

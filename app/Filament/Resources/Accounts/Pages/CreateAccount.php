<?php

namespace App\Filament\Resources\Accounts\Pages;

use App\Filament\Resources\Accounts\AccountResource;
use Filament\Resources\Pages\CreateRecord;

class CreateAccount extends CreateRecord
{
    protected static string $resource = AccountResource::class;

    /** The legacy modal reloaded the list after saving. */
    protected function getRedirectUrl(): string
    {
        return $this->getResource()::getUrl('index');
    }

    /** Legacy insert: parentcategory = sub account id or the type itself. */
    protected function mutateFormDataBeforeCreate(array $data): array
    {
        return AccountResource::applyParentCategory($data);
    }
}

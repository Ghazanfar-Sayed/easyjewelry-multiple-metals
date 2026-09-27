<?php

namespace App\Filament\Resources\SubAccounts\Pages;

use App\Filament\Resources\SubAccounts\SubAccountResource;
use App\Filament\Resources\SubAccounts\Tables\SubAccountsTable;
use App\Models\SubAccount;
use Filament\Actions\DeleteAction;
use Filament\Resources\Pages\EditRecord;

class EditSubAccount extends EditRecord
{
    protected static string $resource = SubAccountResource::class;

    protected function getRedirectUrl(): string
    {
        return $this->getResource()::getUrl('index');
    }

    protected function mutateFormDataBeforeSave(array $data): array
    {
        $data['type'] = (int) $data['type'];

        return $data;
    }

    protected function getHeaderActions(): array
    {
        return [
            DeleteAction::make()
                ->disabled(fn (SubAccount $record) => SubAccountsTable::accountCount($record) > 0)
                ->tooltip(fn (SubAccount $record) => SubAccountsTable::accountCount($record) > 0 ? 'Sub account is in use and cannot be deleted' : null),
        ];
    }
}

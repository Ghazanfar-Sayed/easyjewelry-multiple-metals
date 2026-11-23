<?php

namespace App\Filament\Resources\Accounts\Pages;

use App\Filament\Resources\Accounts\AccountResource;
use App\Services\AccountOpeningAuditService;
use App\Support\Legacy;
use Filament\Resources\Pages\CreateRecord;

class CreateAccount extends CreateRecord
{
    protected static string $resource = AccountResource::class;

    /** The legacy modal reloaded the list after saving. */
    protected function getRedirectUrl(): string
    {
        return $this->getResource()::getUrl('index');
    }

    /** Legacy insert: parentcategory = sub account id or the type itself; the opening onto its columns. */
    protected function mutateFormDataBeforeCreate(array $data): array
    {
        return AccountResource::applyOpening(AccountResource::applyParentCategory($data), Legacy::userId());
    }

    /** An opening given with the account goes into its audit log, as an edit from nothing. */
    protected function afterCreate(): void
    {
        if ((float) $this->record->currency_opening_balance == 0) {
            return;
        }

        $before = AccountOpeningAuditService::captureState($this->record->getKey());
        if ($before !== null) {
            $before['total'] = 0;
            $before['from'] = '';
        }
        recordAccountOpeningAudit($this->record->getKey(), 'Edited', Legacy::userId(), $before);
    }
}

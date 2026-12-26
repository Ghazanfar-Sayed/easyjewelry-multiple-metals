<?php

namespace App\Filament\Resources\Branches\Pages;

use App\Filament\Resources\Branches\BranchResource;
use App\Filament\Resources\Branches\Schemas\BranchForm;
use App\Models\Party;
use App\Support\Metal;
use Filament\Notifications\Notification;
use Filament\Resources\Pages\CreateRecord;

class CreateBranch extends CreateRecord
{
    protected static string $resource = BranchResource::class;

    public function mount(): void
    {
        if (BranchResource::limitReached()) {
            $this->notifyLimit();
            $this->redirect($this->getResource()::getUrl('index'));

            return;
        }

        parent::mount();
    }

    /** Re-checked at save time in case another user filled the last slot meanwhile. */
    protected function beforeCreate(): void
    {
        if (BranchResource::limitReached()) {
            $this->notifyLimit();
            $this->halt();
        }
    }

    protected function notifyLimit(): void
    {
        Notification::make()
            ->danger()
            ->title('Branch limit reached')
            ->body('Your licence allows '.BranchResource::branchLimit().' branch(es).')
            ->send();
    }

    protected function mutateFormDataBeforeCreate(array $data): array
    {
        BranchForm::guardClosingDate(null, $data);

        return BranchForm::normalize($data);
    }

    /** The metal types (a relationship) are saved after the record; every branch has a default shareholder. */
    protected function afterCreate(): void
    {
        // a gold only site does not ask for the metals: the branch trades Gold
        if (Metal::goldOnly()) {
            Metal::syncBranch($this->getRecord()->getKey(), [Metal::GOLD]);
        }
        Metal::flush();
        Party::ensureShareholders();
    }

    /** The legacy modals reloaded the list after saving. */
    protected function getRedirectUrl(): string
    {
        return $this->getResource()::getUrl('index');
    }
}

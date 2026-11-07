<?php

namespace App\Filament\Resources\Branches\Pages;

use App\Filament\Resources\Branches\BranchResource;
use App\Filament\Resources\Branches\Schemas\BranchForm;
use App\Support\Metal;
use App\Filament\Resources\Branches\Tables\BranchesTable;
use App\Filament\Support\GuardsEditConflict;
use Filament\Actions\DeleteAction;
use Filament\Resources\Pages\EditRecord;

class EditBranch extends EditRecord
{
    use GuardsEditConflict;

    protected static string $resource = BranchResource::class;

    protected function mutateFormDataBeforeFill(array $data): array
    {
        return BranchForm::fill($data);
    }

    protected function mutateFormDataBeforeSave(array $data): array
    {
        BranchForm::guardClosingDate((int) $this->getRecord()->getKey(), $data);

        return BranchForm::normalize($data);
    }

    /** The metal types (a relationship) are saved after the record. */
    protected function afterSave(): void
    {
        Metal::flush();
    }

    /** The legacy modals reloaded the list after saving. */
    protected function getRedirectUrl(): string
    {
        return $this->getResource()::getUrl('index');
    }

    protected function getHeaderActions(): array
    {
        return [
            DeleteAction::make()
                ->disabled(fn ($record) => BranchesTable::inUse($record))
                ->tooltip(fn ($record) => BranchesTable::inUse($record) ? 'Branch is in use and cannot be deleted' : null),
        ];
    }
}

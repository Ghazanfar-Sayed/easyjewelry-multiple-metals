<?php

namespace App\Filament\Resources\PartyTypes\Pages;

use App\Filament\Resources\PartyTypes\PartyTypeResource;
use App\Filament\Resources\PartyTypes\Tables\PartyTypesTable;
use App\Filament\Support\GuardsEditConflict;
use App\Models\PartyType;
use Filament\Actions\DeleteAction;
use Filament\Resources\Pages\EditRecord;

class EditPartyType extends EditRecord
{
    use GuardsEditConflict;

    protected static string $resource = PartyTypeResource::class;

    protected function getRedirectUrl(): string
    {
        return $this->getResource()::getUrl('index');
    }

    /** A built-in type keeps its flags (the disabled toggles are not trusted). */
    protected function mutateFormDataBeforeSave(array $data): array
    {
        /** @var PartyType $record */
        $record = $this->getRecord();

        if ($record->isBuiltIn()) {
            unset($data['is_partner'], $data['no_trn']);
        }

        return $data;
    }

    protected function getHeaderActions(): array
    {
        return [
            DeleteAction::make()
                ->disabled(fn (PartyType $record) => ! PartyTypesTable::canDelete($record))
                ->tooltip(fn (PartyType $record) => PartyTypesTable::deleteTooltip($record)),
        ];
    }
}

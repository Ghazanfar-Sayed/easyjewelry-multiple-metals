<?php

namespace App\Filament\Resources\MetalTypes\Pages;

use App\Filament\Resources\MetalTypes\MetalTypeResource;
use App\Filament\Resources\MetalTypes\Schemas\MetalTypeForm;
use App\Filament\Resources\MetalTypes\Tables\MetalTypesTable;
use App\Filament\Support\GuardsEditConflict;
use Filament\Actions\DeleteAction;
use Filament\Resources\Pages\EditRecord;

class EditMetalType extends EditRecord
{
    use GuardsEditConflict;

    protected static string $resource = MetalTypeResource::class;

    protected function mutateFormDataBeforeSave(array $data): array
    {
        return MetalTypeForm::stamp($data, $this->getRecord());
    }

    protected function getRedirectUrl(): string
    {
        return $this->getResource()::getUrl('index');
    }

    protected function getHeaderActions(): array
    {
        return [
            DeleteAction::make()
                ->disabled(fn ($record) => MetalTypesTable::inUse($record))
                ->tooltip(fn ($record) => MetalTypesTable::inUseReason($record)),
        ];
    }
}

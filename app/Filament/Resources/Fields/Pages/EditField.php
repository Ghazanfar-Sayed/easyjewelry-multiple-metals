<?php

namespace App\Filament\Resources\Fields\Pages;

use App\Filament\Resources\Fields\FieldResource;
use App\Filament\Resources\Fields\Tables\FieldsTable;
use App\Filament\Support\GuardsEditConflict;
use Filament\Actions\DeleteAction;
use Filament\Resources\Pages\EditRecord;

class EditField extends EditRecord
{
    use GuardsEditConflict;

    protected static string $resource = FieldResource::class;

    protected function mutateFormDataBeforeSave(array $data): array
    {
        $data['category'] = (int) ($data['category'] ?? 0);

        return $data;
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
                ->disabled(fn ($record) => FieldsTable::inUse($record))
                ->tooltip(fn ($record) => FieldsTable::inUse($record) ? 'Field has inputs and cannot be deleted' : null),
        ];
    }
}

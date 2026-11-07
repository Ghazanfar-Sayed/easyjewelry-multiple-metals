<?php

namespace App\Filament\Resources\Currencies\Pages;

use App\Filament\Resources\Currencies\CurrencyResource;
use App\Filament\Resources\Currencies\Tables\CurrenciesTable;
use App\Filament\Support\GuardsEditConflict;
use Filament\Actions\DeleteAction;
use Filament\Resources\Pages\EditRecord;

class EditCurrency extends EditRecord
{
    use GuardsEditConflict;

    protected static string $resource = CurrencyResource::class;

    protected function mutateFormDataBeforeSave(array $data): array
    {
        $data['primary_currency'] = (int) ($data['primary_currency'] ?? 0);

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
                ->disabled(fn ($record) => CurrenciesTable::inUse($record))
                ->tooltip(fn ($record) => CurrenciesTable::inUse($record) ? 'Currency is in use and cannot be deleted' : null),
        ];
    }
}

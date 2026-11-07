<?php

namespace App\Filament\Resources\VatCodes\Pages;

use App\Filament\Resources\VatCodes\Tables\VatCodesTable;
use App\Filament\Resources\VatCodes\VatCodeResource;
use App\Filament\Support\GuardsEditConflict;
use Filament\Actions\DeleteAction;
use Filament\Resources\Pages\EditRecord;

class EditVatCode extends EditRecord
{
    use GuardsEditConflict;

    protected static string $resource = VatCodeResource::class;

    protected function getRedirectUrl(): string
    {
        return $this->getResource()::getUrl('index');
    }

    protected function getHeaderActions(): array
    {
        return [
            DeleteAction::make()
                ->disabled(fn ($record) => VatCodesTable::inUse($record))
                ->tooltip(fn ($record) => VatCodesTable::inUse($record) ? 'VAT code is used by items and cannot be deleted' : null),
        ];
    }
}

<?php

namespace App\Filament\Resources\Parties\Pages;

use App\Filament\Resources\Parties\Actions\PartyOpeningAction;
use App\Filament\Resources\Parties\PartyResource;
use App\Filament\Resources\Parties\Tables\PartiesTable;
use App\Models\Party;
use App\Support\Legacy;
use Filament\Actions\Action;
use Filament\Actions\DeleteAction;
use Filament\Resources\Pages\EditRecord;
use Filament\Support\Icons\Heroicon;

class EditParty extends EditRecord
{
    protected static string $resource = PartyResource::class;

    /** The legacy modal reloaded the list after saving. */
    protected function getRedirectUrl(): string
    {
        return $this->getResource()::getUrl('index');
    }

    /** Legacy update: only the edit-modal columns, '' when empty, integer codes. */
    protected function mutateFormDataBeforeSave(array $data): array
    {
        $data = PartyResource::nullsToEmptyStrings($data);
        $data['type'] = (int) $data['type'];
        $data['currency'] = (int) $data['currency'];
        $data['branch'] = (int) $data['branch'];

        return $data;
    }

    protected function getHeaderActions(): array
    {
        $isSalesman = Legacy::role() === 2;

        return [
            Action::make('statement')
                ->label('Statement')
                ->icon(Heroicon::OutlinedDocumentText)
                ->color('info')
                ->url(fn (Party $record) => \App\Filament\Pages\Reports\PartyStatement::getUrl(['party' => $record->id])),
            PartyOpeningAction::make()->disabled($isSalesman),
            DeleteAction::make()
                ->disabled(fn (Party $record) => $isSalesman || PartiesTable::inUse($record))
                ->tooltip(fn (Party $record) => PartiesTable::inUse($record) ? 'Party is in use and cannot be deleted' : null),
        ];
    }
}

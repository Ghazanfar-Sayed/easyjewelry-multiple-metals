<?php

namespace App\Filament\Resources\Parties\Pages;

use App\Filament\Resources\Parties\Actions\PartyOpeningAction;
use App\Filament\Resources\Parties\PartyResource;
use App\Filament\Resources\Parties\Tables\PartiesTable;
use App\Models\Party;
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
        // the branch stays while the party has records there, and for users tied to a branch
        if (! Party::canChooseBranches() || Party::branchLocked($this->getRecord())) {
            $data['branch'] = $this->getRecord()->branch;
        }
        $data['branch'] = (int) $data['branch'];

        return $data;
    }

    protected function getHeaderActions(): array
    {
        // The page itself needs party.edit; DeleteAction checks party.delete.
        return [
            Action::make('statement')
                ->label('Statement')
                ->icon(Heroicon::OutlinedDocumentText)
                ->color('info')
                ->url(fn (Party $record) => \App\Filament\Pages\Reports\PartyStatement::getUrl(['party' => $record->id])),
            PartyOpeningAction::make(),
            DeleteAction::make()
                ->disabled(fn (Party $record) => PartiesTable::inUse($record))
                ->tooltip(fn (Party $record) => PartiesTable::inUse($record) ? 'Party is in use and cannot be deleted' : null),
        ];
    }
}

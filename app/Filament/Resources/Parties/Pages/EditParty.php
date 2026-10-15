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
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Facades\DB;

class EditParty extends EditRecord
{
    protected static string $resource = PartyResource::class;

    /** The chosen branches (Party::chosenBranches(), null = every branch). */
    protected ?array $partyBranches = null;

    /** The legacy modal reloaded the list after saving. */
    protected function getRedirectUrl(): string
    {
        return $this->getResource()::getUrl('index');
    }

    /** The branch multi-select: the party's branches, or [ALL_BRANCHES]. */
    protected function mutateFormDataBeforeFill(array $data): array
    {
        $data['branches'] = array_map('strval', Party::branchIds((object) $data) ?? [Party::ALL_BRANCHES]);

        return $data;
    }

    /** Legacy update: only the edit-modal columns, '' when empty, integer codes. */
    protected function mutateFormDataBeforeSave(array $data): array
    {
        $this->partyBranches = Party::chosenBranches($data['branches'] ?? [], $this->getRecord()->getKey());
        unset($data['branches']);

        $data = PartyResource::nullsToEmptyStrings($data);
        $data['type'] = (int) $data['type'];
        $data['currency'] = (int) $data['currency'];
        $data['branch'] = Party::primaryBranch($this->partyBranches);

        return $data;
    }

    /** tbl_party row + its other branches (tbl_party_branch). */
    protected function handleRecordUpdate(Model $record, array $data): Model
    {
        return DB::transaction(function () use ($record, $data) {
            $record = parent::handleRecordUpdate($record, $data);
            Party::saveOtherBranches($record->getKey(), $this->partyBranches);

            return $record;
        });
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

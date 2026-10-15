<?php

namespace App\Filament\Resources\Parties\Pages;

use App\Filament\Resources\Parties\PartyResource;
use App\Models\Party;
use Filament\Resources\Pages\CreateRecord;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Facades\DB;

class CreateParty extends CreateRecord
{
    protected static string $resource = PartyResource::class;

    /** The chosen branches (Party::chosenBranches(), null = every branch). */
    protected ?array $partyBranches = null;

    /** The legacy modal reloaded the list after saving. */
    protected function getRedirectUrl(): string
    {
        return $this->getResource()::getUrl('index');
    }

    /** Legacy insert: every column posted as-is ('' when empty), codes stay integers. */
    protected function mutateFormDataBeforeCreate(array $data): array
    {
        $this->partyBranches = Party::chosenBranches($data['branches'] ?? []);
        unset($data['branches']);

        $data = PartyResource::nullsToEmptyStrings($data);
        $data['type'] = (int) $data['type'];
        $data['currency'] = (int) $data['currency'];
        $data['branch'] = Party::primaryBranch($this->partyBranches);

        return $data;
    }

    /** tbl_party row + its other branches (tbl_party_branch). */
    protected function handleRecordCreation(array $data): Model
    {
        return DB::transaction(function () use ($data) {
            $record = parent::handleRecordCreation($data);
            Party::saveOtherBranches($record->getKey(), $this->partyBranches);

            return $record;
        });
    }
}

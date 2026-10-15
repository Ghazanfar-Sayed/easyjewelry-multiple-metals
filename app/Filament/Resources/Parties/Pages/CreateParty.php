<?php

namespace App\Filament\Resources\Parties\Pages;

use App\Filament\Resources\Parties\PartyResource;
use App\Models\Party;
use Filament\Notifications\Notification;
use Filament\Resources\Pages\CreateRecord;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Validation\ValidationException;

class CreateParty extends CreateRecord
{
    protected static string $resource = PartyResource::class;

    /** The chosen branch ids (Party::chosenBranches()). */
    protected array $partyBranches = [];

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

        return $data;
    }

    /** One tbl_party row per chosen branch with its own id (Party::createInBranches()). */
    protected function handleRecordCreation(array $data): Model
    {
        if ($this->partyBranches === []) {
            throw ValidationException::withMessages(['data.branches' => 'Select a branch']);
        }

        $created = Party::createInBranches($data, $this->partyBranches);
        if ($created === []) {
            throw ValidationException::withMessages(['data.contact_number' => 'Duplicate Party']);
        }

        if ($skipped = array_values(array_diff($this->partyBranches, array_keys($created)))) {
            Notification::make()->warning()
                ->title('Added to '.Party::namesOf(array_keys($created)))
                ->body(Party::namesOf($skipped).' already had this party.')
                ->send();
        }

        return Party::findOrFail(reset($created));
    }
}

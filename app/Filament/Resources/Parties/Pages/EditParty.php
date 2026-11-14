<?php

namespace App\Filament\Resources\Parties\Pages;

use App\Filament\Pages\FindTransactions;
use App\Filament\Pages\Reports\PartyStatement;
use App\Filament\Resources\Parties\Actions\PartyOpeningAction;
use App\Filament\Resources\Parties\PartyResource;
use App\Filament\Resources\Parties\Schemas\PartyForm;
use App\Filament\Resources\Parties\Tables\PartiesTable;
use App\Filament\Support\GuardsEditConflict;
use App\Models\Party;
use Filament\Actions\Action;
use Filament\Actions\DeleteAction;
use Filament\Resources\Pages\EditRecord;
use Filament\Support\Icons\Heroicon;

class EditParty extends EditRecord
{
    use GuardsEditConflict;

    protected static string $resource = PartyResource::class;

    /** The legacy modal reloaded the list after saving. */
    protected function getRedirectUrl(): string
    {
        return $this->getResource()::getUrl('index');
    }

    /**
     * A party added with no birthday carries 0000-00-00 (tbl_party.birthday is NOT NULL and the
     * legacy add modal posts an empty string), which the date picker would otherwise show as
     * 30/11/-001. It is an empty date box instead.
     */
    protected function mutateFormDataBeforeFill(array $data): array
    {
        if (str_starts_with((string) ($data['birthday'] ?? ''), '0000')) {
            $data['birthday'] = null;
        }

        // "+971501234567" as the dialling-code picker and the number after it
        return PartyForm::splitContact($data);
    }

    /** Legacy update: the posted columns, '' when empty, integer codes. */
    protected function mutateFormDataBeforeSave(array $data): array
    {
        $data = PartyResource::nullsToEmptyStrings($data);
        // a default shareholder stays a partner party
        $data['type'] = $this->getRecord()->is_system ? (int) $this->getRecord()->type : (int) $data['type'];
        $data['currency'] = (int) $data['currency'];
        // the branch stays while the party has records there, and for users tied to a branch
        if (! Party::canChooseBranches() || Party::branchLocked($this->getRecord())) {
            $data['branch'] = $this->getRecord()->branch;
        }
        $data['branch'] = (int) $data['branch'];

        // the contact number with its dialling code (or still without one, as saved) and the nationality
        $data = PartyForm::withContact($data, $this->getRecord());

        // FTA plan F3: the tax profile, with its nullable dates (after the '' of the legacy columns)
        return PartyForm::withTax($data);
    }

    protected function getHeaderActions(): array
    {
        // The page itself needs party.edit; DeleteAction checks party.delete.
        return [
            Action::make('statement')
                ->label('Statement')
                ->icon(Heroicon::OutlinedDocumentText)
                ->color('info')
                ->url(fn (Party $record) => PartyStatement::getUrl(['party' => $record->id])),
            Action::make('history')
                ->label('History')
                ->icon(Heroicon::OutlinedClock)
                ->color('info')
                ->url(fn (Party $record) => FindTransactions::getUrl(['party' => $record->id]))
                ->visible(fn () => FindTransactions::canAccess()),
            PartyOpeningAction::make(),
            DeleteAction::make()
                ->disabled(fn (Party $record) => PartiesTable::inUse($record))
                ->tooltip(fn (Party $record) => PartiesTable::deleteTip($record)),
        ];
    }
}

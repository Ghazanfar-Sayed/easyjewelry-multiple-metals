<?php

namespace App\Filament\Resources\Parties\Support;

use App\Filament\Resources\Parties\PartyResource;
use App\Filament\Resources\Parties\Schemas\PartyForm;
use App\Models\Party;
use Filament\Actions\Action;
use Filament\Forms\Components\Select;
use Filament\Schemas\Components\Utilities\Get;
use Filament\Schemas\Schema;
use Filament\Support\Enums\Width;
use Illuminate\Validation\ValidationException;

/**
 * The "+" of the party select on a sales or purchase document: the Add Party form in a modal, and
 * the new party selected on the document (the select's afterStateUpdated() then brings its currency
 * and rate), for roles with party.create.
 *
 * The select lists the parties of the document's branch, so the party goes into that branch and
 * the "+" waits until the document has one. Parties > Add Party is where it can go to several.
 *
 * With $hint the select also says so underneath (for the roles that see the "+"). It is the select's
 * helper text, so a helperText() set after this replaces it.
 */
class AddPartyOption
{
    public const HINT = 'Not in the list? Click + to add a new party right here.';

    public static function on(Select $select, bool $hint = false): Select
    {
        if ($hint) {
            $select->helperText(fn (): ?string => PartyResource::permits('create') ? self::HINT : null);
        }

        return $select
            ->createOptionModalHeading('Add Party')
            // a string model: no record, or the $record of PartyForm would be the document on an edit page
            ->createOptionForm(fn (Schema $schema, Get $get): Schema => PartyForm::configure(
                $schema->model(Party::class)->operation('create'),
                (int) $get('branch'),
            ))
            ->createOptionUsing(fn (array $data, Schema $schema, Get $get): int => self::create($data, (int) $get('branch'), $schema))
            ->createOptionAction(fn (Action $action, Get $get): Action => $action
                ->tooltip(blank($get('branch')) ? 'Choose the branch first' : 'Add Party')
                ->modalWidth(Width::FourExtraLarge)
                ->visible(PartyResource::permits('create'))
                ->disabled(blank($get('branch'))));
    }

    /** @return int the new party's id */
    protected static function create(array $data, int $branch, Schema $schema): int
    {
        $created = Party::createInBranches(PartyResource::columnsToAdd($data), [$branch]);

        // the form's rule stops a duplicate; this one came in between
        if ($created === []) {
            throw ValidationException::withMessages([$schema->getStatePath().'.contact_number' => 'Duplicate Party']);
        }

        return $created[$branch];
    }
}

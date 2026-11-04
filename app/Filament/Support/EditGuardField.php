<?php

namespace App\Filament\Support;

use App\Exceptions\EditConflictException;
use App\Support\EditGuard;
use Filament\Actions\Action;
use Filament\Forms\Components\Hidden;
use Filament\Notifications\Notification;

/**
 * Concurrent edit protection for an edit that happens in a modal action rather than on an edit page
 * (App\Support\EditGuard; the pages use GuardsEditConflict): a hidden field carries the token taken
 * when the modal was filled, and the action's save refuses a record that changed since then.
 *
 *   ->fillForm(fn ($record) => EditGuardField::fill([...], 'party_opening', $record->getKey()))
 *   ->schema([..., EditGuardField::make()])
 *   ->action(function (array $data, $record, Action $action) { EditGuardField::guard($action, 'party_opening', $record->getKey(), $data); ... })
 */
class EditGuardField
{
    public const NAME = 'edit_guard_token';

    public static function make(): Hidden
    {
        return Hidden::make(self::NAME);
    }

    /** The modal's fill data with the token of the record as it is now. */
    public static function fill(array $data, string $doc, int|string $id): array
    {
        $data[self::NAME] = EditGuard::token($doc, $id);
        EditGuard::touch($doc, $id);

        return $data;
    }

    /** Halts the action (nothing saved) with a notification when the record changed since the modal opened. */
    public static function guard(Action $action, string $doc, int|string $id, array $data): void
    {
        try {
            EditGuard::guard($doc, $id, $data[self::NAME] ?? null);
        } catch (EditConflictException $e) {
            Notification::make()->danger()->title(EditConflictException::TITLE)->body($e->getMessage())->persistent()->send();
            $action->halt();
        }
        EditGuard::leave($doc, $id);
    }
}

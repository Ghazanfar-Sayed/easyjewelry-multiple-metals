<?php

namespace App\Filament\Support;

use App\Exceptions\ClosedPeriodException;
use App\Support\ClosingDate;
use Closure;
use Filament\Actions\Action;
use Filament\Forms\Components\TextInput;
use Filament\Notifications\Notification;
use Filament\Support\Icons\Heroicon;

/**
 * Closing date (App\Support\ClosingDate) in the panel: the password field / modal and the guard of
 * the actions that write transactions outside the create / edit pages (deletes, payments, ...).
 */
class ClosingDateFields
{
    /**
     * Optional password field of a writing action's form; shown while any closing date is set.
     * Only needed when the action's date falls in a closed period (authorize() says so otherwise).
     */
    public static function passwordField(string $name = 'closing_password'): TextInput
    {
        return TextInput::make($name)
            ->label('Closing-date password')
            ->helperText('Only needed for a date in a closed period.')
            ->password()->revealable()->autocomplete('off')
            ->dehydrated()
            ->visible(fn () => ClosingDate::instance()->configured() && ClosingDate::instance()->passwordSet());
    }

    /** The delete confirmation's extra field when the record is in a closed period. */
    public static function deleteSchema(int $type, mixed $id): array
    {
        $closing = ClosingDate::instance();
        $blocking = $closing->blocking($closing->deleteChecks($type, $id));

        if ($blocking === null || ! $closing->passwordSet()) {
            return [];
        }

        return [
            TextInput::make('closing_password')
                ->label('Closing-date password')
                ->helperText($closing->message($blocking))
                ->password()->revealable()->autocomplete('off')
                ->required(),
        ];
    }

    /**
     * Guard a write: true when every check is open or $password unlocks the request; otherwise a
     * danger notification (the caller halts its action).
     *
     * @param  iterable<array{0: mixed, 1: ?int}>  $checks
     */
    public static function authorize(iterable $checks, ?string $password = null): bool
    {
        try {
            ClosingDate::instance()->guard($checks, $password);

            return true;
        } catch (ClosedPeriodException $e) {
            Notification::make()->danger()->title(ClosedPeriodException::TITLE)->body($e->getMessage())->persistent()->send();

            return false;
        }
    }

    /** authorize() for a delete type + id (ajaxdelete / LegacyDeleter types). */
    public static function authorizeDelete(int $type, mixed $id, ?string $password = null): bool
    {
        return self::authorize(ClosingDate::instance()->deleteChecks($type, $id), $password);
    }

    /**
     * The "Closed period" modal of a create / edit page: unlock with the closing-date password,
     * then run $then (save again) in the same request.
     */
    public static function passwordAction(string $name, Closure $message, Closure $then): Action
    {
        return Action::make($name)
            ->modalHeading('Closed period')
            ->modalDescription($message)
            ->modalIcon(Heroicon::OutlinedLockClosed)
            ->modalIconColor('danger')
            ->modalSubmitActionLabel('Unlock and save')
            ->schema([
                TextInput::make('closing_password')
                    ->label('Closing-date password')
                    ->password()->revealable()->autocomplete('off')
                    ->required(),
            ])
            ->action(function (array $data, Action $action) use ($then) {
                $closing = ClosingDate::instance();
                if (! $closing->unlock($data['closing_password'] ?? null)) {
                    Notification::make()->danger()
                        ->title($closing->tooManyAttempts() ? 'Too many wrong closing-date passwords, try again in a minute.' : 'Wrong closing-date password')
                        ->send();
                    $action->halt();
                }

                $then();
            });
    }
}

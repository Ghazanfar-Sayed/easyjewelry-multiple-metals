<?php

namespace App\Filament\Support;

use App\Exceptions\ClosedPeriodException;
use App\Support\ClosingDate;
use App\Support\VoidRegister;
use Closure;
use Filament\Actions\Action;
use Filament\Forms\Components\Textarea;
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

    /**
     * The delete confirmation's extra fields: the reason (every transaction, and every void: FTA plan F16)
     * and the closing-date password when the record is in a closed period (none in a filed VAT period: no
     * password opens it).
     */
    public static function deleteSchema(int $type, mixed $id, string $doing = 'deleting'): array
    {
        $fields = [];
        if (VoidRegister::needsReason($type)) {
            $fields[] = Textarea::make('void_reason')
                ->label('Reason for '.$doing)
                ->helperText(VoidRegister::voids($type) ? 'The number is kept in the register of voided and deleted transactions with this reason.'
                    : 'Kept in the audit log and in the register of voided and deleted transactions.')
                ->rows(2)->maxLength(VoidRegister::MAX_REASON)
                ->required();
        }

        $closing = ClosingDate::instance();
        $blocking = $closing->blocking($closing->deleteChecks($type, $id));
        if ($blocking !== null && empty($blocking['filed']) && $closing->passwordSet()) {
            $fields[] = TextInput::make('closing_password')
                ->label('Closing-date password')
                ->helperText($closing->message($blocking))
                ->password()->revealable()->autocomplete('off')
                ->required();
        }

        return $fields;
    }

    /** Guard a delete (its reason, closing date, filed VAT period) and keep the reason; false = halt. */
    public static function authorizeDeleteWith(int $type, mixed $id, array $data): bool
    {
        VoidRegister::setReason($data['void_reason'] ?? null);
        if (($error = VoidRegister::missingReason($type)) !== null) {
            Notification::make()->danger()->title('Not deleted !')->body($error)->persistent()->send();

            return false;
        }

        return self::authorizeDelete($type, $id, $data['closing_password'] ?? null);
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

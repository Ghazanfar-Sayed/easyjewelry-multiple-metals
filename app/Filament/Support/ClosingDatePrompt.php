<?php

namespace App\Filament\Support;

use App\Exceptions\ClosedPeriodException;
use App\Support\ClosingDate;
use Filament\Actions\Action;
use Filament\Notifications\Notification;

/**
 * Closing date (App\Support\ClosingDate) on a Filament create / edit page — the shared part of
 * GuardsClosingDateOnCreate / GuardsClosingDateOnEdit.
 *
 * When the save touches a closed period, the save halts and the "Closed period" modal asks for the
 * closing-date password; once it is right the same request saves again (every save asks again).
 */
trait ClosingDatePrompt
{
    /**
     * The new [date, branch] checks of the form state. Default: the `date` key with the `branch` key
     * (create) or with the stored branches (edit — no edit page moves a document to another branch).
     * Pages whose keys differ override this.
     *
     * @param  list<array{0: ?string, 1: ?int}>  $stored
     * @return list<array{0: ?string, 1: ?int}>
     */
    protected function closingChecks(array $state, array $stored): array
    {
        return ClosingDate::at($state['date'] ?? null, $stored ? array_column($stored, 1) : ($state['branch'] ?? null));
    }

    /** @return list<array{0: ?string, 1: ?int}> */
    protected function closingStoredChecks(): array
    {
        return [];
    }

    protected function closingBlocking(): ?array
    {
        $stored = $this->closingStoredChecks();

        return ClosingDate::instance()->blocking(array_merge($stored, $this->closingChecks($this->data ?? [], $stored)));
    }

    /** Halt the save of a closed period, asking for the closing-date password. */
    protected function guardClosingDate(): void
    {
        $closing = ClosingDate::instance();
        if (($blocking = $this->closingBlocking()) === null || ($closing->isUnlocked() && empty($blocking['filed']))) {
            return;
        }

        // a filed VAT period (FTA plan F16) cannot be opened with the password
        if (! $closing->passwordSet() || ! empty($blocking['filed'])) {
            Notification::make()->danger()->title(ClosedPeriodException::TITLE)->body($closing->message($blocking))->persistent()->send();
        } elseif (filled($this->mountedActions)) {
            $this->replaceMountedAction('closingPassword'); // saved from an action (e.g. "Save and close")
        } else {
            $this->mountAction('closingPassword');
        }

        $this->halt();
    }

    public function closingPasswordAction(): Action
    {
        return ClosingDateFields::passwordAction(
            'closingPassword',
            fn () => ($blocking = $this->closingBlocking()) !== null
                ? ClosingDate::instance()->message($blocking)
                : 'This transaction is in a closed period.',
            fn () => $this->resumeAfterClosingPassword(),
        );
    }
}

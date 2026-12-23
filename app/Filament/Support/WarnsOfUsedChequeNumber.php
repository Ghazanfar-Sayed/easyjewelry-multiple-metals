<?php

namespace App\Filament\Support;

use App\Support\ChequeNumberCheck;
use Filament\Actions\Action;
use Filament\Support\Icons\Heroicon;

/**
 * Enter / Edit Cheque: a cheque number already used on the bank stops the save and asks (ChequeNumberCheck), like
 * QuickBooks. "Use it anyway" saves again in the same request, as after the closing-date password, whose
 * resumeAfterClosingPassword() the page has.
 */
trait WarnsOfUsedChequeNumber
{
    /** The number and bank the user chose to use anyway (ChequeNumberCheck::key()). */
    public ?string $chequeNumberAnyway = null;

    /** @param  array<string, mixed>  $data  the normalized form data */
    protected function guardChequeNumber(array $data, ?int $id = null): void
    {
        if ($this->chequeNumberAnyway === ChequeNumberCheck::key($data['expense_account'], $data['chequenumber'])) {
            return;
        }

        $warning = ChequeNumberCheck::warning($data['payment_mode'], $data['expense_account'], $data['chequenumber'], $id);
        if ($warning === null) {
            return;
        }

        $arguments = ['warning' => $warning, 'key' => ChequeNumberCheck::key($data['expense_account'], $data['chequenumber'])];
        if (filled($this->mountedActions)) {
            $this->replaceMountedAction('chequeNumberUsed', $arguments);
        } else {
            $this->mountAction('chequeNumberUsed', $arguments);
        }

        $this->halt();
    }

    public function chequeNumberUsedAction(): Action
    {
        return Action::make('chequeNumberUsed')
            ->requiresConfirmation()
            ->modalHeading('Cheque number already used')
            ->modalDescription(fn (array $arguments): string => (string) ($arguments['warning'] ?? ''))
            ->modalIcon(Heroicon::OutlinedExclamationTriangle)
            ->modalIconColor('warning')
            ->color('warning')
            ->modalSubmitActionLabel('Use it anyway')
            ->modalCancelActionLabel('Go back')
            ->action(function (array $arguments): void {
                $this->chequeNumberAnyway = (string) ($arguments['key'] ?? '');
                $this->resumeAfterClosingPassword();
            });
    }
}

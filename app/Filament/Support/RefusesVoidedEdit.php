<?php

namespace App\Filament\Support;

use App\Support\PostedDocument;
use App\Support\VoidedDocument;
use Filament\Notifications\Notification;
use Filament\Support\Exceptions\Halt;
use Illuminate\Http\Exceptions\HttpResponseException;

/**
 * FTA plan R1.6: the panel's edit page of an invoice, return or bill refuses a voided document — opening
 * it goes to the view page, saving it is halted (the classic edit pages: EnsureNotVoided).
 *
 * E-invoicing register: the same for a document posted for e-invoicing (App\Support\PostedDocument),
 * administrators included; also used by EditExpense ('expense', which has no void).
 */
trait RefusesVoidedEdit
{
    /** $open: the page is being opened (redirect to its view page); else a save is halted. */
    protected function refuseVoided(string $kind, bool $open = true): void
    {
        $record = $this->getRecord();
        $error = VoidedDocument::editError($kind, $record->getKey()) ?? PostedDocument::editError($kind, $record->getKey());
        if ($error === null) {
            return;
        }
        Notification::make()->danger()->title('Not allowed')->body($error)->send();

        if (! $open) {
            throw new Halt;
        }

        throw new HttpResponseException(redirect()->to($this->getResource()::getUrl('view', ['record' => $record])));
    }
}

<?php

namespace App\Filament\Support;

use App\Support\ClosingDate;

/**
 * Closing date on an EditRecord page of a transaction: editing one whose stored or new date is on or
 * before its branch's closing date needs the closing-date password (App\Support\ClosingDate). The page
 * names its document kind in `protected static string $closingDocument` (ClosingDate::DOCUMENTS).
 * Uses the beforeSave hook, so the page must not define its own.
 */
trait GuardsClosingDateOnEdit
{
    use ClosingDatePrompt;

    protected function beforeSave(): void
    {
        $this->guardClosingDate();
    }

    protected function closingStoredChecks(): array
    {
        return ClosingDate::instance()->documentChecks(static::$closingDocument, $this->getRecord()->getKey());
    }

    protected function resumeAfterClosingPassword(): void
    {
        $this->save();
    }
}

<?php

namespace App\Filament\Support;

/**
 * Closing date on a CreateRecord page of a transaction: creating one dated on or before its branch's
 * closing date needs the closing-date password (App\Support\ClosingDate). Uses the beforeCreate hook,
 * so the page must not define its own.
 */
trait GuardsClosingDateOnCreate
{
    use ClosingDatePrompt;

    protected function beforeCreate(): void
    {
        $this->guardClosingDate();
    }

    protected function resumeAfterClosingPassword(): void
    {
        // PORT-ERA ADDITION: a Save & New stopped for the password goes on as Save & New (SavesAndNew)
        if (property_exists($this, 'saveAndNewPressed') && $this->saveAndNewPressed) {
            $this->createAnother();

            return;
        }

        $this->create();
    }
}

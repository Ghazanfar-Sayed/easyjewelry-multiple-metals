<?php

namespace App\Filament\Support;

use App\Support\GoldLedger\LedgerRefusedException;
use Filament\Notifications\Notification;

/**
 * Gold ledger (README "Gold ledger") on a page that saves a document. Once the ledger is live, a
 * document it refuses throws App\Support\GoldLedger\LedgerRefusedException from GoldLedger::sync()
 * inside the save transaction; CreateRecord / EditRecord (and a Filament action) roll their
 * transaction back and rethrow it, so nothing of the document is saved. This trait turns it into a
 * persistent danger notification and stops it there, so the page stays open with the form data the
 * user typed. Any other exception is left alone.
 */
trait ReportsLedgerRefusal
{
    /**
     * Livewire's trait-level exception hook (exception + trait base name), called with named
     * arguments for every exception a component method throws. It has to be public, so it does not
     * type its arguments: a browser calling it directly can never pass an exception, and nothing happens.
     */
    public function exceptionReportsLedgerRefusal($e, $stopPropagation): void
    {
        if (! $e instanceof LedgerRefusedException) {
            return;
        }

        Notification::make()->danger()->title($e->title)->body($e->getMessage())->persistent()->send();

        $stopPropagation();
    }
}

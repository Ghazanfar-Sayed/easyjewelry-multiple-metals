<?php

namespace App\Console\Commands;

use App\Services\GoldLedger\GoldLedger;
use App\Services\GoldLedger\ItemClassifier;
use Illuminate\Console\Command;

/**
 * Give every item without a metal one (README "Gold ledger"): items seeded or imported after the
 * migration have none, and the gold ledger leaves them out of the priced pools.
 */
class LedgerClassifyItems extends Command
{
    protected $signature = 'ej:ledger-classify-items
        {--dry-run : Only show what would be set}
        {--all : Re-derive every item, also the ones already classified (refused once the ledger is live)}';

    protected $description = 'Set the metal (gold / silver / platinum) of the items that have none, from their karat and description';

    public function handle(ItemClassifier $classifier): int
    {
        if ($this->option('all') && ! $this->option('dry-run') && GoldLedger::enforcing()) {
            $this->error('The gold ledger is live: re-deriving classified items would move their history to another pool. Change single items on the item form instead.');

            return self::FAILURE;
        }

        $result = $classifier->classify(! $this->option('dry-run'), (bool) $this->option('all'));

        if ($result['classified'] === []) {
            $this->info('No item needed a metal.');
        } else {
            $this->info(($this->option('dry-run') ? 'Would set: ' : 'Set: ').collect($result['classified'])->map(fn ($n, $metal) => $n.' '.$metal)->implode(', '));
        }

        if ($result['unclassified'] !== []) {
            $this->warn(count($result['unclassified']).' item(s) could not be told apart and stay unclassified — set their metal on the item form: '.implode(', ', array_slice($result['unclassified'], 0, 30)));
        }

        return self::SUCCESS;
    }
}

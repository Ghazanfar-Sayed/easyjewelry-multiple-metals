<?php

namespace App\Console\Commands;

use App\Services\GoldLedger\GoldLedger;
use App\Services\GoldLedger\RebuildService;
use App\Support\GoldLedger\ExceptionKind;
use Illuminate\Console\Command;

/**
 * Rebuild the gold ledger from every existing document (README "Gold ledger" — go-live
 * checklist). Re-runnable until go-live: each run empties the ledger first. Afterwards it is
 * refused unless --force, because rebuilding a live ledger re-costs history.
 */
class LedgerRebuild extends Command
{
    protected $signature = 'ej:ledger-rebuild
        {--dry-run : Post into memory and only report what the rebuild would record}
        {--force : Rebuild although the ledger is live (re-costs every past sale)}
        {--chunk=200 : Documents per database transaction}';

    protected $description = 'Rebuild the gold ledger (priced-gold FIFO, making layers, Unfix obligations) from all documents';

    public function handle(RebuildService $rebuild): int
    {
        if (! GoldLedger::installed()) {
            $this->error('The gold ledger tables are missing: run php artisan migrate first.');

            return self::FAILURE;
        }

        if (GoldLedger::enforcing() && ! $this->option('force') && ! $this->option('dry-run')) {
            $this->error('The gold ledger is live. Rebuilding it re-costs every past sale; pass --force if that is really intended.');

            return self::FAILURE;
        }

        if (GoldLedger::rebuilding()) {
            $this->error('A rebuild is already running.');

            return self::FAILURE;
        }

        $dryRun = (bool) $this->option('dry-run');
        $this->info($dryRun ? 'Dry run: nothing is written.' : 'Rebuilding the gold ledger… (documents saved meanwhile are picked up by ej:ledger-verify --repair)');

        $bar = null;
        $result = $rebuild->run($dryRun, (int) $this->option('chunk'), function (int $done, int $total) use (&$bar) {
            $bar ??= $this->output->createProgressBar($total);
            $bar->setProgress($done);
        });
        $bar?->finish();
        $this->newLine(2);

        if ($result['items']['classified'] !== []) {
            $this->info(($dryRun ? 'Items that would get a metal: ' : 'Items given a metal: ')
                .collect($result['items']['classified'])->map(fn ($n, $metal) => $n.' '.$metal)->implode(', ').' (from their karat / description; correct any on the item form).');
        }
        if ($result['items']['unclassified'] !== []) {
            $this->warn(count($result['items']['unclassified']).' item(s) have no metal and are left out of the priced pools: '.implode(', ', array_slice($result['items']['unclassified'], 0, 30)));
        }

        $this->info(sprintf('%d documents replayed.', $result['documents']));

        if ($result['exceptions'] === []) {
            $this->info('No exceptions.');
        } else {
            $this->warn('Exceptions to review (Reports > Ledger Reconciliation):');
            $this->table(['Kind', 'Count'], collect($result['exceptions'])->map(fn ($count, $kind) => [ExceptionKind::label($kind), $count])->values()->all());
            if (isset($result['exceptions'][ExceptionKind::UNCOVERED_GOLD])) {
                $this->line('<comment>Uncovered gold</comment>: Fix sales / sell fixings that sold more priced gold than was priced. Once the ledger is live such documents are refused.');
            }
        }

        return self::SUCCESS;
    }
}

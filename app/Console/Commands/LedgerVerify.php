<?php

namespace App\Console\Commands;

use App\Services\GoldLedger\GoldLedger;
use App\Services\GoldLedger\VerifyService;
use App\Support\GoldLedger\Dec;
use Illuminate\Console\Command;

/** Check that the gold ledger still describes the documents and adds up (exit 1 when it does not). */
class LedgerVerify extends Command
{
    protected $signature = 'ej:ledger-verify
        {--repair : Repost the documents whose ledger posting is stale}
        {--no-parties : Skip the party balance comparison}';

    protected $description = 'Verify the gold ledger against the documents and the stock';

    public function handle(VerifyService $verify): int
    {
        if (! GoldLedger::installed()) {
            $this->error('The gold ledger tables are missing: run php artisan migrate first.');

            return self::FAILURE;
        }

        $report = $verify->verify((bool) $this->option('repair'), ! $this->option('no-parties'));

        $this->line('<info>Stale documents:</info> '.count($report['stale']));
        foreach (array_slice($report['stale'], 0, 50) as $row) {
            $this->line('  '.$row['reference'].($row['repaired'] ? ' — reposted' : ''));
        }

        $this->line('<info>Layers that do not add up:</info> '.count($report['layers']));
        $this->line('<info>Barcodes in stock without a making layer:</info> '.count($report['pieces']));

        $this->newLine();
        $this->table(
            ['Metal', 'Physical g', 'Priced g', 'Uncovered g', 'Obligations g', 'Exchanges g', 'Revaluations g', 'Unexplained g'],
            array_map(fn ($r) => [
                $r['metal'], ...array_map(fn ($k) => Dec::str($r[$k], 3), ['physical', 'priced', 'uncovered', 'obligations', 'exchanges', 'revaluations', 'unexplained']),
            ], $report['metals'])
        );
        $this->line('Obligations: + metal parties owe the company, − metal the company owes (party metal openings left out).');

        if ($report['parties'] !== []) {
            $this->newLine();
            $this->warn(count($report['parties']).' parties whose Unfix balance differs from the ledger (fetchpartbals also counts hedge positions):');
            $this->table(['Party', 'Ledger g', 'Balance g', 'Difference g'], array_map(fn ($r) => [
                $r['name'].' (#'.$r['party'].')', Dec::str($r['ledger'], 3), Dec::str($r['balance'], 3), Dec::str($r['difference'], 3),
            ], array_slice($report['parties'], 0, 50)));
        }

        $ok = VerifyService::ok($report) || ($this->option('repair') && $report['layers'] === [] && $report['pieces'] === []);

        $this->newLine();
        $ok ? $this->info('The ledger is consistent.') : $this->error('The ledger needs attention.');

        return $ok ? self::SUCCESS : self::FAILURE;
    }
}

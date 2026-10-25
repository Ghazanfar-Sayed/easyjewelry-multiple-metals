<?php

namespace App\Console\Commands;

use App\Services\GoldLedger\GoldLedger;
use App\Services\GoldLedger\VerifyService;
use App\Support\GoldLedger\Ledger;
use Illuminate\Console\Command;
use Illuminate\Support\Facades\DB;

/**
 * Switch the gold ledger live: from now on a Fix sale / sell fixing / Fix purchase return short of
 * priced gold, and an edit that takes back priced gold another document used, are refused in both
 * UIs. Run it after ej:ledger-rebuild and a clean ej:ledger-verify.
 */
class LedgerGoLive extends Command
{
    protected $signature = 'ej:ledger-golive {--off : Back to soft mode (record exceptions instead of refusing)}';

    protected $description = 'Make the gold ledger live (enforce refusals), or switch it back off';

    public function handle(VerifyService $verify): int
    {
        if (! GoldLedger::installed()) {
            $this->error('The gold ledger tables are missing: run php artisan migrate first.');

            return self::FAILURE;
        }

        if ($this->option('off')) {
            DB::table('tbl_ledger_run')->where('kind', Ledger::RUN_GOLIVE)->where('status', Ledger::RUN_DONE)
                ->update(['status' => Ledger::RUN_FAILED, 'finished_at' => now(), 'note' => 'switched off']);
            GoldLedger::flush();
            $this->info('The gold ledger is back in soft mode.');

            return self::SUCCESS;
        }

        if (! DB::table('tbl_ledger_run')->where('kind', Ledger::RUN_REBUILD)->where('status', Ledger::RUN_DONE)->exists()) {
            $this->error('Run php artisan ej:ledger-rebuild first.');

            return self::FAILURE;
        }

        $report = $verify->verify(false, false);
        if (! VerifyService::ok($report)) {
            $this->error('ej:ledger-verify does not pass yet ('.count($report['stale']).' stale documents, '.count($report['layers']).' broken layers, '.count($report['pieces']).' pieces without making). Repair first.');

            return self::FAILURE;
        }

        DB::table('tbl_ledger_run')->insert([
            'kind' => Ledger::RUN_GOLIVE, 'status' => Ledger::RUN_DONE, 'started_at' => now(), 'finished_at' => now(), 'note' => 'go-live',
        ]);
        GoldLedger::flush();

        $this->info('The gold ledger is live: short priced disposals and edits taking back used gold are now refused.');

        return self::SUCCESS;
    }
}

<?php

namespace App\Console\Commands;

use App\Services\Reports\ReportScheduler;
use Illuminate\Console\Command;

/** FTA plan F22: run the scheduled reports that are due (hourly). */
class RunReports extends Command
{
    protected $signature = 'ej:reports:run';

    protected $description = 'Run the scheduled reports that are due: build the file of the last complete period, keep it and e-mail it';

    public function handle(ReportScheduler $scheduler): int
    {
        $this->info($scheduler->runDue().' scheduled report(s) run.');

        return self::SUCCESS;
    }
}

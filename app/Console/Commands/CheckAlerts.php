<?php

namespace App\Console\Commands;

use App\Services\SystemAlerts;
use Illuminate\Console\Command;

/** FTA plan F21: look at every alert condition (daily). */
class CheckAlerts extends Command
{
    protected $signature = 'ej:alerts:check';

    protected $description = 'Check the system alert conditions (backups, VAT returns due, closing date, FTA Audit File) and e-mail the administrators';

    public function handle(): int
    {
        $open = SystemAlerts::check();
        $this->info($open.' system alert(s) open.');

        return self::SUCCESS;
    }
}

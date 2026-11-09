<?php

use Illuminate\Support\Facades\Schedule;

// Legacy includes/backup.php: e-mail a dump every tbl_config.backup_frequency hours.
Schedule::command('ej:backup')->hourly()->withoutOverlapping();

// Legacy includes/shopifysync.php: push queued availability changes to Shopify.
Schedule::command('ej:shopify-sync')->everyFiveMinutes()->withoutOverlapping();

// AI Assistant (port-era): drop the reports past their expiry (config('ai.limits.report_days')).
Schedule::call(fn () => App\Services\Ai\AiReports::prune())->daily()->name('ai-reports-prune');
// ... and the attached files past config('ai.limits.file_days') (a copy saved with a bill stays there).
Schedule::call(fn () => App\Services\Ai\AiFiles::prune())->daily()->name('ai-files-prune');

// IP Blocking (port-era): drop blocked attempts older than config('ipblocking.log_days').
Schedule::call(fn () => App\Services\IpBlocking\IpBlocker::prune())->daily()->name('ip-block-log-prune');

// FTA plan F4: stamp the tax code onto any document line saved without one (a save path that missed it).
Schedule::command('ej:fta:stamp-tax-codes')->dailyAt('02:30')->withoutOverlapping();

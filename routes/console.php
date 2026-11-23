<?php

use App\Services\Ai\AiFiles;
use App\Services\Ai\AiReports;
use App\Services\EInvoice\Inbound\InboundSync;
use App\Services\IpBlocking\IpBlocker;
use Illuminate\Support\Facades\Schedule;

// Legacy includes/backup.php: a backup every tbl_config.backup_frequency hours (FTA plan F20: encrypted, dated, rotated).
Schedule::command('ej:backup')->hourly()->withoutOverlapping();

// Legacy includes/shopifysync.php: push queued availability changes to Shopify.
Schedule::command('ej:shopify-sync')->everyFiveMinutes()->withoutOverlapping();

// AI Assistant (port-era): drop the reports past their expiry (config('ai.limits.report_days')).
Schedule::call(fn () => AiReports::prune())->daily()->name('ai-reports-prune');
// ... and the attached files past config('ai.limits.file_days') (a copy saved with a bill stays there).
Schedule::call(fn () => AiFiles::prune())->daily()->name('ai-files-prune');

// IP Blocking (port-era): drop blocked attempts older than config('ipblocking.log_days').
Schedule::call(fn () => IpBlocker::prune())->daily()->name('ip-block-log-prune');

// FTA plan F4: stamp the tax code onto any document line saved without one (a save path that missed it).
Schedule::command('ej:fta:stamp-tax-codes')->dailyAt('02:30')->withoutOverlapping();

// FTA plan F20: check the newest backup every night (checksum, decryption, structure, row counts; a restore
// into BACKUP_VERIFY_CONNECTION when one is set). A failure is in the log and on Settings > Backup.
Schedule::command('ej:backup:verify')->dailyAt('03:15')->withoutOverlapping();

// FTA plan F21: the system alerts for the administrators (no backup, VAT returns due / overdue, no closing date,
// the last VAT period's FTA Audit File) — opened, e-mailed and closed by App\Services\SystemAlerts.
Schedule::command('ej:alerts:check')->dailyAt('06:00')->withoutOverlapping();

// FTA plan F22: the scheduled reports that are due (each runs once its week / month / VAT quarter / year has ended).
Schedule::command('ej:reports:run')->hourly()->withoutOverlapping();

// E-invoicing W3: fetch received supplier e-invoices every 15 minutes, only while e-invoicing is on (start date set)
// and the provider is set up (API key + taxpayer ID, or EINVOICE_PROVIDER=sample). Sites without cron use "Fetch now".
Schedule::command('ej:einvoice:inbound')->everyFifteenMinutes()->withoutOverlapping()
    ->when(fn () => InboundSync::shouldSchedule());

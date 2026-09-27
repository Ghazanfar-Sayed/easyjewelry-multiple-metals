<?php

use Illuminate\Support\Facades\Schedule;

// Legacy includes/backup.php: e-mail a dump every tbl_config.backup_frequency hours.
Schedule::command('ej:backup')->hourly()->withoutOverlapping();

// Legacy includes/shopifysync.php: push queued availability changes to Shopify.
Schedule::command('ej:shopify-sync')->everyFiveMinutes()->withoutOverlapping();

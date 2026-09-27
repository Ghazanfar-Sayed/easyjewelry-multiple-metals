<?php

namespace App\Filament\Pages\DailyReport;

/** dailyreport.php "Received" section (tbl_transaction_currency, type 2). */
class Received extends CurrencyTransactions
{
    protected static ?string $heading = 'Received';

    protected static int $transactionType = 2;
}

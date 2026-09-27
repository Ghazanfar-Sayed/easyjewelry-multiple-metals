<?php

namespace App\Filament\Pages\DailyReport;

/** dailyreport.php "Paid" section (tbl_transaction_currency, type 1). */
class Paid extends CurrencyTransactions
{
    protected static ?string $heading = 'Paid';

    protected static int $transactionType = 1;
}

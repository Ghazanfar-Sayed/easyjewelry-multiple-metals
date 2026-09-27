<?php

namespace App\Filament\Pages\Reports\DashboardTest;

/** dashboardtest.php "Retail" pane (tbl_party.type 1). */
class RetailBalances extends PartyBalancePane
{
    protected static ?string $heading = 'Retail';

    protected static int $partyType = 1;
}

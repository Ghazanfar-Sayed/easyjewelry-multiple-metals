<?php

namespace App\Filament\Pages\Reports\DashboardTest;

/** dashboardtest.php "Wholesale" pane (tbl_party.type 2). */
class WholesaleBalances extends PartyBalancePane
{
    protected static ?string $heading = 'Wholesale';

    protected static int $partyType = 2;
}

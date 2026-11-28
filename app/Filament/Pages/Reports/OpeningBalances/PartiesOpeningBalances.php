<?php

namespace App\Filament\Pages\Reports\OpeningBalances;

use App\Services\OpeningBalanceReports;

/**
 * Report Center > Opening Balances > Parties Opening Balances (every party opening of every party type: what
 * each party owed us, or we owed it, at the opening date; money by its side, grams by the metal side, a Party
 * type filter): the panel twin of the classic /partiesopeningbalances page (OpeningBalanceReports::PARTIES,
 * shared by both UIs). It replaces the Customer and Vendor Opening Balances: their old slugs redirect here
 * (routes/web.php, OpeningBalanceReports::OLD_SLUGS).
 */
class PartiesOpeningBalances extends OpeningBalanceReport
{
    protected static ?string $navigationLabel = 'Parties Opening Balances';

    protected static ?string $title = 'Parties Opening Balances';

    protected static ?int $navigationSort = 3;

    protected static ?string $slug = 'parties-opening-balances';

    public static function report(): string
    {
        return OpeningBalanceReports::PARTIES;
    }
}

<?php

namespace App\Filament\Pages\Reports\OpeningBalances;

use App\Filament\Pages\Reports\Support\HasMetalTabs;
use App\Services\OpeningBalanceReports;

/**
 * Report Center > Opening Balances > Opening Stock (QuickBooks opening stock = our metal openings): the
 * lines of the metal openings of ONE metal (a tab per metal, Support\HasMetalTabs; no "All metals": grams
 * of different metals are never added, the making of every metal is in the Opening Balance Summary),
 * grouped by karat with a total each: pieces, gross / pure grams and making. The panel twin of the classic
 * /openingstock page (OpeningBalanceReports::STOCK, shared by both UIs).
 */
class OpeningStock extends OpeningBalanceReport
{
    use HasMetalTabs;

    protected static ?string $navigationLabel = 'Opening Stock';

    protected static ?string $title = 'Opening Stock';

    protected static ?int $navigationSort = 5;

    protected static ?string $slug = 'opening-stock';

    public static function report(): string
    {
        return OpeningBalanceReports::STOCK;
    }

    /** The tabs are the metals of the branch shown. */
    protected function metalTabsBranch(): int|string|null
    {
        return $this->branch();
    }

    protected function reportMetal(): ?int
    {
        return $this->metalId();
    }
}

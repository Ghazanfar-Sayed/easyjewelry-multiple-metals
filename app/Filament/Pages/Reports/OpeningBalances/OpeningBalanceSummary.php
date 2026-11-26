<?php

namespace App\Filament\Pages\Reports\OpeningBalances;

use App\Services\OpeningBalanceReports;

/**
 * Report Center > Opening Balances > Opening Balance Summary (every kind of balance against the shareholders, then the check line): the panel twin of the classic /openingbalancesummary page
 * (OpeningBalanceReports::SUMMARY, shared by both UIs).
 */
class OpeningBalanceSummary extends OpeningBalanceReport
{
    protected static ?string $navigationLabel = 'Opening Balance Summary';

    protected static ?string $title = 'Opening Balance Summary';

    protected static ?int $navigationSort = 1;

    protected static ?string $slug = 'opening-balance-summary';

    public static function report(): string
    {
        return OpeningBalanceReports::SUMMARY;
    }

    /** One figure per kind of balance: the dates and the branch narrow it, a search would not. */
    protected static function searchable(): bool
    {
        return false;
    }
}

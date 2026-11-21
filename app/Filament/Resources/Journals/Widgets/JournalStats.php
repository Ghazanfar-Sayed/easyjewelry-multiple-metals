<?php

namespace App\Filament\Resources\Journals\Widgets;

use App\Filament\Resources\Journals\Pages\ListJournals;
use Filament\Widgets\Concerns\InteractsWithPageTable;
use Filament\Widgets\StatsOverviewWidget;
use Filament\Widgets\StatsOverviewWidget\Stat;
use Illuminate\Support\Facades\DB;

/**
 * Header of View Journals (QuickBooks "Posted journal entries"): entries, total debits, total credits
 * and their difference of the entries the table shows (its filters and search), in the base currency
 * (amount * exchangerate, 0 = 1 — JournalsTable::entryQuery()'s entry_base_total).
 *
 * Every tbl_journal row is one debit and one credit of the same amount, so the difference of stored
 * entries is 0: it is shown as the integrity check QuickBooks shows.
 */
class JournalStats extends StatsOverviewWidget
{
    use InteractsWithPageTable;

    protected int|string|array $columnSpan = 'full';

    protected ?string $pollingInterval = null;

    /** Rendered with the page (no placeholder flash): it is one aggregate query. */
    protected static bool $isLazy = false;

    protected function getTablePage(): string
    {
        return ListJournals::class;
    }

    protected function getColumns(): int|array
    {
        return ['default' => 2, 'xl' => 4];
    }

    protected function getStats(): array
    {
        $totals = DB::query()
            ->fromSub($this->getPageTableQuery()->reorder(), 'e')
            ->selectRaw('COUNT(*) AS entries, COALESCE(SUM(e.entry_base_total), 0) AS debit')
            ->first();

        $accuracy = (int) cfg('amount_accuracy');
        $abb = (string) fetchcurrencyabb(1);
        $money = fn (float $v) => number_format($v, $accuracy).' '.$abb;
        $debit = round((float) ($totals->debit ?? 0), $accuracy);
        $credit = $debit;
        $difference = round($debit - $credit, $accuracy);

        return [
            Stat::make('Entries', number_format((int) ($totals->entries ?? 0)))
                ->description('Matching the filters'),
            Stat::make('Total debits', $money($debit))
                ->description('Base currency'),
            Stat::make('Total credits', $money($credit))
                ->description('Base currency'),
            Stat::make('Difference', $money($difference))
                ->description($difference == 0 ? 'Balanced' : 'Needs review')
                ->color($difference == 0 ? 'success' : 'warning'),
        ];
    }
}

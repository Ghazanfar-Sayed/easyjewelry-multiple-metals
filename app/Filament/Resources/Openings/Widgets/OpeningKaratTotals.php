<?php

namespace App\Filament\Resources\Openings\Widgets;

use App\Support\Legacy;
use Filament\Widgets\StatsOverviewWidget;
use Filament\Widgets\StatsOverviewWidget\Stat;
use Illuminate\Support\Facades\DB;

/**
 * The second table of viewopeningsm.php: gross weight and making of the opening details
 * grouped by the item karat (14 / 18 / 21 / 22 / 24-995 / 24-999 / 24-9999), branch scoped,
 * plus the grand total. Karats without values are skipped like the legacy page.
 */
class OpeningKaratTotals extends StatsOverviewWidget
{
    public const KARATS = ['14', '18', '21', '22', '24-995', '24-999', '24-9999'];

    protected ?string $heading = 'Totals by karat';

    protected int|string|array $columnSpan = 'full';

    protected function getStats(): array
    {
        $weightAccuracy = (int) cfg('weight_accuracy');
        $amountAccuracy = (int) cfg('amount_accuracy');
        $currency = fetchcurrencyabb(1);

        $totals = array_fill_keys(self::KARATS, ['gweight' => 0.0, 'making' => 0.0]);

        $query = DB::table('tbl_opening_details as d')
            ->join('tbl_opening as o', 'o.id', '=', 'd.opening_id')
            ->join('tbl_item as i', 'i.id', '=', 'd.item_id')
            ->groupBy('i.karat')
            ->selectRaw('TRIM(i.karat) AS karat, SUM(d.gweight) AS gweight, SUM(d.totalmaking) AS making');
        branch_scope($query, 'o.branch', Legacy::sessionBranch());

        foreach ($query->get() as $row) {
            if (array_key_exists($row->karat, $totals)) {
                $totals[$row->karat]['gweight'] += (float) $row->gweight;
                $totals[$row->karat]['making'] += (float) $row->making;
            }
        }

        $stats = [];
        foreach ($totals as $karat => $t) {
            if ($t['gweight'] > 0 || $t['making'] > 0) {
                $stats[] = Stat::make($karat.' K', number_format($t['gweight'], $weightAccuracy).' g')
                    ->description(number_format($t['making'], $amountAccuracy).' '.$currency.' making');
            }
        }

        $stats[] = Stat::make('Total', number_format(array_sum(array_column($totals, 'gweight')), $weightAccuracy).' g')
            ->description(number_format(array_sum(array_column($totals, 'making')), $amountAccuracy).' '.$currency.' making')
            ->color('primary');

        return $stats;
    }
}

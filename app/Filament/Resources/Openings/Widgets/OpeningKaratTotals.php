<?php

namespace App\Filament\Resources\Openings\Widgets;

use App\Filament\Resources\Openings\Pages\ListOpenings;
use App\Filament\Resources\Openings\Tables\OpeningsTable;
use App\Support\MetalDocumentSplit;
use Filament\Widgets\Concerns\InteractsWithPageTable;
use Filament\Widgets\StatsOverviewWidget;
use Filament\Widgets\StatsOverviewWidget\Stat;

/**
 * The second table of viewopeningsm.php: gross weight and making of the opening details
 * grouped by the item karat, plus the total. Karats without values are skipped like the legacy page.
 *
 * With the metal types (App\Support\MetalDocumentSplit::karatTotals()): grouped by metal, then by the
 * karat / fineness found in the data (Gold keeps the legacy order 14 / 18 / 21 / 22 / 24-995 / 24-999 /
 * 24-9999), a total per metal and no grand total of grams across metals. It follows the table's
 * filters (branch, date, metal), so a metal chosen shows that metal's karats only.
 */
class OpeningKaratTotals extends StatsOverviewWidget
{
    use InteractsWithPageTable;

    /** The legacy karats, in their order (Gold). */
    public const KARATS = ['14', '18', '21', '22', '24-995', '24-999', '24-9999'];

    protected ?string $heading = 'Totals by karat';

    protected int|string|array $columnSpan = 'full';

    protected ?string $pollingInterval = null;

    protected function getTablePage(): string
    {
        return ListOpenings::class;
    }

    protected function getStats(): array
    {
        $weightAccuracy = (int) cfg('weight_accuracy');
        $amountAccuracy = (int) cfg('amount_accuracy');
        $currency = fetchcurrencyabb(1);

        $page = $this->getTablePageInstance();
        $openings = $this->getPageTableQuery()->reorder()->toBase()->select('tbl_opening.id');
        $groups = MetalDocumentSplit::karatTotals('tbl_opening_details', 'opening_id', $openings, OpeningsTable::filteredMetal($page));

        $several = count($groups) > 1;
        $stats = [];
        foreach ($groups as $metal => $group) {
            foreach ($group['karats'] as $karat => $t) {
                $label = MetalDocumentSplit::karatLabel($metal, (string) $karat);
                $stats[] = Stat::make($several ? $group['label'].' · '.$label : $label, number_format($t['gweight'], $weightAccuracy).' g')
                    ->description(number_format($t['making'], $amountAccuracy).' '.$currency.' making');
            }

            if ($several) {
                $stats[] = Stat::make('Total '.$group['label'], number_format($group['gweight'], $weightAccuracy).' g')
                    ->description(number_format($group['making'], $amountAccuracy).' '.$currency.' making')
                    ->color('primary');
            }
        }

        if (! $several) {
            $group = reset($groups) ?: ['gweight' => 0, 'making' => 0];
            $stats[] = Stat::make('Total', number_format($group['gweight'], $weightAccuracy).' g')
                ->description(number_format($group['making'], $amountAccuracy).' '.$currency.' making')
                ->color('primary');
        }

        return $stats;
    }
}

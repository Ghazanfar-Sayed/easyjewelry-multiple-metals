<?php

namespace App\Filament\Pages\DailyReport;

use App\Filament\Resources\MetalRevaluations\MetalRevaluationResource;
use App\Models\MetalRevaluation;
use App\Support\DailyReportMetals;
use Illuminate\Support\Facades\DB;

/**
 * "Metal Revaluations" section (tbl_metal_revaluation — port-era feature, no legacy section).
 *
 * The total row adds up the POSTED revaluations only: a draft has not moved any stock yet.
 * The weight difference per metal when more than one metal has some (DailyReportMetals), by each line's item.
 * Only a draft offers Edit: the panel's edit page of its grid (MetalRevaluationResource::editUrl()).
 */
class Revaluations extends ReportSection
{
    protected static ?string $heading = 'Metal Revaluations';

    public static function rows(array $range, int|string $branch, ?int $metal = null): array
    {
        $rows = [];
        $totalweight = 0;
        $totalamount = 0;
        $metaltotal = [];

        $revaluations = chronological_order(branch_scope(DB::table('tbl_metal_revaluation')->whereBetween('date', $range), 'branch', $branch))
            ->get();
        $grams = self::perMetal($branch, $metal) ? DailyReportMetals::documents('tbl_metal_revaluation_details', 'revaluation_id', $revaluations, ['weight_difference' => 'weight_difference']) : [];
        $split = self::splitMetals($metal, $grams);

        foreach ($revaluations as $rowrevaluation) {
            $posted = (int) $rowrevaluation->status === MetalRevaluation::STATUS_POSTED;
            $parts = DailyReportMetals::only(DailyReportMetals::column($grams[(int) $rowrevaluation->id] ?? [], 'weight_difference'), $metal);
            if ($metal !== null && $parts === []) {
                continue;
            }

            if ($posted) {
                $totalweight += (float) $rowrevaluation->weight_difference;
                $totalamount += (float) $rowrevaluation->amount_difference;
                DailyReportMetals::add($metaltotal, $parts);
            }

            $rows[] = [
                '_id' => (int) $rowrevaluation->id,
                '_draft' => ! $posted,
                'id' => self::bold((string) $rowrevaluation->id),
                'reference' => e((string) $rowrevaluation->reference),
                'status' => $posted
                    ? '<span style="color:green"><b>Posted</b></span>'
                    : '<span style="color:orange"><b>Draft</b></span>',
                'line_count' => (string) (int) $rowrevaluation->line_count,
                'weight_difference' => $split ? self::metalWeight($parts) : self::weight($rowrevaluation->weight_difference),
                'amount_difference' => self::baseMoney($rowrevaluation->amount_difference),
            ];
        }

        $rows[] = [
            '_total' => true,
            'line_count' => self::bold('Posted'),
            'weight_difference' => self::bold($split ? self::metalWeight($metaltotal) : self::weight($totalweight)),
            'amount_difference' => self::bold(self::baseMoney($totalamount)),
        ];

        return $rows;
    }

    public function sectionColumns(): array
    {
        return [
            self::cell('id', 'Revaluation #'),
            self::cell('reference', 'Reference'),
            self::cell('status', 'Status'),
            self::cell('line_count', 'Rows'),
            self::cell('weight_difference', 'Weight difference'),
            self::cell('amount_difference', 'Amount difference'),
        ];
    }

    protected function sectionRowActions(): array
    {
        return [
            self::open('View', fn (array $record) => MetalRevaluationResource::getUrl('view', ['record' => $record['_id']])),
            // a posted revaluation is immutable: it is corrected by entering a new one
            self::open('Edit', fn (array $record) => MetalRevaluationResource::editUrl($record['_id']))
                ->visible(fn (array $record) => ($record['_draft'] ?? false) === true),
        ];
    }
}

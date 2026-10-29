<?php

namespace App\Filament\Pages\DailyReport;

use App\Filament\Resources\MetalRevaluations\MetalRevaluationResource;
use App\Models\MetalRevaluation;
use Illuminate\Support\Facades\DB;

/**
 * "Metal Revaluations" section (tbl_metal_revaluation — port-era feature, no legacy section).
 *
 * The total row adds up the POSTED revaluations only: a draft has not moved any stock yet.
 * Only a draft offers Edit, and the draft grid exists in the classic UI only (/metalrevaluation?id=).
 */
class Revaluations extends ReportSection
{
    protected static ?string $heading = 'Metal Revaluations';

    public static function rows(array $range, int|string $branch): array
    {
        $rows = [];
        $totalweight = 0;
        $totalamount = 0;

        $revaluations = branch_scope(DB::table('tbl_metal_revaluation')->whereBetween('date', $range), 'branch', $branch)
            ->orderBy('id')
            ->get();

        foreach ($revaluations as $rowrevaluation) {
            $posted = (int) $rowrevaluation->status === MetalRevaluation::STATUS_POSTED;

            if ($posted) {
                $totalweight += (float) $rowrevaluation->weight_difference;
                $totalamount += (float) $rowrevaluation->amount_difference;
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
                'weight_difference' => self::weight($rowrevaluation->weight_difference),
                'amount_difference' => self::baseMoney($rowrevaluation->amount_difference),
            ];
        }

        $rows[] = [
            '_total' => true,
            'line_count' => self::bold('Posted'),
            'weight_difference' => self::bold(self::weight($totalweight)),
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
            self::open('Edit', fn (array $record) => url('/metalrevaluation?id='.$record['_id']))
                ->visible(fn (array $record) => ($record['_draft'] ?? false) === true),
        ];
    }
}

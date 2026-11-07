<?php

namespace App\Filament\Pages\DailyReport;

use App\Filament\Resources\FixMetals\FixMetalResource;
use Illuminate\Support\Facades\DB;

/**
 * dailyreport.php "Fixings" section (tbl_fix_metal).
 *
 * Legacy totals: a sell (type 1) subtracts its pure weight and adds its amount,
 * a buy (type 2) adds the pure weight and subtracts the amount.
 */
class Fixings extends ReportSection
{
    protected static ?string $heading = 'Fixings';

    public static function rows(array $range, int|string $branch): array
    {
        $rows = [];
        $fixingtotalquanity = 0;
        $fixingtotalamount = 0;

        $fixings = chronological_order(branch_scope(DB::table('tbl_fix_metal')->whereBetween('date', $range), 'branch', $branch))->get();

        foreach ($fixings as $rowfixing) {
            if ((int) $rowfixing->type == 1) {
                $fixingtotalquanity -= (float) $rowfixing->pweight;
                $fixingtotalamount += (float) $rowfixing->amount * (float) $rowfixing->exchangerate;
                $type = 'Sell (Metal to Currency)';
            } else {
                $fixingtotalquanity += (float) $rowfixing->pweight;
                $fixingtotalamount -= (float) $rowfixing->amount * (float) $rowfixing->exchangerate;
                $type = 'Buy (Currency to Metal)';
            }

            $rows[] = [
                '_id' => (int) $rowfixing->id,
                'id' => self::bold((string) $rowfixing->id),
                'type' => self::bold(e($type)),
                'party' => self::bold(e((string) fetchpartyname($rowfixing->party))),
                'pweight' => self::weight($rowfixing->pweight),
                'amount' => self::money($rowfixing->amount, $rowfixing->currency),
            ];
        }

        $rows[] = [
            '_total' => true,
            'pweight' => self::bold(self::weight($fixingtotalquanity)),
            'amount' => self::bold(self::baseMoney($fixingtotalamount)),
        ];

        return $rows;
    }

    public function sectionColumns(): array
    {
        return [
            self::cell('id', 'Fixing #'),
            self::cell('type', 'Type'),
            self::cell('party', 'Party'),
            self::cell('pweight', 'P.Weight (g)'),
            self::cell('amount', 'Amount'),
        ];
    }

    protected function sectionRowActions(): array
    {
        return [
            self::open('View', fn (array $record) => FixMetalResource::getUrl('view', ['record' => $record['_id']])),
            self::open('Edit', fn (array $record) => FixMetalResource::getUrl('edit', ['record' => $record['_id']])),
        ];
    }
}

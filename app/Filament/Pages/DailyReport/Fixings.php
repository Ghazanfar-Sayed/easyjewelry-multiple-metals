<?php

namespace App\Filament\Pages\DailyReport;

use App\Filament\Resources\FixMetals\FixMetalResource;
use App\Support\DailyReportMetals;
use App\Support\Metal;
use Illuminate\Support\Facades\DB;

/**
 * dailyreport.php "Fixings" section (tbl_fix_metal).
 *
 * Legacy totals: a sell (type 1) subtracts its pure weight and adds its amount,
 * a buy (type 2) adds the pure weight and subtracts the amount. The pure weight
 * per metal (the fixing's own metal_type_id) when more than one metal was
 * fixed (DailyReportMetals).
 */
class Fixings extends ReportSection
{
    protected static ?string $heading = 'Fixings';

    public static function rows(array $range, int|string $branch, ?int $metal = null): array
    {
        $rows = [];
        $fixingtotalquanity = 0;
        $fixingtotalamount = 0;
        $metaltotal = [];
        $options = Metal::options();

        $fixings = chronological_order(Metal::whereMetal(branch_scope(DB::table('tbl_fix_metal')->whereBetween('date', $range), 'branch', $branch), $metal))->get();
        // a fixing is of one metal, its own metal_type_id
        $byfixing = [];
        foreach ($fixings as $rowfixing) {
            $byfixing[(int) $rowfixing->id] = [Metal::normalise($rowfixing->metal_type_id ?? null, $options) => ['pweight' => (float) $rowfixing->pweight]];
        }
        $split = self::splitMetals($metal, $byfixing);

        foreach ($fixings as $rowfixing) {
            $fixmetal = Metal::normalise($rowfixing->metal_type_id ?? null, $options);
            DailyReportMetals::add($metaltotal, [$fixmetal => (float) $rowfixing->pweight], (int) $rowfixing->type == 1 ? -1.0 : 1.0);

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
                'pweight' => $split ? self::metalWeight([$fixmetal => (float) $rowfixing->pweight]) : self::weight($rowfixing->pweight),
                'amount' => self::money($rowfixing->amount, $rowfixing->currency),
            ];
        }

        $rows[] = [
            '_total' => true,
            'pweight' => self::bold($split ? self::metalWeight($metaltotal) : self::weight($fixingtotalquanity)),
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

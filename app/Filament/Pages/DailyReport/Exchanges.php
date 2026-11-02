<?php

namespace App\Filament\Pages\DailyReport;

use App\Filament\Resources\ExchangeMetals\ExchangeMetalResource;
use Illuminate\Support\Facades\DB;

/**
 * dailyreport.php "Exchanges" section (tbl_exchange_metal). Like the legacy
 * page, the rows are NOT branch filtered and there is no total row.
 */
class Exchanges extends ReportSection
{
    protected static ?string $heading = 'Exchanges';

    public static function rows(array $range, int|string $branch): array
    {
        $rows = [];

        foreach (chronological_order(DB::table('tbl_exchange_metal')->whereBetween('date', $range))->get() as $rowmetalexchange) {
            $out = DB::table('tbl_exchange_metal_details')->where('type', 1)->where('exchange_metal_id', $rowmetalexchange->id)
                ->selectRaw('sum(gweight) as tgweightout, sum(pweight) as tpweightout')->first();
            $in = DB::table('tbl_exchange_metal_details')->where('type', 2)->where('exchange_metal_id', $rowmetalexchange->id)
                ->selectRaw('sum(gweight) as tgweightin, sum(pweight) as tpweightin')->first();

            $rows[] = [
                '_id' => (int) $rowmetalexchange->id,
                'id' => self::bold((string) $rowmetalexchange->id),
                'gweightout' => self::weight($out->tgweightout ?? 0),
                'gweightin' => self::weight($in->tgweightin ?? 0),
                'pweightout' => self::weight($out->tpweightout ?? 0),
                'pweightin' => self::weight($in->tpweightin ?? 0),
            ];
        }

        return $rows;
    }

    public function sectionColumns(): array
    {
        return [
            self::cell('id', 'Exchange #'),
            self::cell('gweightout', 'Out G.Weight (g)'),
            self::cell('gweightin', 'In G.Weight (g)'),
            self::cell('pweightout', 'Out P.Weight (g)'),
            self::cell('pweightin', 'In P.Weight (g)'),
        ];
    }

    protected function sectionRowActions(): array
    {
        return [
            self::open('View', fn (array $record) => ExchangeMetalResource::getUrl('view', ['record' => $record['_id']])),
            self::open('Edit', fn (array $record) => ExchangeMetalResource::getUrl('edit', ['record' => $record['_id']])),
        ];
    }
}

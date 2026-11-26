<?php

namespace App\Filament\Pages\DailyReport;

use App\Support\DailyReportMetals;
use App\Support\VoidedDocument;
use Illuminate\Support\Facades\DB;

/**
 * The three "document" sections of dailyreport.php that share the same shape
 * (Purchases / Sales Returns / Purchase Returns): id, party, gross weight, the
 * item descriptions grouped by item and the amount, with a gross-weight and a
 * base-currency amount total. The grams per metal when more than one metal has grams (DailyReportMetals).
 */
abstract class DocumentSection extends ReportSection
{
    /** Main table, details table, details foreign key and the "#" column label. */
    protected static string $dbTable;

    protected static string $detailsTable;

    protected static string $detailsKey;

    protected static string $idLabel;

    public static function rows(array $range, int|string $branch, ?int $metal = null): array
    {
        $rows = [];
        $totalamount = 0;
        $totalgweight = 0;
        $metaltotal = [];

        $records = chronological_order(branch_scope(VoidedDocument::notVoided(DB::table(static::$dbTable))->whereBetween('date', $range), 'branch', $branch))->get();
        $grams = self::perMetal($branch, $metal) ? DailyReportMetals::documents(static::$detailsTable, static::$detailsKey, $records, ['totalgweight' => 'gweight']) : [];
        $split = self::splitMetals($metal, $grams);

        foreach ($records as $row) {
            $parts = DailyReportMetals::only(DailyReportMetals::column($grams[(int) $row->id] ?? [], 'totalgweight'), $metal);
            if ($metal !== null && $parts === []) {
                continue;
            }

            $totalamount += ((float) $row->total * (float) $row->exchangerate);
            $totalgweight += (float) $row->totalgweight;
            DailyReportMetals::add($metaltotal, $parts);

            $items = '';
            foreach (DB::table(static::$detailsTable)->where(static::$detailsKey, $row->id)->groupBy('item_id')->get() as $detail) {
                $items = $items === '' ? (string) $detail->description : $items.', '.$detail->description;
            }

            $rows[] = [
                '_id' => (int) $row->id,
                'id' => self::bold((string) $row->id),
                'party' => self::bold(e((string) fetchpartyname($row->party))),
                'gweight' => $split ? self::metalWeight($parts) : self::weight($row->totalgweight),
                'items' => e((string) $items),
                'amount' => self::money($row->total, $row->currency),
            ];
        }

        $rows[] = [
            '_total' => true,
            'gweight' => self::bold($split ? self::metalWeight($metaltotal) : self::weight($totalgweight)),
            'amount' => self::bold(self::baseMoney($totalamount)),
        ];

        return $rows;
    }

    public function sectionColumns(): array
    {
        return [
            self::cell('id', static::$idLabel),
            self::cell('party', 'Party'),
            self::cell('gweight', 'Gross Weight'),
            self::cell('items', 'Items')->wrap(),
            self::cell('amount', 'Amount'),
        ];
    }
}

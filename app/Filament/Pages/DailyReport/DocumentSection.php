<?php

namespace App\Filament\Pages\DailyReport;

use App\Support\VoidedDocument;
use Illuminate\Support\Facades\DB;

/**
 * The three "document" sections of dailyreport.php that share the same shape
 * (Purchases / Sales Returns / Purchase Returns): id, party, gross weight, the
 * item descriptions grouped by item and the amount, with a gross-weight and a
 * base-currency amount total.
 */
abstract class DocumentSection extends ReportSection
{
    /** Main table, details table, details foreign key and the "#" column label. */
    protected static string $dbTable;

    protected static string $detailsTable;

    protected static string $detailsKey;

    protected static string $idLabel;

    public static function rows(array $range, int|string $branch): array
    {
        $rows = [];
        $totalamount = 0;
        $totalgweight = 0;

        $records = chronological_order(branch_scope(VoidedDocument::notVoided(DB::table(static::$dbTable))->whereBetween('date', $range), 'branch', $branch))->get();

        foreach ($records as $row) {
            $totalamount += ((float) $row->total * (float) $row->exchangerate);
            $totalgweight += (float) $row->totalgweight;

            $items = '';
            foreach (DB::table(static::$detailsTable)->where(static::$detailsKey, $row->id)->groupBy('item_id')->get() as $detail) {
                $items = $items === '' ? (string) $detail->description : $items.', '.$detail->description;
            }

            $rows[] = [
                '_id' => (int) $row->id,
                'id' => self::bold((string) $row->id),
                'party' => self::bold(e((string) fetchpartyname($row->party))),
                'gweight' => self::weight($row->totalgweight),
                'items' => e((string) $items),
                'amount' => self::money($row->total, $row->currency),
            ];
        }

        $rows[] = [
            '_total' => true,
            'gweight' => self::bold(self::weight($totalgweight)),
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

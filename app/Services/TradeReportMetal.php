<?php

namespace App\Services;

use App\Support\Metal;
use App\Support\MetalTabs;
use Illuminate\Database\Query\Builder;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * The metal tabs of the Sales Report and the Purchase Report (added with the metal types, no legacy
 * file): By Branch / Item / Party / Salesman / Purchaser and their drill-downs, Classic and Filament.
 *
 * "All metals" (no metal) is the report as it always was: the document HEADERS (tbl_invoice /
 * tbl_bill), money only. A metal tab counts only that metal's document LINES (tbl_invoice_details /
 * tbl_bill_details by tbl_item.metal_type_id):
 *
 *  - grams: the lines of that metal. Gold also keeps whatever header weight is not on a line of
 *    another metal (the Trial Balance rule, MetalLedgerService::share()), so on Gold-only data the
 *    Gold tab's grams are exactly the old header grams;
 *  - money: the making / subtotal / VAT / total / stones of those lines (an Unfix document's
 *    totalmaking there = the lines' making + their stone value, App\Support\Stones). Money that lives
 *    on the header only (round off, a header discount, VAT not on the lines) stays on "All metals" (NOTE).
 *
 * headers() hands the report a query on a table named like the header table with the same columns,
 * those figures replaced by the metal's, so a report's header query (sum(totalpweight), sum(total *
 * exchangerate) …) works unchanged on either tab. A document is on a metal tab when it has a line of
 * that metal; Gold also takes a document without lines of another metal, or with header weight left
 * over for Gold.
 */
final class TradeReportMetal
{
    public const SALES = 'sales';

    public const PURCHASES = 'purchases';

    /** The note under a metal tab. */
    public const NOTE = 'Only this metal\'s document lines are counted. Round off, header discounts and header VAT are on All metals only.';

    /** kind => [header table, lines table, the lines' header id column] */
    private const TABLES = [
        self::SALES => ['tbl_invoice', 'tbl_invoice_details', 'invoice_id'],
        self::PURCHASES => ['tbl_bill', 'tbl_bill_details', 'bill_id'],
    ];

    /** @var array<string, list<string>> */
    private static array $columns = [];

    /**
     * What a Classic Sales / Purchase Report page needs for its metal tabs (?metal=, "All metals"
     * first): the tabs, the metal to filter on (null on "All metals" and without a tab bar), whether
     * the gram columns show (not on "All metals") and the "&metal=<key>" its links carry.
     *
     * @return array{metalTabs: MetalTabs, metal: ?int, showgrams: bool, metalquery: string}
     */
    public static function classic(int|string|null $branch, mixed $value): array
    {
        $metalTabs = MetalTabs::make($branch, $value, true);

        return [
            'metalTabs' => $metalTabs,
            'metal' => $metalTabs->show() ? $metalTabs->metal() : null,
            'showgrams' => ! ($metalTabs->show() && $metalTabs->isAll()),
            'metalquery' => $metalTabs->show() ? '&metal='.urlencode($metalTabs->current) : '',
        ];
    }

    /**
     * A Classic page's DataTables export columns without its gram columns on "All metals": the legacy
     * list $columns, less $grams, the later indexes moved down over the hidden columns.
     *
     * @param  list<int>  $columns
     * @param  list<int>  $grams
     * @return list<int>
     */
    public static function exportColumns(array $columns, array $grams, bool $showgrams): array
    {
        if ($showgrams) {
            return $columns;
        }

        $out = [];
        foreach ($columns as $column) {
            if (! in_array($column, $grams, true)) {
                $out[] = $column - count(array_filter($grams, fn (int $gram) => $gram < $column));
            }
        }

        return $out;
    }

    /**
     * The header table of $kind, or on a metal tab its per-metal view under the same name. The date
     * range, when given, is applied inside the view as well (so MySQL only joins those documents).
     */
    public static function headers(string $kind, ?int $metal, ?string $fromdate = null, ?string $todate = null): Builder
    {
        [$table] = self::TABLES[$kind];

        if ($metal === null) {
            return DB::table($table);
        }

        return DB::query()->fromSub(self::view($kind, $metal, $fromdate, $todate), $table);
    }

    /** The per-metal view of the headers (see the class comment). */
    private static function view(string $kind, int $metal, ?string $fromdate, ?string $todate): Builder
    {
        [$table, $details, $key] = self::TABLES[$kind];

        $mine = self::sql('i.metal_type_id', $metal);
        $others = self::othersSql('i.metal_type_id');
        $sum = fn (string $condition, string $column) => "coalesce(sum(case when {$condition} then coalesce(d.{$column}, 0) else 0 end), 0)";

        $lines = DB::table($details.' as d')
            ->leftJoin('tbl_item as i', 'i.id', '=', 'd.item_id')
            ->groupBy('d.'.$key)
            ->select('d.'.$key.' as doc')
            ->selectRaw(implode(', ', [
                $sum($mine, 'gweight').' as mine_g',
                $sum($mine, 'pweight').' as mine_p',
                $sum($mine, 'quantity').' as mine_qty',
                $sum($mine, 'totalmaking').' as mine_making',
                $sum($mine, 'subtotal').' as mine_subtotal',
                $sum($mine, 'vat').' as mine_vat',
                $sum($mine, 'total').' as mine_total',
                $sum($mine, 'stone_weight').' as mine_stone_g',
                $sum($mine, 'stone_value').' as mine_stone',
                "coalesce(sum(case when {$mine} then 1 else 0 end), 0) as mine_n",
                $sum($others, 'gweight').' as others_g',
                $sum($others, 'pweight').' as others_p',
                "coalesce(sum(case when {$others} then 1 else 0 end), 0) as others_n",
            ]));

        $gold = $metal === Metal::GOLD;
        $gweight = $gold ? 'coalesce(h.totalgweight, 0) - coalesce(s.others_g, 0)' : 'coalesce(s.mine_g, 0)';
        $pweight = $gold ? 'coalesce(h.totalpweight, 0) - coalesce(s.others_p, 0)' : 'coalesce(s.mine_p, 0)';

        $replaced = [
            'totalquantity' => 'coalesce(s.mine_qty, 0)',
            'totalgweight' => $gweight,
            'totalpweight' => $pweight,
            'subtotalmaking' => 'coalesce(s.mine_making, 0)',
            // the header totalmaking carries the (untaxed) stones too (App\Support\MakingVat)
            'totalmaking' => 'coalesce(s.mine_making, 0) + coalesce(s.mine_stone, 0)',
            'totalstoneweight' => 'coalesce(s.mine_stone_g, 0)',
            'totalstonevalue' => 'coalesce(s.mine_stone, 0)',
            'subtotal' => 'coalesce(s.mine_subtotal, 0)',
            'vat' => 'coalesce(s.mine_vat, 0)',
            'roundoff' => '0',
            'total' => 'coalesce(s.mine_total, 0)',
        ];

        $query = DB::table($table.' as h')->leftJoinSub($lines, 's', 's.doc', '=', 'h.id');

        foreach (self::columns($table) as $column) {
            isset($replaced[$column])
                ? $query->selectRaw($replaced[$column].' as `'.$column.'`')
                : $query->addSelect('h.'.$column);
        }

        if ($fromdate !== null && $todate !== null) {
            $query->whereBetween('h.date', [$fromdate, $todate]);
        }

        return $gold
            ? $query->whereRaw("(coalesce(s.mine_n, 0) > 0 or coalesce(s.others_n, 0) = 0 or ({$gweight}) <> 0 or ({$pweight}) <> 0)")
            : $query->whereRaw('coalesce(s.mine_n, 0) > 0');
    }

    /**
     * Raw SQL: the item metal column $column (of a joined tbl_item) is $metal; '1=1' for none (All
     * metals). Gold also takes NULL and any value that is no other metal, as Metal::whereMetal().
     */
    public static function sql(string $column, ?int $metal): string
    {
        if ($metal === null) {
            return '1=1';
        }

        if ($metal !== Metal::GOLD) {
            return $column.' = '.(int) $metal;
        }

        $others = self::otherIds();

        return $others === [] ? '1=1' : "({$column} is null or {$column} not in (".implode(', ', $others).'))';
    }

    /** Raw SQL: the item metal column is any metal but Gold. */
    private static function othersSql(string $column): string
    {
        $others = self::otherIds();

        return $others === [] ? '1=0' : "({$column} is not null and {$column} in (".implode(', ', $others).'))';
    }

    /** @return list<int> every metal type but Gold */
    private static function otherIds(): array
    {
        return array_map('intval', array_values(array_diff(array_keys(Metal::all()), [Metal::GOLD])));
    }

    /** @return list<string> */
    private static function columns(string $table): array
    {
        return self::$columns[$table] ??= Schema::getColumnListing($table);
    }
}

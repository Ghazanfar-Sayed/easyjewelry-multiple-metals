<?php

namespace App\Http\Controllers\Pages;

use App\Services\TradeReportMetal;
use App\Support\Legacy;
use App\Support\VoidedDocument;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;

/** Port of salesreportbyitem.php — sales per item, grouped by month and invoice. */
class SalesreportbyitemController extends PageController
{
    public function index(Request $request)
    {
        $fromdate = todbdate($request->query('fromdate'), '1970-01-01');
        $todate = todbdate($request->query('todate'), date('Y-m-d'));

        // the metal tabs (App\Services\TradeReportMetal): "All metals" = the headers, money only;
        // a metal tab = only that metal's lines
        $tabs = TradeReportMetal::classic(Legacy::sessionBranch(), $request->query('metal'));
        $metal = $tabs['metal'];

        // Legacy: "1=1" for the all-branches sentinel, otherwise "t1.branch = <id>".
        $sessionbranch = Legacy::sessionBranch();
        $branch_query_part = branch_sql('t1.branch', $sessionbranch);

        $rows = DB::select("
    SELECT
        i.id as item_id,
        i.item_code,
        t1.date as invoice_date,
        max(t1.created_at) as invoice_created_at,
        DATE_FORMAT(t1.date, '%Y-%m') as sales_month,
        DATE_FORMAT(t1.date, '%M %Y') as formatted_month,
        sum(t2.total * t1.exchangerate) as stotal,
        sum(t2.quantity) as sqty,
        sum(t2.pweight) as spweight,
        sum(t2.gweight) as sgweight,
        max(t2.description) as description,
        max(t1.id) as invoice_id
    FROM tbl_invoice_details t2
    INNER JOIN tbl_invoice t1 ON t1.id = t2.invoice_id
    INNER JOIN tbl_item i ON i.id = t2.item_id
    WHERE (t1.date between ? and ?) AND ".VoidedDocument::notVoidedSql('t1')." AND {$branch_query_part} AND ".TradeReportMetal::sql('i.metal_type_id', $metal)."
    GROUP BY i.id, sales_month, invoice_id, t1.date
    ORDER BY sales_month ASC, t1.date ASC, max(t1.created_at) ASC, invoice_id ASC, i.item_code ASC
", [$fromdate, $todate]);

        $totalqty = 0;
        $totalpweight = 0;
        $totalgweight = 0;
        $totalamount = 0;

        // Pre-calculate totals per month
        $month_totals = [];
        foreach ($rows as $r) {
            $m = $r->sales_month;
            if (! isset($month_totals[$m])) {
                $month_totals[$m] = ['qty' => 0, 'gweight' => 0, 'pweight' => 0, 'amount' => 0];
            }
            $month_totals[$m]['qty'] += ($r->sqty ?? 0);
            $month_totals[$m]['gweight'] += ($r->sgweight ?? 0);
            $month_totals[$m]['pweight'] += ($r->spweight ?? 0);
            $month_totals[$m]['amount'] += ($r->stotal ?? 0);
        }

        foreach ($rows as $rowsales) {
            $totalqty += (float) ($rowsales->sqty ?? 0);
            $totalpweight += (float) ($rowsales->spweight ?? 0);
            $totalgweight += (float) ($rowsales->sgweight ?? 0);
            $totalamount += (float) ($rowsales->stotal ?? 0);
        }

        return view('pages.salesreportbyitem', $tabs + compact(
            'rows', 'month_totals', 'totalqty', 'totalpweight', 'totalgweight', 'totalamount'
        ));
    }
}

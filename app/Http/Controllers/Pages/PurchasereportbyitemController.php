<?php

namespace App\Http\Controllers\Pages;

use App\Support\Legacy;
use App\Support\VoidedDocument;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;

/** Port of purchasereportbyitem.php — purchase totals per item for a date range. */
class PurchasereportbyitemController extends PageController
{
    public function index(Request $request)
    {
        $items = DB::table('tbl_item')->get();

        $fromdate = todbdate($request->query('fromdate'), '1970-01-01');
        $todate = todbdate($request->query('todate'), date('Y-m-d'));

        // Legacy: "branch" sentinel became "t1.branch" (i.e. t1.branch = t1.branch).
        $sessionbranch = Legacy::sessionBranch();
        $branchsql = branch_sql('t1.branch', $sessionbranch);

        $rows = [];
        $totalqty = 0;
        $totalpweight = 0;
        $totalgweight = 0;
        $totalamount = 0;

        foreach ($items as $rowitem) {
            $qty = 0;
            $gweight = 0;
            $pweight = 0;

            $rowpurchase = DB::selectOne(
                'select sum(t2.total * t1.exchangerate) as stotal, sum(t2.quantity) as sqty, sum(t2.pweight) as spweight, sum(t2.gweight) as sgweight from tbl_bill_details t2 INNER JOIN tbl_bill t1 where (t1.date between ? and ?) AND '.VoidedDocument::notVoidedSql('t1')." AND t1.id = t2.bill_id AND item_id=? AND {$branchsql}",
                [$fromdate, $todate, $rowitem->id]
            );

            $qty = (float) ($rowpurchase->sqty ?? 0);
            $pweight = (float) ($rowpurchase->spweight ?? 0);
            $gweight = (float) ($rowpurchase->sgweight ?? 0);
            $stotal = (float) ($rowpurchase->stotal ?? 0);

            $totalqty = $totalqty + $qty;
            $totalpweight = $totalpweight + $pweight;
            $totalgweight = $totalgweight + $gweight;

            $totalamount = $totalamount + $stotal;

            if (report_row_is_zero([$qty, $gweight, $pweight], [$stotal])) {
                continue;
            }

            $rows[] = compact('rowitem', 'qty', 'pweight', 'gweight', 'stotal');
        }

        return view('pages.purchasereportbyitem', compact(
            'rows', 'totalqty', 'totalpweight', 'totalgweight', 'totalamount'
        ));
    }
}

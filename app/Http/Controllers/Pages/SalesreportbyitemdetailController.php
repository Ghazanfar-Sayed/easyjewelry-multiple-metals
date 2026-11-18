<?php

namespace App\Http\Controllers\Pages;

use App\Support\Legacy;
use App\Support\VoidedDocument;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;

/** Port of salesreportbyitemdetail.php — every invoice line of one item for a date range. */
class SalesreportbyitemdetailController extends PageController
{
    public function index(Request $request)
    {
        $id = (int) $request->query('id');

        $items = DB::table('tbl_item')->where('id', $id)->get();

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

        // Legacy did not reset $type per row: it carries over between rows.
        $type = '';

        foreach ($items as $rowitem) {
            $qty = 0;
            $gweight = 0;
            $pweight = 0;

            // Same "select *" join as the legacy page: columns of tbl_invoice (t1) shadow
            // those of tbl_invoice_details (t2) with the same name, exactly as PDO did.
            $sales = DB::select(
                'select *, t2.total as totalitem from tbl_invoice_details t2 INNER JOIN tbl_invoice t1 where (t1.date between ? and ?) AND '.VoidedDocument::notVoidedSql('t1')." AND t1.id = t2.invoice_id AND item_id=? AND {$branchsql} ORDER BY t1.date, t1.created_at, t1.id, t2.id",
                [$fromdate, $todate, $rowitem->id]
            );

            foreach ($sales as $rowsales) {
                $qty = (float) $rowsales->quantity;
                $pweight = (float) $rowsales->pweight;
                $gweight = (float) $rowsales->gweight;

                $totalqty = $totalqty + $qty;
                $totalpweight = $totalpweight + $pweight;
                $totalgweight = $totalgweight + $gweight;
                $totalamount = $totalamount + ((float) $rowsales->totalitem * (float) $rowsales->exchangerate);

                if ((int) $rowsales->invoicetype === 1) {
                    $type = "<font color='red'>Unfix</font>";
                } elseif ((int) $rowsales->invoicetype === 2) {
                    $type = "<font color='green'>Fix</font>";
                }

                $rows[] = compact('rowitem', 'rowsales', 'qty', 'pweight', 'gweight', 'type');
            }
        }

        $rowitem = $items->first();

        // Legacy referenced an undefined $disabled on the print button (always empty).
        $disabled = '';

        return view('pages.salesreportbyitemdetail', compact(
            'id', 'rowitem', 'rows', 'disabled', 'totalqty', 'totalpweight', 'totalgweight', 'totalamount'
        ));
    }
}

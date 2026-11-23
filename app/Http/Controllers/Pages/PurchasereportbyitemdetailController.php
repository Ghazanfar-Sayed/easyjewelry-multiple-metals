<?php

namespace App\Http\Controllers\Pages;

use App\Support\Legacy;
use App\Support\VoidedDocument;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;

/** Port of purchasereportbyitemdetail.php — every bill line of one item for a date range. */
class PurchasereportbyitemdetailController extends PageController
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

            // Same "select *" join as the legacy page: columns of tbl_bill (t1) shadow
            // those of tbl_bill_details (t2) with the same name, exactly as PDO did.
            $purchases = DB::select(
                'select *, t2.total as totalitem from tbl_bill_details t2 INNER JOIN tbl_bill t1 where (t1.date between ? and ?) AND '.VoidedDocument::notVoidedSql('t1')." AND t1.id = t2.bill_id AND item_id=? AND {$branchsql} ORDER BY t1.date, t1.created_at, t1.id, t2.id",
                [$fromdate, $todate, $rowitem->id]
            );

            foreach ($purchases as $rowpurchase) {
                $qty = (float) $rowpurchase->quantity;
                $pweight = (float) $rowpurchase->pweight;
                $gweight = (float) $rowpurchase->gweight;

                $totalqty = $totalqty + $qty;
                $totalpweight = $totalpweight + $pweight;
                $totalgweight = $totalgweight + $gweight;
                $totalamount = $totalamount + ((float) $rowpurchase->totalitem * (float) $rowpurchase->exchangerate);

                if ((int) $rowpurchase->billtype === 1) {
                    $type = "<font color='red'>Unfix</font>";
                } elseif ((int) $rowpurchase->billtype === 2) {
                    $type = "<font color='green'>Fix</font>";
                }

                $rows[] = compact('rowitem', 'rowpurchase', 'qty', 'pweight', 'gweight', 'type');
            }
        }

        $rowitem = $items->first();

        // Legacy referenced an undefined $disabled on the view button (always empty).
        $disabled = '';

        return view('pages.purchasereportbyitemdetail', compact(
            'id', 'rowitem', 'rows', 'disabled', 'totalqty', 'totalpweight', 'totalgweight', 'totalamount'
        ));
    }
}

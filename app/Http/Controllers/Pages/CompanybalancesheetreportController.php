<?php

namespace App\Http\Controllers\Pages;

use App\Support\Legacy;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;

/** Port of companybalancesheetreport.php — VAT on Sales / Purchase / Paid / Received summary. */
class CompanybalancesheetreportController extends PageController
{
    public function index(Request $request)
    {
        $amount_accuracy = (int) cfg('amount_accuracy');

        $getfromdate = $request->query('fromdate');
        $gettodate = $request->query('todate');

        $fromdate = todbdate($getfromdate, '1970-01-01');
        $todate = todbdate($gettodate, date('Y-m-d'));

        if (Legacy::branch() != 0) {
            $branch = Legacy::branch();
        } else {
            $getbranch = $request->query('branch');
            // Legacy did not treat "0" as "all" here: ?branch=0 really filtered on branch=0.
            if ($getbranch === null || $getbranch === '') {
                $branch = 'branch';
            } else {
                $branch = (int) $getbranch;
            }
        }

        $range = [$fromdate, $todate];
        $bsql = branch_sql('branch', $branch);

        $vatbalance = 0;

        $rowsalesvatunfix = DB::selectOne('select sum( (totalmaking-subtotalmaking) * exchangerate) as stotal from tbl_invoice where (date between ? and ?) AND invoicetype=1 AND  '.$bsql, $range);
        $rowsalesvatfix = DB::selectOne('select sum( (total-subtotal) * exchangerate) as stotal from tbl_invoice where (date between ? and ?) AND invoicetype=2 AND  '.$bsql, $range);

        $vatbalance = $vatbalance + (float) $rowsalesvatfix->stotal + (float) $rowsalesvatunfix->stotal;
        $vatonsales = (float) $rowsalesvatfix->stotal + (float) $rowsalesvatunfix->stotal;

        $rowpurchasevatunfix = DB::selectOne('select sum( (totalmaking-subtotalmaking) * exchangerate) as stotal from tbl_bill where (date between ? and ?) AND billtype=1 AND  '.$bsql, $range);
        $rowpurchasevatfix = DB::selectOne('select sum( (total-subtotal) * exchangerate) as stotal from tbl_bill where (date between ? and ?) AND billtype=2 AND  '.$bsql, $range);

        $vatbalance = $vatbalance + (float) $rowpurchasevatfix->stotal - (float) $rowpurchasevatunfix->stotal;
        $vatonpurchase = (float) $rowpurchasevatfix->stotal + (float) $rowpurchasevatunfix->stotal;

        $rowvatpaid = DB::selectOne('select sum(amount) as stotal from tbl_transaction_currency where (date between ? and ?) AND type=1 AND party=0 AND currency=1 AND  '.$bsql, $range);

        $vatbalance = $vatbalance - (float) $rowvatpaid->stotal;
        $vatpaid = (float) $rowvatpaid->stotal;

        $rowvatrecieved = DB::selectOne('select sum(amount) as stotal from tbl_transaction_currency where (date between ? and ?) AND type=2 AND party=0 AND currency=1 AND  '.$bsql, $range);

        $vatbalance = $vatbalance + (float) $rowvatrecieved->stotal;
        $vatreceived = (float) $rowvatrecieved->stotal;

        return view('pages.companybalancesheetreport', compact(
            'amount_accuracy', 'getfromdate', 'gettodate', 'branch',
            'vatonsales', 'vatonpurchase', 'vatpaid', 'vatreceived', 'vatbalance'
        ));
    }
}

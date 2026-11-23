<?php

namespace App\Http\Controllers\Pages;

use App\Services\VatLedger;
use App\Support\Legacy;
use Illuminate\Http\Request;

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

        // FTA plan F11: the VAT Report's figures (App\Services\VatLedger). The four rows now add up to
        // the balance: VAT on sales less sales returns, input VAT on purchases less purchase returns
        // plus expenses, paid and received. The legacy block had no Tax / Tax-Free filter and added
        // the VAT of Fix bills while it took that of Unfix ones off.
        $ledger = app(VatLedger::class)->summary($fromdate, $todate, $branch);

        $vatonsales = $ledger['sales']['vat'] - $ledger['salesreturns']['vat'];
        $vatonpurchase = $ledger['purchases']['vat'] - $ledger['purchasereturns']['vat'] + $ledger['expenses']['vat'];
        $vatpaid = $ledger['paid'];
        $vatreceived = $ledger['received'];
        $vatbalance = $ledger['balance'];

        return view('pages.companybalancesheetreport', compact(
            'amount_accuracy', 'getfromdate', 'gettodate', 'branch',
            'vatonsales', 'vatonpurchase', 'vatpaid', 'vatreceived', 'vatbalance'
        ));
    }
}

<?php

namespace App\Http\Controllers\Pages;

use App\Support\Legacy;
use App\Support\Metal;
use App\Support\MetalDocumentSplit;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;

/**
 * Port of viewloans.php — "View Loans" list.
 *
 * Added with the metal types, for a branch that trades more than one metal: a Metal column (the
 * collateral item's metal) and a Metal filter (?metal=<metal type id>, the metals the branch trades).
 */
class ViewloansController extends PageController
{
    public function index(Request $request)
    {
        $rows = [];

        // ?metal=<id>: the loans whose collateral item is of that metal (App\Support\MetalDocumentSplit)
        $sessionbranch = Legacy::sessionBranch();
        $metals = Metal::options($sessionbranch);
        $showmetals = MetalDocumentSplit::shown($sessionbranch);
        $metal = $showmetals ? MetalDocumentSplit::pick($request->query('metal'), $sessionbranch) : null;
        $allmetals = Metal::options();

        foreach (Metal::whereItemMetal(DB::table('tbl_loan'), $metal)->get() as $rowloan) {
            $rowitemviewloan = DB::table('tbl_item')->where('id', $rowloan->item_id)->first();

            $status = '<span class="badge badge-primary">Open</span>';
            if ((int) $rowloan->status == 1) {
                $status = '<span class="badge badge-success">Closed</span>';
            }

            if ((int) $rowloan->bank == 0) {
                $bank = 'Opening';
            } else {
                $bank = fetchaccountname($rowloan->bank);
            }

            $disabled = '';

            $tpaymentloan = (float) DB::table('tbl_loan_repayment')->where('type', 1)->where('loan_id', $rowloan->id)->sum('amount');
            $tpaymentinterest = (float) DB::table('tbl_loan_repayment')->where('type', 2)->where('loan_id', $rowloan->id)->sum('amount');

            if ((int) $rowloan->status == 1 || $tpaymentloan > 0 || $tpaymentinterest > 0) {
                $disabled = 'disabled';
            }

            $rows[] = [
                'loan' => $rowloan,
                'item_code' => $rowitemviewloan->item_code ?? '',
                'metal' => Metal::label($rowitemviewloan->metal_type_id ?? null, $allmetals),
                'status' => $status,
                'bank' => $bank,
                'disabled' => $disabled,
                'tpaymentloan' => $tpaymentloan,
                'tpaymentinterest' => $tpaymentinterest,
                'duedate' => strtotime('+'.(int) $rowloan->duration.' months', strtotime($rowloan->date)),
                'interest' => (float) $rowloan->amount * (((float) $rowloan->mir / 100) * (float) $rowloan->duration),
            ];
        }

        $currencyabb = fetchcurrencyabb(1);

        return view('pages.viewloans', compact('rows', 'currencyabb', 'metals', 'metal', 'showmetals'));
    }
}

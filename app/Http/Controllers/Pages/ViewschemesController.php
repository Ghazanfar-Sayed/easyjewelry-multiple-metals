<?php

namespace App\Http\Controllers\Pages;

use App\Support\Legacy;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;

/** Port of viewschemes.php — "View Schemes" list. */
class ViewschemesController extends PageController
{
    public function index(Request $request)
    {
        $sessionbranch = Legacy::sessionBranch();

        $rows = [];
        $totalschemesamount = 0;

        foreach (branch_scope(DB::table('tbl_scheme'), 'branch', $sessionbranch)->get() as $rowscheme) {
            $disabled = '';
            if (fetchschemeparticipant($rowscheme->id) > 0) {
                $disabled = 'disabled';
            }

            $status = '<span class="badge badge-primary">Running</span>';

            if (strtotime($rowscheme->startdate) > strtotime('today')) {
                $status = '<span class="badge badge-warning">Not Started</span>';
            } elseif (strtotime('+'.(int) $rowscheme->period.' months', strtotime($rowscheme->startdate)) < strtotime('today')) {
                $status = '<span class="badge badge-success">Finished</span>';
            }

            $schemeamount = 0;

            $runningparticipants = DB::table('tbl_scheme_details')->where('status', 0)->where('scheme_id', $rowscheme->id)->get();

            foreach ($runningparticipants as $rowrunningparticipants) {
                $tamount = (float) DB::table('tbl_transaction_currency')->where('schemedetailsidpaid', $rowrunningparticipants->id)->sum('amount');

                $schemeamount += $tamount;
                $totalschemesamount += $tamount;
            }

            $rows[] = [
                'scheme' => $rowscheme,
                'disabled' => $disabled,
                'status' => $status,
                'schemeamount' => $schemeamount,
                'participants' => fetchschemeparticipant($rowscheme->id),
            ];
        }

        $currencyabb = fetchcurrencyabb(1);

        return view('pages.viewschemes', compact('rows', 'totalschemesamount', 'currencyabb'));
    }
}

<?php

namespace App\Http\Controllers\Pages;

use App\Support\Legacy;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;

/** Port of schemeparticipants.php — participants of one scheme (?id=). */
class SchemeparticipantsController extends PageController
{
    public function index(Request $request)
    {
        $id = (int) $request->query('id', 0);

        $rowscheme = DB::table('tbl_scheme')->where('id', $id)->first();
        if (! $rowscheme) {
            abort(404);
        }

        validatepermission(Legacy::sessionBranch(), $rowscheme->branch);

        $participantcount = fetchschemeparticipant($rowscheme->id);

        $rows = [];
        $totalamount = 0;
        $count = 0;

        foreach (DB::table('tbl_scheme_details')->where('scheme_id', $id)->get() as $rowschemedetails) {
            $total = (float) DB::table('tbl_transaction_currency')->where('schemedetailsidpaid', $rowschemedetails->id)->sum('amount');

            $disabled = '';
            if ($total > 0) {
                $disabled = 'disabled';
            }

            $disabledsalesman = '';
            if (Legacy::role() == 2) {
                $disabledsalesman = 'disabled';
            }

            $status = '<span class="badge badge-success">Open</span>';

            if ((int) $rowschemedetails->status == 1) {
                $status = '<span class="badge badge-danger">Closed</span>';
            }

            $totalamount += $total;

            $rows[] = [
                'details' => $rowschemedetails,
                'total' => $total,
                'disabled' => $disabled,
                'disabledsalesman' => $disabledsalesman,
                'status' => $status,
            ];

            $count++;
        }

        $currencyabb = fetchcurrencyabb(1);

        return view('pages.schemeparticipants', compact('id', 'rowscheme', 'participantcount', 'rows', 'totalamount', 'currencyabb'));
    }
}

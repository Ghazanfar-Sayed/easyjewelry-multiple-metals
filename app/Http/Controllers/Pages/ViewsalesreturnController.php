<?php

namespace App\Http\Controllers\Pages;

use App\Support\Legacy;
use App\Support\ReturnMetal;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;

/** Port of viewsalesreturn.php — read-only "View Sales Return" (same form as the edit page). */
class ViewsalesreturnController extends PageController
{
    public function index(Request $request)
    {
        $id = (int) $request->query('id');

        $roweditsalesreturn = DB::table('tbl_sales_return')->where('id', $id)->first();
        if (! $roweditsalesreturn) {
            abort(404);
        }

        $branch = (int) $roweditsalesreturn->branch;

        validatepermission(Legacy::sessionBranch(), $branch);

        $entersubdetailstype = 77;

        $details = [];
        foreach (DB::table('tbl_sales_return_details')->where('salesreturn_id', $id)->get() as $roweditsalesreturndetails) {
            $rowitembarcodeable = DB::table('tbl_item')->where('id', (int) $roweditsalesreturndetails->item_id)->first();
            $details[] = ['row' => $roweditsalesreturndetails, 'item' => $rowitembarcodeable];
        }

        // App\Support\ReturnMetal: $salesreturnmetal (null = Mixed) / $salesreturnmetallabel / $salesreturnmetaloptions / $salesreturnmetalrate
        return view('pages.viewsalesreturn', compact('id', 'roweditsalesreturn', 'branch', 'entersubdetailstype', 'details') + ReturnMetal::storedVars(ReturnMetal::SALES, $roweditsalesreturn));
    }
}

<?php

namespace App\Http\Controllers\Pages;

use App\Support\Legacy;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;

/** Port of viewopening.php — read-only view of a metal opening. */
class ViewopeningController extends PageController
{
    public function index(Request $request)
    {
        $id = (int) $request->query('id');

        $roweditopening = DB::table('tbl_opening')->where('id', $id)->first();

        $branch = $roweditopening->branch ?? null;

        validatepermission(Legacy::sessionBranch(), $branch);

        $entersubdetailstype = 44;

        $details = [];
        foreach (DB::table('tbl_opening_details')->where('opening_id', $id)->get() as $roweditopeningdetails) {
            $rowitembarcodeable = DB::table('tbl_item')->where('id', $roweditopeningdetails->item_id)->first();

            $details[] = [
                'row' => $roweditopeningdetails,
                'barcodeable' => (int) ($rowitembarcodeable->barcodeable ?? 0),
            ];
        }

        return view('pages.viewopening', compact('id', 'roweditopening', 'branch', 'entersubdetailstype', 'details') + ['pagebranch' => $branch]);
    }
}

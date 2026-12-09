<?php

namespace App\Http\Controllers\Pages;

use App\Models\PurchaseFixing;
use App\Support\Legacy;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;

/** Read-only view of a Purchase Fixing voucher (new, no legacy file) — ViewfixingController's shape. */
class ViewpurchasefixingController extends PageController
{
    public function index(Request $request)
    {
        $id = (int) $request->query('id');

        $roweditpurchasefixing = DB::table('tbl_purchase_fixing')->where('id', $id)->first();

        $branch = $roweditpurchasefixing->branch ?? null;

        validatepermission(Legacy::sessionBranch(), $branch);

        return view('pages.viewpurchasefixing', PurchasefixingController::formVars($branch, $roweditpurchasefixing) + [
            'id' => $id,
            'row' => $roweditpurchasefixing,
            'number' => PurchaseFixing::numberOf($roweditpurchasefixing),
        ] + ['pagebranch' => $branch]);
    }
}

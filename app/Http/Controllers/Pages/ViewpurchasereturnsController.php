<?php

namespace App\Http\Controllers\Pages;

use App\Support\Legacy;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;

/** Port of viewpurchasereturns.php — "Metal Purchase Return" list. */
class ViewpurchasereturnsController extends PageController
{
    public function index(Request $request)
    {
        $sessionbranch = Legacy::sessionBranch();

        $purchasereturns = branch_scope(DB::table('tbl_purchase_return'), 'branch', $sessionbranch)->get();

        return view('pages.viewpurchasereturns', [
            'purchasereturns' => $purchasereturns,
        ]);
    }
}

<?php

namespace App\Http\Controllers\Pages;

use App\Support\Legacy;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;

/** Port of viewtransactionc.php — read-only view of a currency transaction. */
class ViewtransactioncController extends PageController
{
    public function index(Request $request)
    {
        $sessionbranch = Legacy::sessionBranch();
        $id = (int) $request->query('id');

        $rowedittransactionc = DB::table('tbl_transaction_currency')->where('id', $id)->first();
        abort_if($rowedittransactionc === null, 404);

        $branch = $rowedittransactionc->branch;

        validatepermission($sessionbranch, $branch);

        $rowcurrencyeditransactionc = DB::table('tbl_currency')->where('id', $rowedittransactionc->currency)->first();

        return view('pages.viewtransactionc', compact('id', 'rowedittransactionc', 'branch', 'rowcurrencyeditransactionc'));
    }
}

<?php

namespace App\Http\Controllers\Pages;

use App\Support\Legacy;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;

/** Port of viewlayawaypayments.php — payments of one layaway (?id=). */
class ViewlayawaypaymentsController extends PageController
{
    public function index(Request $request)
    {
        $id = (int) $request->query('id', 0);

        $rowlayaway = DB::table('tbl_layaway')->where('id', $id)->first();
        if (! $rowlayaway) {
            abort(404);
        }

        validatepermission(Legacy::sessionBranch(), $rowlayaway->branch);

        $rowitem = DB::table('tbl_item_barcode')->where('id', $rowlayaway->item_details_id)->first();

        $disabled = '';
        if ((int) ($rowitem->available ?? 0) == 1) {
            $disabled = 'disabled';
        }

        $payments = DB::table('tbl_transaction_currency')->where('layawayidpaid', $rowlayaway->id)->orderBy('date', 'asc')->get();

        $partyname = fetchpartyname($rowlayaway->party);
        $currencyabb = fetchcurrencyabb(1);

        return view('pages.viewlayawaypayments', compact('id', 'rowlayaway', 'rowitem', 'disabled', 'payments', 'partyname', 'currencyabb'));
    }
}

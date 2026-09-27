<?php

namespace App\Http\Controllers\Pages;

use App\Support\Legacy;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;

/** Port of viewlayaways.php — "View Layaways" list. */
class ViewlayawaysController extends PageController
{
    public function index(Request $request)
    {
        $sessionbranch = Legacy::sessionBranch();
        $sessionroleforcreator = Legacy::sessionRoleForCreator();

        $query = DB::table('tbl_layaway');
        branch_scope($query, 'branch', $sessionbranch);
        branch_scope($query, 'creator', $sessionroleforcreator);

        $rows = [];

        foreach ($query->get() as $rowlayaway) {
            $disabled = '';
            $disabledinvoice = '';

            $rowitem = DB::table('tbl_item_barcode')->where('id', $rowlayaway->item_details_id)->first();
            $rowitemcode = DB::table('tbl_item')->where('id', $rowitem->item_id ?? 0)->first();

            $tamount = (float) DB::table('tbl_transaction_currency')->where('layawayidpaid', $rowlayaway->id)->sum('amount');

            if ($tamount > 0) {
                $disabled = 'disabled';
            }

            if ((int) ($rowitem->available ?? 0) == 1) {
                $disabledinvoice = 'disabled';
            }

            $rows[] = [
                'layaway' => $rowlayaway,
                'item_code' => $rowitemcode->item_code ?? '',
                'tamount' => $tamount,
                'disabled' => $disabled,
                'disabledinvoice' => $disabledinvoice,
            ];
        }

        $currencyabb = fetchcurrencyabb(1);

        return view('pages.viewlayaways', compact('rows', 'currencyabb'));
    }
}

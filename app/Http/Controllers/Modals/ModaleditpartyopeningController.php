<?php

namespace App\Http\Controllers\Modals;

use App\Http\Controllers\Controller;
use App\Models\Party;
use App\Support\Legacy;
use App\Support\Metal;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;

/**
 * Port of the POST handler (saveeditpartyopening) in modals/modaleditpartyopening.php.
 * The legacy redirect was commented out (the page simply re-rendered after the
 * update); here the browser is sent back to the page it posted from.
 */
class ModaleditpartyopeningController extends Controller
{
    public function store(Request $request)
    {
        $id = (int) $request->input('editpartyopeningid');

        // a partner's own opening is already Shareholders, so it names no other shareholder
        $party = DB::table('tbl_party')->where('id', $id)->first();
        $from = $party && Party::takesOpeningFrom($party) ? (int) $request->input('openingfrompartyopening') : 0;
        $hasAmount = (float) $request->input('metalopeningbalance') != 0 || (float) $request->input('currencyopeningbalance') != 0;

        if ($party && ($error = Party::openingFromError($from, $party, $hasAmount && Party::takesOpeningFrom($party)))) {
            return swal_redirect('Please try again !', $error);
        }

        $before = capturePartyOpeningState($id);

        DB::table('tbl_party')
            ->where('id', $id)
            ->update([
                'opening_edit_date' => date('Y-m-d'),
                'opening_editor' => Legacy::userId(),
                'metal_opening_balance' => (string) $request->input('metalopeningbalance'),
                'currency_opening_balance' => (string) $request->input('currencyopeningbalance'),
                'currency' => (string) $request->input('currencypartyopening'),
                'currency_opening_creditdebit' => (string) $request->input('currencyopeningcreditdebitpartyopening'),
                'metal_opening_creditdebit' => (string) $request->input('metalopeningcreditdebitpartyopening'),
                'metal_opening_metal_type_id' => Metal::normalise($request->input('metalopeningmetalpartyopening')),
                'opening_from_party' => $hasAmount ? $from : 0,
            ]);
        recordPartyOpeningAudit($id, 'Edited', Legacy::userId(), $before);

        return back();
    }
}

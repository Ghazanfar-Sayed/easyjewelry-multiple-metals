<?php

namespace App\Http\Controllers\Modals;

use App\Http\Controllers\Controller;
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
            ]);
        recordPartyOpeningAudit($id, 'Edited', Legacy::userId(), $before);

        return back();
    }
}

<?php

namespace App\Http\Controllers\Pages;

use App\Support\Legacy;
use App\Support\MetalTransactionKind;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;

/** Port of viewtransactionm.php — read-only view of a metal transaction. */
class ViewtransactionmController extends PageController
{
    public function index(Request $request)
    {
        $sessionbranch = Legacy::sessionBranch();
        $id = (int) $request->query('id');

        $rowedittransactionm = DB::table('tbl_transaction_metal_main')->where('id', $id)->first();
        abort_if($rowedittransactionm === null, 404);

        $branch = $rowedittransactionm->branch;

        validatepermission($sessionbranch, $branch);

        $details = DB::table('tbl_transaction_metal')->where('transaction_metal_id', $id)->get();

        // Legacy referenced $rowtransactionid->Auto_increment without ever defining it (empty value).
        $nexttransactionid = '';

        $availableitems = $this->getavailableitemsfortransaction();

        // A P2P is shown as From Party -> To Party whatever type it was stored with.
        $kind = MetalTransactionKind::of($rowedittransactionm);
        [$formparty, $formtoparty] = MetalTransactionKind::partiesOf($rowedittransactionm);

        return view('pages.viewtransactionm', compact('id', 'rowedittransactionm', 'branch', 'details', 'nexttransactionid', 'availableitems', 'kind', 'formparty', 'formtoparty'));
    }

    /** Legacy getavailableitemsfortransaction($pdo): every non-barcodeable item as <option>s (value prefixed with "0"). */
    private function getavailableitemsfortransaction(): string
    {
        $output = '';

        foreach (DB::table('tbl_item')->where('barcodeable', 2)->get() as $rownonbarcode) {
            $output .= '<option  value="0'.$rownonbarcode->id.'">*'.$rownonbarcode->item_code.'*</option>';
        }

        return $output;
    }
}

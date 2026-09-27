<?php

namespace App\Http\Controllers\Modals;

use App\Http\Controllers\Controller;
use App\Support\Legacy;
use Illuminate\Database\QueryException;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;

/**
 * Port of the POST handler (enterlayawaypayment) in modals/modalenterlayawaypayment.php.
 * The legacy modal read $_GET['id'] of the page it was included on (viewlayawaypayments.php?id=);
 * the Blade form carries that query string on its action, so it is read from $request->query().
 */
class ModalenterlayawaypaymentController extends Controller
{
    public function store(Request $request)
    {
        $id = $request->query('id', '');

        $rowlayaway = null;
        if ($id !== '' && $id !== null) {
            $rowlayaway = DB::table('tbl_layaway')->where('id', (int) $id)->first();
        }

        $memo = 'Layaway #'.$id.' Item '.($rowlayaway->item_details_id ?? '');

        $one = 1;
        $two = 2;

        try {
            DB::table('tbl_transaction_currency')->insert([
                'type' => $two,
                'date' => todbdate($request->input('layawaypaymentdate'), '1970-01-01'),
                'party' => $rowlayaway->party ?? null,
                'currency' => $one,
                'memo' => $memo,
                'transactionrefnumber' => $memo,
                'bank_account' => (int) $request->input('layawaypaymentbank'),
                'method' => (int) $request->input('layawaypaymentmethod'),
                'amount' => (float) $request->input('layawaypaymentamount', 0),
                'layawayidpaid' => $id,
                'creator' => Legacy::userId(),
                'branch' => $rowlayaway->branch ?? null,
            ]);
        } catch (QueryException $e) {
            // legacy: print_r($insert->errorInfo());
            return swal_redirect('Please try again !', $e->getMessage());
        }

        // legacy: header('Location: '.basename($_SERVER['REQUEST_URI']));
        return back();
    }
}

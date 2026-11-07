<?php

namespace App\Http\Controllers\Modals;

use App\Http\Controllers\Controller;
use App\Models\Account;
use App\Models\Party;
use App\Support\Legacy;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;

/** Port of the POST handler (saveeditaccountopening) in modals/modaleditaccountopening.php */
class ModaleditaccountopeningController extends Controller
{
    public function store(Request $request)
    {
        $id = (int) $request->input('editaccountopeningid');

        // a Shareholders account is a total: the openings are on its partner parties
        if ((int) DB::table('tbl_account')->where('id', $id)->value('type') === Account::SHAREHOLDERS) {
            return swal_redirect('Please try again !', 'Shareholders is the total of the partner parties: enter the opening on the party.');
        }

        $account = DB::table('tbl_account')->where('id', $id)->first();
        $from = (int) $request->input('openingfromaccountopening');
        $hasAmount = (float) $request->input('currencyopeningbalance_ao') != 0;

        if ($account && ($error = Party::openingFromError($from, $account, $hasAmount))) {
            return swal_redirect('Please try again !', $error);
        }

        $before = captureAccountOpeningState($id);

        DB::table('tbl_account')
            ->where('id', $id)
            ->update([
                'opening_edit_date' => date('Y-m-d'),
                'opening_editor' => Legacy::userId(),
                'currency_opening_balance' => (string) $request->input('currencyopeningbalance_ao'),
                'currency' => (string) $request->input('currencyaccountopening_ao'),
                'opening_from_party' => $hasAmount ? $from : 0,
            ]);
        recordAccountOpeningAudit($id, 'Edited', Legacy::userId(), $before);

        return back();
    }
}

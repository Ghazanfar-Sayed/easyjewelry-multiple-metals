<?php

namespace App\Http\Controllers\Pages;

use App\Support\Legacy;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;

/** Port of viewtransfersbt.php — list of bank-to-bank transfers. */
class ViewtransfersbtController extends PageController
{
    public function index(Request $request)
    {
        $sessionbranch = Legacy::sessionBranch();
        $amount_accuracy = (int) cfg('amount_accuracy');

        $rows = [];

        foreach (branch_scope(DB::table('tbl_bank_transfer'), 'branch', $sessionbranch)->get() as $rowtransfer) {
            $rowaccountfrom = DB::table('tbl_account')->where('id', $rowtransfer->from_bank_account)->first();
            $rowaccountto = DB::table('tbl_account')->where('id', $rowtransfer->to_bank_account)->first();

            $rowaccount = $rowaccountto;
            $typeacc = accounttypename($rowaccount->type ?? null);

            if (($rowaccount->type ?? null) == ($rowaccount->parentcategory ?? null)) {
                $to_account = '<b>'.$typeacc.' > </b>'.fetchaccountname($rowtransfer->to_bank_account);
            } else {
                $to_account = '<b>'.$typeacc.' > '.fetchsubaccountname($rowaccount->parentcategory).' > </b>'.fetchaccountname($rowtransfer->to_bank_account);
            }

            $rowaccount = $rowaccountfrom;
            $typeacc = accounttypename($rowaccount->type ?? null);

            if (($rowaccount->type ?? null) == ($rowaccount->parentcategory ?? null)) {
                $from_account = '<b>'.$typeacc.' > </b>'.fetchaccountname($rowtransfer->from_bank_account);
            } else {
                $from_account = '<b>'.$typeacc.' > '.fetchsubaccountname($rowaccount->parentcategory).' > </b>'.fetchaccountname($rowtransfer->from_bank_account);
            }

            $rows[] = [
                'transfer' => $rowtransfer,
                'from_account' => $from_account,
                'to_account' => $to_account,
                'from_currency_abb' => fetchcurrencyabb($rowaccountfrom->currency ?? 0),
                'to_currency_abb' => fetchcurrencyabb($rowaccountto->currency ?? 0),
                'created_text' => (! empty($rowtransfer->created_at) && $rowtransfer->created_at != '0000-00-00 00:00:00') ? date('d/M/Y h:i A', strtotime($rowtransfer->created_at)) : '',
                'edited_text' => (! empty($rowtransfer->edited_at) && $rowtransfer->edited_at != '0000-00-00 00:00:00') ? date('d/M/Y h:i A', strtotime($rowtransfer->edited_at)) : '',
            ];
        }

        return view('pages.viewtransfersbt', compact('rows', 'amount_accuracy'));
    }
}

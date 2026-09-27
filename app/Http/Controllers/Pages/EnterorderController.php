<?php

namespace App\Http\Controllers\Pages;

use App\Support\Legacy;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;

/** Port of enterorder.php — "Enter Order" form (order + optional deposit payments). */
class EnterorderController extends PageController
{
    public function index(Request $request)
    {
        $sessionbranch = Legacy::sessionBranch();

        // legacy: $branch = $_GET["branch"]; (null when missing -> the choose-branch modal opens)
        $branchid = $request->query('branch');
        if ($branchid !== null && $branchid !== '') {
            $branchid = (int) $branchid;
        }

        validatepermission($sessionbranch, $branchid);

        // legacy: SHOW TABLE STATUS LIKE 'tbl_order' -> next auto increment shown as "Order #"
        $rowtransactionid = DB::select("SHOW TABLE STATUS LIKE 'tbl_order'")[0] ?? null;
        $nextorderid = $rowtransactionid->Auto_increment ?? '';

        return view('pages.enterorder', compact('branchid', 'nextorderid'));
    }

    public function store(Request $request)
    {
        if ($request->has('saveenterorder')) {
            $date = todbdate($request->input('date'));
            $party = $request->input('party');
            $enterorderbranch = $request->input('enterorderbranch');
            $userid = Legacy::userId();

            DB::transaction(function () use ($request, $date, $party, $enterorderbranch, $userid) {
                $order_id = DB::table('tbl_order')->insertGetId([
                    'date' => $date,
                    'party' => $party,
                    'details' => (string) $request->input('details'),
                    'creator' => $userid,
                    'branch' => $enterorderbranch,
                ]);

                $paymentmethod = (array) $request->input('paymentmethod', []);
                $paymentbank = (array) $request->input('paymentbank', []);
                $paymentamount = (array) $request->input('paymentamount', []);

                if (count($paymentmethod) > 0) {
                    for ($i = 0; $i < count($paymentmethod); $i++) {
                        $one = 1;
                        $two = 2;
                        // legacy used the undefined $invoice_id here, so the memo was literally "Deposit Order #"
                        $invoice_id = null;
                        $memo = 'Deposit Order #'.$invoice_id;

                        DB::table('tbl_transaction_currency')->insert([
                            'type' => $two,
                            'method' => $paymentmethod[$i] ?? null,
                            'date' => $date,
                            'party' => $party,
                            'currency' => $request->input('currency'),
                            'memo' => $memo,
                            'transactionrefnumber' => $memo,
                            'bank_account' => $paymentbank[$i] ?? null,
                            'amount' => (float) ($paymentamount[$i] ?? 0),
                            'orderidpaid' => $order_id,
                            'creator' => $userid,
                            'branch' => $enterorderbranch,
                        ]);
                    }
                }
            });

            return redirect('/vieworders');
        }

        return back();
    }
}

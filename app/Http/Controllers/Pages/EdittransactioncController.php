<?php

namespace App\Http\Controllers\Pages;

use App\Support\Legacy;
use App\Support\PaymentRate;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;

/** Port of edittransactionc.php — edit a currency (pay/receive) transaction. */
class EdittransactioncController extends PageController
{
    public function index(Request $request)
    {
        DB::statement("SET time_zone = '+04:00'");

        $sessionbranch = Legacy::sessionBranch();
        $id = (int) $request->query('id');

        $rowedittransactionc = DB::table('tbl_transaction_currency')->where('id', $id)->first();
        abort_if($rowedittransactionc === null, 404);

        $branch = $rowedittransactionc->branch;

        validatepermission($sessionbranch, $branch);

        $rowcurrencyeditransactionc = DB::table('tbl_currency')->where('id', $rowedittransactionc->currency)->first();

        return view('pages.edittransactionc', compact('id', 'rowedittransactionc', 'branch', 'rowcurrencyeditransactionc'));
    }

    public function store(Request $request)
    {
        DB::statement("SET time_zone = '+04:00'");

        $id = (int) $request->query('id');

        if (! $request->has('saveedittransaction')) {
            return back();
        }

        $before = captureTransactionCurrencyState($id);

        DB::table('tbl_transaction_currency')->where('id', $id)->update([
            'transactionrefnumber' => (string) $request->input('transactionrefnumber'),
            'type' => (int) $request->input('type'),
            'method' => (int) $request->input('method'),
            'date' => todbdate($request->input('date'), '1970-01-01'),
            'party' => (int) $request->input('party'),
            'currency' => (int) $request->input('currency'),
            'memo' => (string) $request->input('memo'),
            'chequenumber' => (string) $request->input('chequenumber'),
            'chequedate' => todbdate($request->input('chequedate'), '1970-01-01'),
            'bank_account' => (int) $request->input('bank_account'),
            'amount' => (float) $request->input('amount', 0),
            // PORT-ERA ADDITION (FTA plan R1.5): kept while the currency stays (App\Support\PaymentRate)
            'exchangerate' => PaymentRate::forSave($request->input('currency'), $id),
        ]);
        recordTransactionCurrencyAudit($id, 'Edited', Legacy::userId(), $before);

        return redirect('/voucherc?id='.$id);
    }
}

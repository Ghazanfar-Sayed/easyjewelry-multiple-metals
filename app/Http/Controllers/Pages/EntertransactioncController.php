<?php

namespace App\Http\Controllers\Pages;

use App\Support\Legacy;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;

/** Port of entertransactionc.php — enter a currency (pay/receive) transaction. */
class EntertransactioncController extends PageController
{
    public function index(Request $request)
    {
        DB::statement("SET time_zone = '+04:00'");

        $sessionbranch = Legacy::sessionBranch();
        $branch = (int) $request->query('branch', 0);

        validatepermission($sessionbranch, $branch);

        $rowtransactionid = DB::select("SHOW TABLE STATUS LIKE 'tbl_transaction_currency'")[0] ?? null;
        $nexttransactionid = $rowtransactionid->Auto_increment ?? '';

        return view('pages.entertransactionc', compact('branch', 'nexttransactionid'));
    }

    public function store(Request $request)
    {
        DB::statement("SET time_zone = '+04:00'");

        if (! $request->has('saveentertransaction')) {
            return back();
        }

        $id = DB::table('tbl_transaction_currency')->insertGetId([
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
            'creator' => Legacy::userId(),
            'branch' => (int) $request->input('entertransactioncbranch'),
        ]);
        recordTransactionCurrencyAudit($id, 'Added', Legacy::userId());

        return redirect('/voucherc?id='.$id);
    }
}

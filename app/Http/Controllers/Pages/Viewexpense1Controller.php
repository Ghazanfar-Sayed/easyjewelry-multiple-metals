<?php

namespace App\Http\Controllers\Pages;

use App\Support\ChequePayment;
use App\Support\Legacy;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;

/** Port of viewexpense1.php — single-line "View Cheque" (tbl_expense); the legacy file kept the saveeditexpense POST handler. */
class Viewexpense1Controller extends PageController
{
    public function index(Request $request)
    {
        $sessionbranch = Legacy::sessionBranch();
        $id = (int) $request->query('id');

        $roweditexpense = DB::table('tbl_expense')->where('id', $id)->first();

        // tbl_expense has no branch column in the current schema: legacy read null here.
        $branch = $roweditexpense->branch ?? null;

        validatepermission($sessionbranch, $branch);

        return view('pages.viewexpense1', compact('id', 'roweditexpense', 'branch'));
    }

    public function store(Request $request)
    {
        $id = (int) $request->query('id');

        if ($request->has('saveeditexpense')) {
            // the edited row is one line of a cheque: log the change on that cheque
            $chequeId = (int) DB::table('tbl_expense')->where('id', $id)->value('expense_id');
            $before = captureChequeState($chequeId);
            // a line of a cheque paid from a party keeps no bank, one that pays a party no account (App\Support\ChequePayment)
            $line = DB::table('tbl_expense')->where('id', $id)->first(['expense_account', 'party', 'line_party']);
            $fromParty = $line !== null && ChequePayment::fromParty($line);

            DB::table('tbl_expense')->where('id', $id)->update([
                'date' => todbdate($request->input('date')),
                'taxtype' => (int) $request->input('taxtype'),
                'expense_account' => $fromParty ? 0 : (int) $request->input('expense_account'),
                'party' => $fromParty ? (int) $line->party : (int) $request->input('party', 0),
                'currency' => (int) $request->input('currency'),
                'exchangerate' => (float) $request->input('exchangerateeditexpense', 0),
                'memo' => (string) $request->input('memo', ''),
                'bank_account' => (int) ($line->line_party ?? 0) > 0 ? 0 : (int) $request->input('bank_account'),
                'subtotal' => (float) $request->input('subtotal', 0),
                'vat' => (float) $request->input('vat', 0),
                'total' => (float) $request->input('total', 0),
            ]);
            recordChequeAudit($chequeId, 'Edited', Legacy::userId(), $before);

            return redirect('/viewexpenses');
        }

        return back();
    }
}

<?php

namespace App\Http\Controllers\Pages;

use App\Support\Legacy;
use App\Support\SaveAndNew;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;

/** Port of entertransferbt.php — enter a bank-to-bank transfer (no branch check: commented out in the legacy file). */
class EntertransferbtController extends PageController
{
    public function index(Request $request)
    {
        DB::statement("SET time_zone = '+04:00'");

        $rowbanktransferid = DB::select("SHOW TABLE STATUS LIKE 'tbl_bank_transfer'")[0] ?? null;
        $nextbanktransferid = $rowbanktransferid->Auto_increment ?? '';

        return view('pages.entertransferbt', compact('nextbanktransferid'));
    }

    public function store(Request $request)
    {
        DB::statement("SET time_zone = '+04:00'");

        if (! $request->has('saveenterbanktransfer')) {
            return back();
        }

        $id = DB::table('tbl_bank_transfer')->insertGetId([
            'date' => todbdate($request->input('date'), '1970-01-01'),
            'from_bank_account' => (int) $request->input('from_bank_account'),
            'amount' => (float) $request->input('amount', 0),
            'to_bank_account' => (int) $request->input('to_bank_account'),
            'exchangerate' => (float) $request->input('exchangerateenterbanktransfer', 0),
            'to_amount' => (float) $request->input('to_amount', 0),
            'memo' => (string) $request->input('memo'),
            'creator' => Legacy::userId(),
        ]);
        recordBankTransferAudit($id, 'Added', Legacy::userId());

        // PORT-ERA ADDITION: Save & New — the same form again, empty (the ?branch= it was opened with kept),
        // with a notice linking to the transfer's view page; Save & Close goes on to the list as before
        $branch = $request->query('branch');
        $newUrl = '/entertransferbt'.($branch !== null && $branch !== '' ? '?branch='.(int) $branch : '');

        return SaveAndNew::redirect($request, $newUrl, 'Bank Transfer #'.$id.' saved', '/viewtransferbt?id='.$id)
            ?? redirect('/viewtransfersbt');
    }
}

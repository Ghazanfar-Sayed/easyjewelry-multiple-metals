<?php

namespace App\Http\Controllers\Pages;

use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;

/** Port of edittransferbt.php — edit a bank-to-bank transfer (no branch check: commented out in the legacy file). */
class EdittransferbtController extends PageController
{
    public function index(Request $request)
    {
        DB::statement("SET time_zone = '+04:00'");

        $id = (int) $request->query('id');

        $roweditbanktransferbt = DB::table('tbl_bank_transfer')->where('id', $id)->first();
        abort_if($roweditbanktransferbt === null, 404);

        return view('pages.edittransferbt', compact('id', 'roweditbanktransferbt'));
    }

    public function store(Request $request)
    {
        DB::statement("SET time_zone = '+04:00'");

        $id = (int) $request->query('id');

        if (! $request->has('saveeditbanktransfer')) {
            return back();
        }

        $before = captureBankTransferState($id);

        DB::table('tbl_bank_transfer')->where('id', $id)->update([
            'date' => todbdate($request->input('date'), '1970-01-01'),
            'from_bank_account' => (int) $request->input('from_bank_account'),
            'amount' => (float) $request->input('amount', 0),
            'to_bank_account' => (int) $request->input('to_bank_account'),
            'exchangerate' => (float) $request->input('exchangerateeditbanktransfer', 0),
            'to_amount' => (float) $request->input('to_amount', 0),
            'memo' => (string) $request->input('memo'),
        ]);
        recordBankTransferAudit($id, 'Edited', $request->user()->userid ?? 0, $before);

        return redirect('/viewtransfersbt');
    }
}

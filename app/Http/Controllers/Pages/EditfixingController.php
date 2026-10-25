<?php

namespace App\Http\Controllers\Pages;

use App\Services\GoldLedger\GoldLedger;
use App\Support\GoldLedger\SourceType;
use App\Support\Legacy;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;

/** Port of editfixing.php — edit a metal fixing + saveeditfixmetal POST handler. */
class EditfixingController extends PageController
{
    public function index(Request $request)
    {
        DB::statement("SET time_zone = '+04:00'");

        $id = (int) $request->query('id');

        $roweditfixmetal = DB::table('tbl_fix_metal')->where('id', $id)->first();

        $branch = $roweditfixmetal->branch ?? null;

        validatepermission(Legacy::sessionBranch(), $branch);

        // editfixing.php referenced $rowfixmetalid->Auto_increment without ever querying it (empty value)
        $rowfixmetalid = null;

        return view('pages.editfixing', compact('id', 'roweditfixmetal', 'branch', 'rowfixmetalid') + ['pagebranch' => $branch]);
    }

    public function store(Request $request)
    {
        DB::statement("SET time_zone = '+04:00'");

        $id = (int) $request->query('id');

        $roweditfixmetal = DB::table('tbl_fix_metal')->where('id', $id)->first();
        $branch = $roweditfixmetal->branch ?? null;
        validatepermission(Legacy::sessionBranch(), $branch);

        if (! $request->has('saveeditfixmetal')) {
            return back();
        }

        $before = captureFixMetalState($id);

        // PORT-ERA ADDITION: the transaction, for the gold ledger hook (README "Gold ledger") — keep on re-port
        DB::transaction(function () use ($request, $id, $before) {
            DB::table('tbl_fix_metal')->where('id', $id)->update([
                'fixingrefnumber' => (string) $request->input('fixingrefnumber', ''),
                'type' => (int) $request->input('typefixmetal', 0),
                'metalozrate' => (float) $request->input('metalozrate', 0),
                'metalgrate' => (float) $request->input('metalgrate', 0),
                'metalexchangerate' => (float) $request->input('metalexchangerate', 0),
                'date' => todbdate($request->input('date')),
                'party' => (int) $request->input('party', 0),
                'currency' => (int) $request->input('currency', 0),
                'exchangerate' => (float) $request->input('exchangeratefixmetal', 0),
                'memo' => (string) $request->input('memo', ''),
                'pweight' => (float) $request->input('pweight', 0),
                'amount' => (float) $request->input('amount', 0),
                'branch' => (int) $request->input('fixmetalbranch', 0),
                'creator' => Legacy::userId(),
            ]);
            recordFixMetalAudit($id, 'Edited', Legacy::userId(), $before);

            // PORT-ERA ADDITION: gold ledger (README "Gold ledger") — keep on re-port
            // (a hedge fixing — invoice_id / bill_id set — is reposted through its invoice / bill)
            GoldLedger::sync(SourceType::FIXING, $id);
        });

        return redirect('/viewfixings');
    }
}

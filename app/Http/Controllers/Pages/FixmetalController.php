<?php

namespace App\Http\Controllers\Pages;

use App\Services\GoldLedger\GoldLedger;
use App\Support\GoldLedger\SourceType;
use App\Support\Legacy;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;

/** Port of fixmetal.php — "Fix Metal" entry form + savefixmetal POST handler. */
class FixmetalController extends PageController
{
    public function index(Request $request)
    {
        DB::statement("SET time_zone = '+04:00'");

        $branch = $this->branchFromRequest();

        $rowfixmetalid = DB::select("SHOW TABLE STATUS LIKE 'tbl_fix_metal'")[0] ?? null;

        return view('pages.fixmetal', compact('branch', 'rowfixmetalid') + ['pagebranch' => $branch]);
    }

    public function store(Request $request)
    {
        DB::statement("SET time_zone = '+04:00'");

        $branch = $this->branchFromRequest();

        if (! $request->has('savefixmetal')) {
            return back();
        }

        // PORT-ERA ADDITION: the transaction, for the gold ledger hook (README "Gold ledger") — keep on re-port
        DB::transaction(function () use ($request) {
            $id = DB::table('tbl_fix_metal')->insertGetId([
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
            recordFixMetalAudit($id, 'Added', Legacy::userId());

            // PORT-ERA ADDITION: gold ledger (README "Gold ledger") — keep on re-port
            GoldLedger::sync(SourceType::FIXING, (int) $id);
        });

        return redirect('/viewfixings');
    }
}

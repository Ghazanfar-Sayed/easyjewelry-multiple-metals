<?php

namespace App\Http\Controllers\Pages;

use App\Support\DocumentFixing;
use App\Support\HedgeVoucherMessage;
use App\Support\Legacy;
use App\Support\Metal;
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

        // a fixing raised by a bill / invoice / opening changes with that document only: its read-only page says so
        if (DocumentFixing::owner($roweditfixmetal) !== null) {
            return redirect('/viewfixing?id='.$id);
        }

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

        if (($owner = DocumentFixing::owner($roweditfixmetal)) !== null) {
            abort(403, DocumentFixing::lockMessage($owner));
        }

        $before = captureFixMetalState($id);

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
            // no select for a fixing raised from an invoice / a bill: its stored metal is kept
            'metal_type_id' => $request->has('metal') ? Metal::normalise($request->input('metal')) : Metal::normalise($roweditfixmetal->metal_type_id ?? null),
            'branch' => (int) $request->input('fixmetalbranch', 0),
            'creator' => Legacy::userId(),
        ]);
        recordFixMetalAudit($id, 'Edited', Legacy::userId(), $before);
        HedgeVoucherMessage::storeFromRequest('tbl_fix_metal', $id, $request); // the hedge voucher message only

        return redirect('/viewfixings');
    }
}

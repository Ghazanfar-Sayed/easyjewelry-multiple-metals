<?php

namespace App\Http\Controllers\Pages;

use App\Support\HedgeVoucherMessage;
use App\Support\Legacy;
use App\Support\Metal;
use App\Support\SaveAndNew;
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
            'metal_type_id' => Metal::normalise($request->input('metal')),
            'branch' => (int) $request->input('fixmetalbranch', 0),
            'creator' => Legacy::userId(),
        ]);
        recordFixMetalAudit($id, 'Added', Legacy::userId());
        HedgeVoucherMessage::storeFromRequest('tbl_fix_metal', $id, $request); // the hedge voucher message only

        // PORT-ERA ADDITION: Save & New opens the form again (same ?branch=), Save & Close goes to the list as before.
        return SaveAndNew::redirect($request, '/fixmetal?branch='.$branch, 'Fixing #'.$id.' saved', url('/viewfixing?id='.$id))
            ?? redirect('/viewfixings');
    }
}

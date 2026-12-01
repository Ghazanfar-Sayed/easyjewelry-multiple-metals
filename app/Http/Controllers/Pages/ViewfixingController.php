<?php

namespace App\Http\Controllers\Pages;

use App\Support\DocumentFixing;
use App\Support\Legacy;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;

/** Port of viewfixing.php — read-only view of a metal fixing. */
class ViewfixingController extends PageController
{
    public function index(Request $request)
    {
        $id = (int) $request->query('id');

        $roweditfixmetal = DB::table('tbl_fix_metal')->where('id', $id)->first();

        $branch = $roweditfixmetal->branch ?? null;

        validatepermission(Legacy::sessionBranch(), $branch);

        // viewfixing.php referenced $rowfixmetalid->Auto_increment without ever querying it (empty value)
        $rowfixmetalid = null;

        // a fixing raised by a bill / invoice / opening: why it has no Edit / Delete
        $fixingOwner = DocumentFixing::owner($roweditfixmetal);

        return view('pages.viewfixing', compact('id', 'roweditfixmetal', 'branch', 'rowfixmetalid', 'fixingOwner') + ['pagebranch' => $branch]);
    }
}

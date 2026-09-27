<?php

namespace App\Http\Controllers\Pages;

use App\Support\Legacy;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;

/** Port of createscheme.php — "Create Scheme" form (?branch=, POST savecreatescheme). */
class CreateschemeController extends PageController
{
    public function index(Request $request)
    {
        // legacy: $branch = $_GET['branch']; validatepermission($pdo,$sessionbranch,$branch);
        $branch = $request->query('branch');
        validatepermission(Legacy::sessionBranch(), $branch);

        // SHOW TABLE STATUS LIKE 'tbl_scheme' → next auto-increment id
        $rowschemeid = DB::select("SHOW TABLE STATUS LIKE 'tbl_scheme'")[0] ?? null;
        $nextschemeid = $rowschemeid->Auto_increment ?? '';

        return view('pages.createscheme', compact('branch', 'nextschemeid'));
    }

    public function store(Request $request)
    {
        $branch = $request->query('branch');
        validatepermission(Legacy::sessionBranch(), $branch);

        if ($request->has('savecreatescheme')) {
            DB::table('tbl_scheme')->insert([
                'date' => todbdate($request->input('date'), date('Y-m-d')),
                'name' => (string) $request->input('name', ''),
                'period' => (int) $request->input('period', 0),
                'amount' => (float) $request->input('amount', 0),
                'maxparticipants' => (int) $request->input('maxparticipants', 0),
                'startdate' => todbdate($request->input('startdate'), date('Y-m-d')),
                'creator' => Legacy::userId(),
                'branch' => (int) $request->input('createschemecbranch', 0),
            ]);

            return redirect('/viewschemes');
        }

        return back();
    }
}

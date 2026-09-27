<?php

namespace App\Http\Controllers\Pages;

use App\Support\Legacy;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;

/** Port of editorder.php — edit an existing order (date / party / details). */
class EditorderController extends PageController
{
    /** Legacy top-of-file: load the order, take its branch, validate permission. */
    private function loadOrder(Request $request): object
    {
        $id = (int) $request->query('id');

        $roweditorder = DB::table('tbl_order')->where('id', $id)->first();
        if (! $roweditorder) {
            abort(404);
        }

        validatepermission(Legacy::sessionBranch(), $roweditorder->branch);

        return $roweditorder;
    }

    public function index(Request $request)
    {
        $roweditorder = $this->loadOrder($request);
        $id = $roweditorder->id;
        $branchid = $roweditorder->branch;

        return view('pages.editorder', compact('id', 'branchid', 'roweditorder'));
    }

    public function store(Request $request)
    {
        $roweditorder = $this->loadOrder($request);

        if ($request->has('saveeditorder')) {
            DB::table('tbl_order')->where('id', $roweditorder->id)->update([
                'date' => todbdate($request->input('date')),
                'party' => $request->input('party'),
                'details' => (string) $request->input('details'),
            ]);

            return redirect('/vieworders');
        }

        return back();
    }
}

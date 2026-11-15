<?php

namespace App\Http\Controllers\Pages;

use App\Support\Legacy;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;

/** Port of viewbranches.php — "Branches" list. */
class ViewbranchesController extends PageController
{
    public function index(Request $request)
    {
        validatepermissionsettings(Legacy::branch());

        $rows = [];

        foreach (DB::table('tbl_branch')->get() as $rowbranch) {
            $disabled = '';
            $inuse = null;

            if (validatedeletebranch($rowbranch->id)) {
                $disabled = 'disabled';
                $inuse = branchusagetext($rowbranch->id);
            }

            $rows[] = [
                'branch' => $rowbranch,
                'disabled' => $disabled,
                'inuse' => $inuse,
            ];
        }

        return view('pages.viewbranches', compact('rows'));
    }
}

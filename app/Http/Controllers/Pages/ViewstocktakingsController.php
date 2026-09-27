<?php

namespace App\Http\Controllers\Pages;

use App\Support\Legacy;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;

/** Port of viewstocktakings.php — list of metal stocktakings visible to the session branch. */
class ViewstocktakingsController extends PageController
{
    public function index(Request $request)
    {
        $sessionbranch = Legacy::sessionBranch();
        $weight_accuracy = (int) cfg('weight_accuracy');

        $query = DB::table('tbl_metal_stocktaking');
        branch_scope($query, 'branch', $sessionbranch);

        $type = 1;

        $rows = [];
        foreach ($query->get() as $rowstocktaking) {
            $rows[] = [
                'stocktaking' => $rowstocktaking,
                'datesort' => strtotime((string) $rowstocktaking->date),
                'date' => date('d/M/Y', strtotime((string) $rowstocktaking->date)),
                'creator' => fetchusername($rowstocktaking->creator),
                'branchname' => fetchbranchname($rowstocktaking->branch),
            ];
        }

        $disabled = ''; // legacy referenced an undefined $disabled (always empty)

        return view('pages.viewstocktakings', compact('rows', 'type', 'weight_accuracy', 'disabled'));
    }
}

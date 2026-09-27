<?php

namespace App\Http\Controllers\Pages;

use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;

/** Port of viewchecksbylocation.php — location check log (?id=location). */
class ViewchecksbylocationController extends PageController
{
    public function index(Request $request)
    {
        $id = (int) $request->query('id', 0);

        $checks = DB::table('tbl_location_check')->where('location_id', $id)->get();

        $rows = [];
        foreach ($checks as $rowlastcheck) {
            $rows[] = [
                'check' => $rowlastcheck,
                'datesort' => strtotime((string) $rowlastcheck->date),
                'date' => date('d/M/Y H:i:s', strtotime((string) $rowlastcheck->date)),
                'creator' => fetchusername($rowlastcheck->creator),
            ];
        }

        $locationcode = fetchlocationcode($id);
        $disabled = ''; // legacy referenced an undefined $disabled (always empty)

        return view('pages.viewchecksbylocation', compact('rows', 'id', 'locationcode', 'disabled'));
    }
}

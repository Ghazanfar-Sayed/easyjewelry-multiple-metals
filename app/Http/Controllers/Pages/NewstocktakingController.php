<?php

namespace App\Http\Controllers\Pages;

use App\Support\Legacy;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;

/** Port of newstocktaking.php — new metal stocktaking (?branch=N&location=L). */
class NewstocktakingController extends PageController
{
    public function index(Request $request)
    {
        $sessionbranch = Legacy::sessionBranch();
        $weight_accuracy = (int) cfg('weight_accuracy');

        $branch = $request->query('branch');

        validatepermission($sessionbranch, $branch);

        $rowstocktakingid = DB::selectOne("SHOW TABLE STATUS LIKE 'tbl_metal_stocktaking'");
        $autoincrement = $rowstocktakingid->Auto_increment ?? '';

        $location = $request->query('location');
        if ($location == 0) {
            $locationsql = 'location';
        } else {
            $locationsql = (int) $location;
        }

        $query = DB::table('tbl_item_barcode')
            ->where('available', 0)
            ->where('branch', (int) $branch);
        branch_scope($query, 'location', $locationsql);

        $totalqty = 0;
        $totalgweight = 0;
        $totalpweight = 0;

        $availableitems = [];
        foreach ($query->get() as $rowavailableitems) {
            $totalqty = $totalqty + 1;
            $totalgweight = $totalgweight + $rowavailableitems->gweight;
            $totalpweight = $totalpweight + $rowavailableitems->pweight;

            $availableitems[] = [
                'row' => $rowavailableitems,
                'locationcode' => (int) $rowavailableitems->location != 0 ? fetchlocationcode($rowavailableitems->location) : null,
            ];
        }

        $branchname = fetchbranchname($branch);
        $jsbranch = ($branch != null) ? (int) $branch : 0;
        $jslocation = ($location != null) ? (int) $location : 0;

        return view('pages.newstocktaking', compact(
            'branch', 'branchname', 'autoincrement', 'availableitems',
            'totalqty', 'totalgweight', 'totalpweight', 'weight_accuracy', 'jsbranch', 'jslocation'
        ));
    }

    public function store(Request $request)
    {
        $sessionbranch = Legacy::sessionBranch();

        $branch = $request->query('branch');

        validatepermission($sessionbranch, $branch);

        if ($request->has('savenewstocktaking')) {
            $idavailable = '';
            $idmissing = '';

            $missing = (array) $request->input('idmissing', []);
            for ($i = 0; $i < count($missing); $i++) {
                $idmissing .= $missing[$i].',';
            }

            $available = (array) $request->input('idavailable', []);
            for ($i = 0; $i < count($available); $i++) {
                $idavailable .= $available[$i].',';
            }

            DB::table('tbl_metal_stocktaking')->insert([
                'date' => todbdate($request->input('date'), date('Y-m-d')),
                'availableitems' => $idavailable,
                'missingitems' => $idmissing,
                'totalavailablequantity' => (float) $request->input('totalquantityshowavailable', 0),
                'totalavailablegweight' => (float) $request->input('totalgweightshowavailable', 0),
                'totalavailablepweight' => (float) $request->input('totalpweightshowavailable', 0),
                'totalmissingquantity' => (float) $request->input('totalquantityshowmissing', 0),
                'totalmissinggweight' => (float) $request->input('totalgweightshowmissing', 0),
                'totalmissingpweight' => (float) $request->input('totalpweightshowmissing', 0),
                'creator' => Legacy::userId(),
                'branch' => (int) $branch,
            ]);

            return redirect('/viewstocktakings');
        }

        return back();
    }
}

<?php

namespace App\Http\Controllers\Pages;

use App\Support\Legacy;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;

/** Port of editstocktaking.php — edit a metal stocktaking (?id=). */
class EditstocktakingController extends PageController
{
    /** Build the available / missing item lists from the stored comma separated id strings. */
    private function itemsFromIds(?string $ids, int $weight_accuracy): array
    {
        $array = explode(',', (string) $ids);
        $items = [];

        for ($i = 0; $i < count($array) - 1; $i++) {
            $row = DB::table('tbl_item_barcode')->where('id', (int) $array[$i])->first();

            $items[] = [
                'row' => $row,
                'barcodeint' => (int) ($row->barcode ?? 0),
                'gweightformatted' => number_format((float) ($row->gweight ?? 0), $weight_accuracy),
                'locationcode' => (int) ($row->location ?? 0) != 0 ? fetchlocationcode($row->location) : null,
            ];
        }

        return $items;
    }

    public function index(Request $request)
    {
        $sessionbranch = Legacy::sessionBranch();
        $weight_accuracy = (int) cfg('weight_accuracy');

        $id = (int) $request->query('id', 0);

        $roweditstocktaking = DB::table('tbl_metal_stocktaking')->where('id', $id)->first();

        $branch = $roweditstocktaking->branch ?? null;

        validatepermission($sessionbranch, $branch);

        $availableitems = $this->itemsFromIds($roweditstocktaking->availableitems ?? '', $weight_accuracy);
        $missingitems = $this->itemsFromIds($roweditstocktaking->missingitems ?? '', $weight_accuracy);

        $branchname = fetchbranchname($branch);

        // legacy referenced undefined $rowstocktakingid / $totalqty / $totalgweight / $totalpweight
        $autoincrement = '';
        $totalqty = '';
        $totalgweight = number_format(0, $weight_accuracy);
        $totalpweight = number_format(0, $weight_accuracy);

        $stocktakingdate = date('d/m/Y', strtotime((string) ($roweditstocktaking->date ?? '')));

        return view('pages.editstocktaking', compact(
            'id', 'roweditstocktaking', 'branch', 'branchname', 'availableitems', 'missingitems',
            'autoincrement', 'totalqty', 'totalgweight', 'totalpweight', 'weight_accuracy', 'stocktakingdate'
        ));
    }

    public function store(Request $request)
    {
        $sessionbranch = Legacy::sessionBranch();

        $id = (int) $request->query('id', 0);

        $roweditstocktaking = DB::table('tbl_metal_stocktaking')->where('id', $id)->first();

        $branch = $roweditstocktaking->branch ?? null;

        validatepermission($sessionbranch, $branch);

        if ($request->has('saveeditstocktaking')) {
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

            DB::table('tbl_metal_stocktaking')->where('id', $id)->update([
                'date' => todbdate($request->input('date'), date('Y-m-d')),
                'availableitems' => $idavailable,
                'missingitems' => $idmissing,
                'totalavailablequantity' => (float) $request->input('totalquantityshowavailable', 0),
                'totalavailablegweight' => (float) $request->input('totalgweightshowavailable', 0),
                'totalavailablepweight' => (float) $request->input('totalpweightshowavailable', 0),
                'totalmissingquantity' => (float) $request->input('totalquantityshowmissing', 0),
                'totalmissinggweight' => (float) $request->input('totalgweightshowmissing', 0),
                'totalmissingpweight' => (float) $request->input('totalpweightshowmissing', 0),
            ]);

            return redirect('/viewstocktakings');
        }

        return back();
    }
}

<?php

namespace App\Http\Controllers\Pages;

use App\Support\Legacy;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;

/** Port of viewstocktaking.php — read-only view of a metal stocktaking (?id=). */
class ViewstocktakingController extends PageController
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

        return view('pages.viewstocktaking', compact(
            'id', 'roweditstocktaking', 'branch', 'branchname', 'availableitems', 'missingitems',
            'autoincrement', 'totalqty', 'totalgweight', 'totalpweight', 'weight_accuracy', 'stocktakingdate'
        ));
    }
}

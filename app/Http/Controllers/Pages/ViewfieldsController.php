<?php

namespace App\Http\Controllers\Pages;

use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;

/** Port of viewfields.php — list of tbl_field rows grouped by category. */
class ViewfieldsController extends PageController
{
    public function index(Request $request)
    {
        $rows = [];

        // Legacy only assigned $category inside the if/elseif chain, so a row with an
        // unmapped category showed the previous row's label. Kept as-is.
        $category = null;

        foreach (DB::table('tbl_field')->get() as $rowfield) {

            if ($rowfield->category == 1) {
                $category = 'Set';
            } elseif ($rowfield->category == 2) {
                $category = 'Necklace';
            } elseif ($rowfield->category == 4) {
                $category = 'Bangle';
            } elseif ($rowfield->category == 5) {
                $category = 'Pendant';
            } elseif ($rowfield->category == 6) {
                $category = 'Earring';
            } elseif ($rowfield->category == 7) {
                $category = 'Chain';
            } elseif ($rowfield->category == 8) {
                $category = 'Ring';
            } elseif ($rowfield->category == 9) {
                $category = 'Bracelet';
            }

            $disabled = '';
            if (DB::table('tbl_field_inputs')->where('field_id', $rowfield->id)->limit(1)->exists()) {
                $disabled = 'disabled';
            }

            $rows[] = [
                'id' => $rowfield->id,
                'category' => $category,
                'name' => $rowfield->name,
                'disabled' => $disabled,
            ];
        }

        return view('pages.viewfields', compact('rows'));
    }
}

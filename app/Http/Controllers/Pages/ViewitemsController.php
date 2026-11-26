<?php

namespace App\Http\Controllers\Pages;

use App\Support\Legacy;
use App\Support\Metal;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;

/**
 * Port of viewitems.php — "Metal Items" list with per-branch totals.
 *
 * Added with the metal types: a Metal filter (?metal=<metal type id>, like the panel's Metal Type
 * filter; every metal by default) and the footer totals per metal — one line per metal shown, as
 * grams of different metals are never added.
 */
class ViewitemsController extends PageController
{
    public function index(Request $request)
    {
        $sessionbranch = Legacy::sessionBranch();
        $weight_accuracy = (int) cfg('weight_accuracy');

        $rows = [];
        $tquantity = 0;
        $tgweight = 0;
        $tpweight = 0;
        $categories = DB::table('tbl_item_category')->pluck('name', 'id');
        $vatCodes = DB::table('tbl_vat_code')->pluck('code', 'id');

        // ?metal=<id>: one metal's items (an unknown id = every metal)
        $metals = Metal::options();
        $metal = $request->query('metal');
        $metal = is_numeric($metal) && isset($metals[(int) $metal]) ? (int) $metal : null;
        // metal id => [label, quantity, gweight, pweight], Gold first (Metal::options() order)
        $metaltotals = [];

        foreach (Metal::whereMetal(DB::table('tbl_item'), $metal)->get() as $rowitem) {
            $taxable = (int) $rowitem->taxable === 2 ? 'Non-Taxable' : 'Taxable';
            $disabled = '';
            $viewtd = '<td></td>';
            $quantity = $gweight = $pweight = 0;
            $barcodeable = '';

            if ((int) $rowitem->barcodeable === 1) {
                $barcodeable = 'Barcodeable';

                if (DB::table('tbl_item_barcode')->where('item_id', $rowitem->id)->count() > 0) {
                    $disabled = 'disabled';
                }

                $sub = branch_scope(DB::table('tbl_item_barcode'), 'branch', $sessionbranch)
                    ->where('available', 0)
                    ->where('item_id', $rowitem->id)
                    ->selectRaw('sum(pweight) as tpweight, sum(gweight) as tgweight, count(id) as tquantity')
                    ->first();

                $quantity = (float) ($sub->tquantity ?? 0);
                $gweight = (float) ($sub->tgweight ?? 0);
                $pweight = (float) ($sub->tpweight ?? 0);

                $viewtd = '<td align="center"><a type="button" class="btn btn-primary" href="'.url('/viewbarcodes?id='.$rowitem->id).'"><i class="fas fa-eye"></i></a></td>';
            } elseif ((int) $rowitem->barcodeable === 2) {
                $barcodeable = 'Non-Barcodeable';

                [$quantity, $gweight, $pweight, $disabled] = fetchavailabilitynonbarcodes($rowitem->id, $sessionbranch);

                $viewtd = '<td align="center"><a type="button" class="btn btn-primary" href="'.url('/viewnonbarcodes?id='.$rowitem->id).'"><i class="fas fa-eye"></i></a></td>';
            }

            $rows[] = [
                'item' => $rowitem,
                'category' => $categories[$rowitem->category_id] ?? '',
                'vatcode' => $vatCodes[$rowitem->vat_code_id] ?? '',
                'taxable' => $taxable,
                'barcodeable' => $barcodeable,
                'quantity' => $quantity,
                'gweight' => $gweight,
                'pweight' => $pweight,
                'disabled' => $disabled,
                'viewtd' => $viewtd,
                'status' => checkbarcodingstatusbyitemid($rowitem->id),
            ];

            $tquantity += $quantity;
            $tgweight += $gweight;
            $tpweight += $pweight;

            $itemmetal = Metal::normalise($rowitem->metal_type_id, $metals);
            $metaltotals[$itemmetal] ??= ['label' => $metals[$itemmetal], 'quantity' => 0, 'gweight' => 0, 'pweight' => 0];
            $metaltotals[$itemmetal]['quantity'] += $quantity;
            $metaltotals[$itemmetal]['gweight'] += $gweight;
            $metaltotals[$itemmetal]['pweight'] += $pweight;
        }

        $metaltotals = array_replace(array_intersect_key(array_fill_keys(array_keys($metals), null), $metaltotals), $metaltotals);

        return view('pages.viewitems', compact('rows', 'tquantity', 'tgweight', 'tpweight', 'weight_accuracy', 'metals', 'metal', 'metaltotals'));
    }
}

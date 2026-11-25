<?php

namespace App\Http\Controllers\Pages;

use App\Support\Legacy;
use App\Support\Metal;
use App\Support\MetalDocumentSplit;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;

/**
 * Port of dashboardloan.php — "Loan Dashboard".
 *
 * Added with the metal types, for a branch that trades more than one metal: the collateral items get
 * a Metal column and a subtotal per metal instead of the one total (grams of different metals are
 * never added).
 */
class DashboardloanController extends PageController
{
    public function index(Request $request)
    {
        $loans = [];
        $tamount = 0;
        $tamountbalance = 0;

        foreach (DB::table('tbl_loan')->where('status', 0)->get() as $rowloan) {
            $tpayment = (float) DB::table('tbl_loan_repayment')->where('loan_id', $rowloan->id)->sum('amount');

            $loans[] = [
                'loan' => $rowloan,
                'tpayment' => $tpayment,
                'duedate' => strtotime('+'.(int) $rowloan->duration.' months', strtotime($rowloan->date)),
                'interest' => (float) $rowloan->amount * (((float) $rowloan->mir / 100) * (float) $rowloan->duration),
            ];

            $tamount = $tamount + (float) $rowloan->amount;
            $tamountbalance = $tamountbalance + ((float) $rowloan->amount - $tpayment);
        }

        $items = [];
        $showmetals = MetalDocumentSplit::shown(Legacy::sessionBranch());
        $allmetals = Metal::options();
        // metal id => quantity, gweight, pweight (Metal::all() order)
        $metaltotals = [];
        $tquantity = 0;
        $tgweight = 0;
        $tpweight = 0;

        foreach (DB::table('tbl_item')->where('barcodeable', 2)->get() as $rowitem) {
            $rowsubdetails = DB::table('tbl_loan')
                ->where('status', 0)
                ->where('item_id', $rowitem->id)
                ->selectRaw('sum(pweight) as tpweight, sum(gweight) as tgweight, count(id) as tquantity')
                ->first();

            $quantity = (float) ($rowsubdetails->tquantity ?? 0);
            $gweight = (float) ($rowsubdetails->tgweight ?? 0);
            $pweight = (float) ($rowsubdetails->tpweight ?? 0);

            if ($pweight == 0) {
                continue;
            }

            $itemmetal = Metal::normalise($rowitem->metal_type_id ?? null, $allmetals);
            $metaltotals[$itemmetal] ??= ['quantity' => 0, 'gweight' => 0, 'pweight' => 0];
            $metaltotals[$itemmetal]['quantity'] += $quantity;
            $metaltotals[$itemmetal]['gweight'] += $gweight;
            $metaltotals[$itemmetal]['pweight'] += $pweight;

            $items[] = [
                'item' => $rowitem,
                'metal' => Metal::label($itemmetal, $allmetals),
                'quantity' => $quantity,
                'gweight' => $gweight,
                'pweight' => $pweight,
            ];

            $tquantity = $tquantity + $quantity;
            $tgweight = $tgweight + $gweight;
            $tpweight = $tpweight + $pweight;
        }

        $metaltotals = array_replace(array_intersect_key(array_fill_keys(array_keys(Metal::all()), null), $metaltotals), $metaltotals);

        $currencyabb = fetchcurrencyabb(1);

        return view('pages.dashboardloan', compact('loans', 'tamount', 'tamountbalance', 'items', 'tquantity', 'tgweight', 'tpweight', 'currencyabb', 'showmetals', 'metaltotals'));
    }
}

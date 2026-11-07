<?php

namespace App\Http\Controllers\Pages;

use App\Models\Account;
use App\Models\PartyType;
use App\Support\BalanceCache;
use App\Support\Legacy;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;

/** Port of balancesheet.php — Capital (Partners & Equities) / Sales / Inventory metal balance sheet. */
class BalancesheetController extends PageController
{
    public function index(Request $request)
    {
        $sessionbranch = Legacy::sessionBranch();
        $weight_accuracy = (int) cfg('weight_accuracy');
        $amount_accuracy = (int) cfg('amount_accuracy');

        $gettodate = $request->query('todate');

        // every party / account balance of this page in a few grouped queries
        BalanceCache::warmParties($gettodate);

        // ---------------- Partners & Equities ----------------
        $partyrows = [];
        $totalmetalbalance = 0;
        $totalcurrencybalance = 0;

        $parties = branch_scope(DB::table('tbl_party'), 'branch', $sessionbranch)->whereIn('type', PartyType::partnerIds())->get();

        foreach ($parties as $rowparty) {
            $metalbalance = Account::capital((float) fetchpartbal($rowparty->id, $gettodate)[1]);
            $currencybalance = Account::capital((float) fetchpartbal($rowparty->id, $gettodate)[2]);

            $totalmetalbalance = $totalmetalbalance + $metalbalance;
            $totalcurrencybalance = $totalcurrencybalance + ($currencybalance * (float) number_format((float) fetchcurrencyexchangerate($rowparty->currency), $amount_accuracy));

            $partyrows[] = [
                'party' => $rowparty,
                'metalbalance' => $metalbalance,
                'currencybalance' => $currencybalance,
            ];
        }

        // ---------------- Sales ----------------
        $totalqty = 0;
        $totalpweight = 0;
        $totalgweight = 0;
        $totalamount = 0;

        if ($sessionbranch == 'branch') {
            $sessionbranch1 = 't1.branch';
        } else {
            $sessionbranch1 = (int) $sessionbranch;
        }

        foreach (DB::table('tbl_item')->get() as $rowitem) {
            $qty = 0;
            $gweight = 0;
            $pweight = 0;

            $rowsales = DB::selectOne(
                'select sum(t2.total * t1.exchangerate) as stotal, sum(t2.quantity) as sqty, sum(t2.pweight) as spweight, sum(t2.gweight) as sgweight from tbl_invoice_details t2 INNER JOIN tbl_invoice t1 where  t1.id = t2.invoice_id AND item_id=? AND t1.branch='.$sessionbranch1,
                [$rowitem->id]
            );

            $qty = (float) $rowsales->sqty;
            $pweight = (float) $rowsales->spweight;
            $gweight = (float) $rowsales->sgweight;

            $totalqty = $totalqty + $qty;
            $totalpweight = $totalpweight + $pweight;
            $totalgweight = $totalgweight + $gweight;

            $totalamount = $totalamount + (float) $rowsales->stotal;
        }

        // ---------------- Inventory ----------------
        $tquantity = 0;
        $tgweight = 0;
        $tpweight = 0;

        if ($sessionbranch == 'branch') {
            $sessionbranch1 = 'branch';
        } else {
            $sessionbranch1 = $sessionbranch;
        }

        // Legacy left $quantity/$gweight/$pweight from the previous item when barcodeable was
        // neither 1 nor 2; the values are therefore only reset when they are recomputed.
        $quantity = 0;
        $gweight = 0;
        $pweight = 0;

        foreach (DB::table('tbl_item')->get() as $rowitem) {
            if ($rowitem->barcodeable == 1) {
                $rowsubdetails = branch_scope(DB::table('tbl_item_barcode'), 'branch', $sessionbranch1)
                    ->where('available', 0)
                    ->where('item_id', $rowitem->id)
                    ->selectRaw('sum(pweight) as tpweight, sum(gweight) as tgweight, count(id) as tquantity')
                    ->first();

                $quantity = (float) ($rowsubdetails->tquantity ?? 0);
                $gweight = (float) ($rowsubdetails->tgweight ?? 0);
                $pweight = (float) ($rowsubdetails->tpweight ?? 0);
            } elseif ($rowitem->barcodeable == 2) {
                [$quantity, $gweight, $pweight, $disabled] = fetchavailabilitynonbarcodes($rowitem->id, $sessionbranch);
            }

            $tquantity = $tquantity + $quantity;
            $tgweight = $tgweight + $gweight;
            $tpweight = $tpweight + $pweight;
        }

        return view('pages.balancesheet', compact(
            'weight_accuracy', 'amount_accuracy',
            'partyrows', 'totalmetalbalance', 'totalcurrencybalance',
            'totalpweight', 'tpweight'
        ));
    }
}

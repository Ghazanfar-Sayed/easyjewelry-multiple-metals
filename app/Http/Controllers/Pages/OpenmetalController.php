<?php

namespace App\Http\Controllers\Pages;

use App\Support\HedgeVoucherMessage;
use App\Models\Party;
use App\Support\Legacy;
use App\Support\Metal;
use App\Support\MetalDocumentSplit;
use App\Support\OpeningPricing;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;

/**
 * Port of openmetal.php — "Open Metal" entry form + saveopenmetal POST handler.
 *
 * Added with the metal types: the item picker offers the items of the branch's metals only
 * (fetchselectitems()) and the save refuses any other item (App\Support\Metal, as bills and
 * invoices do); for a branch that trades more than one metal the form also totals each metal.
 *
 * Added with Fix / Unfix (App\Support\OpeningPricing): Enter Bill's Type / Hedge selects and Rate (Ounce)
 * (Gold priced at it, never at the Karat Rates). The server prices the lines again from what was posted (sync()).
 */
class OpenmetalController extends PageController
{
    public function index(Request $request)
    {
        $branch = $this->branchFromRequest();

        $rowopeningid = DB::select("SHOW TABLE STATUS LIKE 'tbl_opening'")[0] ?? null;

        $entersubdetailstype = 4;
        $id = null; // modalentersubdetails reads $id; openmetal.php never defined it

        $shareholders = Party::shareholderOptions($branch);
        $defaultshareholder = Party::defaultShareholder($branch);

        // the totals per metal under the item table (a branch that trades more than one metal)
        $showmetals = MetalDocumentSplit::shown($branch);
        $metalnames = Metal::options($branch);
        $itemmetals = $showmetals
            ? Metal::whereTraded(DB::table('tbl_item'), $branch)->pluck('metal_type_id', 'id')->map(fn ($metal) => Metal::normalise($metal))->all()
            : [];

        return view('pages.openmetal', compact('branch', 'rowopeningid', 'entersubdetailstype', 'id', 'shareholders', 'defaultshareholder', 'showmetals', 'metalnames', 'itemmetals') + ['pagebranch' => $branch]);
    }

    public function store(Request $request)
    {
        $branch = $this->branchFromRequest();

        if (! $request->has('saveopenmetal')) {
            return back();
        }

        $item_id = (array) $request->input('item_id', []);
        $productdesc = (array) $request->input('productdesc', []);
        $productpurity = (array) $request->input('productpurity', []);
        $productqty = (array) $request->input('productqty', []);
        $productgweight = (array) $request->input('productgweight', []);
        $productpweight = (array) $request->input('productpweight', []);
        $productunitmaking = (array) $request->input('productunitmaking', []);
        $producttotalmaking = (array) $request->input('producttotalmaking', []);
        $productbarcodeable = (array) $request->input('productbarcodeable', []);

        $dproductid = (array) $request->input('dproductid', []);
        $countrowtypes = (array) $request->input('countrowtypes', []);
        $dgweight = (array) $request->input('dgweight', []);
        $dgweighttag = (array) $request->input('dgweighttag', []);
        $dremarks = (array) $request->input('dremarks', []);
        $dlocation = (array) $request->input('dlocation', []);

        $openmetalbranch = (int) $request->input('openmetalbranch');
        $userid = Legacy::userId();

        // the shareholder the stock came from: credited with it (fetchpartbals())
        $from_party = (int) $request->input('from_party');
        if (! Party::isShareholderOf($from_party, $openmetalbranch)) {
            return swal_redirect('Please try again !', 'Please choose the shareholder this metal came from.');
        }

        // App\Support\Metal: a branch only takes the items of the metals it trades
        if (($untraded = Metal::untradedItems($openmetalbranch, $item_id)) !== []) {
            return swal_redirect('Please try again !', Metal::untradedMessage($openmetalbranch, $untraded));
        }

        // Fix / Hedge: priced at a Rate (Ounce), as Enter Bill requires one
        if (($pricing = OpeningPricing::error($request->all())) !== null) {
            return swal_redirect('Please try again !', $pricing);
        }
        $pricingcolumns = OpeningPricing::headerColumns($request->all(), $from_party);

        $opening_id = 0;

        DB::transaction(function () use (
            $request, $item_id, $productdesc, $productpurity, $productqty, $productgweight, $productpweight,
            $productunitmaking, $producttotalmaking, $productbarcodeable, $dproductid, $countrowtypes,
            $dgweight, $dgweighttag, $dremarks, $dlocation, $openmetalbranch, $userid, $from_party, $pricingcolumns, &$opening_id
        ) {
            $opening_id = DB::table('tbl_opening')->insertGetId([
                'date' => todbdate($request->input('date')),
                'from_party' => $from_party,
                'totalquantity' => (float) $request->input('totalquantityshow', 0),
                'totalgweight' => (float) $request->input('totalgweightshow', 0),
                'totalpweight' => (float) $request->input('totalpweightshow', 0),
                'subtotalmaking' => array_sum($producttotalmaking),
                'totalmaking' => array_sum($producttotalmaking),
                'creator' => $userid,
                'branch' => $openmetalbranch,
            ] + $pricingcolumns);

            for ($i = 0; $i < count($item_id); $i++) {
                $opening_id_details = DB::table('tbl_opening_details')->insertGetId([
                    'opening_id' => $opening_id,
                    'item_id' => (int) $item_id[$i],
                    'description' => (string) ($productdesc[$i] ?? ''),
                    'purity' => (float) ($productpurity[$i] ?? 0),
                    'quantity' => (float) ($productqty[$i] ?? 0),
                    'gweight' => (float) ($productgweight[$i] ?? 0),
                    'pweight' => (float) ($productpweight[$i] ?? 0),
                    'unitmaking' => (float) ($productunitmaking[$i] ?? 0),
                    'totalmaking' => (float) ($producttotalmaking[$i] ?? 0),
                    'branch' => $openmetalbranch,
                ]);

                if (($productbarcodeable[$i] ?? null) == 1) {
                    foreach (array_keys($dproductid, $item_id[$i]) as $x) {
                        if ($i != ($countrowtypes[$x] ?? null)) {
                            continue;
                        }

                        $in_type = 4;
                        $pweight = (float) ($dgweight[$x] ?? 0) * (float) ($productpurity[$i] ?? 0);

                        $barcodeid = DB::table('tbl_item_barcode')->insertGetId([
                            'in_type' => $in_type,
                            'in_ref_id' => $opening_id,
                            'in_ref_details_id' => $opening_id_details,
                            'item_id' => (int) $item_id[$i],
                            'description' => (string) ($productdesc[$i] ?? ''),
                            'purity' => (float) ($productpurity[$i] ?? 0),
                            'gweight' => (float) ($dgweight[$x] ?? 0),
                            'gweighttag' => (float) ($dgweighttag[$x] ?? 0),
                            'remarks' => (string) ($dremarks[$x] ?? ''),
                            'location' => (int) ($dlocation[$x] ?? 0),
                            'pweight' => $pweight,
                            'unitmaking' => (float) ($productunitmaking[$i] ?? 0),
                            'branch' => $openmetalbranch,
                        ]);

                        $barcode = generatebarcode($barcodeid);

                        DB::table('tbl_item_barcode')->where('id', $barcodeid)->update(['barcode' => $barcode]);
                    }
                } elseif (($productbarcodeable[$i] ?? null) == 2) {
                    $exists = DB::table('tbl_item_nonbarcode')
                        ->where('item_id', (int) $item_id[$i])
                        ->where('branch', $openmetalbranch)
                        ->count();

                    if ($exists == 1) {
                        nonbarcode_blend_rate((int) $item_id[$i], $openmetalbranch, (float) ($productgweight[$i] ?? 0), (float) ($productunitmaking[$i] ?? 0));

                        DB::table('tbl_item_nonbarcode')
                            ->where('item_id', (int) $item_id[$i])
                            ->where('branch', $openmetalbranch)
                            ->update([
                                'rem_qty' => DB::raw('rem_qty + '.(float) ($productqty[$i] ?? 0)),
                                'rem_gweight' => DB::raw('rem_gweight + '.(float) ($productgweight[$i] ?? 0)),
                                'rem_pweight' => DB::raw('rem_pweight + '.(float) ($productpweight[$i] ?? 0)),
                            ]);
                    } else {
                        DB::table('tbl_item_nonbarcode')->insert([
                            'item_id' => (int) $item_id[$i],
                            'rem_qty' => (float) ($productqty[$i] ?? 0),
                            'rem_gweight' => (float) ($productgweight[$i] ?? 0),
                            'rem_pweight' => (float) ($productpweight[$i] ?? 0),
                            'unitmaking' => (float) ($productunitmaking[$i] ?? 0),
                            'branch' => $openmetalbranch,
                        ]);
                    }
                }
            }

            // the metal value of a Fix / hedged opening and its hedge fixings
            OpeningPricing::sync((int) $opening_id);

            recordOpeningAudit($opening_id, 'Added', $userid);
        });

        HedgeVoucherMessage::storeFromRequest('tbl_opening', $opening_id, $request); // the hedge voucher message only

        if (count($dproductid) > 0) {
            $type = 4;

            return redirect('/barcodeitemsshow?type='.$type.'&id='.$opening_id);
        }

        return redirect('/viewopeningsm');
    }
}

<?php

namespace App\Http\Controllers\Pages;

use App\Services\GoldLedger\GoldLedger;
use App\Support\GoldLedger\SourceType;
use App\Support\Legacy;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;

/** Port of openmetal.php — "Open Metal" entry form + saveopenmetal POST handler. */
class OpenmetalController extends PageController
{
    public function index(Request $request)
    {
        $branch = $this->branchFromRequest();

        $rowopeningid = DB::select("SHOW TABLE STATUS LIKE 'tbl_opening'")[0] ?? null;

        $entersubdetailstype = 4;
        $id = null; // modalentersubdetails reads $id; openmetal.php never defined it

        return view('pages.openmetal', compact('branch', 'rowopeningid', 'entersubdetailstype', 'id') + ['pagebranch' => $branch]);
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

        // PORT-ERA ADDITION: gold ledger opening cost — keep on re-port. Blank = NULL = the gold
        // rate on the books for the opening date.
        $costperpuregram = trim(str_replace(',', '', (string) $request->input('costperpuregram')));

        $opening_id = 0;

        DB::transaction(function () use (
            $request, $item_id, $productdesc, $productpurity, $productqty, $productgweight, $productpweight,
            $productunitmaking, $producttotalmaking, $productbarcodeable, $dproductid, $countrowtypes,
            $dgweight, $dgweighttag, $dremarks, $dlocation, $openmetalbranch, $userid, $costperpuregram, &$opening_id
        ) {
            $opening_id = DB::table('tbl_opening')->insertGetId([
                'date' => todbdate($request->input('date')),
                'totalquantity' => (float) $request->input('totalquantityshow', 0),
                'totalgweight' => (float) $request->input('totalgweightshow', 0),
                'totalpweight' => (float) $request->input('totalpweightshow', 0),
                'subtotalmaking' => array_sum($producttotalmaking),
                'totalmaking' => array_sum($producttotalmaking),
                'cost_per_pure_gram' => $costperpuregram === '' ? null : (float) $costperpuregram, // PORT-ERA ADDITION: gold ledger opening cost — keep on re-port
                'creator' => $userid,
                'branch' => $openmetalbranch,
            ]);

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

            recordOpeningAudit($opening_id, 'Added', $userid);

            GoldLedger::sync(SourceType::OPENING, (int) $opening_id); // PORT-ERA ADDITION: gold ledger — keep on re-port
        });

        if (count($dproductid) > 0) {
            $type = 4;

            return redirect('/barcodeitemsshow?type='.$type.'&id='.$opening_id);
        }

        return redirect('/viewopeningsm');
    }
}

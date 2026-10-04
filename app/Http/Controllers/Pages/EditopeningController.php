<?php

namespace App\Http\Controllers\Pages;

use App\Support\Legacy;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;

/** Port of editopening.php — edit a metal opening + saveeditopenning POST handler. */
class EditopeningController extends PageController
{
    public function index(Request $request)
    {
        $id = (int) $request->query('id');

        $roweditopening = DB::table('tbl_opening')->where('id', $id)->first();

        $branch = $roweditopening->branch ?? null;

        validatepermission(Legacy::sessionBranch(), $branch);

        $entersubdetailstype = 44;

        $details = [];
        foreach (DB::table('tbl_opening_details')->where('opening_id', $id)->get() as $roweditopeningdetails) {
            $rowitembarcodeable = DB::table('tbl_item')->where('id', $roweditopeningdetails->item_id)->first();

            $details[] = [
                'row' => $roweditopeningdetails,
                'barcodeable' => (int) ($rowitembarcodeable->barcodeable ?? 0),
            ];
        }

        return view('pages.editopening', compact('id', 'roweditopening', 'branch', 'entersubdetailstype', 'details') + ['pagebranch' => $branch]);
    }

    public function store(Request $request)
    {
        $id = (int) $request->query('id');

        $roweditopening = DB::table('tbl_opening')->where('id', $id)->first();
        $branch = $roweditopening->branch ?? null;
        validatepermission(Legacy::sessionBranch(), $branch);

        if (! $request->has('saveeditopenning')) {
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

        $editopenningbranch = (int) $request->input('editopenningbranch');

        $opening_id = $id;

        DB::transaction(function () use (
            $request, $id, $opening_id, $item_id, $productdesc, $productpurity, $productqty, $productgweight,
            $productpweight, $productunitmaking, $producttotalmaking, $productbarcodeable, $dproductid,
            $countrowtypes, $dgweight, $dgweighttag, $dremarks, $dlocation, $editopenningbranch
        ) {
            $before = captureOpeningState($id);

            // Roll back the stock effects of the existing detail rows
            foreach (DB::table('tbl_opening_details')->where('opening_id', $id)->get() as $rowopeningdetail) {
                $rowitemtype = DB::table('tbl_item')->where('id', $rowopeningdetail->item_id)->first();

                if (($rowitemtype->barcodeable ?? null) == 1) {
                    DB::table('tbl_item_barcode')
                        ->where('in_type', 4)
                        ->where('in_ref_details_id', $rowopeningdetail->id)
                        ->delete();
                } elseif (($rowitemtype->barcodeable ?? null) == 2) {
                    DB::table('tbl_item_nonbarcode')
                        ->where('item_id', $rowopeningdetail->item_id)
                        ->where('branch', $rowopeningdetail->branch)
                        ->update([
                            'rem_qty' => DB::raw('rem_qty - '.(float) $rowopeningdetail->quantity),
                            'rem_gweight' => DB::raw('rem_gweight - '.(float) $rowopeningdetail->gweight),
                            'rem_pweight' => DB::raw('rem_pweight - '.(float) $rowopeningdetail->pweight),
                        ]);
                }
            }

            DB::table('tbl_opening_details')->where('opening_id', $id)->delete();

            DB::table('tbl_opening')->where('id', $id)->update([
                'date' => todbdate($request->input('date')),
                'totalquantity' => (float) $request->input('totalquantityshow', 0),
                'totalgweight' => (float) $request->input('totalgweightshow', 0),
                'totalpweight' => (float) $request->input('totalpweightshow', 0),
                'subtotalmaking' => array_sum($producttotalmaking),
                'totalmaking' => array_sum($producttotalmaking),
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
                    'branch' => $editopenningbranch,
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
                            'branch' => $editopenningbranch,
                        ]);

                        $barcode = generatebarcode($barcodeid);

                        DB::table('tbl_item_barcode')->where('id', $barcodeid)->update(['barcode' => $barcode]);
                    }
                } elseif (($productbarcodeable[$i] ?? null) == 2) {
                    $exists = DB::table('tbl_item_nonbarcode')
                        ->where('item_id', (int) $item_id[$i])
                        ->where('branch', $editopenningbranch)
                        ->count();

                    if ($exists == 1) {
                        DB::table('tbl_item_nonbarcode')
                            ->where('item_id', (int) $item_id[$i])
                            ->where('branch', $editopenningbranch)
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
                            'branch' => $editopenningbranch,
                        ]);
                    }
                }
            }

            recordOpeningAudit($id, 'Edited', Legacy::userId(), $before);
        });

        if (count($dproductid) > 0) {
            $type = 4;

            return redirect('/barcodeitemsshow?type='.$type.'&id='.$opening_id);
        }

        return redirect('/viewopeningsm');
    }
}

<?php

namespace App\Http\Controllers\Pages;

use App\Support\HedgeVoucherMessage;
use App\Filament\Resources\Openings\Tables\OpeningsTable;
use App\Http\Controllers\Pages\Concerns\EditsLockedOpeningPieces;
use App\Models\Party;
use App\Services\OpeningPieceEditor;
use App\Support\Legacy;
use App\Support\OpeningPricing;
use Illuminate\Database\QueryException;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;

/**
 * Port of editopening.php — edit a metal opening + saveeditopenning POST handler. A locked opening is
 * refused, except that an administrator corrects its in-stock pieces (EditsLockedOpeningPieces).
 *
 * Added with Fix / Unfix (App\Support\OpeningPricing): the Type / Hedge / Rate (Ounce) of the opening;
 * the save prices the lines again and re-raises the hedge fixings (sync()).
 */
class EditopeningController extends PageController
{
    use EditsLockedOpeningPieces;

    public function index(Request $request)
    {
        $id = (int) $request->query('id');

        $roweditopening = DB::table('tbl_opening')->where('id', $id)->first();

        $branch = $roweditopening->branch ?? null;

        validatepermission(Legacy::sessionBranch(), $branch);

        if (! empty($roweditopening->locked)) {
            if (OpeningPieceEditor::allowed($roweditopening)) {
                return $this->lockedPiecesForm($id, $roweditopening);
            }

            return swal_redirect('Locked', OpeningsTable::LOCKED_REASON, 'warning', url('/viewopening?id='.$id));
        }

        $entersubdetailstype = 44;

        $details = [];
        foreach (DB::table('tbl_opening_details')->where('opening_id', $id)->get() as $roweditopeningdetails) {
            $rowitembarcodeable = DB::table('tbl_item')->where('id', $roweditopeningdetails->item_id)->first();

            // Same as editbillwholesale: pieces of this line that are sold / on layaway / on Shopify
            // cannot be removed, so the line's quantity cannot go below their count.
            $tid = DB::table('tbl_item_barcode')
                ->where('in_type', 4)
                ->where('in_ref_details_id', $roweditopeningdetails->id)
                ->where(function ($q) {
                    $q->where('layaway', 1)->orWhere('available', 1)->orWhere('soldtoshopify', 1);
                })
                ->count();

            $details[] = [
                'row' => $roweditopeningdetails,
                'barcodeable' => (int) ($rowitembarcodeable->barcodeable ?? 0),
                'tid' => $tid,
            ];
        }

        $shareholders = Party::shareholderOptions($branch);

        return view('pages.editopening', compact('id', 'roweditopening', 'branch', 'entersubdetailstype', 'details', 'shareholders') + ['pagebranch' => $branch]);
    }

    public function store(Request $request)
    {
        $id = (int) $request->query('id');

        $roweditopening = DB::table('tbl_opening')->where('id', $id)->first();
        $branch = $roweditopening->branch ?? null;
        validatepermission(Legacy::sessionBranch(), $branch);

        if (! empty($roweditopening->locked)) {
            if (OpeningPieceEditor::allowed($roweditopening) && $request->has('saveeditopenning')) {
                return $this->saveLockedPieces($request, $id);
            }

            return swal_redirect('Locked', OpeningsTable::LOCKED_REASON, 'warning', url('/viewopening?id='.$id));
        }

        if (! $request->has('saveeditopenning')) {
            return back();
        }

        // every opening goes into Shareholders, an older one too once it is edited
        $from_party = (int) $request->input('from_party');
        if (! Party::isShareholderOf($from_party, $branch)) {
            return swal_redirect('Please try again !', 'Please choose the shareholder this metal came from.');
        }

        // Fix / Hedge: priced at a Rate (Ounce), as Enter Bill requires one
        if (($pricing = OpeningPricing::error($request->all())) !== null) {
            return swal_redirect('Please try again !', $pricing);
        }
        $pricingcolumns = OpeningPricing::headerColumns($request->all(), $from_party);

        $item_id = (array) $request->input('item_id', []);
        $productindetailsid = (array) $request->input('productindetailsid', []);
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
        $dnotavailable = (array) $request->input('dnotavailable', []);
        $dbarcode = (array) $request->input('dbarcode', []);
        $did = (array) $request->input('did', []);

        $editopenningbranch = (int) $request->input('editopenningbranch');

        $opening_id = $id;

        DB::transaction(function () use (
            $request, $id, $opening_id, $item_id, $productindetailsid, $productdesc, $productpurity, $productqty,
            $productgweight, $productpweight, $productunitmaking, $producttotalmaking, $productbarcodeable, $dproductid,
            $countrowtypes, $dgweight, $dgweighttag, $dremarks, $dlocation, $dnotavailable, $dbarcode, $did,
            $editopenningbranch, $from_party, $pricingcolumns
        ) {
            $before = captureOpeningState($id);

            // Roll back the stock effects of the existing detail rows
            foreach (DB::table('tbl_opening_details')->where('opening_id', $id)->get() as $rowopeningdetail) {
                $rowitemtype = DB::table('tbl_item')->where('id', $rowopeningdetail->item_id)->first();

                if (($rowitemtype->barcodeable ?? null) == 1) {
                    // As editbillwholesale: drop only the pieces still in stock; sold / layaway / Shopify
                    // pieces stay and keep pointing at the line, which is re-inserted with its id.
                    DB::table('tbl_item_barcode')
                        ->where('in_type', 4)
                        ->where('in_ref_details_id', $rowopeningdetail->id)
                        ->where('layaway', 0)
                        ->where('available', 0)
                        ->where('soldtoshopify', 0)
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
                'from_party' => $from_party,
                'totalquantity' => (float) $request->input('totalquantityshow', 0),
                'totalgweight' => (float) $request->input('totalgweightshow', 0),
                'totalpweight' => (float) $request->input('totalpweightshow', 0),
                'subtotalmaking' => array_sum($producttotalmaking),
                'totalmaking' => array_sum($producttotalmaking),
            ] + $pricingcolumns);

            for ($i = 0; $i < count($item_id); $i++) {
                $detailrow = [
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
                ];

                // As editbillwholesale: an existing line is re-inserted with its previous id so the pieces
                // kept below (and any sold ones) still point at it; a new line gets a new id.
                try {
                    if (($productindetailsid[$i] ?? '') != '') {
                        $opening_id_details = (int) $productindetailsid[$i];
                        DB::table('tbl_opening_details')->insert(['id' => $opening_id_details] + $detailrow);
                    } else {
                        $opening_id_details = DB::table('tbl_opening_details')->insertGetId($detailrow);
                    }
                } catch (QueryException) {
                    continue;
                }

                if (($productbarcodeable[$i] ?? null) == 1) {
                    foreach (array_keys($dproductid, $item_id[$i]) as $x) {
                        // Sold / layaway / Shopify pieces were not deleted above and are left untouched.
                        if ($i != ($countrowtypes[$x] ?? null) || ($dnotavailable[$x] ?? '') == 'readonly') {
                            continue;
                        }

                        $in_type = 4;
                        $pweight = (float) ($dgweight[$x] ?? 0) * (float) ($productpurity[$i] ?? 0);

                        $barcoderow = [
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
                        ];

                        // As editbillwholesale: an existing piece keeps its id and barcode number,
                        // only a "NEW" row gets a new barcode.
                        try {
                            if (($dbarcode[$x] ?? '') != 'NEW' && ($did[$x] ?? '') != '') {
                                DB::table('tbl_item_barcode')->insert(['id' => (int) $did[$x], 'barcode' => (string) $dbarcode[$x]] + $barcoderow);
                            } else {
                                $barcodeid = DB::table('tbl_item_barcode')->insertGetId($barcoderow);
                                DB::table('tbl_item_barcode')->where('id', $barcodeid)->update(['barcode' => generatebarcode($barcodeid)]);
                            }
                        } catch (QueryException) {
                            continue;
                        }
                    }
                } elseif (($productbarcodeable[$i] ?? null) == 2) {
                    $exists = DB::table('tbl_item_nonbarcode')
                        ->where('item_id', (int) $item_id[$i])
                        ->where('branch', $editopenningbranch)
                        ->count();

                    if ($exists == 1) {
                        nonbarcode_blend_rate((int) $item_id[$i], $editopenningbranch, (float) ($productgweight[$i] ?? 0), (float) ($productunitmaking[$i] ?? 0));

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
                            'unitmaking' => (float) ($productunitmaking[$i] ?? 0),
                            'branch' => $editopenningbranch,
                        ]);
                    }
                }
            }

            // the metal value of a Fix / hedged opening, its hedge fixings raised again
            OpeningPricing::sync($id);

            recordOpeningAudit($id, 'Edited', Legacy::userId(), $before);
        });

        HedgeVoucherMessage::storeFromRequest('tbl_opening', $id, $request); // the hedge voucher message only

        if (count($dproductid) > 0) {
            $type = 4;

            return redirect('/barcodeitemsshow?type='.$type.'&id='.$opening_id);
        }

        return redirect('/viewopeningsm');
    }
}

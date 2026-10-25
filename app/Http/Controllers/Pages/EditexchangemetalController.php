<?php

namespace App\Http\Controllers\Pages;

use App\Services\GoldLedger\GoldLedger;
use App\Support\GoldLedger\SourceType;
use App\Support\Legacy;
use Illuminate\Database\QueryException;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;

/** Port of editexchangemetal.php — edit a "Metal Exchange" (uses modals/modalentersubdetails). */
class EditexchangemetalController extends PageController
{
    public function index(Request $request)
    {
        DB::statement("SET time_zone = '+04:00'");

        $sessionbranch = Legacy::sessionBranch();
        $id = (int) $request->query('id', 0);

        $roweditexchange = DB::table('tbl_exchange_metal')->where('id', $id)->first();

        $branch = (int) ($roweditexchange->branch ?? 0);

        validatepermission($sessionbranch, $branch);

        $entersubdetailstype = 33;

        $details = [];
        foreach (DB::table('tbl_exchange_metal_details')->where('exchange_metal_id', $id)->get() as $roweditexchangedetails) {
            // Same as editbillwholesale: pieces of this line that are sold / on layaway / on Shopify
            // cannot be removed, so the line's quantity cannot go below their count.
            $tid = DB::table('tbl_item_barcode')
                ->where('in_type', 3)
                ->where('in_ref_details_id', $roweditexchangedetails->id)
                ->where(function ($q) {
                    $q->where('layaway', 1)->orWhere('available', 1)->orWhere('soldtoshopify', 1);
                })
                ->count();

            $details[] = [
                'row' => $roweditexchangedetails,
                'item' => DB::table('tbl_item')->where('id', $roweditexchangedetails->item_id)->first(),
                'tid' => $tid,
            ];
        }

        return view('pages.editexchangemetal', [
            'id' => $id,
            'branch' => $branch,
            'pagebranch' => $branch, // the '*' view composer overwrites $branch with Legacy::branch(); the view restores it from this
            'entersubdetailstype' => $entersubdetailstype,
            'roweditexchange' => $roweditexchange,
            'details' => $details,
            'availableitems' => $this->getavailableitemseditexchange($branch, $id),
        ]);
    }

    /** Legacy getavailableitemseditexchange($pdo,$branch,$id). */
    private function getavailableitemseditexchange(int $branch, int $id): string
    {
        $output = '';

        foreach (DB::table('tbl_exchange_metal_details')->where('exchange_metal_id', $id)->get() as $roweditexchangedetails) {
            $rowitem = DB::table('tbl_item_barcode')->where('id', $roweditexchangedetails->item_details_id)->first();

            $output .= '<option value="'.($rowitem->id ?? '').'">'.($rowitem->barcode ?? '').'</option>';
        }

        $available = DB::table('tbl_item_barcode')
            ->where('gweight', '!=', 0)
            ->where('available', 0)
            ->where(function ($q) use ($id) {
                $q->where('in_type', '!=', 3)->orWhere('in_ref_id', '!=', $id);
            })
            ->where('branch', $branch)
            ->get();

        foreach ($available as $rowavailablebarcodes) {
            $output .= '<option value="'.$rowavailablebarcodes->id.'">'.$rowavailablebarcodes->barcode.'</option>';
        }

        foreach (DB::table('tbl_item')->where('barcodeable', 1)->get() as $rowbarcode) {
            $output .= '<option  value="0'.$rowbarcode->id.'">.'.$rowbarcode->item_code.'.</option>';
        }

        foreach (DB::table('tbl_item')->where('barcodeable', 2)->get() as $rownonbarcode) {
            $output .= '<option  value="00'.$rownonbarcode->id.'">*'.$rownonbarcode->item_code.'*</option>';
        }

        return $output;
    }

    public function store(Request $request)
    {
        DB::statement("SET time_zone = '+04:00'");

        $sessionbranch = Legacy::sessionBranch();
        $id = (int) $request->query('id', 0);

        $roweditexchange = DB::table('tbl_exchange_metal')->where('id', $id)->first();
        $branch = (int) ($roweditexchange->branch ?? 0);
        validatepermission($sessionbranch, $branch);

        if (! $request->has('saveeditexchangemetal')) {
            return back();
        }

        $editbranch = (int) $request->input('editexchangemetalbranch');

        $item_id = (array) $request->input('item_id', []);
        $productdetailsid = (array) $request->input('productdetailsid', []);
        $productindetailsid = (array) $request->input('productindetailsid', []);
        $productdesc = (array) $request->input('productdesc', []);
        $productpurity = (array) $request->input('productpurity', []);
        $productqty = (array) $request->input('productqty', []);
        $productgweight = (array) $request->input('productgweight', []);
        $productpweight = (array) $request->input('productpweight', []);
        $productunitmaking = (array) $request->input('productunitmaking', []);
        $producttotalmaking = (array) $request->input('producttotalmaking', []);
        $productbarcodeable = (array) $request->input('productbarcodeable', []);
        $exchangetype = (array) $request->input('exchangetype', []);

        // Sub-details rows from modalentersubdetails
        $dproductid = (array) $request->input('dproductid', []);
        $countrowtypes = (array) $request->input('countrowtypes', []);
        $dgweight = (array) $request->input('dgweight', []);
        $dgweighttag = (array) $request->input('dgweighttag', []);
        $dremarks = (array) $request->input('dremarks', []);
        $dlocation = (array) $request->input('dlocation', []);
        $dnotavailable = (array) $request->input('dnotavailable', []);
        $dbarcode = (array) $request->input('dbarcode', []);
        $did = (array) $request->input('did', []);

        DB::transaction(function () use (
            $request, $id, $editbranch, $item_id, $productdetailsid, $productindetailsid, $productdesc, $productpurity,
            $productqty, $productgweight, $productpweight, $productunitmaking, $producttotalmaking, $productbarcodeable,
            $exchangetype, $dproductid, $countrowtypes, $dgweight, $dgweighttag, $dremarks, $dlocation,
            $dnotavailable, $dbarcode, $did
        ) {
            $before = captureExchangeMetalState($id);

            // Reverse the stock effect of the existing detail rows.
            foreach (DB::table('tbl_exchange_metal_details')->where('exchange_metal_id', $id)->get() as $rowexchangedetail) {
                $rowitemtype = DB::table('tbl_item')->where('id', $rowexchangedetail->item_id)->first();

                if (($rowitemtype->barcodeable ?? null) == 1) {
                    if ($rowexchangedetail->type == 1) {
                        $zero = 0;

                        DB::table('tbl_item_barcode')->where('id', $rowexchangedetail->item_details_id)->update([
                            'out_type' => $zero,
                            'out_ref_id' => $zero,
                            'out_ref_details_id' => $zero,
                            'available' => $zero,
                        ]);
                    } elseif ($rowexchangedetail->type == 2) {
                        // As editbillwholesale: drop only this line's pieces still in stock; sold / layaway /
                        // Shopify pieces stay and keep pointing at the line, which is re-inserted with its id.
                        DB::table('tbl_item_barcode')
                            ->where('in_type', 3)
                            ->where('in_ref_details_id', $rowexchangedetail->id)
                            ->where('layaway', 0)
                            ->where('available', 0)
                            ->where('soldtoshopify', 0)
                            ->delete();
                    }
                } elseif (($rowitemtype->barcodeable ?? null) == 2) {
                    if ($rowexchangedetail->type == 1) {
                        nonbarcode_blend_rate($rowexchangedetail->item_id, $rowexchangedetail->branch, (float) $rowexchangedetail->gweight, (float) $rowexchangedetail->unitmaking);

                        DB::table('tbl_item_nonbarcode')
                            ->where('item_id', $rowexchangedetail->item_id)
                            ->where('branch', $rowexchangedetail->branch)
                            ->update([
                                'rem_qty' => DB::raw('rem_qty + '.(float) $rowexchangedetail->quantity),
                                'rem_gweight' => DB::raw('rem_gweight + '.(float) $rowexchangedetail->gweight),
                                'rem_pweight' => DB::raw('rem_pweight + '.(float) $rowexchangedetail->pweight),
                            ]);
                    } elseif ($rowexchangedetail->type == 2) {
                        DB::table('tbl_item_nonbarcode')
                            ->where('item_id', $rowexchangedetail->item_id)
                            ->where('branch', $rowexchangedetail->branch)
                            ->update([
                                'rem_qty' => DB::raw('rem_qty - '.(float) $rowexchangedetail->quantity),
                                'rem_gweight' => DB::raw('rem_gweight - '.(float) $rowexchangedetail->gweight),
                                'rem_pweight' => DB::raw('rem_pweight - '.(float) $rowexchangedetail->pweight),
                            ]);
                    }
                }
            }

            DB::table('tbl_exchange_metal_details')->where('exchange_metal_id', $id)->delete();

            DB::table('tbl_exchange_metal')->where('id', $id)->update([
                'date' => todbdate($request->input('date')),
                'memo' => (string) $request->input('memo', ''),
            ]);

            $exchange_metal_id = $id;

            for ($i = 0; $i < count($item_id); $i++) {
                $detailrow = [
                    'exchange_metal_id' => $exchange_metal_id,
                    'item_id' => (int) ($item_id[$i] ?? 0),
                    'item_details_id' => (int) ($productdetailsid[$i] ?? 0),
                    'description' => (string) ($productdesc[$i] ?? ''),
                    'purity' => (float) ($productpurity[$i] ?? 0),
                    'quantity' => (float) ($productqty[$i] ?? 0),
                    'gweight' => (float) ($productgweight[$i] ?? 0),
                    'pweight' => (float) ($productpweight[$i] ?? 0),
                    'unitmaking' => (float) ($productunitmaking[$i] ?? 0),
                    'totalmaking' => (float) ($producttotalmaking[$i] ?? 0),
                    'branch' => $editbranch,
                    'type' => (int) ($exchangetype[$i] ?? 0),
                ];

                // As editbillwholesale: an existing line is re-inserted with its previous id so the pieces
                // kept below (and any sold ones) still point at it; a new line gets a new id.
                try {
                    if (($productindetailsid[$i] ?? '') != '') {
                        $exhcange_metal_details = (int) $productindetailsid[$i];
                        DB::table('tbl_exchange_metal_details')->insert(['id' => $exhcange_metal_details] + $detailrow);
                    } else {
                        $exhcange_metal_details = DB::table('tbl_exchange_metal_details')->insertGetId($detailrow);
                    }
                } catch (QueryException) {
                    continue;
                }

                if (($productbarcodeable[$i] ?? null) == 1) {
                    if (($exchangetype[$i] ?? null) == 1) {
                        $out_type = 3;

                        DB::table('tbl_item_barcode')->where('id', (int) $productdetailsid[$i])->update([
                            'out_type' => $out_type,
                            'out_ref_id' => $exchange_metal_id,
                            'out_ref_details_id' => $exhcange_metal_details,
                        ]);

                        DB::table('tbl_item_barcode')->where('id', (int) $productdetailsid[$i])->update(['available' => 1]);
                    } elseif (($exchangetype[$i] ?? null) == 2) {
                        foreach (array_keys($dproductid, $item_id[$i]) as $x) {
                            // Sold / layaway / Shopify pieces were not deleted above and are left untouched.
                            if ($i != ($countrowtypes[$x] ?? null) || ($dnotavailable[$x] ?? '') == 'readonly') {
                                continue;
                            }

                            $in_type = 3;

                            $pweight = (float) ($dgweight[$x] ?? 0) * (float) ($productpurity[$i] ?? 0);

                            $barcoderow = [
                                'in_type' => $in_type,
                                'in_ref_id' => $exchange_metal_id,
                                'in_ref_details_id' => $exhcange_metal_details,
                                'item_id' => (int) $item_id[$i],
                                'description' => (string) ($productdesc[$i] ?? ''),
                                'purity' => (float) ($productpurity[$i] ?? 0),
                                'gweight' => (float) ($dgweight[$x] ?? 0),
                                'gweighttag' => (float) ($dgweighttag[$x] ?? 0),
                                'remarks' => (string) ($dremarks[$x] ?? ''),
                                'location' => (int) ($dlocation[$x] ?? 0),
                                'pweight' => $pweight,
                                'unitmaking' => (float) ($productunitmaking[$i] ?? 0),
                                'branch' => $editbranch,
                            ];

                            // As editbillwholesale: an existing piece keeps its id and barcode number,
                            // only a "NEW" row gets a new barcode.
                            try {
                                if (($dbarcode[$x] ?? '') != 'NEW' && ($did[$x] ?? '') != '') {
                                    DB::table('tbl_item_barcode')->insert(['id' => (int) $did[$x], 'barcode' => (string) $dbarcode[$x]] + $barcoderow);
                                } else {
                                    $barcode_id = DB::table('tbl_item_barcode')->insertGetId($barcoderow);
                                    DB::table('tbl_item_barcode')->where('id', $barcode_id)->update(['barcode' => generatebarcode($barcode_id)]);
                                }
                            } catch (QueryException) {
                                continue;
                            }
                        }
                    }
                } elseif (($productbarcodeable[$i] ?? null) == 2) {
                    $count = DB::table('tbl_item_nonbarcode')
                        ->where('item_id', (int) $item_id[$i])
                        ->where('branch', $editbranch)
                        ->count();

                    if ($count == 1) {
                        if (($exchangetype[$i] ?? null) == 1) {
                            DB::table('tbl_item_nonbarcode')
                                ->where('item_id', (int) $item_id[$i])
                                ->where('branch', $editbranch)
                                ->update([
                                    'rem_qty' => DB::raw('rem_qty - '.(float) ($productqty[$i] ?? 0)),
                                    'rem_gweight' => DB::raw('rem_gweight - '.(float) ($productgweight[$i] ?? 0)),
                                    'rem_pweight' => DB::raw('rem_pweight - '.(float) ($productpweight[$i] ?? 0)),
                                ]);
                        } elseif (($exchangetype[$i] ?? null) == 2) {
                            nonbarcode_blend_rate((int) $item_id[$i], $editbranch, (float) ($productgweight[$i] ?? 0), (float) ($productunitmaking[$i] ?? 0));

                            DB::table('tbl_item_nonbarcode')
                                ->where('item_id', (int) $item_id[$i])
                                ->where('branch', $editbranch)
                                ->update([
                                    'rem_qty' => DB::raw('rem_qty + '.(float) ($productqty[$i] ?? 0)),
                                    'rem_gweight' => DB::raw('rem_gweight + '.(float) ($productgweight[$i] ?? 0)),
                                    'rem_pweight' => DB::raw('rem_pweight + '.(float) ($productpweight[$i] ?? 0)),
                                ]);
                        }
                    } else {
                        if (($exchangetype[$i] ?? null) == 1) {
                            DB::table('tbl_item_nonbarcode')->insert([
                                'item_id' => (int) $item_id[$i],
                                'rem_qty' => -1 * (float) ($productqty[$i] ?? 0),
                                'rem_gweight' => -1 * (float) ($productgweight[$i] ?? 0),
                                'rem_pweight' => -1 * (float) ($productpweight[$i] ?? 0),
                                'unitmaking' => fetchnonbarcodemakingrate((int) $item_id[$i], $editbranch),
                                'branch' => $editbranch,
                            ]);
                        } elseif (($exchangetype[$i] ?? null) == 2) {
                            DB::table('tbl_item_nonbarcode')->insert([
                                'item_id' => (int) $item_id[$i],
                                'rem_qty' => (float) ($productqty[$i] ?? 0),
                                'rem_gweight' => (float) ($productgweight[$i] ?? 0),
                                'rem_pweight' => (float) ($productpweight[$i] ?? 0),
                                'unitmaking' => (float) ($productunitmaking[$i] ?? 0),
                                'branch' => $editbranch,
                            ]);
                        }
                    }
                }
            }

            recordExchangeMetalAudit($id, 'Edited', Legacy::userId(), $before);

            // PORT-ERA ADDITION: gold ledger (README "Gold ledger") — keep on re-port
            GoldLedger::sync(SourceType::EXCHANGE, $id);
        });

        $exchange_metal_id = $id;

        if (count($dproductid) > 0) {
            $type = 3;

            return redirect('/barcodeitemsshow?type='.$type.'&id='.$exchange_metal_id);
        }

        return redirect('/viewexchangesem');
    }
}

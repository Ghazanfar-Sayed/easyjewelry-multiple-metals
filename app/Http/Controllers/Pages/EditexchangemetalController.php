<?php

namespace App\Http\Controllers\Pages;

use App\Support\Legacy;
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
            $details[] = [
                'row' => $roweditexchangedetails,
                'item' => DB::table('tbl_item')->where('id', $roweditexchangedetails->item_id)->first(),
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

        DB::transaction(function () use (
            $request, $id, $editbranch, $item_id, $productdetailsid, $productdesc, $productpurity, $productqty,
            $productgweight, $productpweight, $productunitmaking, $producttotalmaking, $productbarcodeable,
            $exchangetype, $dproductid, $countrowtypes, $dgweight, $dgweighttag, $dremarks, $dlocation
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
                        DB::table('tbl_item_barcode')->where('in_type', 3)->where('in_ref_id', $id)->delete();
                    }
                } elseif (($rowitemtype->barcodeable ?? null) == 2) {
                    if ($rowexchangedetail->type == 1) {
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
                $exhcange_metal_details = DB::table('tbl_exchange_metal_details')->insertGetId([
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
                ]);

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
                            if ($i != ($countrowtypes[$x] ?? null)) {
                                continue;
                            }

                            $in_type = 3;

                            $pweight = (float) ($dgweight[$x] ?? 0) * (float) ($productpurity[$i] ?? 0);

                            $barcode_id = DB::table('tbl_item_barcode')->insertGetId([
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
                            ]);

                            $barcode = generatebarcode($barcode_id);

                            DB::table('tbl_item_barcode')->where('id', $barcode_id)->update(['barcode' => $barcode]);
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
                                'branch' => $editbranch,
                            ]);
                        } elseif (($exchangetype[$i] ?? null) == 2) {
                            DB::table('tbl_item_nonbarcode')->insert([
                                'item_id' => (int) $item_id[$i],
                                'rem_qty' => (float) ($productqty[$i] ?? 0),
                                'rem_gweight' => (float) ($productgweight[$i] ?? 0),
                                'rem_pweight' => (float) ($productpweight[$i] ?? 0),
                                'branch' => $editbranch,
                            ]);
                        }
                    }
                }
            }

            recordExchangeMetalAudit($id, 'Edited', Legacy::userId(), $before);
        });

        $exchange_metal_id = $id;

        if (count($dproductid) > 0) {
            $type = 3;

            return redirect('/barcodeitemsshow?type='.$type.'&id='.$exchange_metal_id);
        }

        return redirect('/viewexchangesem');
    }
}

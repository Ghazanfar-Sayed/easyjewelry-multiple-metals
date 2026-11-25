<?php

namespace App\Http\Controllers\Pages;

use App\Support\Legacy;
use App\Support\SaveAndNew;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;

/** Port of exchangemetal.php — "Metal Exchanges" entry page (uses modals/modalentersubdetails). */
class ExchangemetalController extends PageController
{
    public function index(Request $request)
    {
        DB::statement("SET time_zone = '+04:00'");

        $sessionbranch = Legacy::sessionBranch();
        $branch = (int) $request->query('branch', 0);

        validatepermission($sessionbranch, $branch);

        $entersubdetailstype = 3;

        $rowexchangeid = DB::selectOne("SHOW TABLE STATUS LIKE 'tbl_exchange_metal'");

        return view('pages.exchangemetal', [
            'branch' => $branch,
            'pagebranch' => $branch, // the '*' view composer overwrites $branch with Legacy::branch(); the view restores it from this
            'entersubdetailstype' => $entersubdetailstype,
            'id' => '', // legacy page never defined $id; modalentersubdetails echoes it as inid
            'rowexchangeid' => $rowexchangeid,
        ]);
    }

    public function store(Request $request)
    {
        DB::statement("SET time_zone = '+04:00'");

        $sessionbranch = Legacy::sessionBranch();
        $branch = (int) $request->query('branch', 0);
        validatepermission($sessionbranch, $branch);

        if (! $request->has('saveexchangemetal')) {
            return back();
        }

        $exchangebranch = (int) $request->input('exchangemetalbranch');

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

        $exchange_metal_id = DB::transaction(function () use (
            $request, $exchangebranch, $item_id, $productdetailsid, $productdesc, $productpurity, $productqty,
            $productgweight, $productpweight, $productunitmaking, $producttotalmaking, $productbarcodeable,
            $exchangetype, $dproductid, $countrowtypes, $dgweight, $dgweighttag, $dremarks, $dlocation
        ) {
            $exchange_metal_id = DB::table('tbl_exchange_metal')->insertGetId([
                'date' => todbdate($request->input('date')),
                'branch' => $exchangebranch,
                'creator' => Legacy::userId(),
                'memo' => (string) $request->input('memo', ''),
            ]);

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
                    'branch' => $exchangebranch,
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
                                'branch' => $exchangebranch,
                            ]);

                            $barcode = generatebarcode($barcode_id);

                            DB::table('tbl_item_barcode')->where('id', $barcode_id)->update(['barcode' => $barcode]);
                        }
                    }
                } elseif (($productbarcodeable[$i] ?? null) == 2) {
                    $count = DB::table('tbl_item_nonbarcode')
                        ->where('item_id', (int) $item_id[$i])
                        ->where('branch', $exchangebranch)
                        ->count();

                    if ($count == 1) {
                        if (($exchangetype[$i] ?? null) == 1) {
                            DB::table('tbl_item_nonbarcode')
                                ->where('item_id', (int) $item_id[$i])
                                ->where('branch', $exchangebranch)
                                ->update([
                                    'rem_qty' => DB::raw('rem_qty - '.(float) ($productqty[$i] ?? 0)),
                                    'rem_gweight' => DB::raw('rem_gweight - '.(float) ($productgweight[$i] ?? 0)),
                                    'rem_pweight' => DB::raw('rem_pweight - '.(float) ($productpweight[$i] ?? 0)),
                                ]);
                        } elseif (($exchangetype[$i] ?? null) == 2) {
                            nonbarcode_blend_rate((int) $item_id[$i], $exchangebranch, (float) ($productgweight[$i] ?? 0), (float) ($productunitmaking[$i] ?? 0));

                            DB::table('tbl_item_nonbarcode')
                                ->where('item_id', (int) $item_id[$i])
                                ->where('branch', $exchangebranch)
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
                                'unitmaking' => fetchnonbarcodemakingrate((int) $item_id[$i], $exchangebranch),
                                'branch' => $exchangebranch,
                            ]);
                        } elseif (($exchangetype[$i] ?? null) == 2) {
                            DB::table('tbl_item_nonbarcode')->insert([
                                'item_id' => (int) $item_id[$i],
                                'rem_qty' => (float) ($productqty[$i] ?? 0),
                                'rem_gweight' => (float) ($productgweight[$i] ?? 0),
                                'rem_pweight' => (float) ($productpweight[$i] ?? 0),
                                'unitmaking' => (float) ($productunitmaking[$i] ?? 0),
                                'branch' => $exchangebranch,
                            ]);
                        }
                    }
                }
            }

            recordExchangeMetalAudit($exchange_metal_id, 'Added', Legacy::userId());

            return $exchange_metal_id;
        });

        // PORT-ERA ADDITION: Save & New opens the form again (same ?branch=) with a link to the exchange,
        // or to its barcode tags when it created barcodes (where the legacy Save went); Save & Close as before.
        if (count($dproductid) > 0) {
            $type = 3;

            return SaveAndNew::redirect($request, '/exchangemetal?branch='.$branch, 'Exchange #'.$exchange_metal_id.' saved',
                url('/barcodeitemsshow?type='.$type.'&id='.$exchange_metal_id), 'Print tags')
                ?? redirect('/barcodeitemsshow?type='.$type.'&id='.$exchange_metal_id);
        }

        return SaveAndNew::redirect($request, '/exchangemetal?branch='.$branch, 'Exchange #'.$exchange_metal_id.' saved',
            url('/viewexchangemetal?id='.$exchange_metal_id))
            ?? redirect('/viewexchangesem');
    }
}

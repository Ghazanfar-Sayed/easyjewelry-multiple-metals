<?php

namespace App\Http\Controllers\Pages;

use App\Support\Legacy;
use App\Support\Metal;
use Illuminate\Database\QueryException;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;

/** Port of enterbillwholesale.php — "Metal Purchases" wholesale bill entry. */
class EnterbillwholesaleController extends PageController
{
    public function index(Request $request)
    {
        $sessionbranch = Legacy::sessionBranch();

        DB::statement("SET time_zone = '+04:00'");

        $branch = $request->query('branch');

        validatepermission($sessionbranch, $branch);

        $entersubdetailstype = 1;

        $rowbillid = DB::table('tbl_bill_number')->where('id', 1)->first();

        return view('pages.enterbillwholesale', compact('branch', 'rowbillid', 'sessionbranch', 'entersubdetailstype') + ['pagebranch' => $branch]);
    }

    /** Legacy isset($_POST['saveenterbill']) block. */
    public function store(Request $request)
    {
        $sessionbranch = Legacy::sessionBranch();

        DB::statement("SET time_zone = '+04:00'");

        $branch = $request->query('branch');

        validatepermission($sessionbranch, $branch);

        if (! $request->has('saveenterbill')) {
            return back();
        }

        // App\Support\Metal: a branch only takes the items of the metals it trades
        if (($untraded = Metal::untradedItems($request->input('enterbillbranch'), (array) $request->input('item_id', []))) !== []) {
            return swal_redirect('Please try again !', Metal::untradedMessage($request->input('enterbillbranch'), $untraded));
        }

        $vat_rate = (float) cfg('vat_rate');
        $userid = Legacy::userId();

        $producttotalmaking = (array) $request->input('producttotalmaking', []);
        $item_ids = (array) $request->input('item_id', []);
        $productdesc = (array) $request->input('productdesc', []);
        $productpurity = (array) $request->input('productpurity', []);
        $productqty = (array) $request->input('productqty', []);
        $productgweight = (array) $request->input('productgweight', []);
        $productpweight = (array) $request->input('productpweight', []);
        $productunitmaking = (array) $request->input('productunitmaking', []);
        $productsubtotal = (array) $request->input('productsubtotal', []);
        $productvat = (array) $request->input('productvat', []);
        $producttotal = (array) $request->input('producttotal', []);
        $productbarcodeable = (array) $request->input('productbarcodeable', []);

        // modalentersubdetails rows
        $dproductid = (array) $request->input('dproductid', []);
        $countrowtypes = (array) $request->input('countrowtypes', []);
        $dgweight = (array) $request->input('dgweight', []);
        $dgweighttag = (array) $request->input('dgweighttag', []);
        $dremarks = (array) $request->input('dremarks', []);
        $dlocation = (array) $request->input('dlocation', []);

        $paymentmethod = (array) $request->input('paymentmethod', []);
        $paymentbank = (array) $request->input('paymentbank', []);
        $paymentamount = (array) $request->input('paymentamount', []);

        $date = todbdate($request->input('date'), date('Y-m-d'));
        $enterbillbranch = (int) $request->input('enterbillbranch');
        $bill_id = (int) $request->input('billnumber');

        $subtotalmaking = array_sum($producttotalmaking);
        $totalmaking = array_sum($producttotalmaking);
        if ((int) $request->input('billtax') == 1) {
            $totalmaking = $totalmaking * (1 + ($vat_rate / 100));
        }

        try {
            DB::transaction(function () use (
                $request, $userid, $date, $branch, $enterbillbranch, $bill_id, $subtotalmaking, $totalmaking,
                $producttotalmaking, $item_ids, $productdesc, $productpurity, $productqty, $productgweight,
                $productpweight, $productunitmaking, $productsubtotal, $productvat, $producttotal, $productbarcodeable,
                $dproductid, $countrowtypes, $dgweight, $dgweighttag, $dremarks, $dlocation,
                $paymentmethod, $paymentbank, $paymentamount
            ) {
                DB::table('tbl_bill')->insert([
                    'id' => $bill_id,
                    'billtype' => (int) $request->input('billtype'),
                    'billhedgetype' => (int) $request->input('billhedgetype'),
                    'billtax' => (int) $request->input('billtax'),
                    'billrefnumber' => (string) $request->input('billrefnumber'),
                    'metalozrate' => (float) $request->input('metalozrate', 0),
                    'metalgrate' => (float) $request->input('metalgrate', 0),
                    'metalexchangerate' => (float) $request->input('metalexchangerate', 0),
                    'date' => $date,
                    'party' => (int) $request->input('party'),
                    'currency' => (int) $request->input('currency'),
                    'exchangerate' => (float) $request->input('exchangerateenterbill', 0),
                    'totalquantity' => (float) $request->input('totalquantityshow', 0),
                    'totalgweight' => (float) $request->input('totalgweightshow', 0),
                    'totalpweight' => (float) $request->input('totalpweightshow', 0),
                    'subtotalmaking' => $subtotalmaking,
                    'totalmaking' => $totalmaking,
                    'subtotal' => (float) $request->input('subtotalamountshow', 0),
                    'vat' => (float) $request->input('vatamountshow', 0),
                    'roundoff' => (float) $request->input('roundingamount', 0),
                    'total' => (float) $request->input('totalamountshow', 0),
                    'purchaser' => (int) $request->input('billpurchaser'),
                    'creator' => $userid,
                    'branch' => $enterbillbranch,
                ]);

                $branch_name = null;
                if ($enterbillbranch == 1) {
                    $branch_name = 'branch_1';
                } elseif ($enterbillbranch == 2) {
                    $branch_name = 'branch_2';
                } elseif ($enterbillbranch == 3) {
                    $branch_name = 'branch_3';
                } elseif ($enterbillbranch == 4) {
                    $branch_name = 'branch_4';
                }

                if ($branch_name !== null) {
                    DB::table('tbl_bill_number')->where('id', 1)->increment($branch_name);
                }

                for ($i = 0; $i < count($item_ids); $i++) {
                    $bill_id_details = DB::table('tbl_bill_details')->insertGetId([
                        'bill_id' => $bill_id,
                        'item_id' => (int) ($item_ids[$i] ?? 0),
                        'description' => (string) ($productdesc[$i] ?? ''),
                        'purity' => (float) ($productpurity[$i] ?? 0),
                        'quantity' => (float) ($productqty[$i] ?? 0),
                        'gweight' => (float) ($productgweight[$i] ?? 0),
                        'pweight' => (float) ($productpweight[$i] ?? 0),
                        'unitmaking' => (float) ($productunitmaking[$i] ?? 0),
                        'totalmaking' => (float) ($producttotalmaking[$i] ?? 0),
                        'subtotal' => (float) ($productsubtotal[$i] ?? 0),
                        'vat' => (float) ($productvat[$i] ?? 0),
                        'total' => (float) ($producttotal[$i] ?? 0),
                        'branch' => $enterbillbranch,
                    ]);

                    if (($productbarcodeable[$i] ?? null) == 1) {
                        foreach (array_keys($dproductid, $item_ids[$i] ?? null) as $x) {
                            if ($i != ($countrowtypes[$x] ?? null)) {
                                continue;
                            }

                            $in_type = 1;

                            $pweight = (float) ($dgweight[$x] ?? 0) * (float) ($productpurity[$i] ?? 0);

                            $barcode_id = DB::table('tbl_item_barcode')->insertGetId([
                                'in_type' => $in_type,
                                'in_ref_id' => $bill_id,
                                'in_ref_details_id' => $bill_id_details,
                                'item_id' => (int) ($item_ids[$i] ?? 0),
                                'description' => (string) ($productdesc[$i] ?? ''),
                                'purity' => (float) ($productpurity[$i] ?? 0),
                                'gweight' => (float) ($dgweight[$x] ?? 0),
                                'gweighttag' => (float) ($dgweighttag[$x] ?? 0),
                                'remarks' => (string) ($dremarks[$x] ?? ''),
                                'location' => (int) ($dlocation[$x] ?? 0),
                                'pweight' => $pweight,
                                'unitmaking' => (float) ($productunitmaking[$i] ?? 0),
                                'branch' => $enterbillbranch,
                            ]);

                            $barcode = generatebarcode($barcode_id);

                            DB::table('tbl_item_barcode')->where('id', $barcode_id)->update(['barcode' => $barcode]);
                        }
                    } elseif (($productbarcodeable[$i] ?? null) == 2) {
                        $count = DB::table('tbl_item_nonbarcode')
                            ->where('item_id', (int) ($item_ids[$i] ?? 0))
                            ->where('branch', $enterbillbranch)
                            ->count();

                        if ($count == 1) {
                            nonbarcode_blend_rate((int) ($item_ids[$i] ?? 0), $enterbillbranch, (float) ($productgweight[$i] ?? 0), (float) ($productunitmaking[$i] ?? 0));

                            DB::table('tbl_item_nonbarcode')
                                ->where('item_id', (int) ($item_ids[$i] ?? 0))
                                ->where('branch', $enterbillbranch)
                                ->update([
                                    'rem_qty' => DB::raw('rem_qty + '.(float) ($productqty[$i] ?? 0)),
                                    'rem_gweight' => DB::raw('rem_gweight + '.(float) ($productgweight[$i] ?? 0)),
                                    'rem_pweight' => DB::raw('rem_pweight + '.(float) ($productpweight[$i] ?? 0)),
                                ]);
                        } else {
                            DB::table('tbl_item_nonbarcode')->insert([
                                'item_id' => (int) ($item_ids[$i] ?? 0),
                                'rem_qty' => (float) ($productqty[$i] ?? 0),
                                'rem_gweight' => (float) ($productgweight[$i] ?? 0),
                                'rem_pweight' => (float) ($productpweight[$i] ?? 0),
                                'unitmaking' => (float) ($productunitmaking[$i] ?? 0),
                                'branch' => $enterbillbranch,
                            ]);
                        }
                    }
                }

                if ((int) $request->input('billhedgetype') == 1) {
                    $amount = (float) $request->input('subtotalamountshow', 0) - array_sum($producttotalmaking);
                    $memo = 'Bill #'.$bill_id;
                    $type = 1;

                    DB::table('tbl_fix_metal')->insert([
                        'type' => $type,
                        'fixingrefnumber' => $memo,
                        'metalozrate' => (float) $request->input('metalozrate', 0),
                        'metalgrate' => (float) $request->input('metalgrate', 0),
                        'metalexchangerate' => (float) $request->input('metalexchangerate', 0),
                        'date' => $date,
                        'party' => (int) $request->input('party'),
                        'currency' => (int) $request->input('currency'),
                        'exchangerate' => (float) $request->input('exchangerateenterbill', 0),
                        'memo' => $memo,
                        'pweight' => (float) $request->input('totalpweightshow', 0),
                        'amount' => $amount,
                        'branch' => $enterbillbranch,
                        'creator' => $userid,
                        'bill_id' => $bill_id,
                    ]);
                }

                if (count($paymentmethod) > 0) {
                    for ($i = 0; $i < count($paymentmethod); $i++) {
                        $one = 1;
                        $two = 2;
                        $memo = 'Paid Bill #'.$bill_id;

                        DB::table('tbl_transaction_currency')->insert([
                            'type' => $one,
                            'method' => (int) ($paymentmethod[$i] ?? 0),
                            'date' => $date,
                            'party' => (int) $request->input('party'),
                            'currency' => (int) $request->input('currency'),
                            'memo' => $memo,
                            'transactionrefnumber' => $memo,
                            'bank_account' => (int) ($paymentbank[$i] ?? 0),
                            'amount' => (float) ($paymentamount[$i] ?? 0),
                            'billidpaid' => $bill_id,
                            'creator' => $userid,
                            'branch' => (int) $branch,
                        ]);
                    }
                }

                recordBillAudit($bill_id, 'Added', $userid);
            });
        } catch (QueryException) {
            // Legacy: $insert->execute() returned false (duplicate bill id) and the page was simply re-rendered.
            return back();
        }

        if (count($dproductid) > 0) {
            $type = 1;

            return redirect('/barcodeitemsshow?type='.$type.'&id='.$bill_id);
        }

        return redirect('/viewbills');
    }
}

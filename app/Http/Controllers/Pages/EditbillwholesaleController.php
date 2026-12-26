<?php

namespace App\Http\Controllers\Pages;

use App\Exceptions\SupplierCreditException;
use App\Support\BillImport;
use App\Support\BillMetalRate;
use App\Support\BillReference;
use App\Support\BillStones;
use App\Support\ClassicDocumentInput;
use App\Support\DocumentFixing;
use App\Support\DocumentMetal;
use App\Support\HedgeFixing;
use App\Support\HedgeVoucherMessage;
use App\Support\Legacy;
use App\Support\MakingVat;
use App\Support\NoGoldValue;
use App\Support\PurityDifference;
use App\Support\SupplierCredit;
use App\Support\TaxCodeOverride;
use Illuminate\Database\QueryException;
use Illuminate\Http\Exceptions\HttpResponseException;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;

/** Port of editbillwholesale.php — edit a wholesale "Metal Purchases" bill. */
class EditbillwholesaleController extends PageController
{
    /** Top-of-file legacy queries shared by index() and store(). */
    private function load(Request $request): array
    {
        $sessionbranch = Legacy::sessionBranch();

        DB::statement("SET time_zone = '+04:00'");

        $id = (int) $request->query('id');

        $roweditbill = DB::table('tbl_bill')->where('id', $id)->first();

        if (! $roweditbill) {
            throw new HttpResponseException(redirect('/'));
        }

        $branch = $roweditbill->branch;

        validatepermission($sessionbranch, $branch);

        $entersubdetailstype = 11;

        return compact('sessionbranch', 'id', 'roweditbill', 'branch', 'entersubdetailstype') + ['pagebranch' => $branch];
    }

    public function index(Request $request)
    {
        $vars = $this->load($request);
        $id = $vars['id'];

        $editbilldetails = [];
        foreach (DB::table('tbl_bill_details')->where('bill_id', $id)->get() as $roweditbilldetails) {
            $rowitembarcodeable = DB::table('tbl_item')->where('id', $roweditbilldetails->item_id)->first();

            $rownotavailable = DB::table('tbl_item_barcode')
                ->where('in_type', 1)
                ->where('in_ref_details_id', $roweditbilldetails->id)
                ->where(function ($q) {
                    $q->where('layaway', 1)->orWhere('available', 1)->orWhere('soldtoshopify', 1);
                })
                ->selectRaw('count(id) as tid')
                ->first();

            $editbilldetails[] = [
                'row' => $roweditbilldetails,
                'item' => $rowitembarcodeable,
                'tid' => (int) ($rownotavailable->tid ?? 0),
            ];
        }

        $editpaymentdetails = DB::table('tbl_transaction_currency')->where('billidpaid', $id)->get();

        return view('pages.editbillwholesale', $vars + compact('editbilldetails', 'editpaymentdetails') + ['piecestones' => BillStones::pieceStonesOf((int) $id),
            'standardpurities' => PurityDifference::billStandards(array_map(fn (array $d) => $d['row']->item_id, $editbilldetails), (int) $id)] + EditbillController::billMetalVars($vars['roweditbill']));
    }

    /** Legacy isset($_POST['saveeditbill']) block. */
    public function store(Request $request)
    {
        // FTA plan F5: the import details (customs declaration, import VAT, country of origin)
        if (($importError = BillImport::fromClassic($request->all())[1]) !== null) {
            return swal_redirect('Please try again !', $importError['message']);
        }

        // FTA plan F10: a supplier's invoice number is entered on one bill only
        if (($refError = BillReference::duplicateError($request->input('party'), $request->input('billrefnumber'), (int) $request->query('id'))) !== null) {
            return swal_redirect('Please try again !', $refError);
        }
        $vars = $this->load($request);
        $id = $vars['id'];
        $branch = $vars['branch'];

        if (! $request->has('saveeditbill')) {
            return back();
        }

        // App\Support\DocumentMetal: the lines must be of the bill's metal, which an edit never changes
        // (a Mixed bill — NULL, lines of several metals from before the rule — keeps today's rules)
        if (($metalError = DocumentMetal::editError($vars['roweditbill']->metal_type_id ?? null, (array) $request->input('item_id', []))) !== null) {
            return swal_redirect('Please try again !', $metalError)->withInput();
        }

        // App\Support\BillMetalRate: a bill of a metal other than Gold is priced at its own metal rate (posted as metal_rate)
        $billmetalid = $vars['roweditbill']->metal_type_id ?? null;
        if (($rateError = BillMetalRate::error($billmetalid, $request->input(BillMetalRate::INPUT), $request->input('billtype'), $request->input('billhedgetype'))) !== null) {
            return swal_redirect('Please try again !', $rateError)->withInput();
        }
        $billmetalrate = BillMetalRate::forSave($billmetalid, $request->input(BillMetalRate::INPUT));

        // FTA plan F19: the post is checked, then its VAT and totals are worked out on the server
        // (App\Support\ClassicDocumentInput) — the VAT never comes from the browser
        if (($inputError = ClassicDocumentInput::error($request, 'bill', 'exchangerateeditbill', BillMetalRate::hedgeRate($billmetalid, $request->input(BillMetalRate::INPUT), $request->input('metalozrate', 0)))) !== null) {
            return swal_redirect('Please try again !', $inputError)->withInput();
        }
        ClassicDocumentInput::normalize($request, 'bill', 'exchangerateeditbill', wholesale: true, billId: (int) $id);
        // stones (App\Support\BillStones): the pieces' stone weights add up to their line's
        if (($stoneError = BillStones::requestError($request)) !== null) {
            return swal_redirect('Please try again !', $stoneError)->withInput();
        }

        $vat_rate = (float) cfg('vat_rate');
        $userid = Legacy::userId();

        $producttotalmaking = (array) $request->input('producttotalmaking', []);
        $item_ids = (array) $request->input('item_id', []);
        $productindetailsid = (array) $request->input('productindetailsid', []);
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
        $dnotavailable = (array) $request->input('dnotavailable', []);
        $dgweight = (array) $request->input('dgweight', []);
        $dgweighttag = (array) $request->input('dgweighttag', []);
        $dremarks = (array) $request->input('dremarks', []);
        $dlocation = (array) $request->input('dlocation', []);
        $dbarcode = (array) $request->input('dbarcode', []);
        $did = (array) $request->input('did', []);

        $paymentmethod = (array) $request->input('paymentmethod', []);
        $paymentbank = (array) $request->input('paymentbank', []);
        $paymentamount = (array) $request->input('paymentamount', []);

        $date = todbdate($request->input('date'), date('Y-m-d'));
        $editbillbranch = (int) $request->input('editbillbranch');

        $subtotalmaking = array_sum($producttotalmaking);
        $totalmaking = array_sum($producttotalmaking);
        if ((int) $request->input('billtax') == 1) {
            $totalmaking = $totalmaking * (1 + ($vat_rate / 100));
        }
        // an Unfix document's VAT on the making follows each line's tax code: none on a zero-rated line (App\Support\MakingVat);
        // a hedged one is taxed the same way, on the making only (App\Support\HedgeFixing)
        $totalmaking = MakingVat::fromRequest($request, 'billtype', 'billtax', (float) $subtotalmaking, (float) $totalmaking);

        try {
            DB::transaction(function () use (
                $billmetalid, $billmetalrate, $request, $id, $branch, $userid, $date, $editbillbranch, $subtotalmaking, $totalmaking,
                $producttotalmaking, $item_ids, $productindetailsid, $productdesc, $productpurity, $productqty,
                $productgweight, $productpweight, $productunitmaking, $productsubtotal, $productvat, $producttotal,
                $productbarcodeable, $dproductid, $countrowtypes, $dnotavailable, $dgweight, $dgweighttag, $dremarks,
                $dlocation, $dbarcode, $did, $paymentmethod, $paymentbank, $paymentamount
            ) {
                $billAuditBefore = captureBillState($id);

                // supplier credit applied (App\Support\SupplierCredit): this bill's own effect is left out
                // of the credit available, so it is checked before its rows are rewritten
                $suppliercredit = SupplierCredit::guardClassic($request, (int) $branch, (float) $totalmaking, (int) $id);

                foreach (DB::table('tbl_bill_details')->where('bill_id', $id)->get() as $rowbilldetail) {
                    $rowitemtype = DB::table('tbl_item')->where('id', $rowbilldetail->item_id)->first();

                    if (($rowitemtype->barcodeable ?? null) == 1) {
                        DB::table('tbl_item_barcode')
                            ->where('in_type', 1)
                            ->where('in_ref_details_id', $rowbilldetail->id)
                            ->where('layaway', 0)
                            ->where('available', 0)
                            ->where('soldtoshopify', 0)
                            ->delete();
                    } elseif (($rowitemtype->barcodeable ?? null) == 2) {
                        DB::table('tbl_item_nonbarcode')
                            ->where('item_id', $rowbilldetail->item_id)
                            ->where('branch', $rowbilldetail->branch)
                            ->update([
                                'rem_qty' => DB::raw('rem_qty - '.(float) $rowbilldetail->quantity),
                                'rem_gweight' => DB::raw('rem_gweight - '.(float) $rowbilldetail->gweight),
                                'rem_pweight' => DB::raw('rem_pweight - '.PurityDifference::stockWeight($rowbilldetail)),
                            ]);
                        BillStones::stockOut($rowbilldetail); // its stones out of the stock row too
                    }
                }

                DB::table('tbl_bill_details')->where('bill_id', $id)->delete();

                DB::table('tbl_transaction_currency')->where('billidpaidvat', $id)->delete();

                DB::table('tbl_fix_metal')->where('bill_id', $id)->delete();

                DB::table('tbl_transaction_currency')->where('billidpaid', $id)->delete();

                $updated = DB::table('tbl_bill')->where('id', $id)->update(BillImport::fromClassic($request->all())[0] + [
                    'billtype' => (int) $request->input('billtype'),
                    'billhedgetype' => (int) $request->input('billhedgetype'),
                    'billtax' => (int) $request->input('billtax'),
                    'billrefnumber' => (string) $request->input('billrefnumber'),
                    // "Don't use gold value" (App\Support\NoGoldValue; Unfix W/O Hedge only)
                    NoGoldValue::FIELD => NoGoldValue::forSave($request->boolean(NoGoldValue::FIELD), $request->input('billtype'), $request->input('billhedgetype')),
                    'metalozrate' => (float) $request->input('metalozrate', 0),
                    'metalgrate' => (float) $request->input('metalgrate', 0),
                    'metalexchangerate' => (float) $request->input('metalexchangerate', 0),
                    BillMetalRate::INPUT => $billmetalrate, // App\Support\BillMetalRate (NULL on a Gold / Mixed bill)
                    'date' => $date,
                    'party' => (int) $request->input('party'),
                    'currency' => (int) $request->input('currency'),
                    'exchangerate' => (float) $request->input('exchangerateeditbill', 0),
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
                    'supplier_credit' => $suppliercredit,
                    ...BillStones::requestTotals($request), // stones (App\Support\Stones)
                    ...PurityDifference::requestTotals($request), // App\Support\PurityDifference
                ]);

                // Legacy: if( $update->execute() ) — a prepared update "executes" successfully even when 0 rows change.
                $bill_id = $id;

                for ($i = 0; $i < count($item_ids); $i++) {
                    $lineStones = BillStones::requestLine($request, $i); // stone_weight / stone_rate / stone_value
                    // the stock takes the line in at the item's standard purity, the supplier is owed the actual one (App\Support\PurityDifference)
                    $linePurity = PurityDifference::requestLine($request, $i); // standard_purity / purity_diff / purity_diff_value
                    $stockPurity = PurityDifference::stockPurity($linePurity + ['purity' => $productpurity[$i] ?? 0]);
                    $stockPweight = PurityDifference::stockWeight($linePurity + ['pweight' => $productpweight[$i] ?? 0]);
                    $detailrow = [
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
                        'branch' => $editbillbranch,
                    ] + $lineStones + $linePurity + TaxCodeOverride::columnsFromRequest($request, $i); // FTA plan R1.1: a tax code chosen for the line

                    try {
                        if (($productindetailsid[$i] ?? '') != '') {
                            // Legacy re-inserted the row with its previous id.
                            $bill_id_details = (int) $productindetailsid[$i];
                            DB::table('tbl_bill_details')->insert(['id' => $bill_id_details] + $detailrow);
                        } else {
                            // Legacy read SHOW TABLE STATUS ... Auto_increment before inserting; insertGetId yields the same id.
                            $bill_id_details = DB::table('tbl_bill_details')->insertGetId($detailrow);
                        }
                    } catch (QueryException) {
                        // Legacy: if($insert->execute()) was false — the row (and its barcodes / non-barcode stock) was skipped.
                        continue;
                    }

                    if (($productbarcodeable[$i] ?? null) == 1) {
                        $pieceStones = BillStones::requestPieceWeights($request, BillStones::requestPieceKeys($request, $i), $lineStones['stone_weight']);
                        foreach (array_keys($dproductid, $item_ids[$i] ?? null) as $x) {
                            if ($i != ($countrowtypes[$x] ?? null) || ($dnotavailable[$x] ?? '') == 'readonly') {
                                continue;
                            }

                            $in_type = 1;

                            // the piece's pure weight from its net weight, its stones and their cost (App\Support\BillStones)
                            $pieceColumns = BillStones::pieceColumns($dgweight[$x] ?? 0, $pieceStones[$x] ?? 0.0, $stockPurity, $lineStones['stone_rate']);

                            $barcoderow = [
                                'in_type' => $in_type,
                                'in_ref_id' => $bill_id,
                                'in_ref_details_id' => $bill_id_details,
                                'item_id' => (int) ($item_ids[$i] ?? 0),
                                'description' => (string) ($productdesc[$i] ?? ''),
                                'purity' => $stockPurity,
                                'gweight' => (float) ($dgweight[$x] ?? 0),
                                'gweighttag' => (float) ($dgweighttag[$x] ?? 0),
                                'remarks' => (string) ($dremarks[$x] ?? ''),
                                'location' => (int) ($dlocation[$x] ?? 0),
                                'pweight' => $pieceColumns['pweight'],
                                'stone_weight' => $pieceColumns['stone_weight'],
                                'stone_value' => $pieceColumns['stone_value'],
                                'unitmaking' => (float) ($productunitmaking[$i] ?? 0),
                                'branch' => $editbillbranch,
                            ];

                            try {
                                if (($dbarcode[$x] ?? '') != 'NEW' && ($did[$x] ?? '') != '') {
                                    $dbarcodeval = (string) $dbarcode[$x];
                                    $didval = (int) $did[$x];

                                    DB::table('tbl_item_barcode')->insert(['id' => $didval, 'barcode' => $dbarcodeval] + $barcoderow);
                                } else {
                                    // Legacy: $did = SHOW TABLE STATUS Auto_increment; $dbarcode = generatebarcode($did); insert with both.
                                    $didval = DB::table('tbl_item_barcode')->insertGetId($barcoderow);
                                    $dbarcodeval = generatebarcode($didval);
                                    DB::table('tbl_item_barcode')->where('id', $didval)->update(['barcode' => $dbarcodeval]);
                                }
                            } catch (QueryException) {
                                // Legacy: $insert->execute() failed silently (duplicate id / barcode).
                                continue;
                            }
                        }
                    } elseif (($productbarcodeable[$i] ?? null) == 2) {
                        $count = DB::table('tbl_item_nonbarcode')
                            ->where('item_id', (int) ($item_ids[$i] ?? 0))
                            ->where('branch', $editbillbranch)
                            ->count();

                        if ($count == 1) {
                            nonbarcode_blend_rate((int) ($item_ids[$i] ?? 0), $editbillbranch, (float) ($productgweight[$i] ?? 0), (float) ($productunitmaking[$i] ?? 0));

                            DB::table('tbl_item_nonbarcode')
                                ->where('item_id', (int) ($item_ids[$i] ?? 0))
                                ->where('branch', $editbillbranch)
                                ->update([
                                    'rem_qty' => DB::raw('rem_qty + '.(float) ($productqty[$i] ?? 0)),
                                    'rem_gweight' => DB::raw('rem_gweight + '.(float) ($productgweight[$i] ?? 0)),
                                    'rem_pweight' => DB::raw('rem_pweight + '.$stockPweight),
                                ]);
                        } else {
                            DB::table('tbl_item_nonbarcode')->insert([
                                'item_id' => (int) ($item_ids[$i] ?? 0),
                                'rem_qty' => (float) ($productqty[$i] ?? 0),
                                'rem_gweight' => (float) ($productgweight[$i] ?? 0),
                                'rem_pweight' => $stockPweight,
                                'unitmaking' => (float) ($productunitmaking[$i] ?? 0),
                                'branch' => $editbillbranch,
                            ]);
                        }
                        BillStones::stockIn((int) ($item_ids[$i] ?? 0), (int) $editbillbranch, $lineStones['stone_weight'], $lineStones['stone_rate']); // App\Support\StoneStock
                    }
                }

                // Hedge turns the bill to the other side at its rate (App\Support\HedgeFixing::type()): an Unfix bill
                // Buys (the supplier is owed its price), a Fix bill Sells as the legacy page did (owed the grams)
                if (HedgeFixing::raises($request->input('billtype'), $request->input('billhedgetype'))) {
                    // the document's rounding is absorbed by the fixing: the party keeps the making + VAT exactly (App\Support\HedgeFixing::amount())
                    $amount = HedgeFixing::amount($request->input('totalamountshow', 0), $totalmaking);
                    $memo = 'Bill #'.$bill_id;

                    DocumentFixing::raise('bill', [
                        'fixingrefnumber' => $memo,
                        'metalozrate' => (float) $request->input('metalozrate', 0),
                        'metalgrate' => (float) $request->input('metalgrate', 0),
                        'metalexchangerate' => (float) $request->input('metalexchangerate', 0),
                        'date' => $date,
                        'party' => (int) $request->input('party'),
                        'currency' => (int) $request->input('currency'),
                        'exchangerate' => (float) $request->input('exchangerateeditbill', 0),
                        'memo' => $memo,
                        'pweight' => (float) $request->input('totalpweightshow', 0),
                        'amount' => $amount,
                        'branch' => $editbillbranch,
                        'creator' => $userid,
                        'bill_id' => $bill_id,
                    ], DocumentFixing::requestLines($request), $request->input('billtype'), BillMetalRate::fixingRates($billmetalid, $billmetalrate));
                }

                if (count($paymentmethod) > 0) {
                    for ($i = 0; $i < count($paymentmethod); $i++) {
                        $one = 1;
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

                recordBillAudit($id, 'Edited', $userid, $billAuditBefore);
            });
        } catch (SupplierCreditException $e) {
            return swal_redirect(SupplierCreditException::TITLE, $e->getMessage())->withInput();
        }

        HedgeVoucherMessage::storeFromRequest('tbl_bill', $id, $request); // the hedge voucher message only

        if (count($dproductid) > 0) {
            $type = 1;

            return redirect('/barcodeitemsshow?type='.$type.'&id='.$id);
        }

        return redirect('/viewbills');
    }
}

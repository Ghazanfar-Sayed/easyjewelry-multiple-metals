<?php

namespace App\Http\Controllers\Pages;

use App\Exceptions\SupplierCreditException;
use App\Models\BillNumber;
use App\Support\BillImport;
use App\Support\BillMetalRate;
use App\Support\BillReference;
use App\Support\BillStones;
use App\Support\ClassicDocumentInput;
use App\Support\DocumentFixing;
use App\Support\DocumentMetal;
use App\Support\EInvoiceReceivedForm;
use App\Support\EInvoiceReceivedUi;
use App\Support\FormOnce;
use App\Support\HedgeFixing;
use App\Support\HedgeVoucherMessage;
use App\Support\Legacy;
use App\Support\MakingVat;
use App\Support\Metal;
use App\Support\PurityDifference;
use App\Support\SupplierCredit;
use App\Support\TaxCodeOverride;
use Illuminate\Database\QueryException;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;

/** Port of enterbill.php — "Metal Purchases > Enter Bill" (retail purchase bill with barcode sub-details). */
class EnterbillController extends PageController
{
    public function index(Request $request)
    {
        $sessionbranch = Legacy::sessionBranch();

        // legacy: $branch = $_GET['branch']; (may be missing → the choose-branch modal opens)
        $branch = $request->query('branch');
        validatepermission($sessionbranch, $branch);

        $entersubdetailstype = 1;
        $id = ''; // modalentersubdetails prints $id (undefined on this page in the legacy app)

        // 'branch' is clobbered by the global view composer (Legacy::vars()), so the page branch travels as $pagebranch too
        // e-invoicing W3: opened from a received e-invoice (VAT Filing › Received e-invoices › Create)
        $receivedPrefill = EInvoiceReceivedUi::prefillFor($request->query(EInvoiceReceivedUi::PARAM), 'bill');

        return view('pages.enterbill', compact('branch', 'entersubdetailstype', 'id', 'sessionbranch', 'receivedPrefill') + ['pagebranch' => $branch] + self::billMetalVars($request, $branch));
    }

    /**
     * The bill's metal for the enter pages (App\Support\DocumentMetal, from ?metal=): `billmetal` (int|null —
     * null while it is still to be chosen), `billmetalneeded` (the branch trades several metals and none valid
     * was given), `billmetaloptions` (id => name of the branch's metals) and `billmetalrate` (a non-gold metal's Metal Types
     * rate, the bill's metal rate to start from: App\Support\BillMetalRate; null on Gold). Shared by enterbill1 / enterbillwholesale.
     *
     * @return array{billmetal: int|null, billmetalneeded: bool, billmetaloptions: array<int, string>, billmetalrate: float|null}
     */
    public static function billMetalVars(Request $request, int|string|null $branch): array
    {
        $metal = $request->query('metal');
        $billmetal = DocumentMetal::resolve($branch, $metal);

        return [
            'billmetal' => $billmetal,
            'billmetalneeded' => DocumentMetal::needsChoosing($branch, $metal),
            'billmetaloptions' => DocumentMetal::choices($branch),
            'billmetalrate' => BillMetalRate::default($billmetal),
        ];
    }

    public function store(Request $request)
    {
        // FTA plan F5: the import details (customs declaration, import VAT, country of origin)
        if (($importError = BillImport::fromClassic($request->all())[1]) !== null) {
            return swal_redirect('Please try again !', $importError['message']);
        }

        // FTA plan F10: a supplier's invoice number is entered on one bill only
        if (($refError = BillReference::duplicateError($request->input('party'), $request->input('billrefnumber'), null)) !== null) {
            return swal_redirect('Please try again !', $refError);
        }
        if (! $request->has('saveenterbill')) {
            return back();
        }

        // App\Support\Metal: a branch only takes the items of the metals it trades
        if (($untraded = Metal::untradedItems($request->input('enterbillbranch'), (array) $request->input('item_id', []))) !== []) {
            return swal_redirect('Please try again !', Metal::untradedMessage($request->input('enterbillbranch'), $untraded));
        }
        // App\Support\DocumentMetal: a bill is for one metal (posted as `billmetal`, else the branch's only metal, else its lines')
        [$billmetal, $metalError] = DocumentMetal::forNew($request->input('enterbillbranch'), $request->input(DocumentMetal::INPUT_BILL), (array) $request->input('item_id', []));
        if ($metalError !== null) {
            return swal_redirect('Please try again !', $metalError)->withInput();
        }
        // App\Support\BillMetalRate: a bill of a metal other than Gold is priced at its own metal rate (posted as metal_rate)
        $billmetalid = $billmetal;
        if (($rateError = BillMetalRate::error($billmetalid, $request->input(BillMetalRate::INPUT), $request->input('billtype'), $request->input('billhedgetype'))) !== null) {
            return swal_redirect('Please try again !', $rateError)->withInput();
        }
        $billmetalrate = BillMetalRate::forSave($billmetalid, $request->input(BillMetalRate::INPUT));

        // FTA plan F19: the post is checked, then its VAT and totals are worked out on the server
        // (App\Support\ClassicDocumentInput) — the VAT never comes from the browser
        if (($inputError = ClassicDocumentInput::error($request, 'bill', 'exchangerateenterbill', BillMetalRate::hedgeRate($billmetalid, $request->input(BillMetalRate::INPUT), $request->input('metalozrate', 0)))) !== null) {
            return swal_redirect('Please try again !', $inputError)->withInput();
        }
        ClassicDocumentInput::normalize($request, 'bill', 'exchangerateenterbill');
        // stones (App\Support\BillStones): the pieces' stone weights add up to their line's
        if (($stoneError = BillStones::requestError($request)) !== null) {
            return swal_redirect('Please try again !', $stoneError)->withInput();
        }

        $branch = $request->query('branch');
        validatepermission(Legacy::sessionBranch(), $branch);

        $userid = Legacy::userId();
        $vat_rate = (float) cfg('vat_rate');

        $enterbillbranch = $request->input('enterbillbranch');
        $date = todbdate($request->input('date'));
        $producttotalmaking = (array) $request->input('producttotalmaking', []);
        $item_id = (array) $request->input('item_id', []);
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
        $dproductid = (array) $request->input('dproductid', []);
        $countrowtypes = (array) $request->input('countrowtypes', []);
        $dgweight = (array) $request->input('dgweight', []);
        $dgweighttag = (array) $request->input('dgweighttag', []);
        $dremarks = (array) $request->input('dremarks', []);
        $dlocation = (array) $request->input('dlocation', []);
        $paymentmethod = (array) $request->input('paymentmethod', []);
        $paymentbank = (array) $request->input('paymentbank', []);
        $paymentamount = (array) $request->input('paymentamount', []);

        $totalmaking = array_sum($producttotalmaking);
        if ($request->input('billtax') == 1) {
            $totalmaking = $totalmaking * (1 + ($vat_rate / 100));
        }
        // an Unfix document's VAT on the making follows each line's tax code: none on a zero-rated line (App\Support\MakingVat);
        // a hedged one is taxed the same way, on the making only (App\Support\HedgeFixing)
        $totalmaking = MakingVat::fromRequest($request, 'billtype', 'billtax', (float) array_sum($producttotalmaking), (float) $totalmaking);

        try {
            $bill_id = DB::transaction(function () use (
                $billmetalid, $billmetalrate, $request, $billmetal, $branch, $userid, $enterbillbranch, $date, $producttotalmaking, $totalmaking,
                $item_id, $productdesc, $productpurity, $productqty, $productgweight, $productpweight, $productunitmaking,
                $productsubtotal, $productvat, $producttotal, $productbarcodeable, $dproductid, $countrowtypes,
                $dgweight, $dgweighttag, $dremarks, $dlocation, $paymentmethod, $paymentbank, $paymentamount
            ) {
                // supplier credit applied (App\Support\SupplierCredit), checked with the supplier locked
                $suppliercredit = SupplierCredit::guardClassic($request, (int) $enterbillbranch, (float) $totalmaking);

                $bill_id = BillNumber::take($enterbillbranch, $request->input('billnumber'));

                DB::table('tbl_bill')->insert(BillImport::fromClassic($request->all())[0] + [
                    'id' => $bill_id,
                    'billtype' => $request->input('billtype'),
                    'billhedgetype' => $request->input('billhedgetype'),
                    'billtax' => $request->input('billtax'),
                    'billrefnumber' => (string) $request->input('billrefnumber'),
                    'metalozrate' => (float) $request->input('metalozrate', 0),
                    'metalgrate' => (float) $request->input('metalgrate', 0),
                    'metalexchangerate' => (float) $request->input('metalexchangerate', 0),
                    BillMetalRate::INPUT => $billmetalrate, // App\Support\BillMetalRate (NULL on a Gold / Mixed bill)
                    'date' => $date,
                    'party' => $request->input('party'),
                    'currency' => $request->input('currency'),
                    'exchangerate' => (float) $request->input('exchangerateenterbill', 0),
                    'totalquantity' => (float) $request->input('totalquantityshow', 0),
                    'totalgweight' => (float) $request->input('totalgweightshow', 0),
                    'totalpweight' => (float) $request->input('totalpweightshow', 0),
                    'subtotalmaking' => array_sum($producttotalmaking),
                    'totalmaking' => $totalmaking,
                    'subtotal' => (float) $request->input('subtotalamountshow', 0),
                    'vat' => (float) $request->input('vatamountshow', 0),
                    'roundoff' => (float) $request->input('roundingamount', 0),
                    'total' => (float) $request->input('totalamountshow', 0),
                    'purchaser' => $request->input('billpurchaser'),
                    'supplier_credit' => $suppliercredit,
                    ...BillStones::requestTotals($request), // stones (App\Support\Stones)
                    ...PurityDifference::requestTotals($request), // App\Support\PurityDifference
                    'creator' => $userid,
                    'branch' => $enterbillbranch,
                    'metal_type_id' => $billmetal,
                ]);

                for ($i = 0; $i < count($item_id); $i++) {
                    $lineStones = BillStones::requestLine($request, $i); // stone_weight / stone_rate / stone_value
                    // the stock takes the line in at the item's standard purity, the supplier is owed the actual one (App\Support\PurityDifference)
                    $linePurity = PurityDifference::requestLine($request, $i); // standard_purity / purity_diff / purity_diff_value
                    $stockPurity = PurityDifference::stockPurity($linePurity + ['purity' => $productpurity[$i] ?? 0]);
                    $stockPweight = PurityDifference::stockWeight($linePurity + ['pweight' => $productpweight[$i] ?? 0]);
                    $bill_id_details = DB::table('tbl_bill_details')->insertGetId([
                        'bill_id' => $bill_id,
                        'item_id' => $item_id[$i],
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
                    ] + $lineStones + $linePurity + TaxCodeOverride::columnsFromRequest($request, $i)); // FTA plan R1.1: a tax code chosen for the line

                    if (($productbarcodeable[$i] ?? null) == 1) {
                        $pieceStones = BillStones::requestPieceWeights($request, BillStones::requestPieceKeys($request, $i), $lineStones['stone_weight']);
                        foreach (array_keys($dproductid, $item_id[$i]) as $x) {
                            if ($i != ($countrowtypes[$x] ?? null)) {
                                continue;
                            }

                            $in_type = 1;
                            // the piece's pure weight from its net weight, its stones and their cost (App\Support\BillStones)
                            $pieceColumns = BillStones::pieceColumns($dgweight[$x] ?? 0, $pieceStones[$x] ?? 0.0, $stockPurity, $lineStones['stone_rate']);

                            $barcodeid = DB::table('tbl_item_barcode')->insertGetId([
                                'in_type' => $in_type,
                                'in_ref_id' => $bill_id,
                                'in_ref_details_id' => $bill_id_details,
                                'item_id' => $item_id[$i],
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
                                'branch' => $enterbillbranch,
                            ]);

                            $barcode = generatebarcode($barcodeid);

                            DB::table('tbl_item_barcode')->where('id', $barcodeid)->update(['barcode' => $barcode]);
                        }
                    } elseif (($productbarcodeable[$i] ?? null) == 2) {
                        $selectcheck = DB::table('tbl_item_nonbarcode')
                            ->where('item_id', $item_id[$i])
                            ->where('branch', $enterbillbranch)
                            ->count();

                        if ($selectcheck == 1) {
                            nonbarcode_blend_rate($item_id[$i], $enterbillbranch, (float) ($productgweight[$i] ?? 0), (float) ($productunitmaking[$i] ?? 0));

                            DB::table('tbl_item_nonbarcode')
                                ->where('item_id', $item_id[$i])
                                ->where('branch', $enterbillbranch)
                                ->update([
                                    'rem_qty' => DB::raw('rem_qty + '.(float) ($productqty[$i] ?? 0)),
                                    'rem_gweight' => DB::raw('rem_gweight + '.(float) ($productgweight[$i] ?? 0)),
                                    'rem_pweight' => DB::raw('rem_pweight + '.$stockPweight),
                                ]);
                        } else {
                            DB::table('tbl_item_nonbarcode')->insert([
                                'item_id' => $item_id[$i],
                                'rem_qty' => (float) ($productqty[$i] ?? 0),
                                'rem_gweight' => (float) ($productgweight[$i] ?? 0),
                                'rem_pweight' => $stockPweight,
                                'unitmaking' => (float) ($productunitmaking[$i] ?? 0),
                                'branch' => $enterbillbranch,
                            ]);
                        }
                        BillStones::stockIn((int) $item_id[$i], (int) $enterbillbranch, $lineStones['stone_weight'], $lineStones['stone_rate']); // App\Support\StoneStock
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
                        'party' => $request->input('party'),
                        'currency' => $request->input('currency'),
                        'exchangerate' => (float) $request->input('exchangerateenterbill', 0),
                        'memo' => $memo,
                        'pweight' => (float) $request->input('totalpweightshow', 0),
                        'amount' => $amount,
                        'branch' => $enterbillbranch,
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
                            'method' => $paymentmethod[$i],
                            'date' => $date,
                            'party' => $request->input('party'),
                            'currency' => $request->input('currency'),
                            'memo' => $memo,
                            'transactionrefnumber' => $memo,
                            'bank_account' => $paymentbank[$i] ?? null,
                            'amount' => (float) ($paymentamount[$i] ?? 0),
                            'billidpaid' => $bill_id,
                            'creator' => $userid,
                            'branch' => $branch,
                        ]);
                    }
                }

                recordBillAudit($bill_id, 'Added', $userid);

                return $bill_id;
            });
        } catch (SupplierCreditException $e) {
            FormOnce::release();

            return swal_redirect(SupplierCreditException::TITLE, $e->getMessage())->withInput();
        } catch (QueryException $e) {
            // legacy re-rendered the page in silence: the bill was gone and nothing said so
            report($e);
            FormOnce::release();

            return swal_redirect('Bill not saved', 'The bill could not be saved and nothing was changed. Please enter it again; if this keeps happening, tell your administrator.');
        }

        $to = '/viewbills';
        if (count($dproductid) > 0) {
            $type = 1;

            $to = '/barcodeitemsshow?type='.$type.'&id='.$bill_id;
        }
        // a repeat of this form (EnsureSingleSave) is told the number it was saved under
        FormOnce::done('Bill #'.$bill_id, $to);

        // e-invoicing W3: a bill made from a received e-invoice is linked to it
        HedgeVoucherMessage::storeFromRequest('tbl_bill', $bill_id, $request); // the hedge voucher message only

        return EInvoiceReceivedForm::classicLinked($request, 'bill', (int) $bill_id, redirect($to));
    }
}

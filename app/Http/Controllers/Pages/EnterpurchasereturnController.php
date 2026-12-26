<?php

namespace App\Http\Controllers\Pages;

use App\Support\ClassicDocumentInput;
use App\Support\EInvoiceReceivedForm;
use App\Support\EInvoiceReceivedUi;
use App\Support\Legacy;
use App\Support\MakingVat;
use App\Support\Metal;
use App\Support\PurityDifference;
use App\Support\ReturnMetal;
use App\Support\ReturnNote;
use App\Support\TaxCodeOverride;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;

/** Port of enterpurchasereturn.php — "Metal Purchase Return" entry page. */
class EnterpurchasereturnController extends PageController
{
    public function index(Request $request)
    {
        DB::statement("SET time_zone = '+04:00'");

        $sessionbranch = Legacy::sessionBranch();
        $branch = (int) $request->query('branch', 0);

        validatepermission($sessionbranch, $branch);

        $rowpurchasereturnid = DB::selectOne("SHOW TABLE STATUS LIKE 'tbl_purchase_return'");

        return view('pages.enterpurchasereturn', [
            'branch' => $branch,
            'pagebranch' => $branch, // the '*' view composer overwrites $branch with Legacy::branch(); the view restores it from this
            'rowpurchasereturnid' => $rowpurchasereturnid,
            // e-invoicing W3: opened from a received credit note (VAT Filing › Received e-invoices › Create)
            'receivedPrefill' => EInvoiceReceivedUi::prefillFor($request->query(EInvoiceReceivedUi::PARAM), 'purchasereturn'),
            // App\Support\ReturnMetal (from ?metal=): $purchasereturnmetal / $purchasereturnmetalneeded / $purchasereturnmetaloptions / $purchasereturnmetalrate
        ] + ReturnMetal::createVars(ReturnMetal::PURCHASE, $request, $branch));
    }

    public function store(Request $request)
    {
        DB::statement("SET time_zone = '+04:00'");

        $sessionbranch = Legacy::sessionBranch();
        $branch = (int) $request->query('branch', 0);
        validatepermission($sessionbranch, $branch);

        if (! $request->has('savecreatepurchasereturn')) {
            return back();
        }

        // App\Support\Metal: a branch only takes the items of the metals it trades
        if (($untraded = Metal::untradedItems($request->input('createpurchasereturnbranch'), (array) $request->input('item_id', []))) !== []) {
            return swal_redirect('Please try again !', Metal::untradedMessage($request->input('createpurchasereturnbranch'), $untraded));
        }

        // E-invoicing W0b: the credit note reason code of a self-billed credit note
        if (($noteError = ReturnNote::purchaseReturnError($request->all(), $request->input('party'))) !== null) {
            return swal_redirect('Please try again !', $noteError)->withInput();
        }

        // App\Support\ReturnMetal: a purchase return is for one metal (posted as `purchasereturnmetal`, else the branch's only
        // metal, else its lines' — a barcode line counts with its barcode's item), of its original bill's metal; a non-gold
        // one stores its metal rate (posted as metal_rate)
        [$purchasereturnmetal, $purchasereturnmetalrate, $metalError] = ReturnMetal::classic($request, ReturnMetal::PURCHASE, $request->input('createpurchasereturnbranch'));
        if ($metalError !== null) {
            return swal_redirect('Please try again !', $metalError)->withInput();
        }

        // FTA plan F19: the post is checked, then its VAT and totals are worked out on the server
        // (App\Support\ClassicDocumentInput) — the VAT never comes from the browser
        if (($inputError = ClassicDocumentInput::error($request, 'purchasereturn', 'exchangeratecreatepurchasereturn')) !== null) {
            return swal_redirect('Please try again !', $inputError)->withInput();
        }
        ClassicDocumentInput::normalize($request, 'purchasereturn', 'exchangeratecreatepurchasereturn');

        $vat_rate = (float) cfg('vat_rate');

        $producttotalmaking = (array) $request->input('producttotalmaking', []);
        $subtotalmaking = array_sum($producttotalmaking);
        $totalmaking = array_sum($producttotalmaking);
        if ((int) $request->input('purchasereturntax') == 1) {
            $totalmaking = $totalmaking * (1 + ($vat_rate / 100));
        }
        // an Unfix document's VAT on the making follows each line's tax code: none on a zero-rated line (App\Support\MakingVat)
        $totalmaking = MakingVat::fromRequest($request, 'purchasereturntype', 'purchasereturntax', (float) $subtotalmaking, (float) $totalmaking);

        $createbranch = (int) $request->input('createpurchasereturnbranch');

        $item_id = (array) $request->input('item_id', []);
        $productdetailsid = (array) $request->input('productdetailsid', []);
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

        $purchasereturn_id = DB::transaction(function () use (
            $purchasereturnmetal, $purchasereturnmetalrate, $request, $subtotalmaking, $totalmaking, $createbranch, $item_id, $productdetailsid, $productdesc,
            $productpurity, $productqty, $productgweight, $productpweight, $productunitmaking, $producttotalmaking,
            $productsubtotal, $productvat, $producttotal, $productbarcodeable
        ) {
            $purchasereturn_id = DB::table('tbl_purchase_return')->insertGetId([
                'purchasereturntype' => (int) $request->input('purchasereturntype'),
                'purchasereturntax' => (int) $request->input('purchasereturntax'),
                'purchasereturnrefnumber' => (string) $request->input('purchasereturnrefnumber', ''),
                ...ReturnNote::noteColumns('bill', $request->all(), $request->input('party')),
                'metalozrate' => (float) $request->input('metalozrate', 0),
                'metalgrate' => (float) $request->input('metalgrate', 0),
                'metalexchangerate' => (float) $request->input('metalexchangerate', 0),
                'metal_type_id' => $purchasereturnmetal, // App\Support\ReturnMetal (NULL = Mixed)
                'metal_rate' => $purchasereturnmetalrate, // App\Support\PurchaseReturnMetalRate (NULL on a Gold / Mixed return)
                'date' => todbdate($request->input('date')),
                'party' => (int) $request->input('party'),
                'currency' => (int) $request->input('currency'),
                'exchangerate' => (float) $request->input('exchangeratecreatepurchasereturn', 0),
                'totalquantity' => (float) $request->input('totalquantityshow', 0),
                'totalgweight' => (float) $request->input('totalgweightshow', 0),
                'totalpweight' => (float) $request->input('totalpweightshow', 0),
                ...PurityDifference::requestTotals($request), // App\Support\PurityDifference
                'subtotalmaking' => $subtotalmaking,
                'totalmaking' => $totalmaking,
                'subtotal' => (float) $request->input('subtotalamountshow', 0),
                'vat' => (float) $request->input('vatamountshow', 0),
                'roundoff' => (float) $request->input('roundingamount', 0),
                'total' => (float) $request->input('totalamountshow', 0),
                'creator' => Legacy::userId(),
                'branch' => $createbranch,
            ]);

            for ($i = 0; $i < count($item_id); $i++) {
                // the supplier is debited the actual purity, the stock gives the line out at the one it is held at (App\Support\PurityDifference)
                $linePurity = PurityDifference::requestLine($request, $i); // standard_purity / purity_diff / purity_diff_value
                $stockPweight = PurityDifference::stockWeight($linePurity + ['pweight' => $productpweight[$i] ?? 0]);
                $details_id = DB::table('tbl_purchase_return_details')->insertGetId([
                    'purchasereturn_id' => $purchasereturn_id,
                    'item_id' => (int) ($item_id[$i] ?? 0),
                    'item_details_id' => (int) ($productdetailsid[$i] ?? 0),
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
                    'branch' => $createbranch,
                ] + $linePurity + TaxCodeOverride::columnsFromRequest($request, $i)); // FTA plan R1.1: a tax code chosen for the line

                if (($productbarcodeable[$i] ?? null) == 1) {
                    $out_type = 6;

                    DB::table('tbl_item_barcode')->where('id', (int) $productdetailsid[$i])->update([
                        'out_type' => $out_type,
                        'out_ref_id' => $purchasereturn_id,
                        'out_ref_details_id' => $details_id,
                    ]);

                    DB::table('tbl_item_barcode')->where('id', (int) $productdetailsid[$i])->update(['available' => 1]);
                } elseif (($productbarcodeable[$i] ?? null) == 2) {
                    $count = DB::table('tbl_item_nonbarcode')
                        ->where('item_id', (int) $item_id[$i])
                        ->where('branch', $createbranch)
                        ->count();

                    if ($count == 1) {
                        DB::table('tbl_item_nonbarcode')
                            ->where('item_id', (int) $item_id[$i])
                            ->where('branch', $createbranch)
                            ->update([
                                'rem_qty' => DB::raw('rem_qty - '.(float) ($productqty[$i] ?? 0)),
                                'rem_gweight' => DB::raw('rem_gweight - '.(float) ($productgweight[$i] ?? 0)),
                                'rem_pweight' => DB::raw('rem_pweight - '.$stockPweight),
                            ]);
                    } else {
                        DB::table('tbl_item_nonbarcode')->insert([
                            'item_id' => (int) $item_id[$i],
                            'rem_qty' => -1 * (float) ($productqty[$i] ?? 0),
                            'rem_gweight' => -1 * (float) ($productgweight[$i] ?? 0),
                            'rem_pweight' => -1 * $stockPweight,
                            'unitmaking' => fetchnonbarcodemakingrate((int) $item_id[$i], $createbranch),
                            'branch' => $createbranch,
                        ]);
                    }
                }
            }

            recordPurchaseReturnAudit($purchasereturn_id, 'Added', Legacy::userId());

            return $purchasereturn_id;
        });

        // e-invoicing W3: a purchase return made from a received credit note is linked to it
        if ((int) $request->input('purchasereturntype') == 1) {
            return EInvoiceReceivedForm::classicLinked($request, 'purchasereturn', (int) $purchasereturn_id, redirect('/bill?type=2&id='.$purchasereturn_id));
        }

        return EInvoiceReceivedForm::classicLinked($request, 'purchasereturn', (int) $purchasereturn_id, redirect('/viewpurchasereturns'));
    }
}

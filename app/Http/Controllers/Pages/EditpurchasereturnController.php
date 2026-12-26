<?php

namespace App\Http\Controllers\Pages;

use App\Support\ClassicDocumentInput;
use App\Support\DocumentMetal;
use App\Support\Legacy;
use App\Support\MakingVat;
use App\Support\Metal;
use App\Support\PurityDifference;
use App\Support\ReturnMetal;
use App\Support\ReturnNote;
use App\Support\TaxCodeOverride;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/** Port of editpurchasereturn.php — edit an existing "Metal Purchase Return". */
class EditpurchasereturnController extends PageController
{
    public function index(Request $request)
    {
        DB::statement("SET time_zone = '+04:00'");

        $sessionbranch = Legacy::sessionBranch();
        $id = (int) $request->query('id', 0);

        $roweditpurchasereturn = DB::table('tbl_purchase_return')->where('id', $id)->first();

        $branch = (int) ($roweditpurchasereturn->branch ?? 0);

        validatepermission($sessionbranch, $branch);

        $details = [];
        foreach (DB::table('tbl_purchase_return_details')->where('purchasereturn_id', $id)->get() as $roweditpurchasereturndetails) {
            $details[] = [
                'row' => $roweditpurchasereturndetails,
                'item' => DB::table('tbl_item')->where('id', $roweditpurchasereturndetails->item_id)->first(),
            ];
        }

        return view('pages.editpurchasereturn', [
            'id' => $id,
            'branch' => $branch,
            'pagebranch' => $branch, // the '*' view composer overwrites $branch with Legacy::branch(); the view restores it from this
            'roweditpurchasereturn' => $roweditpurchasereturn,
            'details' => $details,
            // App\Support\ReturnMetal: only the barcodes / non-barcode items of the return's metal are offered (a Mixed return: every traded metal)
            'availableitems' => $this->getavailableitemseditpurchasereturn($id, $branch, DocumentMetal::stored($roweditpurchasereturn->metal_type_id ?? null)),
            // $purchasereturnmetal (null = Mixed) / $purchasereturnmetallabel / $purchasereturnmetaloptions / $purchasereturnmetalrate
        ] + ReturnMetal::storedVars(ReturnMetal::PURCHASE, $roweditpurchasereturn));
    }

    /**
     * Legacy getavailableitemseditpurchasereturn($pdo,$id); $metal (added): only the stock barcodes / non-barcode items of
     * the return's metal (App\Support\DocumentMetal; null = Mixed, no filter). The return's own lines are always listed.
     */
    private function getavailableitemseditpurchasereturn(int $id, int|string|null $branch = null, ?int $metal = null): string
    {
        $output = '';

        foreach (DB::table('tbl_purchase_return_details')->where('purchasereturn_id', $id)->get() as $roweditpurchasereturndetails) {
            $rowitem = DB::table('tbl_item_barcode')->where('id', $roweditpurchasereturndetails->item_details_id)->first();

            $output .= '<option value="'.($rowitem->id ?? '').'">'.($rowitem->barcode ?? '').'</option>';
        }

        foreach (DB::table('tbl_item_barcode')->where('gweight', '!=', 0)->where('available', 0)->when(Metal::tradedItemIds($branch), fn ($q, $ids) => $q->whereIn('item_id', $ids))->when($metal !== null, fn ($q) => DocumentMetal::whereLineItems($q, $metal))->get() as $rowavailablebarcodes) {
            $output .= '<option value="'.$rowavailablebarcodes->id.'">'.$rowavailablebarcodes->barcode.'</option>';
        }

        foreach (DocumentMetal::whereItems(Metal::whereTraded(DB::table('tbl_item')->where('barcodeable', 2), $branch), $metal)->get() as $rownonbarcode) {
            $output .= '<option  value="0'.$rownonbarcode->id.'">*'.$rownonbarcode->item_code.'*</option>';
        }

        return $output;
    }

    public function store(Request $request)
    {
        DB::statement("SET time_zone = '+04:00'");

        $sessionbranch = Legacy::sessionBranch();
        $id = (int) $request->query('id', 0);

        $roweditpurchasereturn = DB::table('tbl_purchase_return')->where('id', $id)->first();
        $branch = (int) ($roweditpurchasereturn->branch ?? 0);
        validatepermission($sessionbranch, $branch);

        if (! $request->has('saveeditpurchasereturn')) {
            return back();
        }

        // E-invoicing W0b: the credit note reason code of a self-billed credit note
        if (($noteError = ReturnNote::purchaseReturnError($request->all(), $request->input('party'))) !== null) {
            return swal_redirect('Please try again !', $noteError)->withInput();
        }

        // App\Support\ReturnMetal: the lines (a barcode line: its barcode's item) must be of the return's metal, which an
        // edit never changes (a Mixed return — NULL — keeps today's rules), and of its original bill's metal; a non-gold one
        // stores its metal rate (posted as metal_rate; not posted: the stored one is kept)
        [, $purchasereturnmetalrate, $metalError] = ReturnMetal::classic($request, ReturnMetal::PURCHASE, $branch, $roweditpurchasereturn ?? (object) ['metal_type_id' => null]);
        if ($metalError !== null) {
            return swal_redirect('Please try again !', $metalError)->withInput();
        }

        // FTA plan F19: the post is checked, then its VAT and totals are worked out on the server
        // (App\Support\ClassicDocumentInput) — the VAT never comes from the browser
        if (($inputError = ClassicDocumentInput::error($request, 'purchasereturn', 'exchangerateeditpurchasereturn')) !== null) {
            return swal_redirect('Please try again !', $inputError)->withInput();
        }
        ClassicDocumentInput::normalize($request, 'purchasereturn', 'exchangerateeditpurchasereturn', vatOnMaking: true);

        $vat_rate = (float) cfg('vat_rate');

        $producttotalmaking = (array) $request->input('producttotalmaking', []);
        $subtotalmaking = array_sum($producttotalmaking);
        $totalmaking = array_sum($producttotalmaking);
        if ((int) $request->input('purchasereturntax') == 1) {
            $totalmaking = $totalmaking * (1 + ($vat_rate / 100));
        }
        // an Unfix document's VAT on the making follows each line's tax code: none on a zero-rated line (App\Support\MakingVat)
        $totalmaking = MakingVat::fromRequest($request, 'purchasereturntype', 'purchasereturntax', (float) $subtotalmaking, (float) $totalmaking);

        $editbranch = (int) $request->input('editpurchasereturnbranch');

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

        DB::transaction(function () use (
            $purchasereturnmetalrate, $request, $id, $subtotalmaking, $totalmaking, $editbranch, $item_id, $productdetailsid, $productdesc,
            $productpurity, $productqty, $productgweight, $productpweight, $productunitmaking, $producttotalmaking,
            $productsubtotal, $productvat, $producttotal, $productbarcodeable
        ) {
            $purchaseReturnAuditBefore = capturePurchaseReturnState($id);

            // Reverse the stock effect of the existing detail rows.
            foreach (DB::table('tbl_purchase_return_details')->where('purchasereturn_id', $id)->get() as $rowpurchasereturndetail) {
                $rowitembarcodeable = DB::table('tbl_item')->where('id', $rowpurchasereturndetail->item_id)->first();

                if (($rowitembarcodeable->barcodeable ?? null) == 1) {
                    $zero = 0;

                    DB::table('tbl_item_barcode')->where('id', $rowpurchasereturndetail->item_details_id)->update([
                        'out_type' => $zero,
                        'out_ref_id' => $zero,
                        'out_ref_details_id' => $zero,
                        'available' => $zero,
                    ]);
                } elseif (($rowitembarcodeable->barcodeable ?? null) == 2) {
                    // back at the rate it left at: the line's making is what the supplier credited, not the stock's rate, so the rate is left alone (nonbarcode_blend_rate())
                    DB::table('tbl_item_nonbarcode')
                        ->where('item_id', $rowpurchasereturndetail->item_id)
                        ->where('branch', $rowpurchasereturndetail->branch)
                        ->update([
                            'rem_qty' => DB::raw('rem_qty + '.(float) $rowpurchasereturndetail->quantity),
                            'rem_gweight' => DB::raw('rem_gweight + '.(float) $rowpurchasereturndetail->gweight),
                            'rem_pweight' => DB::raw('rem_pweight + '.PurityDifference::stockWeight($rowpurchasereturndetail)),
                        ]);
                }
            }

            DB::table('tbl_purchase_return_details')->where('purchasereturn_id', $id)->delete();

            // Legacy deleted the VAT payments by purchasereturnidpaidvat, a column that does not
            // exist (the statement failed silently under PDO); skip it rather than abort the save.
            if (Schema::hasColumn('tbl_transaction_currency', 'purchasereturnidpaidvat')) {
                DB::table('tbl_transaction_currency')->where('purchasereturnidpaidvat', $id)->delete();
            }

            DB::table('tbl_purchase_return')->where('id', $id)->update([
                'purchasereturntype' => (int) $request->input('purchasereturntype'),
                'purchasereturntax' => (int) $request->input('purchasereturntax'),
                'purchasereturnrefnumber' => (string) $request->input('purchasereturnrefnumber', ''),
                ...ReturnNote::noteColumns('bill', $request->all(), $request->input('party')),
                'metalozrate' => (float) $request->input('metalozrate', 0),
                'metalgrate' => (float) $request->input('metalgrate', 0),
                'metalexchangerate' => (float) $request->input('metalexchangerate', 0),
                'metal_rate' => $purchasereturnmetalrate, // App\Support\PurchaseReturnMetalRate (NULL on a Gold / Mixed return); metal_type_id never changes
                'date' => todbdate($request->input('date')),
                'party' => (int) $request->input('party'),
                'currency' => (int) $request->input('currency'),
                'exchangerate' => (float) $request->input('exchangerateeditpurchasereturn', 0),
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
            ]);

            for ($i = 0; $i < count($item_id); $i++) {
                // the supplier is debited the actual purity, the stock gives the line out at the one it is held at (App\Support\PurityDifference)
                $linePurity = PurityDifference::requestLine($request, $i); // standard_purity / purity_diff / purity_diff_value
                $stockPweight = PurityDifference::stockWeight($linePurity + ['pweight' => $productpweight[$i] ?? 0]);
                $details_id = DB::table('tbl_purchase_return_details')->insertGetId([
                    'purchasereturn_id' => $id,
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
                    'branch' => $editbranch,
                ] + $linePurity + TaxCodeOverride::columnsFromRequest($request, $i)); // FTA plan R1.1: a tax code chosen for the line

                if (($productbarcodeable[$i] ?? null) == 1) {
                    $out_type = 6;

                    DB::table('tbl_item_barcode')->where('id', (int) $productdetailsid[$i])->update([
                        'out_type' => $out_type,
                        'out_ref_id' => $id,
                        'out_ref_details_id' => $details_id,
                    ]);

                    DB::table('tbl_item_barcode')->where('id', (int) $productdetailsid[$i])->update(['available' => 1]);
                } elseif (($productbarcodeable[$i] ?? null) == 2) {
                    $count = DB::table('tbl_item_nonbarcode')
                        ->where('item_id', (int) $item_id[$i])
                        ->where('branch', $editbranch)
                        ->count();

                    if ($count == 1) {
                        DB::table('tbl_item_nonbarcode')
                            ->where('item_id', (int) $item_id[$i])
                            ->where('branch', $editbranch)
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
                            'unitmaking' => fetchnonbarcodemakingrate((int) $item_id[$i], $editbranch),
                            'branch' => $editbranch,
                        ]);
                    }
                }
            }

            recordPurchaseReturnAudit($id, 'Edited', Legacy::userId(), $purchaseReturnAuditBefore);
        });

        $purchasereturn_id = $id;

        if ((int) $request->input('purchasereturntype') == 1) {
            return redirect('/bill?type=2&id='.$purchasereturn_id);
        }

        return redirect('/viewpurchasereturns');
    }
}

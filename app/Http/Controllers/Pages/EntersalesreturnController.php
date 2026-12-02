<?php

namespace App\Http\Controllers\Pages;

use App\Support\ClassicDocumentInput;
use App\Support\EInvoiceReceivedForm;
use App\Support\EInvoiceReceivedUi;
use App\Support\Legacy;
use App\Support\MakingVat;
use App\Support\Metal;
use App\Support\ReturnMetal;
use App\Support\ReturnNote;
use App\Support\TaxCodeOverride;
use Illuminate\Database\QueryException;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;

/** Port of entersalesreturn.php — "Enter Sales Return" (subtotal-driven making). */
class EntersalesreturnController extends PageController
{
    public function index(Request $request)
    {
        DB::statement("SET time_zone = '+04:00'");

        $branch = $this->branchFromRequest();

        $entersubdetailstype = 7;
        $id = ''; // modals/modalentersubdetails.php echoed $id (undefined on the enter pages)

        $rowsalesreturnid = DB::select("SHOW TABLE STATUS LIKE 'tbl_sales_return'")[0] ?? null;

        // e-invoicing W3: opened from a received self-billed credit note (VAT Filing › Received e-invoices › Create)
        $receivedPrefill = EInvoiceReceivedUi::prefillFor($request->query(EInvoiceReceivedUi::PARAM), 'salesreturn');

        // App\Support\ReturnMetal (from ?metal=): $salesreturnmetal / $salesreturnmetalneeded / $salesreturnmetaloptions / $salesreturnmetalrate
        return view('pages.entersalesreturn', compact('branch', 'entersubdetailstype', 'id', 'rowsalesreturnid', 'receivedPrefill') + ['pagebranch' => $branch] + ReturnMetal::createVars(ReturnMetal::SALES, $request, $branch));
    }

    /** isset($_POST['saveentersalesreturn']) */
    public function store(Request $request)
    {
        // FTA plan F7: a tax credit note names its original invoice and credits no more than it sold
        if (($noteError = ReturnNote::salesReturnError($request->all(), $request->input('party'), null)) !== null) {
            return swal_redirect('Please try again !', $noteError);
        }
        DB::statement("SET time_zone = '+04:00'");

        $this->branchFromRequest();

        if (! $request->has('saveentersalesreturn')) {
            return back();
        }

        // App\Support\Metal: a branch only takes the items of the metals it trades
        if (($untraded = Metal::untradedItems($request->input('entersalesreturnbranch'), (array) $request->input('item_id', []))) !== []) {
            return swal_redirect('Please try again !', Metal::untradedMessage($request->input('entersalesreturnbranch'), $untraded));
        }
        // App\Support\ReturnMetal: a sales return is for one metal (posted as `salesreturnmetal`, else the branch's only metal,
        // else its lines'), of its original invoice's metal; a non-gold one stores its metal rate (posted as metal_rate)
        [$salesreturnmetal, $salesreturnmetalrate, $metalError] = ReturnMetal::classic($request, ReturnMetal::SALES, $request->input('entersalesreturnbranch'));
        if ($metalError !== null) {
            return swal_redirect('Please try again !', $metalError)->withInput();
        }
        // FTA plan F19: the post is checked, then its VAT and totals are worked out on the server
        // (App\Support\ClassicDocumentInput) — the VAT never comes from the browser
        if (($inputError = ClassicDocumentInput::error($request, 'salesreturn', 'exchangerateentersalesreturn')) !== null) {
            return swal_redirect('Please try again !', $inputError)->withInput();
        }
        ClassicDocumentInput::normalize($request, 'salesreturn', 'exchangerateentersalesreturn');

        $vat_rate = (float) cfg('vat_rate');
        $url = '/viewsalesreturns';
        $savedId = 0;

        try {
            DB::transaction(function () use ($salesreturnmetal, $salesreturnmetalrate, $request, $vat_rate, &$url, &$savedId) {
                $item_id = (array) $request->input('item_id', []);
                $productdesc = (array) $request->input('productdesc', []);
                $productpurity = (array) $request->input('productpurity', []);
                $productqty = (array) $request->input('productqty', []);
                $productgweight = (array) $request->input('productgweight', []);
                $productpweight = (array) $request->input('productpweight', []);
                $productunitmaking = (array) $request->input('productunitmaking', []);
                $producttotalmaking = (array) $request->input('producttotalmaking', []);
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

                $entersalesreturnbranch = (int) $request->input('entersalesreturnbranch');

                $subtotalmaking = array_sum(array_map('floatval', $producttotalmaking));
                $totalmaking = $subtotalmaking;
                if ((int) $request->input('salesreturntax') == 1) {
                    $totalmaking = $totalmaking * (1 + ($vat_rate / 100));
                }
                // an Unfix document's VAT on the making follows each line's tax code: none on a zero-rated line (App\Support\MakingVat)
                $totalmaking = MakingVat::fromRequest($request, 'salesreturntype', 'salesreturntax', (float) $subtotalmaking, (float) $totalmaking);

                $salesreturn_id = DB::table('tbl_sales_return')->insertGetId([
                    'salesreturntype' => (int) $request->input('salesreturntype'),
                    'salesreturntax' => (int) $request->input('salesreturntax'),
                    'salesreturnrefnumber' => (string) $request->input('salesreturnrefnumber', ''),
                    ...ReturnNote::noteColumns('invoice', $request->all(), $request->input('party')),
                    'metalozrate' => (float) $request->input('metalozrate', 0),
                    'metalgrate' => (float) $request->input('metalgrate', 0),
                    'metalexchangerate' => (float) $request->input('metalexchangerate', 0),
                    'metal_type_id' => $salesreturnmetal, // App\Support\ReturnMetal (NULL = Mixed)
                    'metal_rate' => $salesreturnmetalrate, // App\Support\SalesReturnMetalRate (NULL on a Gold / Mixed return)
                    'date' => todbdate($request->input('date'), '1970-01-01'),
                    'party' => (int) $request->input('party'),
                    'currency' => (int) $request->input('currency'),
                    'exchangerate' => (float) $request->input('exchangerateentersalesreturn', 0),
                    'totalquantity' => (float) $request->input('totalquantityshow', 0),
                    'totalgweight' => (float) $request->input('totalgweightshow', 0),
                    'totalpweight' => (float) $request->input('totalpweightshow', 0),
                    'subtotalmaking' => $subtotalmaking,
                    'totalmaking' => $totalmaking,
                    'subtotal' => (float) $request->input('subtotalamountshow', 0),
                    'vat' => (float) $request->input('vatamountshow', 0),
                    'roundoff' => (float) $request->input('roundingamount', 0),
                    'total' => (float) $request->input('totalamountshow', 0),
                    'creator' => Legacy::userId(),
                    'branch' => $entersalesreturnbranch,
                ]);

                for ($i = 0; $i < count($item_id); $i++) {
                    $salesreturn_id_details = DB::table('tbl_sales_return_details')->insertGetId([
                        'salesreturn_id' => $salesreturn_id,
                        'item_id' => (int) $item_id[$i],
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
                        'branch' => $entersalesreturnbranch,
                    ] + TaxCodeOverride::columnsFromRequest($request, $i)); // FTA plan R1.1: a tax code chosen for the line

                    if (($productbarcodeable[$i] ?? null) == 1) {
                        foreach (array_keys($dproductid, $item_id[$i]) as $x) {
                            if ($i != ($countrowtypes[$x] ?? null)) {
                                continue;
                            }

                            $in_type = 7;
                            $pweight = (float) ($dgweight[$x] ?? 0) * (float) ($productpurity[$i] ?? 0);

                            $barcodeid = DB::table('tbl_item_barcode')->insertGetId([
                                'in_type' => $in_type,
                                'in_ref_id' => $salesreturn_id,
                                'in_ref_details_id' => $salesreturn_id_details,
                                'item_id' => (int) $item_id[$i],
                                'description' => (string) ($productdesc[$i] ?? ''),
                                'purity' => (float) ($productpurity[$i] ?? 0),
                                'gweight' => (float) ($dgweight[$x] ?? 0),
                                'gweighttag' => (float) ($dgweighttag[$x] ?? 0),
                                'remarks' => (string) ($dremarks[$x] ?? ''),
                                'location' => (int) ($dlocation[$x] ?? 0),
                                'pweight' => $pweight,
                                'unitmaking' => (float) ($productunitmaking[$i] ?? 0),
                                'branch' => $entersalesreturnbranch,
                            ]);

                            DB::table('tbl_item_barcode')->where('id', $barcodeid)->update([
                                'barcode' => generatebarcode($barcodeid),
                            ]);
                        }
                    } elseif (($productbarcodeable[$i] ?? null) == 2) {
                        $count = DB::table('tbl_item_nonbarcode')
                            ->where('item_id', (int) $item_id[$i])
                            ->where('branch', $entersalesreturnbranch)
                            ->count();

                        if ($count == 1) {
                            nonbarcode_blend_rate((int) $item_id[$i], $entersalesreturnbranch, (float) ($productgweight[$i] ?? 0), (float) ($productunitmaking[$i] ?? 0));

                            DB::update(
                                'update tbl_item_nonbarcode set rem_qty = rem_qty + ?, rem_gweight = rem_gweight + ?, rem_pweight = rem_pweight + ? where item_id = ? and branch = ?',
                                [(float) ($productqty[$i] ?? 0), (float) ($productgweight[$i] ?? 0), (float) ($productpweight[$i] ?? 0), (int) $item_id[$i], $entersalesreturnbranch]
                            );
                        } else {
                            DB::table('tbl_item_nonbarcode')->insert([
                                'item_id' => (int) $item_id[$i],
                                'rem_qty' => (float) ($productqty[$i] ?? 0),
                                'rem_gweight' => (float) ($productgweight[$i] ?? 0),
                                'rem_pweight' => (float) ($productpweight[$i] ?? 0),
                                'unitmaking' => (float) ($productunitmaking[$i] ?? 0),
                                'branch' => $entersalesreturnbranch,
                            ]);
                        }
                    }
                }

                recordSalesReturnAudit($salesreturn_id, 'Added', Legacy::userId());
                $savedId = (int) $salesreturn_id;

                if (count($dproductid) > 0) {
                    $type = 7;
                    $url = '/barcodeitemsshow?type='.$type.'&id='.$salesreturn_id;
                } else {
                    $url = '/viewsalesreturns';
                }
            });
        } catch (QueryException) {
            // Legacy: a failed insert simply re-rendered the page.
            return back();
        }

        // e-invoicing W3: a sales return made from a received self-billed credit note is linked to it
        return EInvoiceReceivedForm::classicLinked($request, 'salesreturn', $savedId, redirect($url));
    }
}

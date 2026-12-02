<?php

namespace App\Http\Controllers\Pages;

use App\Support\ClassicDocumentInput;
use App\Support\Legacy;
use App\Support\MakingVat;
use App\Support\ReturnMetal;
use App\Support\ReturnNote;
use App\Support\TaxCodeOverride;
use Illuminate\Database\QueryException;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;

/** Port of editsalesreturn.php — "Edit Sales Return". */
class EditsalesreturnController extends PageController
{
    public function index(Request $request)
    {
        DB::statement("SET time_zone = '+04:00'");

        $id = (int) $request->query('id');

        $roweditsalesreturn = DB::table('tbl_sales_return')->where('id', $id)->first();
        if (! $roweditsalesreturn) {
            abort(404);
        }

        $branch = (int) $roweditsalesreturn->branch;

        validatepermission(Legacy::sessionBranch(), $branch);

        $entersubdetailstype = 77;

        // Detail rows + the barcodeable/taxable flags of their items (used by the page JS).
        $details = [];
        foreach (DB::table('tbl_sales_return_details')->where('salesreturn_id', $id)->get() as $roweditsalesreturndetails) {
            $rowitembarcodeable = DB::table('tbl_item')->where('id', (int) $roweditsalesreturndetails->item_id)->first();
            $details[] = ['row' => $roweditsalesreturndetails, 'item' => $rowitembarcodeable];
        }

        // App\Support\ReturnMetal: $salesreturnmetal (null = Mixed) / $salesreturnmetallabel / $salesreturnmetaloptions / $salesreturnmetalrate
        return view('pages.editsalesreturn', compact('id', 'roweditsalesreturn', 'branch', 'entersubdetailstype', 'details') + ReturnMetal::storedVars(ReturnMetal::SALES, $roweditsalesreturn));
    }

    /** isset($_POST['saveeditsalesreturn']) */
    public function store(Request $request)
    {
        // FTA plan F7: a tax credit note names its original invoice and credits no more than it sold
        if (($noteError = ReturnNote::salesReturnError($request->all(), $request->input('party'), (int) $request->query('id'))) !== null) {
            return swal_redirect('Please try again !', $noteError);
        }
        DB::statement("SET time_zone = '+04:00'");

        $id = (int) $request->query('id');

        $roweditsalesreturn = DB::table('tbl_sales_return')->where('id', $id)->first();
        if (! $roweditsalesreturn) {
            abort(404);
        }

        validatepermission(Legacy::sessionBranch(), (int) $roweditsalesreturn->branch);

        if (! $request->has('saveeditsalesreturn')) {
            return back();
        }

        // App\Support\ReturnMetal: the lines must be of the return's metal, which an edit never changes (a Mixed return —
        // NULL, lines of several metals from before the rule — keeps today's rules), and of its original invoice's metal;
        // a non-gold one stores its metal rate (posted as metal_rate; not posted: the stored one is kept)
        [, $salesreturnmetalrate, $metalError] = ReturnMetal::classic($request, ReturnMetal::SALES, $roweditsalesreturn->branch, $roweditsalesreturn);
        if ($metalError !== null) {
            return swal_redirect('Please try again !', $metalError)->withInput();
        }

        // FTA plan F19: the post is checked, then its VAT and totals are worked out on the server
        // (App\Support\ClassicDocumentInput) — the VAT never comes from the browser
        if (($inputError = ClassicDocumentInput::error($request, 'salesreturn', 'exchangerateeditsalesreturn')) !== null) {
            return swal_redirect('Please try again !', $inputError)->withInput();
        }
        ClassicDocumentInput::normalize($request, 'salesreturn', 'exchangerateeditsalesreturn');

        $vat_rate = (float) cfg('vat_rate');
        $url = '/viewsalesreturns';

        try {
            DB::transaction(function () use ($salesreturnmetalrate, $request, $id, $vat_rate, &$url) {
                $salesReturnAuditBefore = captureSalesReturnState($id);

                // Undo the stock effect of the existing detail rows.
                foreach (DB::table('tbl_sales_return_details')->where('salesreturn_id', $id)->get() as $rowsalesreturndetail) {
                    $rowitemtype = DB::table('tbl_item')->where('id', (int) $rowsalesreturndetail->item_id)->first();

                    if ($rowitemtype && (int) $rowitemtype->barcodeable == 1) {
                        DB::table('tbl_item_barcode')->where('in_type', 7)->where('in_ref_details_id', $rowsalesreturndetail->id)->delete();
                    } elseif ($rowitemtype && (int) $rowitemtype->barcodeable == 2) {
                        DB::update(
                            'update tbl_item_nonbarcode set rem_qty = rem_qty - ?, rem_gweight = rem_gweight - ?, rem_pweight = rem_pweight - ? where item_id = ? and branch = ?',
                            [(float) $rowsalesreturndetail->quantity, (float) $rowsalesreturndetail->gweight, (float) $rowsalesreturndetail->pweight, (int) $rowsalesreturndetail->item_id, (int) $rowsalesreturndetail->branch]
                        );
                    }
                }

                DB::table('tbl_sales_return_details')->where('salesreturn_id', $id)->delete();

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

                $editsalesreturnbranch = (int) $request->input('editsalesreturnbranch');

                $subtotalmaking = array_sum(array_map('floatval', $producttotalmaking));
                $totalmaking = $subtotalmaking;
                if ((int) $request->input('salesreturntax') == 1) {
                    $totalmaking = $totalmaking * (1 + ($vat_rate / 100));
                }
                // an Unfix document's VAT on the making follows each line's tax code: none on a zero-rated line (App\Support\MakingVat)
                $totalmaking = MakingVat::fromRequest($request, 'salesreturntype', 'salesreturntax', (float) $subtotalmaking, (float) $totalmaking);

                DB::table('tbl_sales_return')->where('id', $id)->update([
                    'salesreturntype' => (int) $request->input('salesreturntype'),
                    'salesreturntax' => (int) $request->input('salesreturntax'),
                    'salesreturnrefnumber' => (string) $request->input('salesreturnrefnumber', ''),
                    ...ReturnNote::noteColumns('invoice', $request->all(), $request->input('party')),
                    'metalozrate' => (float) $request->input('metalozrate', 0),
                    'metalgrate' => (float) $request->input('metalgrate', 0),
                    'metalexchangerate' => (float) $request->input('metalexchangerate', 0),
                    'metal_rate' => $salesreturnmetalrate, // App\Support\SalesReturnMetalRate (NULL on a Gold / Mixed return); metal_type_id never changes
                    'date' => todbdate($request->input('date'), '1970-01-01'),
                    'party' => (int) $request->input('party'),
                    'currency' => (int) $request->input('currency'),
                    'exchangerate' => (float) $request->input('exchangerateeditsalesreturn', 0),
                    'totalquantity' => (float) $request->input('totalquantityshow', 0),
                    'totalgweight' => (float) $request->input('totalgweightshow', 0),
                    'totalpweight' => (float) $request->input('totalpweightshow', 0),
                    'subtotalmaking' => $subtotalmaking,
                    'totalmaking' => $totalmaking,
                    'subtotal' => (float) $request->input('subtotalamountshow', 0),
                    'vat' => (float) $request->input('vatamountshow', 0),
                    'roundoff' => (float) $request->input('roundingamount', 0),
                    'total' => (float) $request->input('totalamountshow', 0),
                ]);

                $salesreturn_id = $id;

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
                        'branch' => $editsalesreturnbranch,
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
                                'branch' => $editsalesreturnbranch,
                            ]);

                            DB::table('tbl_item_barcode')->where('id', $barcodeid)->update([
                                'barcode' => generatebarcode($barcodeid),
                            ]);
                        }
                    } elseif (($productbarcodeable[$i] ?? null) == 2) {
                        $count = DB::table('tbl_item_nonbarcode')
                            ->where('item_id', (int) $item_id[$i])
                            ->where('branch', $editsalesreturnbranch)
                            ->count();

                        if ($count == 1) {
                            nonbarcode_blend_rate((int) $item_id[$i], $editsalesreturnbranch, (float) ($productgweight[$i] ?? 0), (float) ($productunitmaking[$i] ?? 0));

                            DB::update(
                                'update tbl_item_nonbarcode set rem_qty = rem_qty + ?, rem_gweight = rem_gweight + ?, rem_pweight = rem_pweight + ? where item_id = ? and branch = ?',
                                [(float) ($productqty[$i] ?? 0), (float) ($productgweight[$i] ?? 0), (float) ($productpweight[$i] ?? 0), (int) $item_id[$i], $editsalesreturnbranch]
                            );
                        } else {
                            DB::table('tbl_item_nonbarcode')->insert([
                                'item_id' => (int) $item_id[$i],
                                'rem_qty' => (float) ($productqty[$i] ?? 0),
                                'rem_gweight' => (float) ($productgweight[$i] ?? 0),
                                'rem_pweight' => (float) ($productpweight[$i] ?? 0),
                                'unitmaking' => (float) ($productunitmaking[$i] ?? 0),
                                'branch' => $editsalesreturnbranch,
                            ]);
                        }
                    }
                }

                recordSalesReturnAudit($salesreturn_id, 'Edited', Legacy::userId(), $salesReturnAuditBefore);

                if (count($dproductid) > 0) {
                    $type = 7;
                    $url = '/barcodeitemsshow?type='.$type.'&id='.$salesreturn_id;
                } else {
                    $url = '/viewsalesreturns';
                }
            });
        } catch (QueryException) {
            // Legacy: a failed update simply re-rendered the page.
            return back();
        }

        return redirect($url);
    }
}

<?php

namespace App\Http\Controllers\Pages;

use App\Support\Legacy;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;

/**
 * Port of editinvoice.php — edit a metal sales invoice.
 * The legacy page ran `SET time_zone = '+04:00'`; the Laravel MySQL connection
 * already sets that timezone (config/database.php).
 */
class EditinvoiceController extends PageController
{
    public function index(Request $request)
    {
        $sessionbranch = Legacy::sessionBranch();
        $id = (int) $request->query('id');

        $roweditinvoice = DB::table('tbl_invoice')->where('id', $id)->first();
        if (! $roweditinvoice) {
            abort(404);
        }

        $branch = $roweditinvoice->branch;

        validatepermission($sessionbranch, $branch);

        $details = [];
        foreach (DB::table('tbl_invoice_details')->where('invoice_id', $id)->get() as $roweditinvoicedetails) {
            $rowitembarcodeable = DB::table('tbl_item')->where('id', $roweditinvoicedetails->item_id)->first();
            $details[] = [
                'row' => $roweditinvoicedetails,
                'taxable' => $rowitembarcodeable->taxable ?? '',
                'barcodeable' => $rowitembarcodeable->barcodeable ?? '',
            ];
        }

        $payments = DB::table('tbl_transaction_currency')->where('invoiceidpaid', $id)->get();

        $availableitems = $this->getavailableitemseditinvoice($id, $branch);

        return view('pages.editinvoice', compact('id', 'roweditinvoice', 'branch', 'details', 'payments', 'availableitems', 'sessionbranch'));
    }

    /** Legacy isset($_POST['saveeditinvoice']) block. */
    public function store(Request $request)
    {
        $sessionbranch = Legacy::sessionBranch();
        $id = (int) $request->query('id');

        $roweditinvoice = DB::table('tbl_invoice')->where('id', $id)->first();
        if (! $roweditinvoice) {
            abort(404);
        }

        $branch = $roweditinvoice->branch;

        validatepermission($sessionbranch, $branch);

        if (! $request->has('saveeditinvoice')) {
            return back();
        }

        $userId = Legacy::userId();
        $vat_rate = (float) cfg('vat_rate');
        $invoiceDate = todbdate($request->input('date'));

        $itemIds = (array) $request->input('item_id', []);
        $productdetailsid = (array) $request->input('productdetailsid', []);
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

        $paymentmethod = (array) $request->input('paymentmethod', []);
        $paymentbank = (array) $request->input('paymentbank', []);
        $paymentamount = (array) $request->input('paymentamount', []);

        $editinvoicebranch = $request->input('editinvoicebranch');

        DB::transaction(function () use (
            $request, $id, $branch, $userId, $vat_rate, $invoiceDate,
            $itemIds, $productdetailsid, $productdesc, $productpurity, $productqty, $productgweight, $productpweight,
            $productunitmaking, $producttotalmaking, $productsubtotal, $productvat, $producttotal, $productbarcodeable,
            $paymentmethod, $paymentbank, $paymentamount, $editinvoicebranch
        ) {
            $invoiceAuditBefore = captureInvoiceState($id);

            // Put the previously sold items back in stock.
            foreach (DB::table('tbl_invoice_details')->where('invoice_id', $id)->get() as $rowinvoicedetail) {
                $rowitembarcodeable = DB::table('tbl_item')->where('id', $rowinvoicedetail->item_id)->first();

                if (($rowitembarcodeable->barcodeable ?? null) == 1) {
                    DB::table('tbl_item_barcode')->where('id', $rowinvoicedetail->item_details_id)->update([
                        'out_type' => 0,
                        'out_ref_id' => 0,
                        'out_ref_details_id' => 0,
                        'available' => 0,
                    ]);
                } elseif (($rowitembarcodeable->barcodeable ?? null) == 2) {
                    DB::update(
                        'update tbl_item_nonbarcode set rem_qty = rem_qty + ?, rem_gweight = rem_gweight + ?, rem_pweight = rem_pweight + ? where item_id = ? and branch = ?',
                        [(float) $rowinvoicedetail->quantity, (float) $rowinvoicedetail->gweight, (float) $rowinvoicedetail->pweight, $rowinvoicedetail->item_id, $rowinvoicedetail->branch]
                    );
                }
            }

            DB::table('tbl_invoice_details')->where('invoice_id', $id)->delete();
            DB::table('tbl_transaction_currency')->where('invoiceidpaidvat', $id)->delete();
            DB::table('tbl_fix_metal')->where('invoice_id', $id)->delete();
            DB::table('tbl_transaction_currency')->where('invoiceidpaid', $id)->delete();

            $subtotalmaking = array_sum($producttotalmaking);
            $totalmaking = $subtotalmaking;
            if ($request->input('invoicetax') == 1) {
                $totalmaking = $totalmaking * (1 + ($vat_rate / 100));
            }

            DB::table('tbl_invoice')->where('id', $id)->update([
                'invoicetype' => $request->input('invoicetype'),
                'invoicehedgetype' => $request->input('invoicehedgetype'),
                'invoicetax' => $request->input('invoicetax'),
                'invoicerefnumber' => $request->input('invoicerefnumber'),
                'metalozrate' => $request->input('metalozrate'),
                'metalgrate' => $request->input('metalgrate'),
                'metalexchangerate' => $request->input('metalexchangerate'),
                'date' => $invoiceDate,
                'party' => $request->input('party'),
                'currency' => $request->input('currency'),
                'exchangerate' => $request->input('exchangerateeditinvoice'),
                'totalquantity' => $request->input('totalquantityshow'),
                'totalgweight' => $request->input('totalgweightshow'),
                'totalpweight' => $request->input('totalpweightshow'),
                'subtotalmaking' => $subtotalmaking,
                'totalmaking' => $totalmaking,
                'subtotal' => $request->input('subtotalamountshow'),
                'vat' => $request->input('vatamountshow'),
                'roundoff' => $request->input('roundingamount'),
                'total' => $request->input('totalamountshow'),
                'credit' => $request->input('credit'),
                'salesman' => $request->input('invoicesalesman'),
            ]);

            $invoice_id = $id;

            for ($i = 0; $i < count($itemIds); $i++) {
                $detailsId = DB::table('tbl_invoice_details')->insertGetId([
                    'invoice_id' => $id,
                    'item_id' => $itemIds[$i] ?? null,
                    'item_details_id' => $productdetailsid[$i] ?? null,
                    'description' => $productdesc[$i] ?? null,
                    'purity' => $productpurity[$i] ?? null,
                    'quantity' => $productqty[$i] ?? null,
                    'gweight' => $productgweight[$i] ?? null,
                    'pweight' => $productpweight[$i] ?? null,
                    'unitmaking' => $productunitmaking[$i] ?? null,
                    'totalmaking' => $producttotalmaking[$i] ?? null,
                    'subtotal' => $productsubtotal[$i] ?? null,
                    'vat' => $productvat[$i] ?? null,
                    'total' => $producttotal[$i] ?? null,
                    'branch' => $editinvoicebranch,
                ]);

                if (($productbarcodeable[$i] ?? null) == 1) {
                    DB::table('tbl_item_barcode')->where('id', $productdetailsid[$i] ?? null)->update([
                        'out_type' => 2,
                        'out_ref_id' => $id,
                        'out_ref_details_id' => $detailsId,
                    ]);

                    DB::table('tbl_item_barcode')->where('id', $productdetailsid[$i] ?? null)->update(['available' => 1]);
                } elseif (($productbarcodeable[$i] ?? null) == 2) {
                    $selectcheck = DB::table('tbl_item_nonbarcode')
                        ->where('item_id', $itemIds[$i] ?? null)
                        ->where('branch', $editinvoicebranch)
                        ->count();

                    if ($selectcheck == 1) {
                        DB::update(
                            'update tbl_item_nonbarcode set rem_qty = rem_qty - ?, rem_gweight = rem_gweight - ?, rem_pweight = rem_pweight - ? where item_id = ? and branch = ?',
                            [(float) ($productqty[$i] ?? 0), (float) ($productgweight[$i] ?? 0), (float) ($productpweight[$i] ?? 0), $itemIds[$i] ?? null, $editinvoicebranch]
                        );
                    } else {
                        DB::table('tbl_item_nonbarcode')->insert([
                            'item_id' => $itemIds[$i] ?? null,
                            'rem_qty' => -1 * (float) ($productqty[$i] ?? 0),
                            'rem_gweight' => -1 * (float) ($productgweight[$i] ?? 0),
                            'rem_pweight' => -1 * (float) ($productpweight[$i] ?? 0),
                            'branch' => $editinvoicebranch,
                        ]);
                    }
                }
            }

            if ($request->input('invoicehedgetype') == 1) {
                $amount = (float) $request->input('subtotalamountshow') - array_sum($producttotalmaking);
                $memo = 'Invoice #'.$invoice_id;

                DB::table('tbl_fix_metal')->insert([
                    'fixingrefnumber' => $memo,
                    'metalozrate' => $request->input('metalozrate'),
                    'metalgrate' => $request->input('metalgrate'),
                    'metalexchangerate' => $request->input('metalexchangerate'),
                    'date' => $invoiceDate,
                    'party' => $request->input('party'),
                    'currency' => $request->input('currency'),
                    'exchangerate' => $request->input('exchangerateeditinvoice'),
                    'memo' => $memo,
                    'pweight' => $request->input('totalpweightshow'),
                    'amount' => $amount,
                    'branch' => $editinvoicebranch,
                    'creator' => $userId,
                    'invoice_id' => $invoice_id,
                ]);
            }

            if (count($paymentmethod) > 0) {
                for ($i = 0; $i < count($paymentmethod); $i++) {
                    $memo = 'Paid Invoice #'.$invoice_id;

                    DB::table('tbl_transaction_currency')->insert([
                        'type' => 2,
                        'method' => $paymentmethod[$i] ?? null,
                        'date' => $invoiceDate,
                        'party' => $request->input('party'),
                        'currency' => $request->input('currency'),
                        'memo' => $memo,
                        'transactionrefnumber' => $memo,
                        'bank_account' => $paymentbank[$i] ?? null,
                        'amount' => $paymentamount[$i] ?? null,
                        'invoiceidpaid' => $invoice_id,
                        'creator' => $userId,
                        'branch' => $branch,
                    ]);
                }
            }

            recordInvoiceAudit($invoice_id, 'Edited', $userId, $invoiceAuditBefore);
        });

        return redirect('/invoice?id='.$id);
    }

    /** Legacy getavailableitemseditinvoice($pdo,$id,$branch) defined inside editinvoice.php. */
    private function getavailableitemseditinvoice($id, $branch): string
    {
        $output = '';

        foreach (DB::table('tbl_invoice_details')->where('invoice_id', $id)->get() as $roweditinvoicedetails) {
            $rowitem = DB::table('tbl_item_barcode')->where('id', $roweditinvoicedetails->item_details_id)->first();

            $output .= '<option value="'.($rowitem->id ?? '').'">'.($rowitem->barcode ?? '').'</option>';
        }

        $selectavailablebarcodes = DB::table('tbl_item_barcode')
            ->where('gweight', '!=', 0)
            ->where('available', 0)
            ->where('branch', $branch)
            ->get();

        foreach ($selectavailablebarcodes as $rowavailablebarcodes) {
            $output .= '<option value="'.$rowavailablebarcodes->id.'">'.$rowavailablebarcodes->barcode.'</option>';
        }

        foreach (DB::table('tbl_item')->where('barcodeable', 2)->get() as $rownonbarcode) {
            $output .= '<option  value="0'.$rownonbarcode->id.'">*'.$rownonbarcode->item_code.'*</option>';
        }

        return $output;
    }
}

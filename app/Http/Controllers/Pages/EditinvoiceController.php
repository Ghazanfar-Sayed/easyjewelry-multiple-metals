<?php

namespace App\Http\Controllers\Pages;

use App\Services\GoldLedger\GoldLedger;
use App\Support\GoldLedger\SourceType;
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
                    nonbarcode_blend_rate($rowinvoicedetail->item_id, $rowinvoicedetail->branch, (float) $rowinvoicedetail->gweight, (float) $rowinvoicedetail->unitmaking);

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

            // Casts: ConvertEmptyStringsToNull turns a blank optional field (Invoice Ref, Rounding,
            // Credit) into NULL, which these NOT NULL columns reject; legacy stored '' / 0 instead.
            DB::table('tbl_invoice')->where('id', $id)->update([
                'invoicetype' => (int) $request->input('invoicetype'),
                'invoicehedgetype' => (int) $request->input('invoicehedgetype'),
                'invoicetax' => (int) $request->input('invoicetax'),
                'invoicerefnumber' => (string) $request->input('invoicerefnumber'),
                'metalozrate' => (float) $request->input('metalozrate'),
                'metalgrate' => (float) $request->input('metalgrate'),
                'metalexchangerate' => (float) $request->input('metalexchangerate'),
                'date' => $invoiceDate,
                'party' => (int) $request->input('party'),
                'currency' => (int) $request->input('currency'),
                'exchangerate' => (float) $request->input('exchangerateeditinvoice'),
                'totalquantity' => (float) $request->input('totalquantityshow'),
                'totalgweight' => (float) $request->input('totalgweightshow'),
                'totalpweight' => (float) $request->input('totalpweightshow'),
                'subtotalmaking' => $subtotalmaking,
                'totalmaking' => $totalmaking,
                'subtotal' => (float) $request->input('subtotalamountshow'),
                'vat' => (float) $request->input('vatamountshow'),
                'roundoff' => (float) $request->input('roundingamount'),
                'total' => (float) $request->input('totalamountshow'),
                'credit' => (float) $request->input('credit'),
                'salesman' => (int) $request->input('invoicesalesman'),
            ]);

            $invoice_id = $id;

            for ($i = 0; $i < count($itemIds); $i++) {
                $detailsId = DB::table('tbl_invoice_details')->insertGetId([
                    'invoice_id' => $id,
                    'item_id' => (int) ($itemIds[$i] ?? 0),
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
                            'unitmaking' => fetchnonbarcodemakingrate((int) ($itemIds[$i] ?? 0), $editinvoicebranch),
                            'branch' => $editinvoicebranch,
                        ]);
                    }
                }
            }

            if ($request->input('invoicehedgetype') == 1) {
                $amount = (float) $request->input('subtotalamountshow') - array_sum($producttotalmaking);
                $memo = 'Invoice #'.$invoice_id;

                DB::table('tbl_fix_metal')->insert([
                    // the hedge of a sale is a buy-back: type 0 = Buy (Currency to Metal). The column is
                    // NOT NULL without a default, so leaving it out only works while the connection is
                    // not in strict mode (config/database.php 'strict' => false).
                    'type' => 0,
                    'fixingrefnumber' => $memo,
                    'metalozrate' => (float) $request->input('metalozrate'),
                    'metalgrate' => (float) $request->input('metalgrate'),
                    'metalexchangerate' => (float) $request->input('metalexchangerate'),
                    'date' => $invoiceDate,
                    'party' => (int) $request->input('party'),
                    'currency' => (int) $request->input('currency'),
                    'exchangerate' => (float) $request->input('exchangerateeditinvoice'),
                    'memo' => $memo,
                    'pweight' => (float) $request->input('totalpweightshow'),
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
                        'method' => (int) ($paymentmethod[$i] ?? 0),
                        'date' => $invoiceDate,
                        'party' => (int) $request->input('party'),
                        'currency' => (int) $request->input('currency'),
                        'memo' => $memo,
                        'transactionrefnumber' => $memo,
                        'bank_account' => (int) ($paymentbank[$i] ?? 0),
                        'amount' => (float) ($paymentamount[$i] ?? 0),
                        'invoiceidpaid' => $invoice_id,
                        'creator' => $userId,
                        'branch' => $branch,
                    ]);
                }
            }

            recordInvoiceAudit($invoice_id, 'Edited', $userId, $invoiceAuditBefore);

            // PORT-ERA ADDITION: gold ledger (README "Gold ledger") — keep on re-port
            GoldLedger::sync(SourceType::INVOICE, $id);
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

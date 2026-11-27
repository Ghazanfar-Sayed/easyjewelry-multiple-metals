<?php

namespace App\Http\Controllers\Pages;

use App\Exceptions\BranchStockPullException;
use App\Filament\Support\InvoiceMath;
use App\Services\BranchStockPull;
use App\Support\ClassicInvoiceInput;
use App\Support\DocumentFixing;
use App\Support\EInvoiceReceivedForm;
use App\Support\EInvoiceReceivedUi;
use App\Support\EInvoiceSettings;
use App\Support\HedgeFixing;
use App\Support\InvoiceNumber;
use App\Support\Legacy;
use App\Support\MakingVat;
use App\Support\Metal;
use App\Support\TaxCodeOverride;
use Illuminate\Database\QueryException;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;

/** Port of createinvoicewholesale.php — "Metal Sales" wholesale invoice entry. */
class CreateinvoicewholesaleController extends PageController
{
    public function index(Request $request)
    {
        $sessionbranch = Legacy::sessionBranch();

        DB::statement("SET time_zone = '+04:00'");

        $branch = $request->query('branch');

        validatepermission($sessionbranch, $branch);

        $rowinvoiceid = DB::table('tbl_invoice_number')->where('id', 1)->first();

        $entersubdetailstype = 0;

        // e-invoicing W3: opened from a received self-billed invoice (VAT Filing › Received e-invoices › Create)
        $receivedPrefill = EInvoiceReceivedUi::prefillFor($request->query(EInvoiceReceivedUi::PARAM), 'invoice');

        return view('pages.createinvoicewholesale', compact('branch', 'rowinvoiceid', 'sessionbranch', 'entersubdetailstype', 'receivedPrefill') + ['pagebranch' => $branch]);
    }

    /** Legacy isset($_POST['savecreateinvoice']) block. */
    public function store(Request $request)
    {
        $sessionbranch = Legacy::sessionBranch();

        DB::statement("SET time_zone = '+04:00'");

        $branch = $request->query('branch');

        validatepermission($sessionbranch, $branch);

        if (! $request->has('savecreateinvoice')) {
            return back();
        }

        // App\Support\Metal: a branch only takes the items of the metals it trades
        if (($untraded = Metal::untradedItems($request->input('createinvoicebranch'), (array) $request->input('item_id', []))) !== []) {
            return swal_redirect('Please try again !', Metal::untradedMessage($request->input('createinvoicebranch'), $untraded));
        }
        // FTA plan F19: the post is checked, then its lines and totals are worked out again on the
        // server (App\Support\ClassicInvoiceInput) — the VAT never comes from the browser
        if (($inputError = ClassicInvoiceInput::error($request, 'exchangeratecreateinvoice', true)) !== null) {
            return swal_redirect('Please try again !', $inputError)->withInput();
        }
        ClassicInvoiceInput::normalize($request, InvoiceMath::WHOLESALE, 'exchangeratecreateinvoice');

        $vat_rate = (float) cfg('vat_rate');
        $userid = Legacy::userId();

        $producttotalmaking = (array) $request->input('producttotalmaking', []);
        $item_ids = (array) $request->input('item_id', []);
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

        $date = todbdate($request->input('date'), date('Y-m-d'));
        $createinvoicebranch = (int) $request->input('createinvoicebranch');
        $invoice_id = (int) $request->input('invoicenumber');

        $subtotalmaking = array_sum($producttotalmaking);
        $totalmaking = array_sum($producttotalmaking);
        if ((int) $request->input('invoicetax') == 1) {
            $totalmaking = $totalmaking * (1 + ($vat_rate / 100));
        }
        // an Unfix document's VAT on the making follows each line's tax code: none on a zero-rated line (App\Support\MakingVat)
        $totalmaking = MakingVat::fromRequest($request, 'invoicetype', 'invoicetax', (float) $subtotalmaking, (float) $totalmaking);
        // Unfix + Hedge is taxed like Fix: the VAT on the metal value too, posted on the invoice (App\Support\HedgeFixing::totalMaking)
        $totalmaking = HedgeFixing::totalMaking($request->input('invoicetype'), $request->input('invoicehedgetype'), $request->input('invoicetax'), (float) $subtotalmaking, (float) $totalmaking,
            $request->input('totalamountshow', 0), $request->input('subtotalamountshow', 0), $request->input('roundingamount', 0));

        // PORT-ERA ADDITION: barcodes of another branch (picked "… · transfer on save") are transferred
        // here with the invoice, once the user agreed on the page (transferbarcodes)
        $foreign = BranchStockPull::foreign(array_filter($productdetailsid, fn ($id, $i) => ($productbarcodeable[$i] ?? null) == 1, ARRAY_FILTER_USE_BOTH), $createinvoicebranch);
        if ($foreign !== [] && ! $request->boolean('transferbarcodes')) {
            return swal_redirect(BranchStockPullException::TITLE, 'Not in this branch: '.BranchStockPull::summary($foreign).'. Save again and agree to transfer them.');
        }

        // a BranchStockPullException rolls everything back and renders as a SweetAlert
        try {
            DB::transaction(function () use (
                $request, $userid, $date, $createinvoicebranch, &$invoice_id, $subtotalmaking, $totalmaking,
                $producttotalmaking, $item_ids, $productdetailsid, $productdesc, $productpurity, $productqty,
                $productgweight, $productpweight, $productunitmaking, $productsubtotal, $productvat, $producttotal,
                $productbarcodeable, $foreign
            ) {
                // FTA plan F10: the number is taken with the counter row locked (InvoiceNumber::take), which moves the counter
                $invoice_id = InvoiceNumber::take($createinvoicebranch, $invoice_id) ?? $invoice_id;

                DB::table('tbl_invoice')->insert([
                    'id' => $invoice_id,
                    'invoicetype' => (int) $request->input('invoicetype'),
                    'invoicehedgetype' => (int) $request->input('invoicehedgetype'),
                    'invoicetax' => (int) $request->input('invoicetax'),
                    'invoicerefnumber' => (string) $request->input('invoicerefnumber'),
                    'invoiceterm' => (int) $request->input('invoiceterm'),
                    'metalozrate' => (float) $request->input('metalozrate', 0),
                    'metalgrate' => (float) $request->input('metalgrate', 0),
                    'metalexchangerate' => (float) $request->input('metalexchangerate', 0),
                    'date' => $date,
                    // FTA plan R1.3: the date of supply (null: the invoice date)
                    'supply_date' => ClassicInvoiceInput::supplyDate($request, $date),
                    // E-invoicing W0: the payment due date (blank = date + payment terms)
                    'due_date' => EInvoiceSettings::dueDate($request->input('due_date'), $date),
                    'party' => (int) $request->input('party'),
                    'currency' => (int) $request->input('currency'),
                    'exchangerate' => (float) $request->input('exchangeratecreateinvoice', 0),
                    'totalquantity' => (float) $request->input('totalquantityshow', 0),
                    'totalgweight' => (float) $request->input('totalgweightshow', 0),
                    'totalpweight' => (float) $request->input('totalpweightshow', 0),
                    'subtotalmaking' => $subtotalmaking,
                    'totalmaking' => $totalmaking,
                    'subtotal' => (float) $request->input('subtotalamountshow', 0),
                    'vat' => (float) $request->input('vatamountshow', 0),
                    'roundoff' => (float) $request->input('roundingamount', 0),
                    'total' => (float) $request->input('totalamountshow', 0),
                    'salesman' => (int) $request->input('invoicesalesman'),
                    'creator' => $userid,
                    'branch' => $createinvoicebranch,
                ]);

                if ($foreign !== []) {
                    $moved = BranchStockPull::pullMany(array_keys($foreign), $createinvoicebranch, $date);
                    foreach ($productdetailsid as $i => $id) {
                        if (($productbarcodeable[$i] ?? null) == 1 && isset($moved[(int) $id])) {
                            $productdetailsid[$i] = $moved[(int) $id];
                        }
                    }
                }

                for ($i = 0; $i < count($item_ids); $i++) {
                    $invoice_details_id = DB::table('tbl_invoice_details')->insertGetId([
                        'invoice_id' => $invoice_id,
                        'item_id' => (int) ($item_ids[$i] ?? 0),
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
                        'branch' => $createinvoicebranch,
                    ] + TaxCodeOverride::columnsFromRequest($request, $i)); // FTA plan R1.1: a tax code chosen for the line

                    if (($productbarcodeable[$i] ?? null) == 1) {
                        $out_type = 2;

                        DB::table('tbl_item_barcode')->where('id', (int) ($productdetailsid[$i] ?? 0))->update([
                            'out_type' => $out_type,
                            'out_ref_id' => $invoice_id,
                            'out_ref_details_id' => $invoice_details_id,
                        ]);

                        DB::table('tbl_item_barcode')->where('id', (int) ($productdetailsid[$i] ?? 0))->update([
                            'available' => 1,
                        ]);
                    } elseif (($productbarcodeable[$i] ?? null) == 2) {
                        $count = DB::table('tbl_item_nonbarcode')
                            ->where('item_id', (int) ($item_ids[$i] ?? 0))
                            ->where('branch', $createinvoicebranch)
                            ->count();

                        if ($count == 1) {
                            DB::table('tbl_item_nonbarcode')
                                ->where('item_id', (int) ($item_ids[$i] ?? 0))
                                ->where('branch', $createinvoicebranch)
                                ->update([
                                    'rem_qty' => DB::raw('rem_qty - '.(float) ($productqty[$i] ?? 0)),
                                    'rem_gweight' => DB::raw('rem_gweight - '.(float) ($productgweight[$i] ?? 0)),
                                    'rem_pweight' => DB::raw('rem_pweight - '.(float) ($productpweight[$i] ?? 0)),
                                ]);
                        } else {
                            DB::table('tbl_item_nonbarcode')->insert([
                                'item_id' => (int) ($item_ids[$i] ?? 0),
                                'rem_qty' => -1 * (float) ($productqty[$i] ?? 0),
                                'rem_gweight' => -1 * (float) ($productgweight[$i] ?? 0),
                                'rem_pweight' => -1 * (float) ($productpweight[$i] ?? 0),
                                'unitmaking' => fetchnonbarcodemakingrate((int) ($item_ids[$i] ?? 0), $createinvoicebranch),
                                'branch' => $createinvoicebranch,
                            ]);
                        }
                    }
                }

                // Hedge fixes the price of the Unfix gold at the invoice's rate: a Sell, so the customer's grams
                // become money owed to us (App\Support\HedgeFixing; a Fix invoice is refused before this)
                if (HedgeFixing::raises($request->input('invoicetype'), $request->input('invoicehedgetype'))) {
                    $amount = (float) $request->input('subtotalamountshow', 0) - array_sum($producttotalmaking);
                    $memo = 'Invoice #'.$invoice_id;

                    DocumentFixing::raise('invoice', [
                        'fixingrefnumber' => $memo,
                        'metalozrate' => (float) $request->input('metalozrate', 0),
                        'metalgrate' => (float) $request->input('metalgrate', 0),
                        'metalexchangerate' => (float) $request->input('metalexchangerate', 0),
                        'date' => $date,
                        'party' => (int) $request->input('party'),
                        'currency' => (int) $request->input('currency'),
                        'exchangerate' => (float) $request->input('exchangeratecreateinvoice', 0),
                        'memo' => $memo,
                        'pweight' => (float) $request->input('totalpweightshow', 0),
                        'amount' => $amount,
                        'branch' => $createinvoicebranch,
                        'creator' => $userid,
                        'invoice_id' => $invoice_id,
                    ], DocumentFixing::requestLines($request));
                }

                recordInvoiceAudit($invoice_id, 'Added', $userid);
            });
        } catch (QueryException) {
            // Legacy: $insert->execute() returned false (duplicate invoice id) and the page was simply re-rendered;
            // FTA plan F19: now it says so
            return swal_redirect('Please try again !', 'Duplicate Invoice #'.$invoice_id.': the invoice was not saved.')->withInput();
        }

        // e-invoicing W3: an invoice made from a received self-billed invoice is linked to it
        return EInvoiceReceivedForm::classicLinked($request, 'invoice', (int) $invoice_id, redirect('/invoice?id='.$invoice_id));
    }
}

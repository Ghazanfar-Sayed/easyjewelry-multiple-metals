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
use App\Support\HedgeVoucherMessage;
use App\Support\InvoiceMetalRate;
use App\Support\InvoiceNumber;
use App\Support\Legacy;
use App\Support\MakingVat;
use App\Support\Metal;
use App\Support\NoGoldValue;
use App\Support\StoneStock;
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

        return view('pages.createinvoicewholesale', compact('branch', 'rowinvoiceid', 'sessionbranch', 'entersubdetailstype', 'receivedPrefill') + ['pagebranch' => $branch] + CreateinvoiceController::invoiceMetalVars($request, $branch));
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
        // App\Support\DocumentMetal: an invoice is for one metal (posted as `invoicemetal`, else the branch's only metal, else
        // its lines'; a barcode line counts with its barcode's item) — a non-gold one is priced at its own metal rate
        // (posted as metal_rate, App\Support\InvoiceMetalRate)
        [$invoicemetal, $invoicemetalrate, $metalError] = ClassicInvoiceInput::metal($request, $request->input('createinvoicebranch'));
        if ($metalError !== null) {
            return swal_redirect('Please try again !', $metalError)->withInput();
        }
        // FTA plan F19: the post is checked, then its lines and totals are worked out again on the
        // server (App\Support\ClassicInvoiceInput) — the VAT never comes from the browser
        if (($inputError = ClassicInvoiceInput::error($request, 'exchangeratecreateinvoice', true, $invoicemetal)) !== null) {
            return swal_redirect('Please try again !', $inputError)->withInput();
        }
        ClassicInvoiceInput::normalize($request, InvoiceMath::WHOLESALE, 'exchangeratecreateinvoice', $invoicemetal);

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
        // an Unfix document's VAT on the making follows each line's tax code: none on a zero-rated line (App\Support\MakingVat);
        // a hedged one is taxed the same way, on the making only (App\Support\HedgeFixing)
        $totalmaking = MakingVat::fromRequest($request, 'invoicetype', 'invoicetax', (float) $subtotalmaking, (float) $totalmaking);

        // PORT-ERA ADDITION: barcodes of another branch (picked "… · transfer on save") are transferred
        // here with the invoice, once the user agreed on the page (transferbarcodes)
        $foreign = BranchStockPull::foreign(array_filter($productdetailsid, fn ($id, $i) => ($productbarcodeable[$i] ?? null) == 1, ARRAY_FILTER_USE_BOTH), $createinvoicebranch);
        if ($foreign !== [] && ! $request->boolean('transferbarcodes')) {
            return swal_redirect(BranchStockPullException::TITLE, 'Not in this branch: '.BranchStockPull::summary($foreign).'. Save again and agree to transfer them.');
        }

        // a BranchStockPullException rolls everything back and renders as a SweetAlert
        try {
            DB::transaction(function () use ($invoicemetal, $invoicemetalrate,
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
                    // "Don't use gold value" (App\Support\NoGoldValue; Unfix W/O Hedge only)
                    NoGoldValue::FIELD => NoGoldValue::forSave($request->boolean(NoGoldValue::FIELD), $request->input('invoicetype'), $request->input('invoicehedgetype')),
                    'metalozrate' => (float) $request->input('metalozrate', 0),
                    'metalgrate' => (float) $request->input('metalgrate', 0),
                    'metalexchangerate' => (float) $request->input('metalexchangerate', 0),
                    'metal_type_id' => $invoicemetal, // App\Support\DocumentMetal (NULL = Mixed)
                    InvoiceMetalRate::INPUT => $invoicemetalrate, // App\Support\InvoiceMetalRate (NULL on a Gold / Mixed invoice)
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
                    ...ClassicInvoiceInput::stoneTotals($request), // stones (App\Support\Stones): totalstoneweight / totalstonevalue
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
                    ] + ClassicInvoiceInput::stoneColumns($request, $i) + TaxCodeOverride::columnsFromRequest($request, $i)); // FTA plan R1.1: a tax code chosen for the line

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
                        // the stones sold leave the non-barcode stock at its average cost (App\Support\StoneStock)
                        StoneStock::out((int) ($item_ids[$i] ?? 0), (int) $createinvoicebranch, ClassicInvoiceInput::stoneColumns($request, $i)['stone_weight']);
                    }
                }

                // Hedge turns the invoice to the other side at its rate (App\Support\HedgeFixing::type()): an Unfix
                // invoice Sells (the customer owes its price), a Fix one Buys as the legacy page did (owes the grams)
                if (HedgeFixing::raises($request->input('invoicetype'), $request->input('invoicehedgetype'))) {
                    // the document's rounding is absorbed by the fixing: the party keeps the making + VAT exactly (App\Support\HedgeFixing::amount())
                    $amount = HedgeFixing::amount($request->input('totalamountshow', 0), $totalmaking);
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
                    ], DocumentFixing::requestLines($request), $request->input('invoicetype'),
                        // a non-gold invoice's fixing at its own metal rate (App\Support\InvoiceMetalRate)
                        InvoiceMetalRate::fixingRates($invoicemetal, $invoicemetalrate));
                }

                recordInvoiceAudit($invoice_id, 'Added', $userid);
            });
        } catch (QueryException) {
            // Legacy: $insert->execute() returned false (duplicate invoice id) and the page was simply re-rendered;
            // FTA plan F19: now it says so
            return swal_redirect('Please try again !', 'Duplicate Invoice #'.$invoice_id.': the invoice was not saved.')->withInput();
        }

        // e-invoicing W3: an invoice made from a received self-billed invoice is linked to it
        HedgeVoucherMessage::storeFromRequest('tbl_invoice', $invoice_id, $request); // the hedge voucher message only

        return EInvoiceReceivedForm::classicLinked($request, 'invoice', (int) $invoice_id, redirect('/invoice?id='.$invoice_id));
    }
}

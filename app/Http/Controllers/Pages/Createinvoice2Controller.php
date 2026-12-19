<?php

namespace App\Http\Controllers\Pages;

use App\Filament\Support\InvoiceMath;
use App\Support\ClassicInvoiceInput;
use App\Support\DocumentFixing;
use App\Support\EInvoiceSettings;
use App\Support\HedgeFixing;
use App\Support\HedgeVoucherMessage;
use App\Support\InvoiceMetalRate;
use App\Support\InvoiceNumber;
use App\Support\Legacy;
use App\Support\MakingVat;
use App\Support\Metal;
use App\Support\StoneStock;
use App\Support\TaxCodeOverride;
use Illuminate\Database\QueryException;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;

/** Port of createinvoice2.php — "Metal Sales" create invoice (variant 2). */
class Createinvoice2Controller extends PageController
{
    public function index(Request $request)
    {
        DB::statement("SET time_zone = '+04:00'");

        $sessionbranch = Legacy::sessionBranch();

        $branch = $request->query('branch');

        validatepermission($sessionbranch, $branch);

        $rowinvoiceid = DB::table('tbl_invoice_number')->where('id', 1)->first();

        return view('pages.createinvoice2', ['pagebranch' => $branch, 'rowinvoiceid' => $rowinvoiceid] + CreateinvoiceController::invoiceMetalVars($request, $branch));
    }

    public function store(Request $request)
    {
        DB::statement("SET time_zone = '+04:00'");

        $sessionbranch = Legacy::sessionBranch();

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
        if (($inputError = ClassicInvoiceInput::error($request, 'exchangeratecreateinvoice', false, $invoicemetal)) !== null) {
            return swal_redirect('Please try again !', $inputError)->withInput();
        }
        ClassicInvoiceInput::normalize($request, InvoiceMath::RETAIL, 'exchangeratecreateinvoice', $invoicemetal);

        $vat_rate = (float) cfg('vat_rate');
        $userid = Legacy::userId();

        $invoice_id = (int) $request->input('invoicenumber');
        $createinvoicebranch = (int) $request->input('createinvoicebranch');
        $date = todbdate($request->input('date'));

        $producttotalmaking = (array) $request->input('producttotalmaking', []);
        $subtotalmaking = array_sum(array_map('floatval', $producttotalmaking));

        $totalmaking = $subtotalmaking;
        if ((int) $request->input('invoicetax') == 1) {
            $totalmaking = $totalmaking * (1 + ($vat_rate / 100));
        }
        // an Unfix document's VAT on the making follows each line's tax code: none on a zero-rated line (App\Support\MakingVat);
        // a hedged one is taxed the same way, on the making only (App\Support\HedgeFixing)
        $totalmaking = MakingVat::fromRequest($request, 'invoicetype', 'invoicetax', (float) $subtotalmaking, (float) $totalmaking);

        try {
            DB::transaction(function () use ($invoicemetal, $invoicemetalrate, $request, $branch, $userid, &$invoice_id, $createinvoicebranch, $date, $subtotalmaking, $totalmaking, $producttotalmaking) {

                // FTA plan F10: the number is taken with the counter row locked (InvoiceNumber::take), which moves the counter

                $invoice_id = InvoiceNumber::take($createinvoicebranch, $invoice_id) ?? $invoice_id;

                DB::table('tbl_invoice')->insert([
                    'id' => $invoice_id,
                    'invoicetype' => (int) $request->input('invoicetype'),
                    'invoicehedgetype' => (int) $request->input('invoicehedgetype'),
                    'invoicetax' => (int) $request->input('invoicetax'),
                    'invoicerefnumber' => (string) $request->input('invoicerefnumber'),
                    'invoiceterm' => (int) $request->input('invoiceterm'),
                    'metalozrate' => (float) $request->input('metalozrate'),
                    'metalgrate' => (float) $request->input('metalgrate'),
                    'metalexchangerate' => (float) $request->input('metalexchangerate'),
                    'metal_type_id' => $invoicemetal, // App\Support\DocumentMetal (NULL = Mixed)
                    InvoiceMetalRate::INPUT => $invoicemetalrate, // App\Support\InvoiceMetalRate (NULL on a Gold / Mixed invoice)
                    'date' => $date,
                    // FTA plan R1.3: the date of supply (null: the invoice date)
                    'supply_date' => ClassicInvoiceInput::supplyDate($request, $date),
                    // E-invoicing W0: the payment due date (blank = date + payment terms)
                    'due_date' => EInvoiceSettings::dueDate($request->input('due_date'), $date),
                    'party' => (int) $request->input('party'),
                    'currency' => (int) $request->input('currency'),
                    'exchangerate' => (float) $request->input('exchangeratecreateinvoice'),
                    'totalquantity' => (float) $request->input('totalquantityshow'),
                    'totalgweight' => (float) $request->input('totalgweightshow'),
                    'totalpweight' => (float) $request->input('totalpweightshow'),
                    ...ClassicInvoiceInput::stoneTotals($request), // stones (App\Support\Stones): totalstoneweight / totalstonevalue
                    'subtotalmaking' => $subtotalmaking,
                    'totalmaking' => $totalmaking,
                    'subtotal' => (float) $request->input('subtotalamountshow'),
                    'vat' => (float) $request->input('vatamountshow'),
                    'roundoff' => (float) $request->input('roundingamount'),
                    'total' => (float) $request->input('totalamountshow'),
                    'salesman' => (int) $request->input('invoicesalesman'),
                    'creator' => $userid,
                    'branch' => $createinvoicebranch,
                ]);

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

                for ($i = 0; $i < count($item_id); $i++) {

                    $detailsId = DB::table('tbl_invoice_details')->insertGetId([
                        'invoice_id' => $invoice_id,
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
                        'branch' => $createinvoicebranch,
                    ] + ClassicInvoiceInput::stoneColumns($request, $i) + TaxCodeOverride::columnsFromRequest($request, $i)); // FTA plan R1.1: a tax code chosen for the line

                    if ((int) ($productbarcodeable[$i] ?? 0) == 1) {

                        $out_type = 2;

                        DB::table('tbl_item_barcode')->where('id', (int) ($productdetailsid[$i] ?? 0))->update([
                            'out_type' => $out_type,
                            'out_ref_id' => $invoice_id,
                            'out_ref_details_id' => $detailsId,
                        ]);

                        DB::table('tbl_item_barcode')->where('id', (int) ($productdetailsid[$i] ?? 0))->update([
                            'available' => 1,
                        ]);

                    } elseif ((int) ($productbarcodeable[$i] ?? 0) == 2) {

                        $checkcount = DB::table('tbl_item_nonbarcode')
                            ->where('item_id', (int) ($item_id[$i] ?? 0))
                            ->where('branch', $createinvoicebranch)
                            ->count();

                        if ($checkcount == 1) {

                            DB::table('tbl_item_nonbarcode')
                                ->where('item_id', (int) ($item_id[$i] ?? 0))
                                ->where('branch', $createinvoicebranch)
                                ->update([
                                    'rem_qty' => DB::raw('rem_qty - '.(float) ($productqty[$i] ?? 0)),
                                    'rem_gweight' => DB::raw('rem_gweight - '.(float) ($productgweight[$i] ?? 0)),
                                    'rem_pweight' => DB::raw('rem_pweight - '.(float) ($productpweight[$i] ?? 0)),
                                ]);

                        } else {

                            DB::table('tbl_item_nonbarcode')->insert([
                                'item_id' => (int) ($item_id[$i] ?? 0),
                                'rem_qty' => -1 * (float) ($productqty[$i] ?? 0),
                                'rem_gweight' => -1 * (float) ($productgweight[$i] ?? 0),
                                'rem_pweight' => -1 * (float) ($productpweight[$i] ?? 0),
                                'unitmaking' => fetchnonbarcodemakingrate((int) ($item_id[$i] ?? 0), $createinvoicebranch),
                                'branch' => $createinvoicebranch,
                            ]);
                        }
                        // the stones sold leave the non-barcode stock at its average cost (App\Support\StoneStock)
                        StoneStock::out((int) ($item_id[$i] ?? 0), (int) $createinvoicebranch, ClassicInvoiceInput::stoneColumns($request, $i)['stone_weight']);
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
                        'metalozrate' => (float) $request->input('metalozrate'),
                        'metalgrate' => (float) $request->input('metalgrate'),
                        'metalexchangerate' => (float) $request->input('metalexchangerate'),
                        'date' => $date,
                        'party' => (int) $request->input('party'),
                        'currency' => (int) $request->input('currency'),
                        'exchangerate' => (float) $request->input('exchangeratecreateinvoice'),
                        'memo' => $memo,
                        'pweight' => (float) $request->input('totalpweightshow'),
                        'amount' => $amount,
                        'branch' => $createinvoicebranch,
                        'creator' => $userid,
                        'invoice_id' => $invoice_id,
                    ], DocumentFixing::requestLines($request), $request->input('invoicetype'),
                        // a non-gold invoice's fixing at its own metal rate (App\Support\InvoiceMetalRate)
                        InvoiceMetalRate::fixingRates($invoicemetal, $invoicemetalrate));
                }

                $paymentmethod = (array) $request->input('paymentmethod', []);
                $paymentbank = (array) $request->input('paymentbank', []);
                $paymentamount = (array) $request->input('paymentamount', []);

                if (count($paymentmethod) > 0) {

                    for ($i = 0; $i < count($paymentmethod); $i++) {

                        $one = 1;
                        $two = 2;
                        $memo = 'Paid Invoice #'.$invoice_id;

                        DB::table('tbl_transaction_currency')->insert([
                            'type' => $two,
                            'method' => (int) ($paymentmethod[$i] ?? 0),
                            'date' => $date,
                            'party' => (int) $request->input('party'),
                            'currency' => (int) $request->input('currency'),
                            'memo' => $memo,
                            'transactionrefnumber' => $memo,
                            'bank_account' => (int) ($paymentbank[$i] ?? 0),
                            'amount' => (float) ($paymentamount[$i] ?? 0),
                            'invoiceidpaid' => $invoice_id,
                            'creator' => $userid,
                            'branch' => (int) $branch,
                        ]);
                    }
                }
            });
        } catch (QueryException) {
            // Legacy: insert failed (duplicate invoice id) and the page simply re-rendered.
            return swal_redirect('Please try again !', 'Duplicate Invoice #'.$invoice_id);
        }

        recordInvoiceAudit($invoice_id, 'Added', $userid);

        HedgeVoucherMessage::storeFromRequest('tbl_invoice', $invoice_id, $request); // the hedge voucher message only

        return redirect('/invoice?id='.$invoice_id);
    }
}

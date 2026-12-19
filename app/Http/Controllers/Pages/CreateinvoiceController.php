<?php

namespace App\Http\Controllers\Pages;

use App\Exceptions\BranchStockPullException;
use App\Filament\Support\InvoiceMath;
use App\Services\BranchStockPull;
use App\Support\ClassicInvoiceInput;
use App\Support\DocumentFixing;
use App\Support\DocumentMetal;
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
use App\Support\StoneStock;
use App\Support\TaxCodeOverride;
use Illuminate\Database\QueryException;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;

/**
 * Port of createinvoice.php — create a metal sales invoice.
 * The legacy page ran `SET time_zone = '+04:00'`; the Laravel MySQL connection
 * already sets that timezone (config/database.php).
 */
class CreateinvoiceController extends PageController
{
    public function index(Request $request)
    {
        $sessionbranch = Legacy::sessionBranch();

        // Legacy: $branch = $_GET['branch'] (null when absent -> the branch chooser modal opens).
        $branch = $request->has('branch') ? (int) $request->query('branch') : null;

        validatepermission($sessionbranch, $branch);

        $rowinvoiceid = DB::table('tbl_invoice_number')->where('id', 1)->first();

        $taxfreeselected = '';

        if ($branch == 2) {
            // $taxfreeselected = "selected";
        }

        $invoicenumber = '';
        if ($branch == 1) {
            $invoicenumber = $rowinvoiceid->branch_1 ?? '';
        } elseif ($branch == 2) {
            $invoicenumber = $rowinvoiceid->branch_2 ?? '';
        } elseif ($branch == 3) {
            $invoicenumber = $rowinvoiceid->branch_3 ?? '';
        } elseif ($branch == 4) {
            $invoicenumber = $rowinvoiceid->branch_4 ?? '';
        }

        $role = Legacy::role();
        $userid = Legacy::userId();

        // e-invoicing W3: opened from a received self-billed invoice (VAT Filing › Received e-invoices › Create)
        $receivedPrefill = EInvoiceReceivedUi::prefillFor($request->query(EInvoiceReceivedUi::PARAM), 'invoice');

        return view('pages.createinvoice', compact('branch', 'sessionbranch', 'rowinvoiceid', 'taxfreeselected', 'invoicenumber', 'role', 'userid', 'receivedPrefill') + ['pagebranch' => $branch] + self::invoiceMetalVars($request, $branch));
    }

    /**
     * The invoice's metal for the create pages (App\Support\DocumentMetal, from ?metal=): `invoicemetal` (int|null —
     * null while it is still to be chosen), `invoicemetalneeded` (the branch trades several metals and none valid was
     * given), `invoicemetaloptions` (id => name of the branch's metals) and `invoicemetalrate` (a non-gold metal's Metal
     * Types rate, the invoice's metal rate to start from: App\Support\InvoiceMetalRate; null on Gold). Shared by
     * createinvoice1 / createinvoice2 / createinvoicewholesale.
     *
     * @return array{invoicemetal: int|null, invoicemetalneeded: bool, invoicemetaloptions: array<int, string>, invoicemetalrate: float|null}
     */
    public static function invoiceMetalVars(Request $request, int|string|null $branch): array
    {
        $metal = $request->query('metal');
        $invoicemetal = DocumentMetal::resolve($branch, $metal);

        return [
            'invoicemetal' => $invoicemetal,
            'invoicemetalneeded' => DocumentMetal::needsChoosing($branch, $metal),
            'invoicemetaloptions' => DocumentMetal::choices($branch),
            'invoicemetalrate' => InvoiceMetalRate::default($invoicemetal),
        ];
    }

    /** Legacy isset($_POST['savecreateinvoice']) block. */
    public function store(Request $request)
    {
        $sessionbranch = Legacy::sessionBranch();
        $branch = $request->has('branch') ? (int) $request->query('branch') : null;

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

        $userId = Legacy::userId();
        $vat_rate = (float) cfg('vat_rate');

        $rowinvoiceid = DB::table('tbl_invoice_number')->where('id', 1)->first();

        $invoice_id = null;
        if ($branch == 1) {
            $invoice_id = $rowinvoiceid->branch_1 ?? null;
        } elseif ($branch == 2) {
            $invoice_id = $rowinvoiceid->branch_2 ?? null;
        } elseif ($branch == 3) {
            $invoice_id = $rowinvoiceid->branch_3 ?? null;
        } elseif ($branch == 4) {
            $invoice_id = $rowinvoiceid->branch_4 ?? null;
        }

        $invoiceDate = todbdate($request->input('date'));
        $producttotalmaking = (array) $request->input('producttotalmaking', []);
        $subtotalmaking = $request->has('producttotalmaking') ? array_sum($producttotalmaking) : 0;

        $invoiceCurrency = $request->input('currency') ?? '';
        if ($invoiceCurrency === '' && ! empty($request->input('party'))) {
            $partyCurrency = DB::table('tbl_party')->where('id', (int) $request->input('party'))->value('currency');
            if ($partyCurrency !== null && $partyCurrency !== '') {
                $invoiceCurrency = $partyCurrency;
            }
        }

        $createinvoicebranch = $request->input('createinvoicebranch');

        $itemIds = (array) $request->input('item_id', []);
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

        $paymentmethod = (array) $request->input('paymentmethod', []);
        $paymentbank = (array) $request->input('paymentbank', []);
        $paymentamount = (array) $request->input('paymentamount', []);

        $totalmaking = $subtotalmaking;
        if ($request->input('invoicetax') == 1) {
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

        $failed = false;

        // a BranchStockPullException rolls everything back and renders as a SweetAlert
        DB::transaction(function () use ($invoicemetal, $invoicemetalrate,
            &$failed, $request, $branch, $userId, &$invoice_id, $invoiceDate, $invoiceCurrency, $subtotalmaking, $totalmaking,
            $createinvoicebranch, $itemIds, $productdetailsid, $productdesc, $productpurity, $productqty, $productgweight,
            $productpweight, $productunitmaking, $producttotalmaking, $productsubtotal, $productvat, $producttotal,
            $productbarcodeable, $paymentmethod, $paymentbank, $paymentamount, $foreign
        ) {
            // FTA plan F10: the number is taken with the counter row locked (InvoiceNumber::take), which moves the counter
            $invoice_id = InvoiceNumber::take($createinvoicebranch) ?? $invoice_id;

            try {
                // Casts: ConvertEmptyStringsToNull turns a blank optional field (Invoice Ref, Rounding,
                // Credit) into NULL, which these NOT NULL columns reject; legacy stored '' / 0 instead.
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
                    'date' => $invoiceDate,
                    // FTA plan R1.3: the date of supply (null: the invoice date)
                    'supply_date' => ClassicInvoiceInput::supplyDate($request, $invoiceDate),
                    // E-invoicing W0: the payment due date (blank = date + payment terms)
                    'due_date' => EInvoiceSettings::dueDate($request->input('due_date'), $invoiceDate),
                    'party' => (int) $request->input('party'),
                    'currency' => (int) $invoiceCurrency,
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
                    'credit' => (float) $request->input('credit'),
                    'salesman' => (int) $request->input('invoicesalesman'),
                    'creator' => $userId,
                    'branch' => $createinvoicebranch,
                ]);
            } catch (QueryException) {
                // Legacy: $insert->execute() returned false (duplicate id) and the page was simply re-rendered.
                $failed = true;

                return;
            }

            if ($foreign !== []) {
                $moved = BranchStockPull::pullMany(array_keys($foreign), (int) $createinvoicebranch, $invoiceDate);
                foreach ($productdetailsid as $i => $id) {
                    if (($productbarcodeable[$i] ?? null) == 1 && isset($moved[(int) $id])) {
                        $productdetailsid[$i] = $moved[(int) $id];
                    }
                }
            }

            for ($i = 0; $i < count($itemIds); $i++) {
                $detailsId = DB::table('tbl_invoice_details')->insertGetId([
                    'invoice_id' => $invoice_id,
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
                    'branch' => $createinvoicebranch,
                ] + ClassicInvoiceInput::stoneColumns($request, $i) + TaxCodeOverride::columnsFromRequest($request, $i)); // FTA plan R1.1: a tax code chosen for the line

                if (($productbarcodeable[$i] ?? null) == 1) {
                    DB::table('tbl_item_barcode')->where('id', $productdetailsid[$i] ?? null)->update([
                        'out_type' => 2,
                        'out_ref_id' => $invoice_id,
                        'out_ref_details_id' => $detailsId,
                    ]);

                    DB::table('tbl_item_barcode')->where('id', $productdetailsid[$i] ?? null)->update(['available' => 1]);
                } elseif (($productbarcodeable[$i] ?? null) == 2) {
                    $selectcheck = DB::table('tbl_item_nonbarcode')
                        ->where('item_id', $itemIds[$i] ?? null)
                        ->where('branch', $createinvoicebranch)
                        ->count();

                    if ($selectcheck == 1) {
                        DB::update(
                            'update tbl_item_nonbarcode set rem_qty = rem_qty - ?, rem_gweight = rem_gweight - ?, rem_pweight = rem_pweight - ? where item_id = ? and branch = ?',
                            [(float) ($productqty[$i] ?? 0), (float) ($productgweight[$i] ?? 0), (float) ($productpweight[$i] ?? 0), $itemIds[$i] ?? null, $createinvoicebranch]
                        );
                    } else {
                        DB::table('tbl_item_nonbarcode')->insert([
                            'item_id' => $itemIds[$i] ?? null,
                            'rem_qty' => -1 * (float) ($productqty[$i] ?? 0),
                            'rem_gweight' => -1 * (float) ($productgweight[$i] ?? 0),
                            'rem_pweight' => -1 * (float) ($productpweight[$i] ?? 0),
                            'unitmaking' => fetchnonbarcodemakingrate((int) ($itemIds[$i] ?? 0), $createinvoicebranch),
                            'branch' => $createinvoicebranch,
                        ]);
                    }
                    // the stones sold leave the non-barcode stock at its average cost (App\Support\StoneStock)
                    StoneStock::out((int) ($itemIds[$i] ?? 0), (int) $createinvoicebranch, ClassicInvoiceInput::stoneColumns($request, $i)['stone_weight']);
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
                    'date' => $invoiceDate,
                    'party' => (int) $request->input('party'),
                    'currency' => (int) $invoiceCurrency,
                    'exchangerate' => (float) $request->input('exchangeratecreateinvoice'),
                    'memo' => $memo,
                    'pweight' => (float) $request->input('totalpweightshow'),
                    'amount' => $amount,
                    'branch' => $createinvoicebranch,
                    'creator' => $userId,
                    'invoice_id' => $invoice_id,
                ], DocumentFixing::requestLines($request), $request->input('invoicetype'),
                    // a non-gold invoice's fixing at its own metal rate (App\Support\InvoiceMetalRate)
                    InvoiceMetalRate::fixingRates($invoicemetal, $invoicemetalrate));
            }

            if (count($paymentmethod) > 0) {
                for ($i = 0; $i < count($paymentmethod); $i++) {
                    $memo = 'Paid Invoice #'.$invoice_id;

                    DB::table('tbl_transaction_currency')->insert([
                        'type' => 2,
                        'method' => (int) ($paymentmethod[$i] ?? 0),
                        'date' => $invoiceDate,
                        'party' => (int) $request->input('party'),
                        'currency' => (int) $invoiceCurrency,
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

            recordInvoiceAudit($invoice_id, 'Added', $userId);
        });

        if ($failed) {
            // FTA plan F19: said, not silent (legacy re-rendered the page)
            return swal_redirect('Please try again !', 'Duplicate Invoice #'.$invoice_id.': the invoice was not saved.')->withInput();
        }

        // e-invoicing W3: an invoice made from a received self-billed invoice is linked to it
        HedgeVoucherMessage::storeFromRequest('tbl_invoice', $invoice_id, $request); // the hedge voucher message only

        return EInvoiceReceivedForm::classicLinked($request, 'invoice', (int) $invoice_id, redirect('/invoice?id='.$invoice_id));
    }
}

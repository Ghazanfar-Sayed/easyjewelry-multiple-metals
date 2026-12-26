<?php

namespace App\Http\Controllers\Pages;

use App\Support\InvoiceTemplate;
use App\Support\Legacy;
use App\Support\PrintLocale;
use App\Support\RcmPrint;
use App\Support\TaxInvoice;
use App\Support\VoidedDocument;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;

/**
 * Port of invoice.php — stand-alone printable sales invoice (+ KYC page).
 * The legacy file never used includes/header.php: it did its own auth
 * (now the `auth` middleware), its own role/salesman check and recorded a
 * "Printed" audit event. ?to=1 is still read but the newer legacy page dropped its "T" button
 * (it now has a "Paid" stamp button). ?type=2 (a sales return) redirects to its
 * (Tax) Credit Note, /admin/print/credit-note/{id} — the client asked for credit notes.
 */
class InvoiceController extends PageController
{
    public function index(Request $request)
    {
        $id = $request->query('id');
        $type = $request->query('type');

        if ($request->query('to') == 1) {
            $to = 1;
        } else {
            $to = 0;
        }

        if (! isset($id)) {
            return redirect('/');
        }

        if ($type == 2) {
            return redirect()->route('admin.print.credit-note', ['id' => (int) $id] + TaxInvoice::formatParams());
        }

        // ?template=off always prints the built-in sheet, whatever the designer holds.
        $builtin = $request->query('template') === 'off';

        $sessionbranch = Legacy::sessionBranch();
        $role = Legacy::role();
        $userId = Legacy::userId();

        if ($type == 2) {
            $rowinvoice = DB::table('tbl_sales_return')->where('id', $id)->first();
        } else {
            $rowinvoice = DB::table('tbl_invoice')->where('id', $id)->first();
        }

        if (! $rowinvoice) {
            abort(404);
        }

        $branch = $rowinvoice->branch;

        validatepermission($sessionbranch, $branch);

        $allowedurls = null;
        if ($role != 1) {
            $rowrole = DB::table('tbl_role')->where('id', $role)->first();

            $allowedurls = explode(',', (string) ($rowrole->allowedurls ?? ''));
            $allowedurls = array_map('trim', $allowedurls);

            if (! in_array('invoice.php', $allowedurls) || ($userId != ($rowinvoice->creator ?? null) && ! Legacy::seesAllUsers())) {
                return redirect('/');
            }
        }

        if ($role == 1 || (isset($allowedurls) && in_array('invoice.php', $allowedurls) && ($userId == ($rowinvoice->creator ?? null) || Legacy::seesAllUsers()))) {
            if (! isset($type) || $type != 2) {
                recordInvoiceAudit($rowinvoice->id, 'Printed', $userId);
            } else {
                recordSalesReturnAudit($rowinvoice->id, 'Printed', $userId);
            }
        }
        // FTA plan R1.6: a voided invoice prints VOID, in the everyday and the FTA print alike (layouts/print)
        view()->share('voidStamp', VoidedDocument::info($type == 2 ? 'salesreturn' : 'invoice', $rowinvoice->id));

        // ?format=rcm: the RCM (reverse charge) sheet, with the hedging as page 2 (port-era, both UIs)
        if (RcmPrint::requested()) {
            return RcmPrint::view('invoice', $rowinvoice, url('/viewinvoice?id='.$rowinvoice->id));
        }

        $method = 'Cash';

        if (($rowinvoice->invoiceterm ?? null) == 2) {
            $method = 'Credit/Debit Card';
        } elseif (($rowinvoice->invoiceterm ?? null) == 3) {
            $method = 'Zelle';
        } elseif (($rowinvoice->invoiceterm ?? null) == 4) {
            $method = 'Cheque';
        } elseif (($rowinvoice->invoiceterm ?? null) == 5) {
            $method = 'Bank Wire';
        }

        $rowparty = DB::table('tbl_party')->where('id', $rowinvoice->party)->first();
        $rowbranch = DB::table('tbl_branch')->where('id', $branch)->first();

        if ($type == 2) {
            $selectinvoicedetails = DB::table('tbl_sales_return_details')->where('salesreturn_id', $id)->get();
        } else {
            $selectinvoicedetails = DB::table('tbl_invoice_details')->where('invoice_id', $id)->get();
        }

        // Legacy: $fmt = numfmt_create($locale, NumberFormatter::SPELLOUT); — $locale was never
        // defined and $fmt never used, so it is not reproduced.

        // tbl_sales_return has no invoicetype/salesman columns (legacy read them anyway).
        if ($type == 2) {
            $typeuf = 'Sales Return Voucher Unfix';
            $shortcut = 'MSR';
            if (($rowinvoice->invoicetype ?? null) == 2) {
                $typeuf = 'Sales Return Voucher Fix';
                $shortcut = 'MSR';
            }
        } else {
            $typeuf = 'Sales Voucher Unfix';
            $shortcut = 'MSU';
            if (($rowinvoice->invoicetype ?? null) == 2) {
                $typeuf = 'Sales Voucher Fix';
                $shortcut = 'MSF';
            }
        }

        // Newer legacy: the stamp is always assets/logo.png (the per-branch logo / logo1 choice is gone),
        // unless a stamp was uploaded in Settings > General (stampurl()).

        $widelogopicid = cfg('widelogopicid');
        $widelogoarpicid = cfg('widelogoarpicid');
        $arlogoexists = file_exists(public_path('assets/logo/'.$widelogoarpicid.'.png'));

        // ?layout=wholesale — the wholesale sheet (gross/pure weight + making breakdown). It and
        // the retail sheet below switch to each other with the button in their controls bar, and
        // both are "invoice.php" as far as the role check goes. The wholesale sheet prints the
        // detail rows exactly as stored, so it skips the barcode weight lookup below.
        if ($request->query('layout') === 'wholesale') {
            $data = compact(
                'id', 'type', 'to', 'rowinvoice', 'branch', 'method', 'rowparty', 'rowbranch',
                'typeuf', 'shortcut', 'widelogopicid', 'widelogoarpicid', 'arlogoexists'
            ) + [
                'invoicedetails' => $selectinvoicedetails,
                'duedatecalc' => $this->dueDate($rowinvoice->date, $rowinvoice->invoiceterm ?? null),
                'fmt' => PrintLocale::spellout(),
            ];

            // Settings > Invoice Templates: the user's own sheet, or the built-in one.
            return ! $builtin && InvoiceTemplate::enabled('wholesale')
                ? view('pages.invoice-template-sheet', $data + InvoiceTemplate::viewData('wholesale'))
                : view('pages.invoicewholesale', $data);
        }

        // Item rows (the legacy while() loop) computed once; $totalgweight as in legacy.
        $rows = [];
        $count = 0;
        $totalrow = 0;
        $totalgweight = 0;

        foreach ($selectinvoicedetails as $rowinvoicedetails) {
            $count++;

            if ((float) $rowinvoicedetails->gweight == 0) {
                if ((float) $rowinvoicedetails->quantity == 0) {
                    $quantity = '-';
                } else {
                    $quantity = $rowinvoicedetails->quantity;
                }

                $rows[] = [
                    'noweight' => true,
                    'quantity' => $quantity,
                    'description' => $rowinvoicedetails->description,
                    'total' => $rowinvoicedetails->total,
                    // Settings > Invoice Templates only: the raw line, for the optional purity /
                    // making columns. The built-in sheets never read it.
                    'details' => $rowinvoicedetails,
                ];
            } else {
                $rowitem = DB::table('tbl_item')->where('id', $rowinvoicedetails->item_id)->first();

                if (($rowitem->barcodeable ?? null) == 1) {
                    $rowbarcode = DB::table('tbl_item_barcode')->where('id', $rowinvoicedetails->item_details_id ?? null)->first();

                    // legacy: a missing barcode falls back to the line weight
                    $gweight = $rowbarcode ? (float) $rowbarcode->gweighttag : (float) $rowinvoicedetails->gweight;
                } else {
                    $gweight = (float) $rowinvoicedetails->gweight;
                }

                $totalgweight += $gweight;

                $rows[] = [
                    'noweight' => false,
                    'quantity' => $rowinvoicedetails->quantity,
                    'description' => $rowinvoicedetails->description,
                    'karat' => $rowitem->karat ?? null, // legacy: no "K" when the item is missing
                    'gweight' => $gweight,
                    'total' => $rowinvoicedetails->total,
                    'details' => $rowinvoicedetails,
                ];
            }
        }

        $fillerrows = 0;
        while ($count <= $totalrow) {
            $count++;
            $fillerrows++;
        }

        $data = compact(
            'id', 'type', 'to', 'rowinvoice', 'branch', 'method', 'rowparty', 'rowbranch',
            'typeuf', 'shortcut', 'widelogopicid', 'widelogoarpicid', 'arlogoexists',
            'rows', 'fillerrows', 'totalgweight'
        );

        return ! $builtin && InvoiceTemplate::enabled('retail')
            ? view('pages.invoice-template-sheet', $data + InvoiceTemplate::viewData('retail'))
            : view('pages.invoice', $data);
    }

    /** Legacy invoiceterm -> printed due date of the wholesale sheet, in the print calendar. */
    protected function dueDate(string $date, int|string|null $term): string
    {
        return match ((int) $term) {
            2 => pdate(strtotime($date.' + 3 days'), 'd/M/Y'),
            3 => pdate(strtotime($date.' + 7 days'), 'd/M/Y'),
            4 => pdate(strtotime($date.' + 15 days'), 'd/M/Y'),
            5 => pdate(strtotime($date.' + 21 days'), 'd/M/Y'),
            6 => pdate(strtotime($date.' + 30 days'), 'd/M/Y'),
            default => pdate(strtotime($date), 'd/M/Y'),
        };
    }
}

<?php

namespace App\Http\Controllers\Pages;

use App\Support\Legacy;
use App\Support\VoidedDocument;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;

/** Port of invoice2.php — stand-alone invoice print view (variant 2, with memo + branch 2 layout). */
class Invoice2Controller extends PageController
{
    public function index(Request $request)
    {
        $id = $request->query('id');
        $type = $request->query('type');

        if ($id === null || $id === '') {
            return redirect('/');
        }

        $sessionbranch = Legacy::sessionBranch();

        if ($type == 2) {
            $rowinvoice = DB::table('tbl_sales_return')->where('id', (int) $id)->first();
        } else {
            $rowinvoice = DB::table('tbl_invoice')->where('id', (int) $id)->first();
        }

        if (! $rowinvoice) {
            return redirect('/');
        }

        $branch = $rowinvoice->branch;

        validatepermission($sessionbranch, $branch);

        $allowedurls = null;

        if (Legacy::role() != 1) {

            $rowrole = DB::table('tbl_role')->where('id', Legacy::role())->first();

            $allowedurls = explode(',', (string) ($rowrole->allowedurls ?? ''));

            if (! in_array('invoice.php', $allowedurls) || (Legacy::userId() != ($rowinvoice->creator ?? null) && ! Legacy::seesAllUsers())) {
                return redirect('/');
            }
        }

        if (Legacy::role() == 1 || (isset($allowedurls) && in_array('invoice.php', $allowedurls) && (Legacy::userId() == ($rowinvoice->creator ?? null) || Legacy::seesAllUsers()))) {
            if ($type === null || $type != 2) {
                recordInvoiceAudit($rowinvoice->id, 'Printed', Legacy::userId());
            } else {
                recordSalesReturnAudit($rowinvoice->id, 'Printed', Legacy::userId());
            }
        }
        // FTA plan R1.6: a voided document prints VOID, in the everyday and the FTA print alike (layouts/print)
        view()->share('voidStamp', VoidedDocument::info($type == 2 ? 'salesreturn' : 'invoice', $rowinvoice->id));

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

        $rowbranch = DB::table('tbl_branch')->where('id', $rowinvoice->branch)->first();

        if ($type == 2) {
            $invoicedetails = DB::table('tbl_sales_return_details')->where('salesreturn_id', (int) $id)->get();
        } else {
            $invoicedetails = DB::table('tbl_invoice_details')->where('invoice_id', (int) $id)->get();
        }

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

        // Item rows: legacy loop (gweight == 0 rows print "-" for karat/weight; barcode
        // items use tbl_item_barcode.gweighttag; totalgweight is summed here).
        $rows = [];
        $totalgweight = 0;
        foreach ($invoicedetails as $rowinvoicedetails) {
            if ((float) $rowinvoicedetails->gweight == 0) {
                $quantity = ((float) $rowinvoicedetails->quantity == 0) ? '-' : $rowinvoicedetails->quantity;
                $rows[] = ['blank' => true, 'details' => $rowinvoicedetails, 'quantity' => $quantity];
            } else {
                $rowitem = DB::table('tbl_item')->where('id', $rowinvoicedetails->item_id)->first();

                if (($rowitem->barcodeable ?? null) == 1) {
                    $rowbarcode = DB::table('tbl_item_barcode')->where('id', $rowinvoicedetails->item_details_id)->first();
                    $gweight = (float) ($rowbarcode->gweighttag ?? 0);
                } else {
                    $gweight = (float) $rowinvoicedetails->gweight;
                }

                $totalgweight += $gweight;

                $rows[] = ['blank' => false, 'details' => $rowinvoicedetails, 'item' => $rowitem, 'gweight' => $gweight];
            }
        }

        return view('pages.invoice2', [
            'id' => $id,
            'type' => $type,
            'rowinvoice' => $rowinvoice,
            'rowparty' => $rowparty,
            'rowbranch' => $rowbranch,
            'rows' => $rows,
            'totalgweight' => $totalgweight,
            'method' => $method,
            'typeuf' => $typeuf,
            'shortcut' => $shortcut,
        ]);
    }
}

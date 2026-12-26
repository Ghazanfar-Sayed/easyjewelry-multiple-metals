<?php

namespace App\Http\Controllers\Print;

use App\Support\Legacy;
use App\Support\PrintLocale;
use App\Support\RcmPrint;
use App\Support\TaxInvoice;
use App\Support\VoidedDocument;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;

/**
 * /admin/print/bill/{id}                — bill.php (purchase bill; ?type=2 redirects to the purchase return's Debit Note)
 * /admin/print/bill/{id}?layout=wholesale — the wholesale sheet (weights + making breakdown,
 *                                         Credited in words); the toolbar of each sheet
 *                                         switches to the other one
 * /admin/print/bill/{id}/removed-part   — billremovedpart.php (tax bill + hedge voucher + metal bill)
 * /admin/print/bill/{id}/hedge-voucher  — billhedgevoucher.php (Sale Hedge Voucher)
 *
 * Data logic copied from app/Http/Controllers/Pages/{Bill,Billremovedpart,Billhedgevoucher}Controller.
 */
class BillController extends PrintController
{
    public function show(Request $request, int $id)
    {
        // a purchase return prints as a Debit Note (ReturnNoteController)
        if ($request->query('type') == 2) {
            return redirect()->route('admin.print.debit-note', ['id' => $id] + TaxInvoice::formatParams());
        }

        $vars = $this->billContext($request, $id);

        // ?format=rcm: the RCM (reverse charge) sheet, with the hedging as page 2
        if (RcmPrint::requested()) {
            return RcmPrint::view('bill', $vars['rowbill'], $vars['backUrl']);
        }

        if ((string) $request->query('layout', '') === 'wholesale') {
            // the company stamp of the sales sheets: assets/logo.png unless Settings > General holds one
            return view('print.bill-wholesale', $vars + ['stamppath' => 'logo']);
        }

        return view('print.bill', $vars);
    }

    public function removedPart(Request $request, int $id)
    {
        $vars = $this->billContext($request, $id);

        // Legacy billremovedpart.php re-queried the details for its 2nd page and
        // always used tbl_bill_details for its 3rd page.
        $vars['invoicedetails'] = $vars['type'] == 2
            ? DB::table('tbl_purchase_return_details')->where('purchasereturn_id', $id)->get()
            : DB::table('tbl_bill_details')->where('bill_id', $id)->get();
        $vars['invoicedetails3'] = DB::table('tbl_bill_details')->where('bill_id', $id)->get();

        return view('print.bill-removed-part', $vars);
    }

    /** billhedgevoucher.php — reads tbl_bill_return for ?type=2 (legacy guarded on "invoice.php"; now bill.print). */
    public function hedgeVoucher(Request $request, int $id)
    {
        $type = $request->query('type');

        if ($type == 2) {
            $rowinvoice = DB::table('tbl_bill_return')->where('id', $id)->first();
        } else {
            $rowinvoice = DB::table('tbl_bill')->where('id', $id)->first();
        }

        if (! $rowinvoice) {
            abort(404);
        }

        $branch = $rowinvoice->branch;

        validatepermission(Legacy::sessionBranch(), $branch);

        $this->guard($type == 2 ? 'purchase_return.print' : 'bill.print', $rowinvoice);

        $duedatecalc = $this->dueDate($rowinvoice->date, $rowinvoice->invoiceterm ?? null);
        $rowparty = DB::table('tbl_party')->where('id', $rowinvoice->party)->first();
        $rowbranch = DB::table('tbl_branch')->where('id', $branch)->first();

        $invoicedetails = $type == 2
            ? DB::table('tbl_purchase_return_details')->where('purchasereturn_id', $id)->get()
            : DB::table('tbl_bill_details')->where('bill_id', $id)->get();

        $rows = [];
        foreach ($invoicedetails as $rowinvoicedetails) {
            $rows[] = [
                'detail' => $rowinvoicedetails,
                'item' => DB::table('tbl_item')->where('id', $rowinvoicedetails->item_id)->first(),
            ];
        }

        return view('print.bill-hedge-voucher', [
            'id' => $id,
            'type' => $type,
            'rowinvoice' => $rowinvoice,
            'branch' => $branch,
            'duedatecalc' => $duedatecalc,
            'rowparty' => $rowparty,
            'rowbranch' => $rowbranch,
            'rows' => $rows,
            'fmt' => PrintLocale::spellout(),
            'typeuf' => 'Sale Hedge Voucher',
            'shortcut' => 'SHV',
            'backUrl' => $this->backUrl($type),
        ]);
    }

    /** The top-of-file logic of bill.php, shared with billremovedpart.php. */
    protected function billContext(Request $request, int $id): array
    {
        $type = $request->query('type');

        if ($type == 2) {
            $rowbill = DB::table('tbl_purchase_return')->where('id', $id)->first();
        } else {
            $rowbill = DB::table('tbl_bill')->where('id', $id)->first();
        }

        if (! $rowbill) {
            abort(404);
        }

        $branch = $rowbill->branch;

        validatepermission(Legacy::sessionBranch(), $branch);
        view()->share('voidStamp', VoidedDocument::info($type == 2 ? 'purchasereturn' : 'bill', $id)); // FTA plan R1.6

        $this->guard($type == 2 ? 'purchase_return.print' : 'bill.print', $rowbill);

        if ($type == 2) {
            recordPurchaseReturnAudit($rowbill->id, 'Printed', Legacy::userId());
        } else {
            recordBillAudit($rowbill->id, 'Printed', Legacy::userId());
        }

        // Legacy read $rowbill->billterm, a column tbl_bill does not have (always null).
        $duedatecalc = $this->dueDate($rowbill->date, $rowbill->billterm ?? null);

        $rowparty = DB::table('tbl_party')->where('id', $rowbill->party)->first();
        $rowbranch = DB::table('tbl_branch')->where('id', $branch)->first();

        $billdetails = $type == 2
            ? DB::table('tbl_purchase_return_details')->where('purchasereturn_id', $id)->get()
            : DB::table('tbl_bill_details')->where('bill_id', $id)->get();

        if ($type == 2) {
            $title = 'Purchase Return';
            $title1 = 'Purchase Return';
            $typeuf = ($rowbill->billtype ?? null) == 2 ? 'Purchase Return Voucher Fix' : 'Purchase Return Voucher Unfix';
            $shortcut = 'MPR';
        } else {
            $title = 'Purchase Bill';
            $title1 = 'Bill';
            $typeuf = ($rowbill->billtype ?? null) == 2 ? 'Purchase Voucher Fix' : 'Purchase Voucher Unfix';
            $shortcut = ($rowbill->billtype ?? null) == 2 ? 'MPF' : 'MPU';
        }

        $fmt = PrintLocale::spellout();
        $backUrl = $this->backUrl($type);

        return compact('id', 'type', 'rowbill', 'branch', 'duedatecalc', 'fmt', 'rowparty', 'rowbranch',
            'billdetails', 'title', 'title1', 'typeuf', 'shortcut', 'backUrl');
    }

    protected function backUrl(int|string|null $type): string
    {
        return $type == 2
            ? route('filament.admin.resources.purchase-returns.index')
            : route('filament.admin.resources.bills.index');
    }
}

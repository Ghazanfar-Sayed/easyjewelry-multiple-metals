<?php

namespace App\Http\Controllers\Print;

use App\Support\Legacy;
use App\Support\PrintLocale;
use App\Support\ReturnNote;
use App\Support\VoidedDocument;
use Illuminate\Support\Facades\DB;

/**
 * /admin/print/credit-note/{id} — a Metal Sales Return printed as a (Tax) Credit Note to the customer.
 * /admin/print/debit-note/{id}  — a Metal Purchase Return printed as a Debit Note to the supplier.
 *
 * They replace /admin/print/invoice/{id}?type=2 and /admin/print/bill/{id}?type=2 (both now
 * redirect here), which reused the sales invoice / purchase bill layout. Under UAE VAT the credit
 * note of a taxed return is titled "Tax Credit Note" and names the original tax invoice and the
 * reason (Executive Regulation Art. 60); the debit note is a commercial document with the same
 * layout. "Credited" / "Debited" follow the party statement: an Unfix return moves the pure
 * metal and the making (with VAT), a Fix return the total.
 */
class ReturnNoteController extends PrintController
{
    public function creditNote(int $id)
    {
        $row = DB::table('tbl_sales_return')->where('id', $id)->first() ?? abort(404);

        validatepermission(Legacy::sessionBranch(), $row->branch);
        $this->guard('sales_return.print', $row);
        recordSalesReturnAudit($row->id, 'Printed', Legacy::userId());
        view()->share('voidStamp', VoidedDocument::info('salesreturn', $id)); // FTA plan R1.6

        $taxNote = PrintLocale::vat() && (int) $row->salesreturntax === 1;
        $original = ReturnNote::invoice($row->original_invoice_id);

        return view('print.return-note', $this->common($row, DB::table('tbl_sales_return_details')->where('salesreturn_id', $id)->orderBy('id')->get()) + [
            'title' => $taxNote ? 'Tax Credit Note' : 'Credit Note',
            'titleArabic' => $taxNote ? 'إشعار دائن ضريبي' : 'إشعار دائن',
            'numberLabel' => 'Credit Note #',
            'number' => 'MSR-'.$row->id,
            'partyLabel' => 'Customer',
            'unfix' => (int) $row->salesreturntype === 1,
            'originalLabel' => 'Original Invoice',
            'originalNumber' => $original ? ReturnNote::invoiceNumber($original) : null,
            'originalDate' => $original->date ?? null,
            'reference' => (string) $row->salesreturnrefnumber,
            'credited' => true,
            'partySignature' => 'Customer Signature',
            'backUrl' => route('filament.admin.resources.sales-returns.index'),
        ]);
    }

    public function debitNote(int $id)
    {
        $row = DB::table('tbl_purchase_return')->where('id', $id)->first() ?? abort(404);

        validatepermission(Legacy::sessionBranch(), $row->branch);
        $this->guard('purchase_return.print', $row);
        recordPurchaseReturnAudit($row->id, 'Printed', Legacy::userId());
        view()->share('voidStamp', VoidedDocument::info('purchasereturn', $id)); // FTA plan R1.6

        $original = ReturnNote::bill($row->original_bill_id);

        return view('print.return-note', $this->common($row, DB::table('tbl_purchase_return_details')->where('purchasereturn_id', $id)->orderBy('id')->get()) + [
            'title' => 'Debit Note',
            'titleArabic' => 'إشعار مدين',
            'numberLabel' => 'Debit Note #',
            'number' => 'MPR-'.$row->id,
            'partyLabel' => 'Supplier',
            'unfix' => (int) $row->purchasereturntype === 1,
            'originalLabel' => 'Original Bill',
            'originalNumber' => $original ? ReturnNote::billNumber($original) : null,
            'originalDate' => $original->date ?? null,
            // the supplier's own invoice number, as written on our bill
            'originalSupplierRef' => trim((string) ($original->billrefnumber ?? '')),
            'reference' => (string) $row->purchasereturnrefnumber,
            'credited' => false,
            'partySignature' => 'Supplier Signature',
            'backUrl' => route('filament.admin.resources.purchase-returns.index'),
        ]);
    }

    /** The parts both notes share: header row, party, branch, lines, stamp. */
    protected function common(object $row, $details): array
    {
        return [
            'row' => $row,
            'details' => $details,
            'rowparty' => DB::table('tbl_party')->where('id', $row->party)->first(),
            'rowbranch' => DB::table('tbl_branch')->where('id', $row->branch)->first(),
            'stamppath' => $this->stampPath($row->branch),
            'fmt' => PrintLocale::spellout(),
        ];
    }
}

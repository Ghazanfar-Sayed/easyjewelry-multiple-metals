<?php

namespace App\Http\Controllers\Pages;

use App\Support\DebitNote;
use App\Support\Legacy;
use App\Support\ReturnNote;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use RuntimeException;

/**
 * Tax debit notes (FTA plan F8, App\Support\DebitNote; no legacy file): /debitnote?invoice=<id> issues one
 * on an invoice (POST savedebitnote), /debitnoteprint?id=<id> prints it — the panel's View Invoice
 * "Debit note" action and Print of a debit note use the same pages.
 */
class DebitnoteController extends PageController
{
    public function index(Request $request)
    {
        $invoice = DB::table('tbl_invoice')->where('id', (int) $request->query('invoice'))->first();
        abort_if(! $invoice, 404);
        validatepermission(Legacy::sessionBranch(), $invoice->branch);
        if (($error = DebitNote::originalError($invoice)) !== null) {
            return swal_redirect('Not possible', $error, 'error', '/viewinvoice?id='.$invoice->id);
        }

        return view('pages.debitnote', [
            'invoice' => $invoice,
            'number' => ReturnNote::invoiceNumber($invoice),
            'notes' => DebitNote::notesOf((int) $invoice->id),
            'taxable' => (int) $invoice->invoicetax === 1,
        ]);
    }

    public function store(Request $request)
    {
        $invoice = DB::table('tbl_invoice')->where('id', (int) $request->query('invoice'))->first();
        abort_if(! $invoice, 404);
        validatepermission(Legacy::sessionBranch(), $invoice->branch);

        $lines = [];
        foreach ((array) $request->input('description', []) as $i => $description) {
            $lines[] = ['description' => $description, 'amount' => $request->input('amount.'.$i), 'taxable' => $request->input('taxable.'.$i, '0') === '1'];
        }
        $data = ['date' => todbdate($request->input('date')), 'reason' => $request->input('reason'), 'lines' => $lines];
        if (($error = DebitNote::error($invoice, $data)) !== null) {
            return swal_redirect('Please try again !', $error)->withInput();
        }
        try {
            $id = DebitNote::create((int) $invoice->id, $data, (int) Legacy::userId());
        } catch (RuntimeException $e) {
            return swal_redirect('Please try again !', $e->getMessage())->withInput();
        }

        return redirect('/debitnoteprint?id='.$id);
    }

    public function print(Request $request)
    {
        $data = DebitNote::printData((int) $request->query('id'));
        validatepermission(Legacy::sessionBranch(), $data['note']->branch);

        return view('print.debit-note', $data);
    }
}

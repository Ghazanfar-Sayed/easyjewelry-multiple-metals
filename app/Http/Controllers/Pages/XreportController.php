<?php

namespace App\Http\Controllers\Pages;

use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;

/** Port of xreport.php — X Report: invoices with VAT (and their line items) for a date range. */
class XreportController extends PageController
{
    public function index(Request $request)
    {
        $amount_accuracy = (int) cfg('amount_accuracy');

        $getid = $request->query('id');
        $getfromdate = $request->query('fromdate');
        $gettodate = $request->query('todate');

        $fromdate = todbdate($getfromdate, '1970-01-01');
        $todate = todbdate($gettodate, date('Y-m-d'));

        $totalpweight = 0;
        $totalgweight = 0;
        $totalcurrencysales = 0;
        $totaltotalsales = 0;

        $disabled = '';

        $rows = [];

        $invoices = DB::table('tbl_invoice')
            ->whereBetween('date', [$fromdate, $todate])
            ->orderBy('vat', 'desc')
            ->orderBy('invoicerefnumber', 'desc')
            ->get();

        // the line items and party names of every listed invoice in one query each (was one per invoice)
        $vatinvoices = $invoices->filter(fn ($i) => (float) $i->total - (float) $i->subtotal != 0);
        $alldetails = [];
        foreach ($vatinvoices->pluck('id')->chunk(1000) as $chunk) {
            foreach (DB::table('tbl_invoice_details')->whereIn('invoice_id', $chunk->all())->orderBy('vat', 'desc')->orderBy('id')->get() as $detail) {
                $alldetails[(int) $detail->invoice_id][] = $detail;
            }
        }
        $partynames = fetchpartynames($vatinvoices->pluck('party'));

        foreach ($invoices as $rowinvoice) {
            if ((float) $rowinvoice->total - (float) $rowinvoice->subtotal == 0) {
                continue;
            }

            $gweight = 0;
            $pweight = 0;
            $currencysales = 0;
            $totalsales = 0;

            $type = '';

            if ($rowinvoice->invoicetype == 1) {
                $type = "<font color='red'>Unfix</font>";

                $pweight = (float) $rowinvoice->totalpweight;
                $gweight = (float) $rowinvoice->totalgweight;

                $currencysales = (float) $rowinvoice->totalmaking;
            } elseif ($rowinvoice->invoicetype == 2) {
                $type = "<font color='green'>Fix</font>";
                $currencysales = (float) $rowinvoice->total;
            }

            $totalsales = (float) $rowinvoice->total;

            $totalgweight = $totalgweight + $gweight;
            $totalpweight = $totalpweight + $pweight;
            $totalcurrencysales = $totalcurrencysales + $currencysales;
            $totaltotalsales = $totaltotalsales + $totalsales;

            $rows[] = [
                'invoice' => $rowinvoice,
                'type' => $type,
                'details' => $alldetails[(int) $rowinvoice->id] ?? [],
            ];
        }

        return view('pages.xreport', compact(
            'amount_accuracy', 'getid', 'getfromdate', 'gettodate', 'disabled', 'rows', 'partynames'
        ));
    }
}

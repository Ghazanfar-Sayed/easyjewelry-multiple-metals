<?php

namespace App\Http\Controllers\Pages;

use App\Filament\Pages\Reports\VatReportDetail;
use App\Support\Legacy;
use App\Support\VoidedDocument;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;

/** Port of vatreportdetail.php — per-document VAT detail for a given type (1..7; added after the port: 8 Zero Rated Sales). */
class VatreportdetailController extends PageController
{
    public function index(Request $request)
    {
        $amount_accuracy = (int) cfg('amount_accuracy');

        // ====================================================================
        // PARTITION 1: INITIALIZATION & PARAMETER HANDLING
        // ====================================================================
        $getfromdate = $request->query('fromdate');
        $gettodate = $request->query('todate');

        $fromdate = todbdate($getfromdate, '1970-01-01');
        $todate = todbdate($gettodate, date('Y-m-d'));

        if (Legacy::branch() != 0) {
            $branch = Legacy::branch();
        } else {
            $getbranch = $request->query('branch');
            $branch = ($getbranch === null || $getbranch === '' || (int) $getbranch == 0)
                ? 'branch'
                : (int) $getbranch;
        }

        $type = $request->query('type') !== null ? intval($request->query('type')) : 0;

        // ====================================================================
        // PARTITION 2: BUSINESS LOGIC & DATA FETCHING
        // ====================================================================
        $vatbalance = 0;
        $total = 0;
        $report_data = [];

        $range = [$fromdate, $todate];
        // Legacy bound the literal sentinel string "branch" as a PDO parameter (branch = 'branch');
        // the intended "all branches" semantics are applied here via branch_scope().
        $scope = fn ($q) => branch_scope($q, 'branch', $branch);

        switch ($type) {
            case 1: // Metal Sales
                $stmt = chronological_order($scope(VoidedDocument::notVoided(DB::table('tbl_invoice'))->whereBetween('date', $range)->where('invoicetax', 1)))->get();

                foreach ($stmt as $row) {
                    $vat_debit = 0;
                    if ($row->invoicetype == 1) {
                        $vat_credit = ((float) $row->totalmaking - (float) $row->subtotalmaking) * (float) $row->exchangerate;
                        $ctotal = (float) $row->totalmaking * (float) $row->exchangerate;
                    } else {
                        $vat_credit = ((float) $row->total - (float) $row->subtotal + (float) $row->roundoff) * (float) $row->exchangerate;
                        $ctotal = (float) $row->total * (float) $row->exchangerate;
                    }

                    $total += $ctotal;
                    $vatbalance += $vat_credit;
                    $invoicetype = ($row->invoicetype == 2) ? "<font color='green'>Fix</font>" : "<font color='red'>Unfix</font>";

                    $report_data[] = [
                        'raw_date' => strtotime($row->date),
                        'date' => report_datetime($row->date, $row->created_at),
                        'type' => 'Metal Sales ('.$invoicetype.')',
                        'id' => $row->id,
                        'total' => number_format($ctotal, $amount_accuracy).' <b>'.fetchcurrencyabb(1).'</b>',
                        'vat_debit' => $vat_debit,
                        'vat_credit' => $vat_credit,
                    ];
                }
                break;

            case 2: // Metal Purchase
                $stmt = chronological_order($scope(VoidedDocument::notVoided(DB::table('tbl_bill'))->whereBetween('date', $range)->where('billtax', 1)))->get();

                foreach ($stmt as $row) {
                    $vat_credit = 0;
                    $attachmentcount = count(glob(storage_path('app/attachments/bills/'.$row->id.'/*')) ?: []);
                    $attachmentbtncolor = ($attachmentcount == 0) ? "<span class='badge badge-danger'>No Attachment</span>" : '';

                    if ($row->billtype == 1) {
                        $vat_debit = ((float) $row->totalmaking - (float) $row->subtotalmaking + (float) $row->roundoff) * (float) $row->exchangerate;
                        $ctotal = (float) $row->totalmaking * (float) $row->exchangerate;
                    } else {
                        $vat_debit = ((float) $row->total - (float) $row->subtotal) * (float) $row->exchangerate;
                        $ctotal = (float) $row->total * (float) $row->exchangerate;
                    }

                    $total += $ctotal;
                    $vatbalance += $vat_debit;
                    $billtype = ($row->billtype == 2) ? "<font color='green'>Fix</font>" : "<font color='red'>Unfix</font>";

                    $total_display = number_format($ctotal, $amount_accuracy).' <b>'.fetchcurrencyabb(1).'</b> &nbsp;&nbsp;|&nbsp;&nbsp; '.number_format((float) $row->total * (float) $row->exchangerate, $amount_accuracy).' <b>'.fetchcurrencyabb(1).'</b>';

                    $report_data[] = [
                        'raw_date' => strtotime($row->date),
                        'date' => report_datetime($row->date, $row->created_at),
                        'type' => 'Metal Purchase ('.$billtype.') '.$attachmentbtncolor,
                        'id' => $row->id,
                        'total' => $total_display,
                        'vat_debit' => $vat_debit,
                        'vat_credit' => $vat_credit,
                    ];
                }
                break;

            case 3: // Expense
                $stmt = chronological_order($scope(DB::table('tbl_expense_main')->whereBetween('date', $range)->where('taxtype', 1)))->get();

                foreach ($stmt as $row) {
                    $vat_credit = 0;
                    $attachmentcount = count(glob(storage_path('app/attachments/expenses/'.$row->id.'/*')) ?: []);
                    $attachmentbtncolor = ($attachmentcount == 0) ? "<span class='badge badge-danger'>No Attachment</span>" : '';

                    $vat_debit = ((float) $row->total - (float) $row->subtotal) * (float) $row->exchangerate;
                    $vatbalance += $vat_debit;
                    $row_total = (float) $row->total * (float) $row->exchangerate;
                    $total += $row_total;

                    $report_data[] = [
                        'raw_date' => strtotime($row->date),
                        'date' => report_datetime($row->date, $row->created_at),
                        'type' => 'Expense '.$attachmentbtncolor,
                        'id' => $row->id,
                        'total' => number_format($row_total, $amount_accuracy).' <b>'.fetchcurrencyabb(1).'</b>',
                        'vat_debit' => $vat_debit,
                        'vat_credit' => $vat_credit,
                    ];
                }
                break;

            case 4: // VAT Paid
                $stmt = chronological_order($scope(DB::table('tbl_transaction_currency')->whereBetween('date', $range)->where('type', 1)->where('party', 0)->where('currency', 1)))->get();

                foreach ($stmt as $row) {
                    // Legacy read $row->total; tbl_transaction_currency has no "total" column (null -> 0).
                    $vat_debit = (float) ($row->total ?? 0);
                    $vat_credit = 0;
                    $vatbalance -= $vat_debit;

                    $report_data[] = [
                        'raw_date' => strtotime($row->date),
                        'date' => report_datetime($row->date, $row->created_at),
                        'type' => 'VAT Paid',
                        'id' => $row->id,
                        'total' => '-',
                        'vat_debit' => $vat_debit,
                        'vat_credit' => $vat_credit,
                    ];
                }
                break;

            case 5: // VAT Received
                $stmt = chronological_order($scope(DB::table('tbl_transaction_currency')->whereBetween('date', $range)->where('type', 2)->where('party', 0)->where('currency', 1)))->get();

                foreach ($stmt as $row) {
                    $vat_debit = 0;
                    // Legacy read $row->total; tbl_transaction_currency has no "total" column (null -> 0).
                    $vat_credit = (float) ($row->total ?? 0);
                    $vatbalance += $vat_credit;

                    $report_data[] = [
                        'raw_date' => strtotime($row->date),
                        'date' => report_datetime($row->date, $row->created_at),
                        'type' => 'VAT Received',
                        'id' => $row->id,
                        'total' => '-',
                        'vat_debit' => $vat_debit,
                        'vat_credit' => $vat_credit,
                    ];
                }
                break;

            case 6: // Metal Sales Return
                $stmt = chronological_order($scope(VoidedDocument::notVoided(DB::table('tbl_sales_return'))->whereBetween('date', $range)->where('salesreturntax', 1)))->get();

                foreach ($stmt as $row) {
                    $vat_credit = 0;
                    if ($row->salesreturntype == 1) {
                        $vat_debit = ((float) $row->totalmaking - (float) $row->subtotalmaking) * (float) $row->exchangerate;
                        $ctotal = (float) $row->totalmaking * (float) $row->exchangerate;
                    } else {
                        $vat_debit = ((float) $row->total - (float) $row->subtotal + (float) $row->roundoff) * (float) $row->exchangerate;
                        $ctotal = (float) $row->total * (float) $row->exchangerate;
                    }

                    $total += $ctotal;
                    $vatbalance -= $vat_debit;

                    $report_data[] = [
                        'raw_date' => strtotime($row->date),
                        'date' => report_datetime($row->date, $row->created_at),
                        'type' => 'Metal Sales Return',
                        'id' => $row->id,
                        'total' => number_format($ctotal, $amount_accuracy).' <b>'.fetchcurrencyabb(1).'</b>',
                        'vat_debit' => $vat_debit,
                        'vat_credit' => $vat_credit,
                    ];
                }
                break;

            case 7: // Metal Purchase Return
                $stmt = chronological_order($scope(VoidedDocument::notVoided(DB::table('tbl_purchase_return'))->whereBetween('date', $range)->where('purchasereturntax', 1)))->get();

                foreach ($stmt as $row) {
                    $vat_debit = 0;
                    if ($row->purchasereturntype == 1) {
                        $vat_credit = ((float) $row->totalmaking - (float) $row->subtotalmaking) * (float) $row->exchangerate;
                        $ctotal = (float) $row->totalmaking * (float) $row->exchangerate;
                    } else {
                        $vat_credit = ((float) $row->total - (float) $row->subtotal + (float) $row->roundoff) * (float) $row->exchangerate;
                        $ctotal = (float) $row->total * (float) $row->exchangerate;
                    }

                    $total += $ctotal;
                    $vatbalance += $vat_credit;

                    $report_data[] = [
                        'raw_date' => strtotime($row->date),
                        'date' => report_datetime($row->date, $row->created_at),
                        'type' => 'Metal Purchase Return',
                        'id' => $row->id,
                        'total' => number_format($ctotal, $amount_accuracy).' <b>'.fetchcurrencyabb(1).'</b>',
                        'vat_debit' => $vat_debit,
                        'vat_credit' => $vat_credit,
                    ];
                }
                break;

            case 8: // Zero Rated Sales — added after the port, the invoices of the VAT Report's row
                foreach (VatReportDetail::zeroRatedInvoices($range, $branch) as [$row, $ctotal, $invoicetype]) {
                    $total += $ctotal;

                    $report_data[] = [
                        'raw_date' => strtotime($row->date),
                        'date' => report_datetime($row->date, $row->created_at),
                        'type' => 'Zero Rated Sales ('.$invoicetype.')',
                        'id' => $row->id,
                        'total' => number_format($ctotal, $amount_accuracy).' <b>'.fetchcurrencyabb(1).'</b>',
                        'vat_debit' => 0,
                        'vat_credit' => 0,
                    ];
                }
                break;
        }

        return view('pages.vatreportdetail', compact(
            'amount_accuracy', 'getfromdate', 'gettodate', 'branch', 'type',
            'report_data', 'total', 'vatbalance'
        ));
    }
}

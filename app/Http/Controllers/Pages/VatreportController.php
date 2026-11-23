<?php

namespace App\Http\Controllers\Pages;

use App\Services\VatLedger;
use App\Services\VatRegisterService;
use App\Support\Legacy;
use App\Support\VatPeriods;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;

/** Port of vatreport.php — VAT Report (sales / returns / purchase / expense / paid / received) with quarter presets. */
class VatreportController extends PageController
{
    public function index(Request $request)
    {
        $amount_accuracy = (int) cfg('amount_accuracy');

        $getfromdate = $request->query('fromdate');
        $gettodate = $request->query('todate');

        $fromdate = todbdate($getfromdate, '1970-01-01');
        $todate = todbdate($gettodate, date('Y-m-d'));

        if (Legacy::branch() != 0) {
            $branch = Legacy::branch();
        } else {
            $getbranch = $request->query('branch');
            if ($getbranch === null || $getbranch === '' || (int) $getbranch == 0) {
                $branch = 'branch';
            } else {
                $branch = (int) $getbranch;
            }
        }

        // The preset buttons (format: dd/mm/yyyy): the legacy four quarters (Nov-Dec-Jan … Aug-Sep-Oct)
        // by default; added after the port: the company's own VAT quarters or months (VatPeriods).
        $quarters = array_map(
            fn (array $period): array => [$period[0], date('d/m/Y', strtotime($period[1])), date('d/m/Y', strtotime($period[2]))],
            VatPeriods::periods(),
        );

        $range = [$fromdate, $todate];

        // --- CALCULATIONS FOR THE 4 BOTTOM BUTTONS / BOXES ---
        $branch_sql_cond = ($branch == 'branch') ? '' : ' AND branch='.(int) $branch;

        // 1. Total Sales from tbl_invoice (Box 1)
        $ts_unfix = (float) (DB::selectOne('SELECT SUM(totalmaking * exchangerate) AS stotal FROM tbl_invoice WHERE (date BETWEEN ? AND ?) AND invoicetype=1'.$branch_sql_cond, $range)->stotal ?? 0);
        $ts_fix = (float) (DB::selectOne('SELECT SUM(total * exchangerate) AS stotal FROM tbl_invoice WHERE (date BETWEEN ? AND ?) AND invoicetype=2'.$branch_sql_cond, $range)->stotal ?? 0);

        $box1_total_sales = $ts_unfix + $ts_fix;

        // FTA plan F11: every VAT figure comes from the one VAT engine (App\Services\VatLedger, built
        // on the VAT registers), the same as the panel's VAT Report: the nets are the taxable amounts
        // (no longer VAT ÷ 0.05) and zero-rated sales are the lines without VAT (the legacy filter
        // tested invoicetax=0, but Tax-Free is 2)
        $ledger = app(VatLedger::class)->summary($fromdate, $todate, $branch);

        $box2_vat_credited = $ledger['sales']['vat'];
        $box3_sales_amount = $ledger['sales']['net'];
        $box4_zero_rated = $ledger['zero_rated'];

        $sales_amount = $ledger['sales']['vat'];
        $zero_sales_row_total = $ledger['zero_rated'];
        $sales_return_amount = $ledger['salesreturns']['vat'];
        $purchase_amount = $ledger['purchases']['vat'];
        $purchase_return_amount = $ledger['purchasereturns']['vat'];
        $expense_amount = $ledger['expenses']['vat'];
        $vat_paid_amount = $ledger['paid'];
        $vat_received_amount = $ledger['received'];

        // TAV ON SALES -VAT ON SALES RETURN - VAT ON PURCHASE + VAT ON PURCHASE RETURN -VAT ON EXPENSE -VAT ON PAID + VAT RECEIVED
        $vatbalance = $ledger['balance'];

        // Determine SUBMITED text/value based on rules
        $is_equal = (round($vatbalance, 2) == 0);
        $has_vat_payment = ($vat_paid_amount > 0 || $vat_received_amount > 0);

        if ($is_equal) {
            $submitted_text = '0';
        } else {
            if ($has_vat_payment) {
                $submitted_text = 'Check error';
            } else {
                $submitted_text = 'Submission Due';
            }
        }

        // --- ROW VALUES: the taxable amount and VAT + taxable amount ---
        $sales_net_amount = $ledger['sales']['net'];
        $sales_total_amount = $sales_amount + $sales_net_amount;

        $zero_sales_net_amount = $zero_sales_row_total;

        $sales_return_net_amount = $ledger['salesreturns']['net'];
        $sales_return_total_amount = $sales_return_amount + $sales_return_net_amount;

        $purchase_net_amount = $ledger['purchases']['net'];
        $purchase_total_amount = $purchase_amount + $purchase_net_amount;

        $purchase_return_net_amount = $ledger['purchasereturns']['net'];
        $purchase_return_total_amount = $purchase_return_amount + $purchase_return_net_amount;

        $expense_net_amount = $ledger['expenses']['net'];
        $expense_total_amount = $expense_amount + $expense_net_amount;

        // a refund of VAT has no taxable amount (the legacy row showed refund ÷ 0.05)
        $vat_received_net_amount = 0;
        $vat_received_total_amount = $vat_received_amount;

        // added after the port: the sales and purchases per VAT code of the items
        $vatCodes = app(VatRegisterService::class)->byVatCode($getfromdate, $gettodate, $branch);

        return view('pages.vatreport', compact(
            'amount_accuracy', 'getfromdate', 'gettodate', 'fromdate', 'todate', 'branch',
            'quarters', 'vatCodes',
            'box1_total_sales', 'box2_vat_credited', 'box3_sales_amount', 'box4_zero_rated',
            'submitted_text', 'vatbalance',
            'sales_amount', 'sales_net_amount', 'sales_total_amount',
            'zero_sales_row_total', 'zero_sales_net_amount',
            'sales_return_amount', 'sales_return_net_amount', 'sales_return_total_amount',
            'purchase_amount', 'purchase_net_amount', 'purchase_total_amount',
            'purchase_return_amount', 'purchase_return_net_amount', 'purchase_return_total_amount',
            'expense_amount', 'expense_net_amount', 'expense_total_amount',
            'vat_paid_amount',
            'vat_received_amount', 'vat_received_net_amount', 'vat_received_total_amount'
        ));
    }

    /** Added after the port: the "VAT Quarter" form of the page saves the company's VAT periods (VatPeriods). */
    public function store(Request $request)
    {
        if ($request->has('savevatperiod') && VatPeriods::canChange()) {
            VatPeriods::save((int) $request->input('vat_period'));
        }

        $query = array_filter($request->only(['fromdate', 'todate', 'branch']), 'filled');

        return redirect('/vatreport'.($query ? '?'.http_build_query($query) : ''));
    }
}

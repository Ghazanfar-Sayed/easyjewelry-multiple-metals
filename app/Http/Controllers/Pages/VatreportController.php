<?php

namespace App\Http\Controllers\Pages;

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

        // 2. Total VAT Credited from tbl_invoice (Box 2)
        $vc_unfix = (float) (DB::selectOne('SELECT SUM((totalmaking - subtotalmaking) * exchangerate) AS stotal FROM tbl_invoice WHERE (date BETWEEN ? AND ?) AND invoicetax=1 AND invoicetype=1'.$branch_sql_cond, $range)->stotal ?? 0);
        $vc_fix = (float) (DB::selectOne('SELECT SUM((total - subtotal + roundoff) * exchangerate) AS stotal FROM tbl_invoice WHERE (date BETWEEN ? AND ?) AND invoicetax=1 AND invoicetype=2'.$branch_sql_cond, $range)->stotal ?? 0);

        $box2_vat_credited = $vc_unfix + $vc_fix;

        // 3. Sales Amount (Box 3: Box 2 divide by 0.05)
        $box3_sales_amount = ($box2_vat_credited != 0) ? ($box2_vat_credited / 0.05) : 0;

        // 4. Zero Rated Sales
        $zs_unfix = (float) (DB::selectOne('SELECT SUM(totalmaking * exchangerate) AS stotal FROM tbl_invoice WHERE (date BETWEEN ? AND ?) AND (invoicetax=0 OR (totalmaking - subtotalmaking) = 0) AND invoicetype=1'.$branch_sql_cond, $range)->stotal ?? 0);
        $zs_fix = (float) (DB::selectOne('SELECT SUM(total * exchangerate) AS stotal FROM tbl_invoice WHERE (date BETWEEN ? AND ?) AND (invoicetax=0 OR (total - subtotal + roundoff) = 0) AND invoicetype=2'.$branch_sql_cond, $range)->stotal ?? 0);

        $box4_zero_rated = $zs_unfix + $zs_fix;

        // --- PRE-FETCH ALL DATA TO EVALUATE LOGIC FIRST ---
        $bsql = branch_sql('branch', $branch);

        // 1. VAT on Sales
        $su_row = DB::selectOne('select sum( (totalmaking-subtotalmaking) * exchangerate) as stotal from tbl_invoice where (date between ? and ?) AND invoicetax=1 AND invoicetype=1 AND '.$bsql, $range);
        $sf_row = DB::selectOne('select sum( (total-subtotal+roundoff) * exchangerate) as stotal from tbl_invoice where (date between ? and ?) AND invoicetax=1 AND invoicetype=2 AND '.$bsql, $range);
        $sales_amount = ((float) $sf_row->stotal + (float) $su_row->stotal);

        // 2. Zero Rated Sales
        $z_un_row = DB::selectOne('select sum(totalmaking * exchangerate) as stotal from tbl_invoice where (date between ? and ?) AND (invoicetax=0 OR (totalmaking-subtotalmaking)=0) AND invoicetype=1 AND '.$bsql, $range);
        $z_fx_row = DB::selectOne('select sum(total * exchangerate) as stotal from tbl_invoice where (date between ? and ?) AND (invoicetax=0 OR (total-subtotal+roundoff)=0) AND invoicetype=2 AND '.$bsql, $range);
        $zero_sales_row_total = ((float) $z_fx_row->stotal + (float) $z_un_row->stotal);

        // 3. VAT on Sales Return
        $sru_row = DB::selectOne('select sum( (totalmaking-subtotalmaking) * exchangerate) as stotal from tbl_sales_return where (date between ? and ?) AND salesreturntax=1 AND salesreturntype=1 AND '.$bsql, $range);
        $srf_row = DB::selectOne('select sum( (total-subtotal+roundoff) * exchangerate) as stotal from tbl_sales_return where (date between ? and ?) AND salesreturntax=1 AND salesreturntype=2 AND '.$bsql, $range);
        $sales_return_amount = ((float) $srf_row->stotal + (float) $sru_row->stotal);

        // 4. VAT on Purchase
        $pu_row = DB::selectOne('select sum( (totalmaking-subtotalmaking) * exchangerate) as stotal from tbl_bill where (date between ? and ?) AND billtax=1 AND billtype=1 AND '.$bsql, $range);
        $pf_row = DB::selectOne('select sum( (total-subtotal+roundoff) * exchangerate) as stotal from tbl_bill where (date between ? and ?) AND billtype=2 AND billtax=1 AND '.$bsql, $range);
        $purchase_amount = ((float) $pf_row->stotal + (float) $pu_row->stotal);

        // 5. VAT on Purchase Return
        $pru_row = DB::selectOne('select sum( (totalmaking-subtotalmaking) * exchangerate) as stotal from tbl_purchase_return where (date between ? and ?) AND purchasereturntax=1 AND purchasereturntype=1 AND '.$bsql, $range);
        $prf_row = DB::selectOne('select sum( (total-subtotal+roundoff) * exchangerate) as stotal from tbl_purchase_return where (date between ? and ?) AND purchasereturntax=1 AND purchasereturntype=2 AND '.$bsql, $range);
        $purchase_return_amount = ((float) $prf_row->stotal + (float) $pru_row->stotal);

        // 6. VAT on Expense
        $expense_amount = (float) (DB::selectOne('select sum((total-subtotal) * exchangerate) as stotal from tbl_expense_main where (date between ? and ?) AND '.$bsql, $range)->stotal ?? 0);

        // 7. VAT Paid
        $vat_paid_amount = (float) (DB::selectOne('select sum(amount) as stotal from tbl_transaction_currency where (date between ? and ?) AND type=1 AND party=0 AND currency=1 AND '.$bsql, $range)->stotal ?? 0);

        // 8. VAT Received
        $vat_received_amount = (float) (DB::selectOne('select sum(amount) as stotal from tbl_transaction_currency where (date between ? and ?) AND type=2 AND party=0 AND currency=1 AND '.$bsql, $range)->stotal ?? 0);

        // --- Formula Calculation ---
        // TAV ON SALES -VAT ON SALES RETURN - VAT ON PURCHASE + VAT ON PURCHASE RETURN -VAT ON EXPENSE -VAT ON PAID + VAT RECEIVED
        $vatbalance = $sales_amount - $sales_return_amount - $purchase_amount + $purchase_return_amount - $expense_amount - $vat_paid_amount + $vat_received_amount;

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

        // --- ROW VALUES ---
        $sales_net_amount = ($sales_amount != 0) ? ($sales_amount / 0.05) : 0;
        $sales_total_amount = $sales_amount + $sales_net_amount;

        $zero_sales_net_amount = $zero_sales_row_total;

        $sales_return_net_amount = ($sales_return_amount != 0) ? ($sales_return_amount / 0.05) : 0;
        $sales_return_total_amount = $sales_return_amount + $sales_return_net_amount;

        $purchase_net_amount = ($purchase_amount != 0) ? ($purchase_amount / 0.05) : 0;
        $purchase_total_amount = $purchase_amount + $purchase_net_amount;

        $purchase_return_net_amount = ($purchase_return_amount != 0) ? ($purchase_return_amount / 0.05) : 0;
        $purchase_return_total_amount = $purchase_return_amount + $purchase_return_net_amount;

        $expense_net_amount = ($expense_amount != 0) ? ($expense_amount / 0.05) : 0;
        $expense_total_amount = $expense_amount + $expense_net_amount;

        $vat_received_net_amount = ($vat_received_amount != 0) ? ($vat_received_amount / 0.05) : 0;
        $vat_received_total_amount = $vat_received_amount + $vat_received_net_amount;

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

<?php

namespace App\Http\Controllers\Pages;

use App\Models\MetalRevaluation;
use App\Models\PartyType;
use App\Support\ChequePayment;
use App\Support\Legacy;
use App\Support\VoidedDocument;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;

/**
 * Port of dailyreport.php — the "Daily Report" page.
 * dashboard.php simply required dailyreport.php, so GET /dashboard also lands here.
 */
class DailyreportController extends PageController
{
    public function index(Request $request)
    {
        $weight_accuracy = (int) cfg('weight_accuracy');
        $amount_accuracy = (int) cfg('amount_accuracy');

        // ---- date (single day) ----
        if ($request->query('fromdate') === null || $request->query('fromdate') === '') {
            $fromdate = date('Y-m-d');
            $todate = date('Y-m-d');
        } else {
            $fromdate = todbdate($request->query('fromdate'), date('Y-m-d'));
            $todate = todbdate($request->query('fromdate'), date('Y-m-d'));
        }
        $range = [$fromdate, $todate];

        // ---- branch: session branch wins; admins may pick ?branch= (0/empty = all = "branch") ----
        if (Legacy::branch() != 0) {
            $branch = Legacy::branch();
        } else {
            $qb = $request->query('branch');
            if ($qb === null || $qb === '' || (int) $qb == 0) {
                $branch = 'branch';
            } else {
                $branch = (int) $qb;
            }
        }

        // ================= Sales =================
        $sales = [];
        $salestotalamount = 0;
        $salestotalgweight = 0;

        $invoices = chronological_order(branch_scope(VoidedDocument::notVoided(DB::table('tbl_invoice'))->whereBetween('date', $range), 'branch', $branch))->get();
        foreach ($invoices as $rowinvoice) {
            $salestotalamount += ((float) $rowinvoice->total * (float) $rowinvoice->exchangerate);
            $salestotalgweight += (float) $rowinvoice->totalgweight;

            $paidamount = (float) DB::table('tbl_transaction_currency')->where('invoiceidpaid', $rowinvoice->id)->sum('amount');

            $items = '';
            $details = DB::table('tbl_invoice_details')->where('invoice_id', $rowinvoice->id)->groupBy('item_id')->get();
            foreach ($details as $rowinvoicedetails) {
                if ($items == '') {
                    $items = (string) $rowinvoicedetails->description;
                } else {
                    $items = $items.', '.$rowinvoicedetails->description;
                }
            }

            $partytype = DB::table('tbl_party')->where('id', $rowinvoice->party)->value('type');

            // legacy: an "Online" badge only; now every party type gets one (gray = Bootstrap "secondary")
            $typebadge = '';
            if ((int) $partytype > 0) {
                $color = PartyType::color($partytype);
                $typebadge = ' <span class="badge badge-'.($color === 'gray' ? 'secondary' : $color).'">'.e(fetchpartytypename($partytype)).'</span> ';
            }

            $sales[] = [
                'row' => $rowinvoice,
                'partyname' => fetchpartyname($rowinvoice->party),
                'typebadge' => $typebadge,
                'items' => $items,
                'currencyabb' => fetchcurrencyabb($rowinvoice->currency),
                'balance' => (float) $rowinvoice->total - $paidamount,
            ];
        }

        // ================= Received (type 2) =================
        [$received, $receivedtotalamount] = $this->currencyTransactions($range, $branch, 2);

        // ================= Purchases =================
        $purchases = [];
        $purchasetotalamount = 0;
        $purchasetotalgweight = 0;

        $bills = chronological_order(branch_scope(VoidedDocument::notVoided(DB::table('tbl_bill'))->whereBetween('date', $range), 'branch', $branch))->get();
        foreach ($bills as $rowbill) {
            $purchasetotalamount += ((float) $rowbill->total * (float) $rowbill->exchangerate);
            $purchasetotalgweight += (float) $rowbill->totalgweight;

            $items = '';
            $details = DB::table('tbl_bill_details')->where('bill_id', $rowbill->id)->groupBy('item_id')->get();
            foreach ($details as $rowbilldetails) {
                if ($items == '') {
                    $items = (string) $rowbilldetails->description;
                } else {
                    $items = $items.', '.$rowbilldetails->description;
                }
            }

            $purchases[] = [
                'row' => $rowbill,
                'partyname' => fetchpartyname($rowbill->party),
                'items' => $items,
                'currencyabb' => fetchcurrencyabb($rowbill->currency),
            ];
        }

        // ================= Paid (type 1) =================
        [$paid, $paidtotalamount] = $this->currencyTransactions($range, $branch, 1);

        // ================= Sales Returns =================
        $salesreturns = [];
        $salesreturntotalamount = 0;
        $salesreturntotalgweight = 0;

        $srs = chronological_order(branch_scope(VoidedDocument::notVoided(DB::table('tbl_sales_return'))->whereBetween('date', $range), 'branch', $branch))->get();
        foreach ($srs as $rowsalesreturn) {
            $salesreturntotalamount += ((float) $rowsalesreturn->total * (float) $rowsalesreturn->exchangerate);
            $salesreturntotalgweight += (float) $rowsalesreturn->totalgweight;

            $items = '';
            $details = DB::table('tbl_sales_return_details')->where('salesreturn_id', $rowsalesreturn->id)->groupBy('item_id')->get();
            foreach ($details as $rowsalesreturndetails) {
                if ($items == '') {
                    $items = (string) $rowsalesreturndetails->description;
                } else {
                    $items = $items.', '.$rowsalesreturndetails->description;
                }
            }

            $salesreturns[] = [
                'row' => $rowsalesreturn,
                'partyname' => fetchpartyname($rowsalesreturn->party),
                'items' => $items,
                'currencyabb' => fetchcurrencyabb($rowsalesreturn->currency),
            ];
        }

        // ================= Purchase Returns =================
        $purchasereturns = [];
        $purchasereturntotalamount = 0;
        $purchasereturntotalgweight = 0;

        $prs = chronological_order(branch_scope(VoidedDocument::notVoided(DB::table('tbl_purchase_return'))->whereBetween('date', $range), 'branch', $branch))->get();
        foreach ($prs as $rowpurchasereturn) {
            $purchasereturntotalamount += ((float) $rowpurchasereturn->total * (float) $rowpurchasereturn->exchangerate);
            $purchasereturntotalgweight += (float) $rowpurchasereturn->totalgweight;

            $items = '';
            $details = DB::table('tbl_purchase_return_details')->where('purchasereturn_id', $rowpurchasereturn->id)->groupBy('item_id')->get();
            foreach ($details as $rowpurchasereturndetails) {
                if ($items == '') {
                    $items = (string) $rowpurchasereturndetails->description;
                } else {
                    $items = $items.', '.$rowpurchasereturndetails->description;
                }
            }

            $purchasereturns[] = [
                'row' => $rowpurchasereturn,
                'partyname' => fetchpartyname($rowpurchasereturn->party),
                'items' => $items,
                'currencyabb' => fetchcurrencyabb($rowpurchasereturn->currency),
            ];
        }

        // ================= Cheques (tbl_expense_main) =================
        $cheques = [];
        $chequetotalamount = 0;

        $expenses = chronological_order(branch_scope(DB::table('tbl_expense_main')->whereBetween('date', $range), 'branch', $branch))->get();
        foreach ($expenses as $rowexpense) {
            $chequetotalamount += ((float) $rowexpense->total * (float) $rowexpense->exchangerate);

            $cheques[] = [
                'row' => $rowexpense,
                // a Credit Party cheque has no bank: it names the party it is owed to
                'accountname' => ChequePayment::isCredit($rowexpense->payment_mode ?? null)
                    ? ChequePayment::creditText($rowexpense->party)
                    : fetchaccountname($rowexpense->expense_account),
                'currencyabb' => fetchcurrencyabb($rowexpense->currency),
            ];
        }

        // ================= Journals =================
        $journals = [];
        $journaltotalamount = 0;

        $js = chronological_order(branch_scope(DB::table('tbl_journal')->whereBetween('date', $range), 'branch', $branch))->get();
        foreach ($js as $rowjournal) {
            $journaltotalamount += (float) $rowjournal->amount * (float) $rowjournal->exchangerate;

            $journals[] = [
                'row' => $rowjournal,
                'from_account' => $this->journalAccountLabel($rowjournal->from_account, (int) $rowjournal->from_party),
                'to_account' => $this->journalAccountLabel($rowjournal->to_account, (int) $rowjournal->to_party),
                'currencyabb' => fetchcurrencyabb($rowjournal->currency),
            ];
        }

        // ================= Bank Transfer (not branch filtered in SQL) =================
        $transfers = [];

        $bts = chronological_order(DB::table('tbl_bank_transfer')->whereBetween('date', $range))->get();
        foreach ($bts as $rowtransfer) {
            $rowaccountcurrencyfrom = DB::table('tbl_account')->select('currency', 'branch')->where('id', $rowtransfer->from_bank_account)->first();
            $rowaccountcurrencyto = DB::table('tbl_account')->select('currency', 'branch')->where('id', $rowtransfer->to_bank_account)->first();

            // legacy: if($branch != 0 && to.branch != $branch && from.branch != $branch) continue;
            // ("branch" sentinel = all branches = no skipping)
            if ($branch !== 'branch' && (int) $branch != 0
                && (int) ($rowaccountcurrencyto->branch ?? 0) != (int) $branch
                && (int) ($rowaccountcurrencyfrom->branch ?? 0) != (int) $branch) {
                continue;
            }

            $transfers[] = [
                'row' => $rowtransfer,
                'fromname' => fetchaccountname($rowtransfer->from_bank_account),
                'toname' => fetchaccountname($rowtransfer->to_bank_account),
                // legacy used the "to" account currency for both amounts
                'currencyabb' => fetchcurrencyabb($rowaccountcurrencyto->currency ?? 0),
            ];
        }

        // ================= Exchanges (not branch filtered) =================
        $exchanges = [];

        $mes = chronological_order(DB::table('tbl_exchange_metal')->whereBetween('date', $range))->get();
        foreach ($mes as $rowmetalexchange) {
            $out = DB::table('tbl_exchange_metal_details')->where('type', 1)->where('exchange_metal_id', $rowmetalexchange->id)
                ->selectRaw('sum(gweight) as tgweightout, sum(pweight) as tpweightout')->first();
            $in = DB::table('tbl_exchange_metal_details')->where('type', 2)->where('exchange_metal_id', $rowmetalexchange->id)
                ->selectRaw('sum(gweight) as tgweightin, sum(pweight) as tpweightin')->first();

            $exchanges[] = [
                'row' => $rowmetalexchange,
                'tgweightout' => (float) ($out->tgweightout ?? 0),
                'tpweightout' => (float) ($out->tpweightout ?? 0),
                'tgweightin' => (float) ($in->tgweightin ?? 0),
                'tpweightin' => (float) ($in->tpweightin ?? 0),
            ];
        }

        // ================= Metal Transactions =================
        $metaltransactions = [];

        // the voucher has no created_at of its own: its time is that of its first line
        $tms = branch_scope(DB::table('tbl_transaction_metal_main')->whereBetween('date', $range), 'branch', $branch)
            ->orderBy('date')
            ->orderBy(DB::table('tbl_transaction_metal')->selectRaw('min(created_at)')->whereColumn('transaction_metal_id', 'tbl_transaction_metal_main.id'))
            ->orderBy('id')
            ->get();
        foreach ($tms as $rowpayment) {
            $rowtransactiondetail = DB::table('tbl_transaction_metal')->where('transaction_metal_id', $rowpayment->id)
                ->selectRaw('sum(quantity) as tqty, sum(gweight) as tgweight, sum(pweight) as tpweight')->first();

            $type = '';
            if ((int) $rowpayment->type == 1) {
                $type = "<font color='red'>Pay</font>";
            } elseif ((int) $rowpayment->type == 2) {
                $type = "<font color='green'>Receive</font>";
            }

            $to_party = '-';
            if ((int) $rowpayment->to_party != 0) {
                $to_party = fetchpartyname($rowpayment->to_party);
            }

            $metaltransactions[] = [
                'row' => $rowpayment,
                'type' => $type,
                'partyname' => fetchpartyname($rowpayment->party),
                'to_party' => $to_party,
                'tgweight' => (float) ($rowtransactiondetail->tgweight ?? 0),
                'tpweight' => (float) ($rowtransactiondetail->tpweight ?? 0),
            ];
        }

        // ================= Fixings =================
        $fixings = [];
        $fixingtotalquanity = 0;
        $fixingtotalamount = 0;

        $fxs = chronological_order(branch_scope(DB::table('tbl_fix_metal')->whereBetween('date', $range), 'branch', $branch))->get();
        foreach ($fxs as $rowfixing) {
            if ((int) $rowfixing->type == 1) {
                $fixingtotalquanity -= (float) $rowfixing->pweight;
                $fixingtotalamount += (float) $rowfixing->amount * (float) $rowfixing->exchangerate;
                $type = 'Sell (Metal to Currency)';
            } else {
                $fixingtotalquanity += (float) $rowfixing->pweight;
                $fixingtotalamount -= (float) $rowfixing->amount * (float) $rowfixing->exchangerate;
                $type = 'Buy (Currency to Metal)';
            }

            $fixings[] = [
                'row' => $rowfixing,
                'type' => $type,
                'partyname' => fetchpartyname($rowfixing->party),
                'currencyabb' => fetchcurrencyabb($rowfixing->currency),
            ];
        }

        // ================= Metal Revaluations (port-era, no legacy section) =================
        // totals add up posted revaluations only: a draft has not moved any stock yet
        $revaluations = [];
        $revaluationtotalweight = 0;
        $revaluationtotalamount = 0;

        $rvs = chronological_order(branch_scope(DB::table('tbl_metal_revaluation')->whereBetween('date', $range), 'branch', $branch))->get();
        foreach ($rvs as $rowrevaluation) {
            $posted = (int) $rowrevaluation->status === MetalRevaluation::STATUS_POSTED;

            if ($posted) {
                $revaluationtotalweight += (float) $rowrevaluation->weight_difference;
                $revaluationtotalamount += (float) $rowrevaluation->amount_difference;
            }

            $revaluations[] = [
                'row' => $rowrevaluation,
                'posted' => $posted,
            ];
        }

        $basecurrencyabb = fetchcurrencyabb(1);

        return view('pages.dailyreport', compact(
            'fromdate', 'todate', 'branch', 'weight_accuracy', 'amount_accuracy', 'basecurrencyabb',
            'sales', 'salestotalamount', 'salestotalgweight',
            'received', 'receivedtotalamount',
            'purchases', 'purchasetotalamount', 'purchasetotalgweight',
            'paid', 'paidtotalamount',
            'salesreturns', 'salesreturntotalamount', 'salesreturntotalgweight',
            'purchasereturns', 'purchasereturntotalamount', 'purchasereturntotalgweight',
            'cheques', 'chequetotalamount',
            'journals', 'journaltotalamount',
            'transfers', 'exchanges', 'metaltransactions',
            'fixings', 'fixingtotalquanity', 'fixingtotalamount',
            'revaluations', 'revaluationtotalweight', 'revaluationtotalamount'
        ));
    }

    /**
     * Received (type 2) / Paid (type 1) sections of tbl_transaction_currency.
     *
     * @return array{0: array, 1: float}
     */
    private function currencyTransactions(array $range, int|string $branch, int $type): array
    {
        $rows = [];
        $totalamount = 0;

        // per-method sub-totals (computed but never displayed by the legacy page)
        $method1 = $method2 = $method3 = $method4 = $method5 = 0;

        $payments = chronological_order(branch_scope(DB::table('tbl_transaction_currency')->whereBetween('date', $range)->where('type', $type), 'branch', $branch))->get();
        foreach ($payments as $rowpayment) {
            $rate = (float) fetchcurrencyexchangerate($rowpayment->currency);
            $method = '';

            if ((int) $rowpayment->method == 1) {
                $method = 'Cash';
                $method1 += ((float) $rowpayment->amount * $rate);
            } elseif ((int) $rowpayment->method == 2) {
                $method = 'Credit/Debit Card';
                $method2 += ((float) $rowpayment->amount * $rate);
            } elseif ((int) $rowpayment->method == 3) {
                $method = 'Zelle';
                $method3 += ((float) $rowpayment->amount * $rate);
            } elseif ((int) $rowpayment->method == 4) {
                $method = 'Cheque';
                $method4 += ((float) $rowpayment->amount * $rate);
            } elseif ((int) $rowpayment->method == 5) {
                $method = 'Bank Wire';
                $method5 += ((float) $rowpayment->amount * $rate);
            }

            $totalamount += ((float) $rowpayment->amount * $rate);

            $rows[] = [
                'row' => $rowpayment,
                'partyname' => fetchpartyname($rowpayment->party),
                'method' => $method,
                'bankname' => fetchaccountname($rowpayment->bank_account),
                'currencyabb' => fetchcurrencyabb($rowpayment->currency),
            ];
        }

        return [$rows, $totalamount];
    }

    /** "Type > [Sub-account >] Name (Branch)" label for a journal leg (HTML, as the legacy page built it). */
    private function journalAccountLabel($accountid, int $isparty): string
    {
        if ($isparty == 0) {
            $rowaccount = DB::table('tbl_account')->where('id', $accountid)->first();

            $typeacc = '';
            switch ((int) ($rowaccount->type ?? 0)) {
                case 1: $typeacc = 'Bank';
                    break;
                case 2: $typeacc = 'Expense';
                    break;
                case 3: $typeacc = 'Sales Income';
                    break;
                case 4: $typeacc = 'Other Income';
                    break;
                case 5: $typeacc = 'Liability';
                    break;
                case 6: $typeacc = 'Current Asset';
                    break;
                case 7: $typeacc = 'Fix/Deposit Asset';
                    break;
                case 8: $typeacc = 'Long Term Liability';
                    break;
                case 9: $typeacc = 'Loan';
                    break;
                case 10: $typeacc = 'Opening Balance Equities';
                    break;
            }

            if ((int) ($rowaccount->type ?? 0) == (int) ($rowaccount->parentcategory ?? 0)) {
                return '<b>'.$typeacc.' > </b>'.fetchaccountname($accountid).' ('.fetchbranchname($rowaccount->branch ?? 0).')';
            }

            return '<b>'.$typeacc.' > '.fetchsubaccountname($rowaccount->parentcategory ?? 0).' > </b>'.fetchaccountname($accountid).' ('.fetchbranchname($rowaccount->branch ?? 0).')';
        }

        // legacy passed the party's currency id to fetchbranchname() — kept as-is
        return '<b>Party > </b>'.fetchpartyname($accountid).' ('.fetchbranchname(fetchpartycurrency($accountid)).')';
    }
}

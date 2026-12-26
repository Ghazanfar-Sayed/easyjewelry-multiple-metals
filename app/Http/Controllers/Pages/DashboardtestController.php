<?php

namespace App\Http\Controllers\Pages;

use App\Models\Account;
use App\Support\BalanceCache;
use App\Support\Legacy;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;

/** Port of dashboardtest.php — experimental 3-pane dashboard (hard-coded to 17-10-2021 like the legacy page). */
class DashboardtestController extends PageController
{
    public function index(Request $request)
    {
        $sessionbranch = Legacy::sessionBranch();
        $weight_accuracy = (int) cfg('weight_accuracy');
        $amount_accuracy = (int) cfg('amount_accuracy');

        // every party / account balance of this page in a few grouped queries
        BalanceCache::warmParties(null);
        BalanceCache::warmAccounts(null, null);

        // first account of the visible branch(es)
        $rowaccount = branch_scope(DB::table('tbl_account'), 'branch', $sessionbranch)->orderBy('id', 'asc')->first();
        $id = (int) ($rowaccount->id ?? 0);

        // legacy hard-coded the date
        $fromdate = todbdate('17-10-2021');
        $todate = todbdate('17-10-2021');
        $range = [$fromdate, $todate];
        $yesterday = new \DateTime('yesterday');

        $accountcurrencyabb = fetchcurrencyabb($rowaccount->currency ?? 0);
        $accountheader = '<b>'.fetchbranchname($rowaccount->branch ?? 0).'</b> : '.($rowaccount->name ?? '').' ('.$accountcurrencyabb.')';
        $previousbalance = fetchaccountbal($id, '', '2021-10-16')[1];

        // ---- daily report rows (account $id) ----
        $reportrows = [];

        foreach (DB::table('tbl_expense')->whereBetween('date', $range)->where('bank_account', $id)->get() as $rowexpense) {
            $reportrows[] = [
                'date' => $rowexpense->date,
                'type' => 'Expense',
                'id' => $rowexpense->id,
                'currency_debit' => 0,
                'currency_credit' => (float) $rowexpense->total,
            ];
        }

        foreach (DB::table('tbl_transaction_currency')->whereBetween('date', $range)->where('bank_account', $id)->get() as $rowcurrencytransaction) {
            $currency_debit = 0;
            $currency_credit = 0;
            $type = '';

            if ((int) $rowcurrencytransaction->type == 1) {
                $currency_credit = (float) $rowcurrencytransaction->amount;
                $type = 'Pay';
            } elseif ((int) $rowcurrencytransaction->type == 2) {
                $currency_debit = (float) $rowcurrencytransaction->amount;
                $type = 'Receive';
            }

            $reportrows[] = [
                'date' => $rowcurrencytransaction->date,
                'type' => 'Currency Transaction ('.$type.')',
                'id' => $rowcurrencytransaction->id,
                'currency_debit' => $currency_debit,
                'currency_credit' => $currency_credit,
            ];
        }

        // legacy precedence: (date between ...) AND from_bank_account=id OR to_bank_account=id
        $banktransfers = DB::table('tbl_bank_transfer')
            ->where(function ($q) use ($range, $id) {
                $q->whereBetween('date', $range)->where('from_bank_account', $id);
            })
            ->orWhere('to_bank_account', $id)
            ->get();

        foreach ($banktransfers as $rowbanktransfer) {
            $currency_debit = 0;
            $currency_credit = 0;
            $type = '';

            if ((int) $rowbanktransfer->from_bank_account == $id) {
                $currency_credit = (float) $rowbanktransfer->amount;
                $type = 'From';
            } elseif ((int) $rowbanktransfer->to_bank_account == $id) {
                $currency_debit = (float) $rowbanktransfer->to_amount;
                $type = 'To';
            }

            $reportrows[] = [
                'date' => $rowbanktransfer->date,
                'type' => 'Bank Transfer ('.$type.')',
                'id' => $rowbanktransfer->id,
                'currency_debit' => $currency_debit,
                'currency_credit' => $currency_credit,
            ];
        }

        $currency_balance = number_format(fetchaccountbal($id)[1], $amount_accuracy).' <b>'.$accountcurrencyabb.'</b>';

        // ---- wholesale (type 2) & retail (type 1) party balances ----
        [$wholesale, $wholesaletotalmetal, $wholesaletotalcurrency] = $this->partyBalances(2, $sessionbranch, $amount_accuracy);
        [$retail, $retailtotalmetal, $retailtotalcurrency] = $this->partyBalances(1, $sessionbranch, $amount_accuracy);

        // ---- bank account balances ----
        $accounts = [];
        $totalbalance = 0;
        foreach (branch_scope(DB::table('tbl_account')->whereIn('type', Account::MONEY_TYPES), 'branch', $sessionbranch)->get() as $rowacc) {
            $balance = fetchaccountbal($rowacc->id)[1];
            $totalbalance = $totalbalance + ($balance * (float) number_format((float) fetchcurrencyexchangerate($rowacc->currency), $amount_accuracy));

            $accounts[] = [
                'row' => $rowacc,
                'branchname' => fetchbranchname($rowacc->branch),
                'currencyabb' => fetchcurrencyabb($rowacc->currency),
                'balance' => $balance,
            ];
        }

        // ---- stock ----
        $stock = [];
        $tquantity = 0;
        $tgweight = 0;
        $tpweight = 0;
        $rowsubdetails = null; // legacy carried the previous item's sums when barcodeable was neither 1 nor 2

        foreach (DB::table('tbl_item')->get() as $rowitem) {
            $viewtd = '<td></td>';

            if ((int) $rowitem->barcodeable == 1) {
                $rowsubdetails = branch_scope(DB::table('tbl_item_barcode')->where('available', 0), 'branch', $sessionbranch)
                    ->where('item_id', $rowitem->id)
                    ->selectRaw('sum(pweight) as tpweight, sum(gweight) as tgweight, count(id) as tquantity')
                    ->first();

                $viewtd = '<td align="center"><button type="button" class="btn btn-primary" onclick="location.href=\''.url('/viewbarcodes').'?id='.$rowitem->id.'\';"><i class="fas fa-eye"></i></button></td>';
            } elseif ((int) $rowitem->barcodeable == 2) {
                $rowsubdetails = branch_scope(DB::table('tbl_item_nonbarcode'), 'branch', $sessionbranch)
                    ->where('item_id', $rowitem->id)
                    ->selectRaw('sum(rem_pweight) as tpweight, sum(rem_gweight) as tgweight, sum(rem_qty) as tquantity')
                    ->first();
            }

            $quantity = (float) ($rowsubdetails->tquantity ?? 0);
            $gweight = (float) ($rowsubdetails->tgweight ?? 0);
            $pweight = (float) ($rowsubdetails->tpweight ?? 0);

            $stock[] = [
                'row' => $rowitem,
                'quantity' => $quantity,
                'gweight' => $gweight,
                'pweight' => $pweight,
                'status' => checkbarcodingstatusbyitemid($rowitem->id),
                'viewtd' => $viewtd,
            ];

            $tquantity = $tquantity + $quantity;
            $tgweight = $tgweight + $gweight;
            $tpweight = $tpweight + $pweight;
        }

        $basecurrencyabb = fetchcurrencyabb(1);

        return view('pages.dashboardtest', compact(
            'rowaccount', 'id', 'fromdate', 'todate', 'yesterday', 'weight_accuracy', 'amount_accuracy',
            'accountcurrencyabb', 'accountheader', 'previousbalance', 'reportrows', 'currency_balance',
            'wholesale', 'wholesaletotalmetal', 'wholesaletotalcurrency',
            'retail', 'retailtotalmetal', 'retailtotalcurrency',
            'accounts', 'totalbalance',
            'stock', 'tquantity', 'tgweight', 'tpweight', 'basecurrencyabb'
        ));
    }

    /** @return array{0: array, 1: float, 2: float} rows, total metal, total currency (base currency) */
    private function partyBalances(int $type, int|string $sessionbranch, int $amount_accuracy): array
    {
        $rows = [];
        $totalmetalbalance = 0;
        $totalcurrencybalance = 0;

        foreach (branch_scope(DB::table('tbl_party')->where('type', $type), 'branch', $sessionbranch)->get() as $rowparty) {
            $bal = fetchpartbal($rowparty->id);
            $metalbalance = $bal[1];
            $currencybalance = $bal[2];

            $totalmetalbalance = $totalmetalbalance + $metalbalance;
            $totalcurrencybalance = $totalcurrencybalance + ($currencybalance * (float) number_format((float) fetchcurrencyexchangerate($rowparty->currency), $amount_accuracy));

            $rows[] = [
                'row' => $rowparty,
                'branchname' => fetchbranchname($rowparty->branch),
                'currencyabb' => fetchcurrencyabb($rowparty->currency),
                'metalbalance' => $metalbalance,
                'currencybalance' => $currencybalance,
            ];
        }

        return [$rows, $totalmetalbalance, $totalcurrencybalance];
    }
}

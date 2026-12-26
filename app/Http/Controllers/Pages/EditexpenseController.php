<?php

namespace App\Http\Controllers\Pages;

use App\Support\ChequeNumberCheck;
use App\Support\ChequePayment;
use App\Support\ExpenseVat;
use App\Support\Legacy;
use App\Support\PostDatedCheque;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;

/** Port of editexpense.php — "Edit Cheque" (tbl_expense_main + tbl_expense lines). */
class EditexpenseController extends PageController
{
    public function index(Request $request)
    {
        $id = (int) $request->query('id');

        $roweditexpense = DB::table('tbl_expense_main')->where('id', $id)->first();
        $currency = $roweditexpense->currency ?? null;

        $expensedetails = DB::table('tbl_expense')->where('expense_id', $id)->get();

        // the party named on a cheque that an account pays (App\Support\ChequePayment)
        $namedParty = (int) ($roweditexpense->expense_account ?? 0) > 0 ? (int) $roweditexpense->party : 0;

        // Legacy never defined $branch on this page (all branches).
        $branch = null;

        return view('pages.editexpense', compact('id', 'roweditexpense', 'currency', 'expensedetails', 'branch', 'namedParty'));
    }

    public function store(Request $request)
    {
        $id = (int) $request->query('id');

        if ($request->has('saveeditexpense')) {
            $vat_rate = (float) cfg('vat_rate');
            $edited_at = date('Y-m-d', strtotime(str_replace('/', '-', date('d/m/Y')))).' '.date('H:i:s');
            $date = todbdate($request->input('date'));

            // paid from an account or a party, and so is every line charged to one: App\Support\ChequePayment
            $mode = ChequePayment::mode($request->input('payment_mode'));
            [$bank, $party] = ChequePayment::source($request->input('expense_account'), $request->input('party'));
            $targets = array_map(ChequePayment::target(...), array_values((array) $request->input('bank_account', [])));
            if (($error = ChequePayment::error($mode, $bank, $party, $targets)) !== null) {
                return swal_redirect('Please try again !', $error)->withInput();
            }

            $chequedate = PostDatedCheque::date($mode, $request->input('chequedate'));
            if (($error = PostDatedCheque::error(ChequePayment::isPdc($mode), $chequedate, $date)) !== null) {
                return swal_redirect('Please try again !', $error)->withInput();
            }

            // the number is already used on the bank: the form asks before it posts, this is for a post that was not asked
            if ($request->input(ChequeNumberCheck::FIELD) !== ChequeNumberCheck::key($bank, $request->input('chequenumber'))
                && ($warning = ChequeNumberCheck::warning($mode, $bank, $request->input('chequenumber'), $id)) !== null) {
                return swal_redirect('Cheque number already used', $warning, 'warning')->withInput();
            }

            DB::transaction(function () use ($request, $id, $vat_rate, $edited_at, $date, $mode, $bank, $party, $targets, $chequedate) {
                $before = captureChequeState($id);

                DB::table('tbl_expense')->where('expense_id', $id)->delete();

                DB::table('tbl_expense_main')->where('id', $id)->update([
                    'date' => $date,
                    'taxtype' => (int) $request->input('taxtype'),
                    'payment_mode' => $mode,
                    'chequenumber' => ChequePayment::number($mode, $request->input('chequenumber')),
                    'chequedate' => $chequedate,
                    'expense_account' => $bank,
                    'party' => $party,
                    'currency' => (int) $request->input('currency'),
                    'exchangerate' => (float) $request->input('exchangerateeditexpense', 0),
                    'memo' => (string) $request->input('memo', ''),
                    'subtotal' => (float) $request->input('subtotal', 0),
                    'vat' => (float) $request->input('vat', 0),
                    'total' => (float) $request->input('total', 0),
                    'editor' => Legacy::userId(),
                    'edited_at' => $edited_at,
                ]);

                $expense_id = $id;

                $vatFreeAccounts = ChequePayment::vatFreeAccounts();
                $memos = (array) $request->input('memoi', []);
                $amounts = (array) $request->input('amount', []);

                foreach ($targets as $i => [$account, $lineParty]) {
                    // money moved to a bank, to cash or to a party carries no VAT
                    $vatFree = $lineParty > 0 || ChequePayment::vatFree($account, $vatFreeAccounts);
                    $subtotal = (float) ($amounts[$i] ?? 0);
                    if ((int) $request->input('taxtype') == 1 && ! $vatFree) {
                        $vat = $subtotal * ($vat_rate / 100);
                        $total = $subtotal + ($subtotal * ($vat_rate / 100));
                    } else {
                        $vat = 0;
                        $total = $subtotal;
                    }

                    DB::table('tbl_expense')->insert([
                        'expense_id' => $expense_id,
                        'date' => $date,
                        'memo' => (string) ($memos[$i] ?? ''),
                        'taxtype' => (int) $request->input('taxtype'),
                        'payment_mode' => $mode,
                        'chequedate' => $chequedate,
                        'expense_account' => $bank,
                        'party' => $party,
                        'currency' => (int) $request->input('currency'),
                        'exchangerate' => (float) $request->input('exchangerateeditexpense', 0),
                        'bank_account' => $account,
                        'line_party' => $lineParty,
                        'subtotal' => $subtotal,
                        'vat' => $vat,
                        'total' => $total,
                        // FTA plan R1.2: "VAT not recoverable" (a cost, not input VAT)
                        'vat_recoverable' => $vatFree ? 1 : ExpenseVat::fromRequest($request, $i),
                    ]);
                }

                recordChequeAudit($id, 'Edited', Legacy::userId(), $before);
            });

            return redirect('/viewexpenses');
        }

        return back();
    }
}

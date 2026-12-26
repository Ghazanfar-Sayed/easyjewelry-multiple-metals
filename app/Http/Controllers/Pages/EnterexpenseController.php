<?php

namespace App\Http\Controllers\Pages;

use App\Support\ChequeNumberCheck;
use App\Support\ChequePayment;
use App\Support\EInvoiceReceivedForm;
use App\Support\EInvoiceReceivedUi;
use App\Support\ExpenseVat;
use App\Support\FormOnce;
use App\Support\Legacy;
use App\Support\PostDatedCheque;
use App\Support\SaveAndNew;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;

/** Port of enterexpense.php — "Enter Cheque" (tbl_expense_main + tbl_expense lines). */
class EnterexpenseController extends PageController
{
    public function index(Request $request)
    {
        $sessionbranch = Legacy::sessionBranch();

        $branch = $request->query('branch');
        validatepermission($sessionbranch, $branch);
        $branch = ($branch === null || $branch === '') ? null : (int) $branch;

        $currency = 1;
        if ($request->query('currency') !== null && $request->query('currency') != '') {
            $currency = (int) $request->query('currency');
        }

        // e-invoicing W3: opened from a received e-invoice (VAT Filing › Received e-invoices › Create); the party
        // list is of one currency (?currency=), so it starts in the supplier's currency
        $receivedPrefill = EInvoiceReceivedUi::prefillFor($request->query(EInvoiceReceivedUi::PARAM), 'expense');
        $receivedParty = $receivedPrefill !== null ? EInvoiceReceivedForm::partyForBranch($receivedPrefill['party_id'], $branch) : null;
        if ($receivedParty !== null && ($request->query('currency') === null || $request->query('currency') === '')) {
            $currency = (int) (DB::table('tbl_party')->where('id', $receivedParty)->value('currency') ?: $currency);
        }

        $rowexpenseid = DB::select("SHOW TABLE STATUS LIKE 'tbl_expense_main'")[0] ?? null;
        $nextexpenseid = $rowexpenseid->Auto_increment ?? '';

        return view('pages.enterexpense', compact('branch', 'currency', 'nextexpenseid', 'receivedPrefill', 'receivedParty') + ['pagebranch' => $branch]);
    }

    public function store(Request $request)
    {
        if ($request->has('saveenterexpense')) {
            $vat_rate = (float) cfg('vat_rate');
            $created_at = date('Y-m-d', strtotime(str_replace('/', '-', date('d/m/Y')))).' '.date('H:i:s');
            $date = todbdate($request->input('date'));

            // paid from an account or a party, and so is every line charged to one: App\Support\ChequePayment
            $mode = ChequePayment::mode($request->input('payment_mode'));
            [$bank, $party] = ChequePayment::source($request->input('expense_account'), $request->input('party'));
            $targets = array_map(ChequePayment::target(...), array_values((array) $request->input('bank_account', [])));
            if (($error = ChequePayment::error($mode, $bank, $party, $targets)) !== null) {
                FormOnce::release();

                return swal_redirect('Please try again !', $error)->withInput();
            }

            $chequedate = PostDatedCheque::date($mode, $request->input('chequedate'));
            if (($error = PostDatedCheque::error(ChequePayment::isPdc($mode), $chequedate, $date)) !== null) {
                FormOnce::release();

                return swal_redirect('Please try again !', $error)->withInput();
            }

            // the number is already used on the bank: the form asks before it posts, this is for a post that was not asked
            if ($request->input(ChequeNumberCheck::FIELD) !== ChequeNumberCheck::key($bank, $request->input('chequenumber'))
                && ($warning = ChequeNumberCheck::warning($mode, $bank, $request->input('chequenumber'))) !== null) {
                FormOnce::release();

                return swal_redirect('Cheque number already used', $warning, 'warning')->withInput();
            }

            $expense_id = DB::transaction(function () use ($request, $vat_rate, $created_at, $date, $mode, $bank, $party, $targets, $chequedate) {
                $expense_id = DB::table('tbl_expense_main')->insertGetId([
                    'date' => $date,
                    'taxtype' => (int) $request->input('taxtype'),
                    'payment_mode' => $mode,
                    'chequenumber' => ChequePayment::number($mode, $request->input('chequenumber')),
                    'chequedate' => $chequedate,
                    'expense_account' => $bank,
                    'party' => $party,
                    'currency' => (int) $request->input('currency'),
                    'exchangerate' => (float) $request->input('exchangerateenterexpense', 0),
                    'memo' => (string) $request->input('memo', ''),
                    'subtotal' => (float) $request->input('subtotal', 0),
                    'vat' => (float) $request->input('vat', 0),
                    'total' => (float) $request->input('total', 0),
                    'creator' => Legacy::userId(),
                    'created_at' => $created_at,
                    'branch' => (int) $request->input('enterexpensebranch', 0),
                ]);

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
                        'exchangerate' => (float) $request->input('exchangerateenterexpense', 0),
                        'bank_account' => $account,
                        'line_party' => $lineParty,
                        'subtotal' => $subtotal,
                        'vat' => $vat,
                        'total' => $total,
                        // FTA plan R1.2: "VAT not recoverable" (a cost, not input VAT)
                        'vat_recoverable' => $vatFree ? 1 : ExpenseVat::fromRequest($request, $i),
                    ]);
                }

                recordChequeAudit($expense_id, 'Added', Legacy::userId());

                return $expense_id;
            });

            // PORT-ERA ADDITION: Save & New opens the form again, same ?branch= / ?currency=, but a plain one:
            // not opened from the received e-invoice again (that one is linked to this cheque below)
            $after = SaveAndNew::redirect($request, $request->fullUrlWithoutQuery([EInvoiceReceivedUi::PARAM]),
                'Cheque #'.$expense_id.' saved', url('/viewexpense?id='.$expense_id));

            // e-invoicing W3: an expense made from a received e-invoice is linked to it
            return EInvoiceReceivedForm::classicLinked($request, 'expense', (int) $expense_id, $after ?? redirect('/viewexpenses'));
        }

        return back();
    }
}

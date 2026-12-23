<?php

namespace App\Http\Controllers\Pages;

use App\Filament\Support\TransactionMath;
use App\Support\CurrencyTransactionKind;
use App\Support\Legacy;
use App\Support\PaymentRate;
use App\Support\PostDatedCheque;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;

/** Port of edittransactionc.php — edit a currency (pay/receive) transaction. */
class EdittransactioncController extends PageController
{
    public function index(Request $request)
    {
        DB::statement("SET time_zone = '+04:00'");

        $sessionbranch = Legacy::sessionBranch();
        $id = (int) $request->query('id');

        $rowedittransactionc = DB::table('tbl_transaction_currency')->where('id', $id)->first();
        abort_if($rowedittransactionc === null, 404);

        $branch = $rowedittransactionc->branch;

        validatepermission($sessionbranch, $branch);

        $rowcurrencyeditransactionc = DB::table('tbl_currency')->where('id', $rowedittransactionc->currency)->first();
        // PORT-ERA ADDITION: the Exchange Rate field (the stored rate; today's for a payment saved without one)
        $paymentRate = PaymentRate::fieldValue($rowedittransactionc->currency, $rowedittransactionc->exchangerate ?? null);
        $currencyRates = PaymentRate::rates();

        // PORT-ERA ADDITION: the kind is fixed on edit (App\Support\CurrencyTransactionKind); a P2P opens with its
        // To party, the To party's currency and the stored To amount
        $kind = CurrencyTransactionKind::of($rowedittransactionc);
        $storedToParty = $kind === CurrencyTransactionKind::P2P ? (int) $rowedittransactionc->to_party : 0;
        $storedToAmount = $kind === CurrencyTransactionKind::P2P ? CurrencyTransactionKind::toAmountOf($rowedittransactionc) : null;
        $toCurrency = $storedToParty > 0 ? CurrencyTransactionKind::partyCurrency($storedToParty) : null;
        $toCurrencyAbb = $toCurrency !== null ? fetchcurrencyabb($toCurrency) : null;

        return view('pages.edittransactionc', compact('id', 'rowedittransactionc', 'branch', 'rowcurrencyeditransactionc', 'paymentRate', 'currencyRates', 'kind', 'storedToParty', 'storedToAmount', 'toCurrency', 'toCurrencyAbb'));
    }

    public function store(Request $request)
    {
        DB::statement("SET time_zone = '+04:00'");

        $id = (int) $request->query('id');

        if (! $request->has('saveedittransaction')) {
            return back();
        }

        // PORT-ERA ADDITION: the kind is fixed on edit (taken from the stored row, never from the request)
        $stored = DB::table('tbl_transaction_currency')->where('id', $id)->first();
        abort_if($stored === null, 404);
        if (CurrencyTransactionKind::isP2p($stored)) {
            return $this->updateP2p($request, $id);
        }

        // PORT-ERA ADDITION (user decision 2026-11-18): the Exchange Rate field must be above 0
        if (($rateError = PaymentRate::error($request->input(PaymentRate::FIELD), $request->input('currency'))) !== null) {
            return swal_redirect('Please try again !', $rateError)->withInput();
        }
        // PORT-ERA ADDITION (user decision 2026-11-18): the payment is made in its bank's currency (the legacy page
        // only checked it in the browser); for the Federal Tax Authority (party 0) the posted currency is the one picked
        if (($bankError = TransactionMath::bankCurrencyError($request->input('bank_account'), $request->input('currency'))) !== null) {
            return swal_redirect('Please try again !', $bankError)->withInput();
        }
        // PORT-ERA ADDITION: a PDC needs its cheque date (App\Support\PostDatedCheque)
        if (($dateError = PostDatedCheque::error((int) $request->input('method') === PostDatedCheque::METHOD_PDC, todbdate($request->input('chequedate'), null), todbdate($request->input('date'), null))) !== null) {
            return swal_redirect('Please try again !', $dateError)->withInput();
        }

        $before = captureTransactionCurrencyState($id);

        DB::table('tbl_transaction_currency')->where('id', $id)->update([
            'transactionrefnumber' => (string) $request->input('transactionrefnumber'),
            'type' => (int) $request->input('type'),
            'method' => (int) $request->input('method'),
            'date' => todbdate($request->input('date'), '1970-01-01'),
            'party' => (int) $request->input('party'),
            'currency' => (int) $request->input('currency'),
            'memo' => (string) $request->input('memo'),
            'chequenumber' => (string) $request->input('chequenumber'),
            'chequedate' => todbdate($request->input('chequedate'), '1970-01-01'),
            'bank_account' => (int) $request->input('bank_account'),
            'amount' => (float) $request->input('amount', 0),
            // PORT-ERA ADDITION (FTA plan R1.5): the rate typed in the Exchange Rate field; none posted:
            // kept while the currency stays (App\Support\PaymentRate)
            'exchangerate' => PaymentRate::forSave($request->input('currency'), $id, $request->input(PaymentRate::FIELD)),
        ]);
        recordTransactionCurrencyAudit($id, 'Edited', Legacy::userId(), $before);

        return redirect('/voucherc?id='.$id);
    }

    /** A P2P stays a P2P: From / To / amounts as on Enter (EntertransactioncController::postedP2p()). */
    private function updateP2p(Request $request, int $id)
    {
        $columns = EntertransactioncController::postedP2p($request);
        if (is_string($columns)) {
            return swal_redirect('Please try again !', $columns)->withInput();
        }

        $before = captureTransactionCurrencyState($id);

        DB::table('tbl_transaction_currency')->where('id', $id)->update([
            'transactionrefnumber' => (string) $request->input('transactionrefnumber'),
            'date' => todbdate($request->input('date'), '1970-01-01'),
            'memo' => (string) $request->input('memo'),
            // kept while the From currency stays, else the new currency's rate of the day
            'exchangerate' => PaymentRate::forSave($columns['currency'], $id, null),
        ] + $columns);
        recordTransactionCurrencyAudit($id, 'Edited', Legacy::userId(), $before);

        return redirect('/voucherc?id='.$id);
    }
}

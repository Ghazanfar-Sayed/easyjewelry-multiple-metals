<?php

namespace App\Http\Controllers\Pages;

use App\Filament\Support\TransactionMath;
use App\Services\Ai\AiDrafts;
use App\Support\Legacy;
use App\Support\PaymentRate;
use App\Support\SaveAndNew;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;

/** Port of entertransactionc.php — enter a currency (pay/receive) transaction. */
class EntertransactioncController extends PageController
{
    public function index(Request $request)
    {
        DB::statement("SET time_zone = '+04:00'");

        $sessionbranch = Legacy::sessionBranch();
        $branch = (int) $request->query('branch', 0);

        validatepermission($sessionbranch, $branch);

        $rowtransactionid = DB::select("SHOW TABLE STATUS LIKE 'tbl_transaction_currency'")[0] ?? null;
        $nexttransactionid = $rowtransactionid->Auto_increment ?? '';

        // PORT-ERA ADDITION: ?ai_draft= — a receipt / payment the AI Assistant prepared, filled in by
        // ai.partials.draft-fill for the user to check and save (App\Services\Ai\AiDrafts)
        $draft = AiDrafts::open($request->query('ai_draft'), ['receive_money', 'pay_money']);
        $aiDraftFill = $draft !== null && (int) $draft['branch'] === $branch
            ? ['form' => 'transaction', 'uuid' => (string) $request->query('ai_draft')] + $draft
            : null;

        // PORT-ERA ADDITION: the Exchange Rate field refills from today's rates when the currency changes
        $currencyRates = PaymentRate::rates();

        return view('pages.entertransactionc', compact('branch', 'nexttransactionid', 'aiDraftFill', 'currencyRates'));
    }

    public function store(Request $request)
    {
        DB::statement("SET time_zone = '+04:00'");

        if (! $request->has('saveentertransaction')) {
            return back();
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

        $id = DB::table('tbl_transaction_currency')->insertGetId([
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
            // PORT-ERA ADDITION (FTA plan R1.5): the rate the payment is made at, as typed in the
            // Exchange Rate field (App\Support\PaymentRate)
            'exchangerate' => PaymentRate::forSave($request->input('currency'), null, $request->input(PaymentRate::FIELD)),
            'creator' => Legacy::userId(),
            'branch' => (int) $request->input('entertransactioncbranch'),
        ]);
        recordTransactionCurrencyAudit($id, 'Added', Legacy::userId());
        // PORT-ERA ADDITION: saved from an AI Assistant draft → link the draft to this transaction
        AiDrafts::saved($request->input('ai_draft'), 'tbl_transaction_currency', $id);

        // PORT-ERA ADDITION: Save & New — the same form again, empty (same branch, the "+ New" menu's preset
        // type kept, never the AI draft), with a notice linking to the voucher; Save & Close goes on as before
        $newUrl = '/entertransactionc?branch='.(int) $request->input('entertransactioncbranch')
            .(in_array((string) $request->input('preset_type'), ['1', '2'], true) ? '&type='.$request->input('preset_type') : '');
        $document = (int) $request->input('type') === 2 ? 'Receipt' : 'Payment';

        return SaveAndNew::redirect($request, $newUrl, $document.' #'.$id.' saved', '/voucherc?id='.$id, 'Print voucher')
            ?? redirect('/voucherc?id='.$id);
    }
}

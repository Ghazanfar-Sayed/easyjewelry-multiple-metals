<?php

namespace App\Http\Controllers\Pages;

use App\Filament\Support\TransactionMath;
use App\Services\Ai\AiDrafts;
use App\Support\CurrencyTransactionKind;
use App\Support\Legacy;
use App\Support\PaymentRate;
use App\Support\PostDatedCheque;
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

        // PORT-ERA ADDITION: Normal or P2P (?kind=p2p presets it; App\Support\CurrencyTransactionKind)
        $kind = CurrencyTransactionKind::requested($request->query('kind'));
        if ($kind === CurrencyTransactionKind::P2P) {
            $aiDraftFill = null;
        }

        return view('pages.entertransactionc', compact('branch', 'nexttransactionid', 'aiDraftFill', 'currencyRates', 'kind'));
    }

    public function store(Request $request)
    {
        DB::statement("SET time_zone = '+04:00'");

        if (! $request->has('saveentertransaction')) {
            return back();
        }

        // PORT-ERA ADDITION: a P2P (From Party -> To Party, App\Support\CurrencyTransactionKind)
        if (CurrencyTransactionKind::requested($request->input('kind')) === CurrencyTransactionKind::P2P) {
            return $this->storeP2p($request);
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

    /**
     * The columns of a posted P2P (From = `party`, To = `toparty`): the From party's currency and the
     * amount in it, the To amount in the To party's currency — `amount` when the two currencies are the
     * same, else the posted To amount, or amount x the posted rate (`p2prate`) — and everything a P2P
     * does not have cleared (CurrencyTransactionKind::p2pColumns()). Edit uses it too.
     *
     * @return array<string, mixed>|string the columns, or the error to show
     */
    public static function postedP2p(Request $request): array|string
    {
        $from = (int) $request->input('party', 0);
        $to = (int) $request->input('toparty', 0);
        $amount = (float) $request->input('amount', 0);

        if (($error = CurrencyTransactionKind::error($from, $to, $amount)) !== null) {
            return $error;
        }

        $currency = CurrencyTransactionKind::partyCurrency($from);
        $decimals = (int) cfg('amount_accuracy');
        if ($currency === CurrencyTransactionKind::partyCurrency($to)) {
            $toAmount = $amount;
        } else {
            $posted = (float) $request->input('to_amount', 0);
            $toAmount = $posted > 0 ? round($posted, $decimals) : CurrencyTransactionKind::toAmount($amount, (float) $request->input('p2prate', 0), $decimals);
        }

        if (($error = CurrencyTransactionKind::error($from, $to, $amount, $toAmount)) !== null) {
            return $error;
        }

        return ['currency' => $currency, 'amount' => $amount] + CurrencyTransactionKind::p2pColumns($from, $to, $toAmount);
    }

    private function storeP2p(Request $request)
    {
        $branch = (int) $request->input('entertransactioncbranch');
        $columns = self::postedP2p($request);
        if (is_string($columns)) {
            return swal_redirect('Please try again !', $columns)->withInput();
        }

        $id = DB::table('tbl_transaction_currency')->insertGetId([
            'transactionrefnumber' => (string) $request->input('transactionrefnumber'),
            'date' => todbdate($request->input('date'), '1970-01-01'),
            'memo' => (string) $request->input('memo'),
            // the From currency's rate of the day (App\Support\PaymentRate), as a normal one keeps
            'exchangerate' => PaymentRate::forSave($columns['currency'], null, null),
            'creator' => Legacy::userId(),
            'branch' => $branch,
        ] + $columns);
        recordTransactionCurrencyAudit($id, 'Added', Legacy::userId());

        return SaveAndNew::redirect($request, '/entertransactionc?branch='.$branch.'&kind='.CurrencyTransactionKind::P2P,
            'P2P transaction #'.$id.' saved', '/voucherc?id='.$id, 'Print voucher')
            ?? redirect('/voucherc?id='.$id);
    }
}

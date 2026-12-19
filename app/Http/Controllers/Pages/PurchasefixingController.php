<?php

namespace App\Http\Controllers\Pages;

use App\Filament\Support\TransactionMath;
use App\Models\PurchaseFixing;
use App\Models\PurchaseFixingNumber;
use App\Support\DocumentMetal;
use App\Support\Legacy;
use App\Support\Metal;
use App\Support\PurchaseFixingHedge;
use App\Support\PurchaseFixingMath;
use App\Support\SaveAndNew;
use App\Support\WeightUom;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;

/**
 * Purchase Fixing voucher entry form + save (new, WinGold Next inspired; no legacy file): a
 * supplier's metal bought at a rate fixed per UOM plus a signed premium, priced like Fix Metal
 * with Enter Bill's footer (rounding, discount, charges, payments, outstanding). All figures are
 * recomputed on the server (App\Support\PurchaseFixingMath) — never trusted from the browser.
 */
class PurchasefixingController extends PageController
{
    public function index(Request $request)
    {
        DB::statement("SET time_zone = '+04:00'");

        $branch = $this->branchFromRequest();

        return view('pages.purchasefixing', self::formVars($branch) + ['pagebranch' => $branch]);
    }

    public function store(Request $request)
    {
        DB::statement("SET time_zone = '+04:00'");

        $branch = $this->branchFromRequest();

        if (! $request->has('savepurchasefixing')) {
            return back();
        }

        $post = self::readPost($request);

        // a voucher is for one metal the branch trades (App\Support\DocumentMetal; posted as `pfmetal`)
        if (! DocumentMetal::isValid($post['branch'], $post['metal'])) {
            return swal_redirect('Please try again !', 'This branch does not trade the metal chosen for this Fixing & Premium voucher. Please choose the metal again.')->withInput();
        }

        // the UOMs must be weight units: pieces have no gram conversion (App\Support\WeightUom)
        foreach ([$post['rate_uom'], $post['premium_uom']] as $uom) {
            if (! WeightUom::convertsToGrams($uom)) {
                return swal_redirect('Please try again !', 'The rate unit '.$uom.' has no gram conversion. Choose OZ, GMS, KG, TTB or CT.')->withInput();
            }
        }

        if ($post['party'] <= 0 || $post['weight'] <= 0 || $post['metal_rate_exch'] <= 0 || $post['premium_exch'] <= 0 || $post['exchangerate'] <= 0) {
            return swal_redirect('Please try again !', 'Supplier, a positive weight and positive exchange rates are required.')->withInput();
        }

        if (($stoneError = self::stoneError($post)) !== null) {
            return swal_redirect('Please try again !', $stoneError)->withInput();
        }

        $userid = Legacy::userId();
        $computed = self::compute($post);

        $id = DB::transaction(function () use ($post, $computed, $userid) {
            $id = PurchaseFixingNumber::take($post['branch'], $post['number']);

            DB::table('tbl_purchase_fixing')->insert(self::row($id, $post, $computed, $userid));
            self::insertPayments($id, $post, $computed, $userid);

            // Fixing Type = Hedge: the voucher's fixing lands in tbl_fix_metal (App\Support\PurchaseFixingHedge)
            PurchaseFixingHedge::raise($id, $post, $computed, $userid);

            recordPurchaseFixingAudit($id, 'Added', $userid);

            return $id;
        });

        // PORT-ERA ADDITION: Save & New opens the form again (same ?branch=), Save & Close goes to the list.
        return SaveAndNew::redirect($request, '/purchasefixing?branch='.$branch, 'Fixing & Premium '.PurchaseFixing::numberOf((object) ['id' => $id, 'position' => $post['position']]).' saved', url('/viewpurchasefixing?id='.$id))
            ?? redirect('/viewpurchasefixings');
    }

    /**
     * The form variables shared by the create and edit pages.
     *
     * @return array{branch: int, docnumber: int|null, metaloptions: array<int, string>, currencies: array<int, string>, uoms: array<string, string>, parties: array<int, string>, row: object|null}
     */
    public static function formVars(int|string|null $branch, ?object $row = null): array
    {
        // the edit page pre-picks the bank of the voucher's Other (Bank Wire) payment row
        $otherBank = $row !== null
            ? (int) (DB::table('tbl_transaction_currency')->where('purchasefixingidpaid', (int) $row->id)->where('method', 5)->orderByDesc('id')->value('bank_account') ?? 0)
            : 0;

        return [
            'branch' => $branch,
            // the next voucher number of the branch, shown read-only like enterbill's billnumber
            'docnumber' => $row !== null ? (int) $row->id : PurchaseFixingNumber::next($branch),
            'metaloptions' => Metal::options($branch),
            'currencies' => DB::table('tbl_currency')->orderBy('id')->pluck('currency_abbreviation', 'id')->all(),
            'uoms' => WeightUom::options(),
            // id => "Name contact (ABB)" of the branch's parties, like the bill pages' supplier select
            'parties' => TransactionMath::partyOptions($branch),
            // bank accounts the Other (Bank Wire) payment can go from, like enterbill's payment footer
            'pfBankOptions' => TransactionMath::accountOptions($branch),
            'pfOtherBank' => $otherBank,
            'row' => $row,
        ];
    }

    /**
     * The posted inputs, server-cleaned. Computed fields of the form are ignored: every figure is
     * worked out here (App\Support\PurchaseFixingMath).
     *
     * @return array{branch: int, number: int|null, reference_number: string, date: string, reference_date: string|null, terms_of_payment: string|null, due_date: string|null, party: int, currency: int, exchangerate: float, fixing_type: int, metal: int, weight: float, stone_weight: float, net_weight: float, stone_rate: float, pure_weight: float, rate_uom: string, rate_currency: int, metal_rate: float, metal_rate_exch: float, premium_uom: string, premium_currency: int, premium_rate: float, premium_exch: float, rounding: float, discount: float, additional_charges: float, cash_payment: float, other_payment: float, memo: string|null}
     */
    public static function readPost(Request $request): array
    {
        $num = fn (string $key) => (float) str_replace(',', '', (string) $request->input($key, 0));
        $date = fn (string $key) => todbdate($request->input($key));

        $weight = $num('grossweight');
        $stoneWeight = $num('stoneweight');
        $netWeight = PurchaseFixingMath::netWeight($weight, $stoneWeight);

        return [
            'branch' => (int) $request->input('purchasefixingbranch', 0),
            'number' => (int) $request->input('purchasedocnumber') ?: null,
            'reference_number' => trim((string) $request->input('referencenumber', '')) ?: null,
            'date' => (string) todbdate($request->input('date'), date('Y-m-d')),
            'reference_date' => $date('referencedate'),
            'terms_of_payment' => trim((string) $request->input('termsofpayment', '')) ?: null,
            'due_date' => $date('duedate'),
            'party' => (int) $request->input('party', 0),
            'currency' => (int) $request->input('currency', 0),
            'exchangerate' => $num('exchangeratepurchasefixing'),
            'fixing_type' => (int) $request->input('fixingtype') === PurchaseFixing::TYPE_HEDGE ? PurchaseFixing::TYPE_HEDGE : PurchaseFixing::TYPE_NORMAL,
            // the Buy / Sell direction of the voucher, like a normal fixing transaction
            'position' => (int) $request->input('position') === PurchaseFixing::POSITION_SELL ? PurchaseFixing::POSITION_SELL : PurchaseFixing::POSITION_BUY,
            'metal' => Metal::normalise($request->input('pfmetal')),
            // stones come off the gross weight: Actual Pure Wt. defaults to the net (metal) weight when
            // left empty — the gross weight itself for a piece without stones (the silver of the screenshot)
            'weight' => $weight,
            'stone_weight' => $stoneWeight,
            'net_weight' => $netWeight,
            'stone_rate' => $num('stonerate'),
            'pure_weight' => $request->input('pureweight') !== null && $request->input('pureweight') !== '' ? $num('pureweight') : $netWeight,
            'rate_uom' => strtoupper((string) $request->input('rateuom', 'OZ')),
            'rate_currency' => (int) $request->input('ratecurrency', 0),
            'metal_rate' => $num('metalrate'),
            'metal_rate_exch' => $num('metalrateexch'),
            'premium_uom' => strtoupper((string) $request->input('premiumuom', 'OZ')),
            'premium_currency' => (int) $request->input('premiumcurrency', 0),
            'premium_rate' => $num('premiumrate'),
            'premium_exch' => $num('premiumexch'),
            'rounding' => $num('rounding'),
            'discount' => $num('discount'),
            'additional_charges' => $num('additionalcharges'),
            'cash_payment' => $num('cashpayment'),
            'other_payment' => $num('otherpayment'),
            // the bank the Other (Bank Wire) payment goes from, like enterbill's payment footer
            'otherbank' => (int) $request->input('otherbank', 0),
            'memo' => trim((string) $request->input('memo', '')) ?: null,
        ];
    }

    /**
     * Why the stones of a voucher cannot be saved, or null: the stone weight and rate are never
     * negative and the stones leave some metal (stone weight below the gross weight).
     *
     * @param  array  $post  readPost() output
     */
    public static function stoneError(array $post): ?string
    {
        $stoneWeight = (float) ($post['stone_weight'] ?? 0);

        if ($stoneWeight < 0 || (float) ($post['stone_rate'] ?? 0) < 0) {
            return 'The stone weight and the stone rate cannot be negative.';
        }

        if ($stoneWeight > 0 && $stoneWeight >= (float) ($post['weight'] ?? 0)) {
            return 'The stone weight must be less than the gross weight: the rest is the metal.';
        }

        return null;
    }

    /**
     * Every computed figure of a voucher from its inputs (never the browser's): the per-gram rates
     * and the footer totals (the stone value included).
     *
     * @param  array  $post  readPost() output
     * @return array{metal_rate_aed: float, premium_rate_aed: float, metal_value: float, premium_value: float, stone_value: float, gross_amount: float, net_amount: float, outstanding: float, total: float}
     */
    public static function compute(array $post): array
    {
        $metalRateAed = PurchaseFixingMath::metalRateAed($post['metal_rate'], $post['metal_rate_exch'], $post['rate_uom']);
        $premiumRateAed = PurchaseFixingMath::premiumRateAed($post['premium_rate'], $post['premium_exch'], $post['premium_uom']);

        return [
            'metal_rate_aed' => $metalRateAed,
            'premium_rate_aed' => $premiumRateAed,
        ] + PurchaseFixingMath::totals(
            $post['pure_weight'], $metalRateAed, $premiumRateAed,
            rounding: $post['rounding'], discount: $post['discount'], additionalCharges: $post['additional_charges'],
            cashPayment: $post['cash_payment'], otherPayment: $post['other_payment'],
            stoneWeight: (float) ($post['stone_weight'] ?? 0), stoneRate: (float) ($post['stone_rate'] ?? 0),
        );
    }

    /**
     * The tbl_purchase_fixing row to insert / update.
     *
     * @param  array  $post  readPost() output
     * @param  array  $computed  compute() output
     */
    public static function row(int $id, array $post, array $computed, int $userid): array
    {
        return [
            'id' => $id,
            'branch' => $post['branch'],
            'creator' => $userid,
            'fixing_type' => $post['fixing_type'],
            'position' => $post['position'],
            'reference_number' => $post['reference_number'],
            'date' => $post['date'],
            'reference_date' => $post['reference_date'],
            'terms_of_payment' => $post['terms_of_payment'],
            'due_date' => $post['due_date'],
            'party' => $post['party'],
            'currency' => $post['currency'],
            'exchangerate' => $post['exchangerate'],
            'metal_type_id' => $post['metal'],
            'gross_weight' => $post['weight'],
            'stone_weight' => $post['stone_weight'] ?? 0,
            'net_weight' => $post['net_weight'] ?? $post['weight'],
            'pure_weight' => $post['pure_weight'],
            'rate_uom' => $post['rate_uom'],
            'rate_currency' => $post['rate_currency'],
            'metal_rate' => $post['metal_rate'],
            'metal_rate_exch' => $post['metal_rate_exch'],
            'premium_uom' => $post['premium_uom'],
            'premium_currency' => $post['premium_currency'],
            'premium_rate' => $post['premium_rate'],
            'premium_exch' => $post['premium_exch'],
            'metal_rate_aed' => $computed['metal_rate_aed'],
            'premium_rate_aed' => $computed['premium_rate_aed'],
            'stone_rate' => $post['stone_rate'] ?? 0,
            'metal_value' => $computed['metal_value'],
            'premium_value' => $computed['premium_value'],
            'stone_value' => $computed['stone_value'],
            'gross_amount' => $computed['gross_amount'],
            'rounding' => $post['rounding'],
            'discount' => $post['discount'],
            'additional_charges' => $post['additional_charges'],
            'net_amount' => $computed['net_amount'],
            'cash_payment' => $post['cash_payment'],
            'other_payment' => $post['other_payment'],
            'outstanding' => $computed['outstanding'],
            'total' => $computed['total'],
            'memo' => $post['memo'],
        ];
    }

    /**
     * The Cash / Other payments of a voucher as currency transactions (enterbill's pattern: memo and
     * transactionrefnumber "Paid Fixing & Premium #N", linked by purchasefixingidpaid). A Buy
     * voucher's payments are Pay (type 1) — they reduce what we owe; a Sell voucher's are Receive
     * (type 2) — they reduce what the party owes us. Cash is method 1 (Cash) without a bank, Other
     * method 5 (Bank Wire) from the picked bank account, so the bank moves with the payment.
     *
     * @param  array  $post  readPost() output
     * @param  array  $computed  compute() output
     */
    public static function insertPayments(int $id, array $post, array $computed, int $userid): void
    {
        // Buy: Pay (type 1); Sell: Receive (type 2) — the same types the bill / invoice payments use
        $type = (int) ($post['position'] ?? PurchaseFixing::POSITION_BUY) === PurchaseFixing::POSITION_SELL ? 2 : 1;
        $memo = ($type === 2 ? 'Received' : 'Paid').' Fixing & Premium #'.$id;

        foreach ([[1, $post['cash_payment'], 0], [5, $post['other_payment'], $post['otherbank']]] as [$method, $amount, $bank]) {
            if ($amount <= 0) {
                continue;
            }

            DB::table('tbl_transaction_currency')->insert([
                'type' => $type,
                'method' => $method,
                'date' => $post['date'],
                'party' => $post['party'],
                'currency' => $post['currency'],
                'memo' => $memo,
                'transactionrefnumber' => $memo,
                'bank_account' => $bank,
                'amount' => $amount,
                'purchasefixingidpaid' => $id,
                'creator' => $userid,
                'branch' => $post['branch'],
            ]);
        }
    }
}

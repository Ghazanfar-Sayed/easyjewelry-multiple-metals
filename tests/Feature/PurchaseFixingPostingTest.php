<?php

namespace Tests\Feature;

use App\Filament\Pages\Reports\AccountStatement as AccountStatementReport;
use App\Filament\Resources\Accounts\Tables\AccountsTable;
use App\Models\Account;
use App\Models\User;
use App\Services\MetalLedgerService;
use App\Services\MetalPosition;
use App\Services\PartyBalanceService;
use App\Services\TradingProfitService;
use App\Services\TrialBalanceService;
use App\Support\DocumentFixing;
use App\Support\HedgeFixingVoucher;
use App\Support\LegacyAccess;
use App\Support\Metal;
use App\Support\MetalTabs;
use App\Support\PurchaseFixingPremium;
use App\Support\PurchaseFixingStone;
use Illuminate\Foundation\Http\Middleware\VerifyCsrfToken;
use Illuminate\Support\Facades\DB;
use Tests\Concerns\InsertsLegacyRows;
use Tests\TestCase;

/**
 * What a Purchase Fixing voucher posts (App\Support\PurchaseFixingHedge): fixing is only dealing —
 * no effect on stock at all. Every voucher raises exactly ONE tbl_fix_metal row
 * (purchase_fixing_id) at the net less the premium, and the premium as ONE tbl_journal row
 * between the party and the Premium & Discount P&L account (App\Support\PurchaseFixingPremium):
 *
 *   Normal   an ordinary purchase-side fixing, exactly /fixmetal's "Buy (Currency to Metal)"
 *            (type 0): the supplier's metal account goes DOWN by the pure weight (the fixing takes
 *            it off, +2,000 g on the unfix balance) and their money account goes UP by what we now
 *            owe (−net on the fix balance). Amount = the voucher's net in its currency.
 *   Hedge    unchanged from before (SELL, type 1), posted once only.
 *
 * The screenshot's silver voucher (2,000 g, 46 USD @ 3.674/oz, premium +0.5, net 10,985.00, AED
 * supplier) with 5,000 cash paid: supplier silver +2,000 g in our favour, money = we owe 5,985.00.
 *
 * Runs against the development MySQL database inside a transaction that is always rolled back:
 *
 *   APP_ENV=testing vendor/bin/phpunit --no-configuration tests/Feature/PurchaseFixingPostingTest.php
 */
class PurchaseFixingPostingTest extends TestCase
{
    use InsertsLegacyRows;

    private const USD_AED = 3.674;

    private int $branch;

    private int $usd;

    private int $party;

    private int $silver;

    private int $bank;

    protected function setUp(): void
    {
        parent::setUp();

        DB::beginTransaction();
        $this->withoutMiddleware(VerifyCsrfToken::class);
        config(['legacy.branch_limit' => 100]);

        $this->branch = $this->row('tbl_branch', ['name' => 'PFP Branch']);
        $this->usd = $this->row('tbl_currency', ['currency_abbreviation' => 'PFPUSD', 'exchange_rate' => 3.6725, 'primary_currency' => 0]);
        // an AED supplier (currency 1, exchange rate 1), so net_amount is the document amount
        $this->party = $this->row('tbl_party', ['party_name' => 'PFP Supplier', 'contact_number' => 'PFP-'.uniqid(), 'type' => 2, 'currency' => 1, 'branch' => $this->branch]);
        $this->silver = $this->row('tbl_metal_type', ['name' => 'PFP Silver', 'rate' => 0]);
        $this->row('tbl_branch_metal_type', ['branch_id' => $this->branch, 'metal_type_id' => $this->silver]);
        $this->bank = $this->row('tbl_account', ['name' => 'PFP Bank', 'type' => 1, 'parentcategory' => 1, 'description' => 'PFP', 'currency' => 1, 'branch' => $this->branch, 'opening_edit_date' => '2026-01-01', 'opening_editor' => 0, 'currency_opening_balance' => 0]);

        Metal::flush();
        LegacyAccess::flush();

        $this->actingAs(User::query()->where('role', 1)->where('branch', 0)->where('deleted', 0)->firstOrFail());
    }

    protected function tearDown(): void
    {
        DB::rollBack();

        parent::tearDown();
    }

    /** The screenshot's fixing, AED supplier (exchange rate 1): net = 10,985.00 AED. */
    private function postFixing(array $overrides = [])
    {
        return $this->post('/purchasefixing?branch='.$this->branch, $overrides + [
            'savepurchasefixing' => 1,
            'purchasefixingbranch' => $this->branch,
            'purchasedocnumber' => '',
            'party' => $this->party,
            'currency' => 1,
            'exchangeratepurchasefixing' => 1,
            'date' => '01/02/2026',
            'fixingtype' => 1,
            'pfmetal' => $this->silver,
            'grossweight' => 2000,
            'pureweight' => '',
            'rateuom' => 'OZ',
            'ratecurrency' => $this->usd,
            'metalrate' => 46,
            'metalrateexch' => self::USD_AED,
            'premiumuom' => 'OZ',
            'premiumcurrency' => $this->usd,
            'premiumrate' => 0.5,
            'premiumexch' => self::USD_AED,
            'rounding' => -0.32,
            'discount' => 0,
            'additionalcharges' => 0,
            'cashpayment' => 0,
            'otherpayment' => 0,
            'memo' => 'PFP memo',
        ]);
    }

    private function fixingRow(): object
    {
        return DB::table('tbl_purchase_fixing')->where('party', $this->party)->orderByDesc('id')->first();
    }

    /** The supplier's fix (money) balance: positive = the party owes us, negative = we owe them. */
    private function fixBalance(): float
    {
        return (float) fetchpartbal($this->party)[2];
    }

    /** Per-metal pure grams of the supplier's metal account (PartyBalanceService::metalBalances()). */
    private function metalGrams(): array
    {
        return array_map('floatval', PartyBalanceService::metalBalances([$this->party])[$this->party] ?? []);
    }

    /** tbl_item_nonbarcode + tbl_item_barcode dumps, for the "stock untouched" proof. */
    private function stockDump(): string
    {
        return json_encode([
            DB::table('tbl_item_nonbarcode')->orderBy('id')->get(['item_id', 'branch', 'rem_qty', 'rem_gweight', 'rem_pweight', 'unitmaking']),
            DB::table('tbl_item_barcode')->orderBy('id')->get(['id', 'in_type', 'in_ref_id', 'item_id', 'gweight', 'pweight', 'available', 'layaway', 'branch']),
        ]);
    }

    /**
     * The screenshot voucher with 5,000 cash paid: exactly one BUY fixing row, supplier silver
     * +2,000 g in our favour (exact sign), money = we owe 5,985.00, Trial Balance balanced with
     * nothing on Purchases — Metal, the Fixing Report lists it, and stock is byte-unchanged.
     */
    public function test_normal_voucher_is_an_ordinary_buy_fixing_and_cash_reduces_it(): void
    {
        $fixBefore = $this->fixBalance();
        $gramsBefore = $this->metalGrams();
        $stockBefore = $this->stockDump();

        $this->postFixing(['cashpayment' => 5000])->assertRedirect('/viewpurchasefixings');
        $row = $this->fixingRow();

        // exactly one fixing, the ordinary purchase-side direction (BUY, like /fixmetal "Currency to Metal")
        $fixings = DB::table('tbl_fix_metal')->where('purchase_fixing_id', $row->id)->get();
        $this->assertCount(1, $fixings);
        $fixing = $fixings->first();
        $this->assertSame(0, (int) $fixing->type, 'BUY (Currency to Metal)');
        $this->assertEqualsWithDelta(2000.0, (float) $fixing->pweight, 0.005);
        $this->assertGreaterThan(0, (float) $row->premium_value);
        $this->assertEqualsWithDelta(10985.00 - $row->premium_value, (float) $fixing->amount, 0.005, 'amount = the voucher net less its premium, in its currency');
        $this->assertSame($this->silver, (int) $fixing->metal_type_id);
        $this->assertEqualsWithDelta(round(46 * self::USD_AED / 31.1035, 8), (float) $fixing->metalgrate, 1e-9);

        // supplier silver +2,000 g in our favour (exact sign: BUY takes the metal off their account)
        $gramsAfter = $this->metalGrams();
        $this->assertEqualsWithDelta(2000.0, ($gramsAfter[$this->silver] ?? 0.0) - ($gramsBefore[$this->silver] ?? 0.0), 0.005);

        // money: we owe net − cash = 5,985.00 (negative balance = we owe them)
        $this->assertEqualsWithDelta($fixBefore - 5985.00, $this->fixBalance(), 0.005);

        // Trial Balance: balanced; fixing_buy (Metal Fixing — Buy) debited, Purchases — Metal untouched
        $trial = app(TrialBalanceService::class)->build(null, null, null, partyDetail: true);
        $this->assertTrue($trial['balanced'], 'debits must equal credits');
        $lines = [];
        foreach ($trial['rows'] as $r) {
            $lines[$r['key']] = $r;
        }
        $this->assertArrayNotHasKey('purchase_gold', $lines, 'nothing on Purchases — Metal');
        $buy = ($lines['fixing_buy']['debit'] ?? 0) - ($lines['fixing_buy']['credit'] ?? 0);
        $this->assertEqualsWithDelta(10985.00 - $row->premium_value, $buy, 0.005, 'Metal Fixing — Buy debited the net less the premium');

        // the Fixing Report lists the row (on its metal's tab)
        $this->get('/fixingreport?metal='.MetalTabs::key($this->silver))->assertOk()->assertSee('Fixing & Premium #'.$row->id);

        // stock untouched (fixing is only dealing)
        $this->assertSame($stockBefore, $this->stockDump());
    }

    /**
     * The same voucher with Position = Sell (Metal to Currency), AED customer, 5,000 cash received:
     * exactly one SELL fixing row keyed purchase_fixing_id, the existing /fixmetal SELL semantics
     * (grams −2,000 on the customer's metal account, money +net on their money account), the Cash is
     * a Receive (type 2), outstanding net − receipts, TB balanced, stock untouched.
     */
    public function test_sell_voucher_is_a_sell_fixing_and_cash_is_a_receipt(): void
    {
        $fixBefore = $this->fixBalance();
        $gramsBefore = $this->metalGrams();
        $stockBefore = $this->stockDump();

        $this->postFixing(['position' => 2, 'cashpayment' => 5000])->assertRedirect('/viewpurchasefixings');
        $row = $this->fixingRow();

        // exactly one fixing, the SELL direction of /fixmetal ("Metal to Currency")
        $fixings = DB::table('tbl_fix_metal')->where('purchase_fixing_id', $row->id)->get();
        $this->assertCount(1, $fixings);
        $fixing = $fixings->first();
        $this->assertSame(1, (int) $fixing->type, 'SELL (Metal to Currency)');
        $this->assertEqualsWithDelta(2000.0, (float) $fixing->pweight, 0.005);
        $this->assertEqualsWithDelta(10985.00 - $row->premium_value, (float) $fixing->amount, 0.005);
        $this->assertSame($this->silver, (int) $fixing->metal_type_id);

        // customer silver −2,000 g (exact sign of the existing SELL convention: onto their account)
        $gramsAfter = $this->metalGrams();
        $this->assertEqualsWithDelta(-2000.0, ($gramsAfter[$this->silver] ?? 0.0) - ($gramsBefore[$this->silver] ?? 0.0), 0.005);

        // money: the customer owes us net − receipt = 5,985.00 (positive balance = they owe us)
        $this->assertEqualsWithDelta($fixBefore + 5985.00, $this->fixBalance(), 0.005);

        // the Cash is a Receive (type 2), not a Pay
        $receipt = DB::table('tbl_transaction_currency')->where('purchasefixingidpaid', $row->id)->where('method', 1)->first();
        $this->assertSame(2, (int) $receipt->type);
        $this->assertSame('Received Fixing & Premium #'.$row->id, $receipt->transactionrefnumber);

        // Trial Balance: balanced; Metal Fixing — Sell credited, Purchases — Metal untouched
        $trial = app(TrialBalanceService::class)->build(null, null, null, partyDetail: true);
        $this->assertTrue($trial['balanced'], 'debits must equal credits');
        $lines = [];
        foreach ($trial['rows'] as $r) {
            $lines[$r['key']] = $r;
        }
        $this->assertArrayNotHasKey('purchase_gold', $lines, 'nothing on Purchases — Metal');
        $sell = ($lines['fixing_sell']['debit'] ?? 0) - ($lines['fixing_sell']['credit'] ?? 0);
        $this->assertEqualsWithDelta(-(10985.00 - $row->premium_value), $sell, 0.005, 'Metal Fixing — Sell credited the net less the premium');

        // the Fixing Report lists the row (on its metal's tab), and the list shows the Sell badge
        $this->get('/fixingreport?metal='.MetalTabs::key($this->silver))->assertOk()->assertSee('Fixing & Premium #'.$row->id);
        $this->get('/viewpurchasefixings')->assertOk()->assertSee('Sell (Metal to Currency)');

        // stock untouched (fixing is only dealing)
        $this->assertSame($stockBefore, $this->stockDump());
    }

    /** A Sell voucher's Other (Bank Wire) receipt goes INTO its picked bank account: the bank goes up. */
    public function test_bank_wire_receipt_posts_into_the_bank(): void
    {
        $before = (float) fetchaccountbal($this->bank)[1];

        $this->postFixing(['position' => 2, 'otherpayment' => 500, 'otherbank' => $this->bank])->assertRedirect('/viewpurchasefixings');
        $row = $this->fixingRow();

        $receipt = DB::table('tbl_transaction_currency')->where('purchasefixingidpaid', $row->id)->where('method', 5)->first();
        $this->assertSame(2, (int) $receipt->type);
        $this->assertSame($this->bank, (int) $receipt->bank_account);
        $this->assertEqualsWithDelta($before + 500.0, (float) fetchaccountbal($this->bank)[1], 0.005);
    }

    /**
     * Editing a Buy voucher to Sell replaces its fixing row with one row at the new direction;
     * deleting puts everything back (no leftovers).
     */
    public function test_edit_buy_to_sell_and_delete_reverse_the_posting(): void
    {
        $fixBefore = $this->fixBalance();
        $gramsBefore = $this->metalGrams()[$this->silver] ?? 0.0;

        // Buy first: grams +2,000 on the supplier's account, we owe 10,985
        $this->postFixing()->assertRedirect('/viewpurchasefixings');
        $row = $this->fixingRow();
        $this->assertEqualsWithDelta($fixBefore - 10985.00, $this->fixBalance(), 0.005);
        $this->assertEqualsWithDelta(2000.0, ($this->metalGrams()[$this->silver] ?? 0.0) - $gramsBefore, 0.005);

        // flip Buy → Sell: exactly one row still, now the SELL direction at the same figures
        $this->post('/editpurchasefixing?id='.$row->id, $this->editData($row, ['position' => 2]))
            ->assertRedirect('/viewpurchasefixings');
        $fixings = DB::table('tbl_fix_metal')->where('purchase_fixing_id', $row->id)->get();
        $this->assertCount(1, $fixings, 'replaced, not duplicated');
        $this->assertSame(1, (int) $fixings->first()->type);
        $this->assertEqualsWithDelta(10985.00 - $row->premium_value, (float) $fixings->first()->amount, 0.005);
        $this->assertEqualsWithDelta($fixBefore + 10985.00, $this->fixBalance(), 0.005, 'now they owe us');
        $this->assertEqualsWithDelta(-2000.0, ($this->metalGrams()[$this->silver] ?? 0.0) - $gramsBefore, 0.005);

        // delete: everything back to before
        $this->post('/ajax/ajaxdelete', ['id' => $row->id, 'type' => 45]);
        $this->assertEqualsWithDelta($fixBefore, $this->fixBalance(), 0.005);
        $this->assertEqualsWithDelta($gramsBefore, $this->metalGrams()[$this->silver] ?? 0.0, 0.005);
        $this->assertCount(0, DB::table('tbl_fix_metal')->where('purchase_fixing_id', $row->id)->get());
        $this->assertCount(0, DB::table('tbl_journal')->where('purchase_fixing_id', $row->id)->get(), 'the premium journal goes too');
        $this->assertTrue(app(TrialBalanceService::class)->build(null, null, null)['balanced']);
    }

    /**
     * A negative premium (a discount on the rate) lowers what we owe: net 10,749.00; the fixing
     * carries the net less the (negative) premium and the discount is credited to Premium & Discount.
     */
    public function test_negative_premium_posts_the_lower_amount(): void
    {
        $before = $this->fixBalance();

        $this->postFixing(['premiumrate' => -0.5, 'rounding' => -0.08])->assertRedirect('/viewpurchasefixings');
        $row = $this->fixingRow();

        $this->assertEqualsWithDelta(10749.00, (float) $row->net_amount, 0.005);
        $fixing = DB::table('tbl_fix_metal')->where('purchase_fixing_id', $row->id)->first();
        $this->assertLessThan(0, (float) $row->premium_value);
        $this->assertEqualsWithDelta(10749.00 - $row->premium_value, (float) $fixing->amount, 0.005);
        $this->assertEqualsWithDelta($before - 10749.00, $this->fixBalance(), 0.005);

        // the discount: Dr the supplier, Cr Premium & Discount (the account goes down, an income)
        $journal = DB::table('tbl_journal')->where('purchase_fixing_id', $row->id)->first();
        $this->assertSame(1, (int) $journal->to_party);
        $this->assertSame($this->party, (int) $journal->to_account);
        $this->assertSame(PurchaseFixingPremium::account($this->branch), (int) $journal->from_account);
        $this->assertEqualsWithDelta(-$row->premium_value, (float) $journal->amount, 0.005);
    }

    /** The Other (Bank Wire) payment goes from its picked bank account: the bank goes down by it. */
    public function test_bank_wire_payment_posts_to_the_bank(): void
    {
        $before = (float) fetchaccountbal($this->bank)[1];

        $this->postFixing(['otherpayment' => 500, 'otherbank' => $this->bank])->assertRedirect('/viewpurchasefixings');
        $row = $this->fixingRow();

        $payment = DB::table('tbl_transaction_currency')->where('purchasefixingidpaid', $row->id)->where('method', 5)->first();
        $this->assertSame($this->bank, (int) $payment->bank_account);
        $this->assertEqualsWithDelta($before - 500.0, (float) fetchaccountbal($this->bank)[1], 0.005);
    }

    /** Editing the weight re-raises the fixing at the new figures; deleting puts everything back. */
    public function test_edit_and_delete_reverse_the_posting(): void
    {
        $fixBefore = $this->fixBalance();
        $gramsBefore = $this->metalGrams()[$this->silver] ?? 0.0;

        $this->postFixing()->assertRedirect('/viewpurchasefixings');
        $row = $this->fixingRow();
        $this->assertEqualsWithDelta($fixBefore - 10985.00, $this->fixBalance(), 0.005);

        // change the weight to 2,500 g: metal value 13,584.00, premium 147.65, gross 13,731.65,
        // rounding −0.65 → net 13,731.00; the fixing is re-raised at those figures
        $this->post('/editpurchasefixing?id='.$row->id, $this->editData($row, [
            'grossweight' => 2500,
            'rounding' => -0.65,
        ]))->assertRedirect('/viewpurchasefixings');

        $after = $this->fixingRow();
        $this->assertEqualsWithDelta(13731.00, (float) $after->net_amount, 0.005);
        $this->assertEqualsWithDelta($fixBefore - 13731.00, $this->fixBalance(), 0.005);

        $fixings = DB::table('tbl_fix_metal')->where('purchase_fixing_id', $row->id)->get();
        $this->assertCount(1, $fixings, 're-raised, not duplicated');
        $this->assertEqualsWithDelta(2500.0, (float) $fixings->first()->pweight, 0.005);
        $this->assertEqualsWithDelta(13731.00 - $after->premium_value, (float) $fixings->first()->amount, 0.005);
        $journals = DB::table('tbl_journal')->where('purchase_fixing_id', $row->id)->get();
        $this->assertCount(1, $journals, 'the premium journal re-posted, not duplicated');
        $this->assertEqualsWithDelta((float) $after->premium_value, (float) $journals->first()->amount, 0.005);
        $this->assertEqualsWithDelta(2500.0, ($this->metalGrams()[$this->silver] ?? 0.0) - $gramsBefore, 0.005);

        // delete: everything back to before, the fixing row gone, the audit keeps the Deleted record
        $this->post('/ajax/ajaxdelete', ['id' => $row->id, 'type' => 45]);
        $this->assertEqualsWithDelta($fixBefore, $this->fixBalance(), 0.005);
        $this->assertEqualsWithDelta($gramsBefore, $this->metalGrams()[$this->silver] ?? 0.0, 0.005);
        $this->assertCount(0, DB::table('tbl_fix_metal')->where('purchase_fixing_id', $row->id)->get());
        $this->assertCount(0, DB::table('tbl_journal')->where('purchase_fixing_id', $row->id)->get());
        $this->assertNull(DB::table('tbl_purchase_fixing')->where('id', $row->id)->first());
        $this->assertTrue(app(TrialBalanceService::class)->build(null, null, null)['balanced']);
        $audit = DB::table('tbl_purchase_fixing_audit')->where('purchase_fixing_id', $row->id)->orderByDesc('id')->first();
        $this->assertSame('Deleted', $audit->action);
    }

    /** Per-metal: the silver voucher shows under SILVER, not Gold — the TB metal sheet and the position agree. */
    public function test_the_silver_voucher_shows_under_silver_not_gold(): void
    {
        $ledgerSilverBefore = (new MetalLedgerService)->build($this->silver, null, null, null)['closing']['party'];
        $ledgerGoldBefore = (new MetalLedgerService)->build(Metal::GOLD, null, null, null)['closing']['party'];
        $posSilverBefore = MetalPosition::pick(MetalPosition::partyBalances([$this->party], null), $this->silver);
        $posGoldBefore = MetalPosition::pick(MetalPosition::partyBalances([$this->party], null), Metal::GOLD);

        $this->postFixing()->assertRedirect('/viewpurchasefixings');

        // the Trial Balance's silver sheet: the BUY fixing takes the metal off the supplier's account (−2,000)
        $ledgerSilverAfter = (new MetalLedgerService)->build($this->silver, null, null, null)['closing']['party'];
        $ledgerGoldAfter = (new MetalLedgerService)->build(Metal::GOLD, null, null, null)['closing']['party'];
        $this->assertEqualsWithDelta(-2000.0, $ledgerSilverAfter - $ledgerSilverBefore, 0.005);
        $this->assertEqualsWithDelta(0.0, $ledgerGoldAfter - $ledgerGoldBefore, 0.005, 'not under Gold');

        // Metal & Currency Position ("Party Balance" grams): SILVER +2,000 g, Gold unchanged
        $posSilverAfter = MetalPosition::pick(MetalPosition::partyBalances([$this->party], null), $this->silver);
        $posGoldAfter = MetalPosition::pick(MetalPosition::partyBalances([$this->party], null), Metal::GOLD);
        $this->assertEqualsWithDelta(2000.0, $posSilverAfter - $posSilverBefore, 0.005);
        $this->assertEqualsWithDelta(0.0, $posGoldAfter - $posGoldBefore, 0.005);
    }

    /**
     * Hedge is Normal labelled Hedge (owner option a): Hedge + Buy raises exactly ONE BUY fixing
     * row at the net including additional charges (nothing vanishes), the memo marked "(Hedge)";
     * silver +2,000 g in our favour, we owe net − cash, TB balanced, posted once.
     */
    public function test_hedge_buy_is_normal_labelled_hedge(): void
    {
        $fixBefore = $this->fixBalance();
        $gramsBefore = $this->metalGrams()[$this->silver] ?? 0.0;

        // gross 10,985.32, rounding −0.30, charges +100 → net 11,085.02 (charges included, converted
        // like Normal); 5,000 cash reduces it
        $this->postFixing(['fixingtype' => 2, 'additionalcharges' => 100, 'rounding' => -0.30, 'cashpayment' => 5000])
            ->assertRedirect('/viewpurchasefixings');
        $row = $this->fixingRow();
        $this->assertSame(2, (int) $row->fixing_type);

        $fixings = DB::table('tbl_fix_metal')->where('purchase_fixing_id', $row->id)->get();
        $this->assertCount(1, $fixings, 'posted once');
        $fixing = $fixings->first();
        $this->assertSame(0, (int) $fixing->type, 'BUY — the position steers it, like Normal');
        $this->assertEqualsWithDelta(2000.0, (float) $fixing->pweight, 0.005);
        $this->assertEqualsWithDelta(11085.02 - $row->premium_value, (float) $fixing->amount, 0.005, 'net with charges less the premium, converted like Normal');
        $this->assertSame('Fixing & Premium #'.$row->id.' (Hedge)', $fixing->memo);
        $this->assertSame('Fixing & Premium #'.$row->id, DocumentFixing::owner($fixing));

        // supplier silver +2,000 g in our favour (exact sign), money = we owe 11,085.02 − 5,000
        $this->assertEqualsWithDelta(2000.0, ($this->metalGrams()[$this->silver] ?? 0.0) - $gramsBefore, 0.005);
        $this->assertEqualsWithDelta($fixBefore - 6085.02, $this->fixBalance(), 0.005);

        $this->assertTrue(app(TrialBalanceService::class)->build(null, null, null)['balanced']);

        // the Hedge label shows on the list; the Fixing Report carries the keyed memo
        $this->get('/viewpurchasefixings')->assertOk()->assertSee('Hedge');
        $this->get('/fixingreport?metal='.MetalTabs::key($this->silver))->assertOk()
            ->assertSee('Fixing & Premium #'.$row->id.' (Hedge)');
    }

    /**
     * Hedge + Sell: ONE SELL row at the net — silver −2,000 g, they owe us the net, receipts reduce
     * it; an edit flipping position replaces the single row at the new direction; delete restores.
     */
    public function test_hedge_sell_follows_position(): void
    {
        $fixBefore = $this->fixBalance();
        $gramsBefore = $this->metalGrams()[$this->silver] ?? 0.0;

        // the screenshot voucher with Position = Sell, Fixing Type = Hedge, 5,000 cash received
        $this->postFixing(['fixingtype' => 2, 'position' => 2, 'cashpayment' => 5000])->assertRedirect('/viewpurchasefixings');
        $row = $this->fixingRow();

        $fixings = DB::table('tbl_fix_metal')->where('purchase_fixing_id', $row->id)->get();
        $this->assertCount(1, $fixings);
        $this->assertSame(1, (int) $fixings->first()->type, 'SELL — the position steers it');
        $this->assertEqualsWithDelta(10985.00 - $row->premium_value, (float) $fixings->first()->amount, 0.005);
        $receipt = DB::table('tbl_transaction_currency')->where('purchasefixingidpaid', $row->id)->where('method', 1)->first();
        $this->assertSame(2, (int) $receipt->type, 'the Cash is a receipt for a Sell voucher');

        // silver −2,000 g (exact sign), they owe us 10,985.00 − 5,000 receipt
        $this->assertEqualsWithDelta(-2000.0, ($this->metalGrams()[$this->silver] ?? 0.0) - $gramsBefore, 0.005);
        $this->assertEqualsWithDelta($fixBefore + 5985.00, $this->fixBalance(), 0.005);

        // edit Sell → Buy: the single row is replaced at the new direction
        $this->post('/editpurchasefixing?id='.$row->id, $this->editData($row, ['position' => 1]))
            ->assertRedirect('/viewpurchasefixings');
        $fixings = DB::table('tbl_fix_metal')->where('purchase_fixing_id', $row->id)->get();
        $this->assertCount(1, $fixings, 'replaced, not duplicated');
        $this->assertSame(0, (int) $fixings->first()->type, 'BUY after the flip');
        // the stored Cash became a Pay on the flip: −10,985.00 + 5,000 paid
        $this->assertEqualsWithDelta($fixBefore - 5985.00, $this->fixBalance(), 0.005);

        // delete: row gone, balances back to before
        $this->post('/ajax/ajaxdelete', ['id' => $row->id, 'type' => 45]);
        $this->assertCount(0, DB::table('tbl_fix_metal')->where('purchase_fixing_id', $row->id)->get());
        $this->assertEqualsWithDelta($fixBefore, $this->fixBalance(), 0.005);
        $this->assertEqualsWithDelta($gramsBefore, $this->metalGrams()[$this->silver] ?? 0.0, 0.005);
    }

    /**
     * Buy: the premium goes to the Premium & Discount P&L account (Other Income), never into the
     * metal's price — Dr Premium & Discount, Cr the supplier. The P&L's Other income goes DOWN by it
     * (minus) and the account's balance goes up (a debit); the supplier is still owed the whole net.
     */
    public function test_buy_premium_debits_premium_and_discount(): void
    {
        $profitBefore = app(TradingProfitService::class)->summary(null, null)['other_income'];
        $fixBefore = $this->fixBalance();

        $this->postFixing()->assertRedirect('/viewpurchasefixings');
        $row = $this->fixingRow();
        $account = PurchaseFixingPremium::account($this->branch);

        $this->assertSame(PurchaseFixingPremium::ACCOUNT_TYPE, (int) DB::table('tbl_account')->where('id', $account)->value('type'), 'an Other Income (P&L) account');
        $journals = DB::table('tbl_journal')->where('purchase_fixing_id', $row->id)->get();
        $this->assertCount(1, $journals);
        $journal = $journals->first();
        $this->assertSame([1, $this->party, 0, $account], [(int) $journal->from_party, (int) $journal->from_account, (int) $journal->to_party, (int) $journal->to_account], 'Cr the supplier, Dr Premium & Discount');
        $this->assertEqualsWithDelta((float) $row->premium_value, (float) $journal->amount, 0.005);

        $this->assertEqualsWithDelta((float) $row->premium_value, (float) fetchaccountbal($account)[1], 0.005, 'the account debited');
        $this->assertEqualsWithDelta($profitBefore - $row->premium_value, app(TradingProfitService::class)->summary(null, null)['other_income'], 0.005, 'Other income minus the premium');
        $this->assertEqualsWithDelta($fixBefore - 10985.00, $this->fixBalance(), 0.005, 'the supplier is owed the whole net');
        $this->assertTrue(app(TrialBalanceService::class)->build(null, null, null)['balanced']);
    }

    /** Sell: Dr the customer, Cr Premium & Discount — the P&L's Other income goes UP (plus). */
    public function test_sell_premium_credits_premium_and_discount(): void
    {
        $profitBefore = app(TradingProfitService::class)->summary(null, null)['other_income'];
        $fixBefore = $this->fixBalance();

        $this->postFixing(['position' => 2])->assertRedirect('/viewpurchasefixings');
        $row = $this->fixingRow();
        $account = PurchaseFixingPremium::account($this->branch);

        $journal = DB::table('tbl_journal')->where('purchase_fixing_id', $row->id)->first();
        $this->assertSame([0, $account, 1, $this->party], [(int) $journal->from_party, (int) $journal->from_account, (int) $journal->to_party, (int) $journal->to_account], 'Cr Premium & Discount, Dr the customer');

        $this->assertEqualsWithDelta(-$row->premium_value, (float) fetchaccountbal($account)[1], 0.005, 'the account credited');
        $this->assertEqualsWithDelta($profitBefore + $row->premium_value, app(TradingProfitService::class)->summary(null, null)['other_income'], 0.005, 'Other income plus the premium');
        $this->assertEqualsWithDelta($fixBefore + 10985.00, $this->fixBalance(), 0.005, 'the customer owes the whole net');
    }

    /**
     * Buy with a 50.00 discount: the discount goes to Premium & Discount too, never into the metal's
     * price — Dr the supplier, Cr Premium & Discount (we pay less: Other income plus). The fixing
     * carries net − premium + discount; the supplier is owed the whole (lower) net.
     */
    public function test_buy_discount_credits_premium_and_discount(): void
    {
        $profitBefore = app(TradingProfitService::class)->summary(null, null)['other_income'];
        $fixBefore = $this->fixBalance();

        $this->postFixing(['discount' => 50])->assertRedirect('/viewpurchasefixings');
        $row = $this->fixingRow();
        $account = PurchaseFixingPremium::account($this->branch);
        $this->assertEqualsWithDelta(10935.00, (float) $row->net_amount, 0.005);

        $fixing = DB::table('tbl_fix_metal')->where('purchase_fixing_id', $row->id)->first();
        $this->assertEqualsWithDelta(10935.00 - $row->premium_value + 50, (float) $fixing->amount, 0.005, 'metal value + rounding');

        $discount = DB::table('tbl_journal')->where('purchase_fixing_id', $row->id)->where('memo', 'like', '%— Discount')->first();
        $this->assertSame([0, $account, 1, $this->party], [(int) $discount->from_party, (int) $discount->from_account, (int) $discount->to_party, (int) $discount->to_account], 'Cr Premium & Discount, Dr the supplier');
        $this->assertEqualsWithDelta(50.0, (float) $discount->amount, 0.005);
        $this->assertCount(2, DB::table('tbl_journal')->where('purchase_fixing_id', $row->id)->get(), 'premium + discount');

        $this->assertEqualsWithDelta($row->premium_value - 50, (float) fetchaccountbal($account)[1], 0.005);
        $this->assertEqualsWithDelta($profitBefore - $row->premium_value + 50, app(TradingProfitService::class)->summary(null, null)['other_income'], 0.005);
        $this->assertEqualsWithDelta($fixBefore - 10935.00, $this->fixBalance(), 0.005);
        $this->assertTrue(app(TrialBalanceService::class)->build(null, null, null)['balanced']);
    }

    /** Sell with a 50.00 discount: Dr Premium & Discount, Cr the customer (they pay less: Other income minus). */
    public function test_sell_discount_debits_premium_and_discount(): void
    {
        $profitBefore = app(TradingProfitService::class)->summary(null, null)['other_income'];
        $fixBefore = $this->fixBalance();

        $this->postFixing(['position' => 2, 'discount' => 50])->assertRedirect('/viewpurchasefixings');
        $row = $this->fixingRow();
        $account = PurchaseFixingPremium::account($this->branch);

        $discount = DB::table('tbl_journal')->where('purchase_fixing_id', $row->id)->where('memo', 'like', '%— Discount')->first();
        $this->assertSame([1, $this->party, 0, $account], [(int) $discount->from_party, (int) $discount->from_account, (int) $discount->to_party, (int) $discount->to_account], 'Dr Premium & Discount, Cr the customer');

        $this->assertEqualsWithDelta(-$row->premium_value + 50, (float) fetchaccountbal($account)[1], 0.005);
        $this->assertEqualsWithDelta($profitBefore + $row->premium_value - 50, app(TradingProfitService::class)->summary(null, null)['other_income'], 0.005);
        $this->assertEqualsWithDelta($fixBefore + 10935.00, $this->fixBalance(), 0.005, 'the customer owes the whole (lower) net');
    }

    /** The premium journal changes only with its voucher: the Journals pages refuse to edit or delete it. */
    /**
     * User decision 2026-12-10: Premium & Discount prints sell − buy (credit-positive) on the accounts
     * list, Account Balances, the Chart of Accounts and the Account Statement — a sell premium of 2 x and
     * a buy premium of x show +x, not −x. The ledger (fetchaccountbal), the Trial Balance and the P&L keep their sign.
     */
    public function test_premium_and_discount_prints_sell_minus_buy(): void
    {
        $this->postFixing(['position' => 2, 'premiumrate' => 1.0])->assertRedirect('/viewpurchasefixings');
        $sell = (float) $this->fixingRow()->premium_value;
        $this->postFixing(['position' => 1])->assertRedirect('/viewpurchasefixings');
        $buy = (float) $this->fixingRow()->premium_value;
        $this->assertGreaterThan($buy, $sell);

        $id = PurchaseFixingPremium::account($this->branch);
        $account = Account::findOrFail($id);
        $expected = round($sell - $buy, 2);
        $money = number_format($expected, 2);

        $this->assertEqualsWithDelta(-$expected, (float) fetchaccountbal($id)[1], 0.005, 'the ledger keeps its sign');
        $this->assertTrue(Account::isPremiumDiscount($account));
        $this->assertEqualsWithDelta($expected, AccountsTable::shown($account), 0.005, 'the accounts list');

        // Account Statement (panel): the sell premium in Credit, the buy premium in Debit, the balance sell − buy
        $statement = AccountStatementReport::build($id, null, null);
        $this->assertEqualsWithDelta($expected, (float) $statement['balance'][1], 0.005);
        $this->assertEqualsWithDelta($expected, (float) end($statement['rows'])['currency_balance'], 0.005);
        $this->assertEqualsWithDelta($sell, (float) collect($statement['rows'])->sum('currency_credit'), 0.005);
        $this->assertEqualsWithDelta($buy, (float) collect($statement['rows'])->sum('currency_debit'), 0.005);

        // Classic: the statement's closing row and Account Balances
        $this->get('/accountstatement?id='.$id)->assertOk()->assertSee($money.' <b>', false)->assertDontSee('-'.$money, false);
        $this->get('/accountbalances')->assertOk()->assertSee($money, false)->assertDontSee('-'.$money, false);
        $this->assertTrue(app(TrialBalanceService::class)->build(null, null, null)['balanced']);
    }

    public function test_premium_journal_is_locked_on_the_journal_pages(): void
    {
        $this->postFixing()->assertRedirect('/viewpurchasefixings');
        $row = $this->fixingRow();
        $journal = DB::table('tbl_journal')->where('purchase_fixing_id', $row->id)->first();

        $this->get('/editjournal?id='.$journal->id)->assertRedirect('/viewjournals');
        $this->post('/ajax/ajaxdelete', ['id' => $journal->id, 'type' => 37])->assertStatus(409);
        $this->assertNotNull(DB::table('tbl_journal')->where('id', $journal->id)->first(), 'not deleted');
        $this->get('/viewjournal?id='.$journal->id)->assertOk()->assertSee('Posted by PFS-'.$row->id)->assertDontSee('btneditviewjournal"', false);
    }

    /** The print: logo header, the rates printed as figures (no raw Blade), the company name. */
    public function test_print_shows_the_rates_and_the_company_header(): void
    {
        $this->postFixing()->assertRedirect('/viewpurchasefixings');
        $row = $this->fixingRow();

        $this->get('/purchasefixingprint?id='.$row->id)->assertOk()
            ->assertDontSee('$pfRate', false)
            ->assertSee('46.00000000 PFPUSD @ 3.67', false)
            ->assertSee('PFS-'.$row->id)
            ->assertSee('Authorised Signatory');
    }

    /**
     * Stones on a Buy (the WinGold Item Details popup): 2,000 g gross with 50 g of stones @ 10 AED/g.
     * The metal is the 1,950 g net (the fixing's pure weight); the stones (500.00) are priced apart and
     * post as their own journal, Dr Stone Value, Cr the supplier — never into the metal's price. The
     * supplier is owed the whole net 11,210.37 (metal 10,595.52 + premium 115.17 + stones 500 − 0.32).
     */
    public function test_buy_stones_post_to_stone_value_and_the_fixing_keeps_only_the_metal(): void
    {
        $profitBefore = app(TradingProfitService::class)->summary(null, null)['other_income'];
        $fixBefore = $this->fixBalance();
        $gramsBefore = $this->metalGrams();

        $this->postFixing(['stoneweight' => 50, 'stonerate' => 10])->assertRedirect('/viewpurchasefixings');
        $row = $this->fixingRow();

        $this->assertEqualsWithDelta(50.0, (float) $row->stone_weight, 0.0005);
        $this->assertEqualsWithDelta(1950.0, (float) $row->net_weight, 0.0005);
        $this->assertEqualsWithDelta(1950.0, (float) $row->pure_weight, 0.0005, 'Actual Pure Wt. left empty = the net weight');
        $this->assertEqualsWithDelta(500.00, (float) $row->stone_value, 0.005);
        $this->assertEqualsWithDelta(11210.69, (float) $row->gross_amount, 0.005);
        $this->assertEqualsWithDelta(11210.37, (float) $row->net_amount, 0.005);

        // the fixing: the metal only (net less premium and stones), on the 1,950 g
        $fixing = DB::table('tbl_fix_metal')->where('purchase_fixing_id', $row->id)->first();
        $this->assertEqualsWithDelta(1950.0, (float) $fixing->pweight, 0.0005);
        $this->assertEqualsWithDelta(11210.37 - 115.17 - 500.00, (float) $fixing->amount, 0.005);
        $this->assertEqualsWithDelta(1950.0, ($this->metalGrams()[$this->silver] ?? 0.0) - ($gramsBefore[$this->silver] ?? 0.0), 0.005, 'the supplier gives 1,950 g of metal, not 2,000');

        // the stones: one journal, Cr the supplier, Dr Stone Value (an Other Income account)
        $account = PurchaseFixingStone::account($this->branch);
        $this->assertSame(PurchaseFixingStone::ACCOUNT_TYPE, (int) DB::table('tbl_account')->where('id', $account)->value('type'));
        $journal = DB::table('tbl_journal')->where('purchase_fixing_id', $row->id)->where('to_account', $account)->where('to_party', 0)->first();
        $this->assertNotNull($journal, 'Dr Stone Value');
        $this->assertSame([1, $this->party], [(int) $journal->from_party, (int) $journal->from_account], 'Cr the supplier');
        $this->assertEqualsWithDelta(500.00, (float) $journal->amount, 0.005);
        $this->assertStringContainsString('Stones 50.000 g @ 10.00', (string) $journal->memo);

        $this->assertEqualsWithDelta($fixBefore - 11210.37, $this->fixBalance(), 0.005, 'the supplier is owed the whole net');
        $this->assertEqualsWithDelta($profitBefore - 115.17 - 500.00, app(TradingProfitService::class)->summary(null, null)['other_income'], 0.005, 'premium and stones are costs of buying');
        $this->assertTrue(app(TrialBalanceService::class)->build(null, null, null)['balanced']);

        // the journal is the voucher's: locked on the Journals pages
        $this->get('/editjournal?id='.$journal->id)->assertRedirect('/viewjournals');
    }

    /** Stones on a Sell: Dr the customer, Cr Stone Value (an income); the customer owes the whole net. */
    public function test_sell_stones_credit_stone_value(): void
    {
        $fixBefore = $this->fixBalance();

        $this->postFixing(['position' => 2, 'stoneweight' => 50, 'stonerate' => 10])->assertRedirect('/viewpurchasefixings');
        $row = $this->fixingRow();
        $account = PurchaseFixingStone::account($this->branch);

        $journal = DB::table('tbl_journal')->where('purchase_fixing_id', $row->id)->where('from_account', $account)->where('from_party', 0)->first();
        $this->assertNotNull($journal, 'Cr Stone Value');
        $this->assertSame([1, $this->party], [(int) $journal->to_party, (int) $journal->to_account], 'Dr the customer');
        $this->assertEqualsWithDelta(-500.00, (float) fetchaccountbal($account)[1], 0.005, 'the account credited');
        $this->assertEqualsWithDelta($fixBefore + 11210.37, $this->fixBalance(), 0.005, 'the customer owes the whole net');
        $this->assertTrue(app(TrialBalanceService::class)->build(null, null, null)['balanced']);
    }

    /** The stones must leave some metal: a stone weight of the whole gross weight is refused. */
    public function test_stone_weight_must_be_below_the_gross_weight(): void
    {
        $before = DB::table('tbl_purchase_fixing')->where('party', $this->party)->count();

        $this->postFixing(['stoneweight' => 2000, 'stonerate' => 10])->assertRedirect();
        $this->postFixing(['stoneweight' => -1])->assertRedirect();

        $this->assertSame($before, DB::table('tbl_purchase_fixing')->where('party', $this->party)->count());
    }

    /** The voucher print and its Hedge Voucher show the stone weight, the rate per gram and the stone value. */
    public function test_print_and_hedge_voucher_show_the_stones(): void
    {
        $this->postFixing(['stoneweight' => 50, 'stonerate' => 10])->assertRedirect('/viewpurchasefixings');
        $row = $this->fixingRow();
        $fixingId = (int) DB::table('tbl_fix_metal')->where('purchase_fixing_id', $row->id)->value('id');

        $this->get('/purchasefixingprint?id='.$row->id)->assertOk()
            ->assertSee('Stone Weight (GMS)')
            ->assertSee('Net Weight (GMS)')
            ->assertSee('1,950.000')
            ->assertSee('10.00000000')
            ->assertSee('500.00');

        $this->get('/viewpurchasefixing?id='.$row->id)->assertOk()
            ->assertSee('Hedge Voucher')
            ->assertSee(e(HedgeFixingVoucher::classicUrl('fixing', $fixingId)), false);

        // the hedge voucher: the metal line, the stones line, and money = metal + stones
        $this->get(HedgeFixingVoucher::classicUrl('fixing', $fixingId))->assertOk()
            ->assertSee('STONES')
            ->assertSee('50.000')
            ->assertSee('Net Weight 1,950.000')
            ->assertSee(number_format(11210.37 - 115.17, 2));
    }

    /** The edit post of a voucher (same shape as the edit page posts). */
    private function editData(object $row, array $overrides = []): array
    {
        return $overrides + [
            'saveeditpurchasefixing' => 1,
            'purchasefixingbranch' => (int) $row->branch,
            'purchasedocnumber' => (int) $row->id,
            'party' => (int) $row->party,
            'currency' => (int) $row->currency,
            'exchangeratepurchasefixing' => (float) $row->exchangerate,
            'date' => '01/02/2026',
            'fixingtype' => (int) $row->fixing_type,
            'pfmetal' => (int) $row->metal_type_id,
            'grossweight' => (float) $row->gross_weight,
            'pureweight' => '',
            'rateuom' => $row->rate_uom,
            'ratecurrency' => (int) $row->rate_currency,
            'metalrate' => (float) $row->metal_rate,
            'metalrateexch' => (float) $row->metal_rate_exch,
            'premiumuom' => $row->premium_uom,
            'premiumcurrency' => (int) $row->premium_currency,
            'premiumrate' => (float) $row->premium_rate,
            'premiumexch' => (float) $row->premium_exch,
            'rounding' => (float) $row->rounding,
            'discount' => (float) $row->discount,
            'additionalcharges' => (float) $row->additional_charges,
            'cashpayment' => (float) $row->cash_payment,
            'otherpayment' => (float) $row->other_payment,
            'otherbank' => 0,
            'memo' => $row->memo,
        ];
    }
}

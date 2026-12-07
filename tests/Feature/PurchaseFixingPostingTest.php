<?php

namespace Tests\Feature;

use App\Filament\Pages\Reports\PartyStatement;
use App\Models\User;
use App\Services\PartyBalanceService;
use App\Services\TrialBalanceService;
use App\Support\LegacyAccess;
use App\Support\Metal;
use Illuminate\Foundation\Http\Middleware\VerifyCsrfToken;
use Illuminate\Support\Facades\DB;
use Tests\Concerns\InsertsLegacyRows;
use Tests\TestCase;

/**
 * How a Purchase Fixing voucher reaches the books (App\Support\PurchaseFixingPosting), the Fix
 * purchase bill precedent:
 *
 *   Normal   the supplier's money balance owes the net amount in the voucher's currency; payments
 *            reduce it; the Trial Balance credits the party and debits purchase_gold /
 *            purchase_making / round_off (stays balanced); the party's metal account does not move.
 *   Hedge    posted once only: its tbl_fix_metal row (the SELL direction), never the voucher itself.
 *   Bank Wire (method 5 "Other") is posted from the picked bank account, so the bank goes down.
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

    private function trialBalance(): array
    {
        return app(TrialBalanceService::class)->build(null, null, null, partyDetail: true);
    }

    /** The supplier's line of the trial balance (partyDetail): [debit, credit] of the period + before. */
    private function partyLine(array $trial): array
    {
        foreach ($trial['rows'] as $row) {
            if (($row['key'] ?? null) === 'party:'.$this->party) {
                return $row;
            }
        }

        return ['debit' => 0.0, 'credit' => 0.0];
    }

    /**
     * The screenshot voucher with 5,000 cash paid: the supplier owes 5,985 AED (we owe them),
     * the Party Statement shows the voucher row and the payment row, the party's metal account
     * does not move (a Fix purchase never moves it), and the Trial Balance stays balanced.
     */
    public function test_normal_voucher_posts_like_a_fix_bill_and_cash_reduces_it(): void
    {
        $before = $this->fixBalance();
        $trialBefore = $this->partyLine($this->trialBalance());
        $metalsBefore = $this->metalGrams();

        $this->postFixing(['cashpayment' => 5000])->assertRedirect('/viewpurchasefixings');
        $row = $this->fixingRow();

        // we owe the supplier net − cash = 5,985 (negative balance = we owe them)
        $this->assertEqualsWithDelta($before - 5985.00, $this->fixBalance(), 0.005);

        // the Trial Balance nets the party line to we-owe 5,985 (credit 10,985 − debit 5,000), still balanced
        $trial = $this->trialBalance();
        $this->assertTrue($trial['balanced'], 'debits must equal credits');
        $after = $this->partyLine($trial);
        $netBefore = ($trialBefore['debit'] ?? 0) - ($trialBefore['credit'] ?? 0);
        $netAfter = ($after['debit'] ?? 0) - ($after['credit'] ?? 0);
        $this->assertEqualsWithDelta($netBefore - 5985.00, $netAfter, 0.005);

        // the party's silver grams do not move (Fix bill precedent: grams never touch the party's account)
        $this->assertEqualsWithDelta(0.0, array_sum($this->metalGrams()) - array_sum($metalsBefore), 0.005);

        // the Party Statement lists the voucher row (credit 10,985) and the payment row (debit 5,000)
        $statement = PartyStatement::build($this->party, null, null);
        $rows = collect($statement['rows'] ?? $statement['ledger'] ?? []);
        $voucher = $rows->firstWhere('type', 'Purchase Fixing');
        $this->assertNotNull($voucher);
        $this->assertEqualsWithDelta(10985.00, (float) $voucher['currency_credit'], 0.005);
        $payment = $rows->first(fn ($r) => str_starts_with((string) ($r['type'] ?? ''), 'Currency Transaction') && (float) ($r['currency_debit'] ?? 0) > 0);
        $this->assertNotNull($payment);
        $this->assertEqualsWithDelta(5000.0, (float) $payment['currency_debit'], 0.005);
    }

    /** A negative premium lowers what we owe by the premium: net 10,749.00. */
    public function test_negative_premium_posts_the_lower_amount(): void
    {
        $before = $this->fixBalance();

        $this->postFixing(['premiumrate' => -0.5, 'rounding' => -0.08])->assertRedirect('/viewpurchasefixings');

        $this->assertEqualsWithDelta($before - 10749.00, $this->fixBalance(), 0.005);
        $this->assertEqualsWithDelta(10749.00, (float) $this->fixingRow()->net_amount, 0.005);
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

    /** Editing the weight moves the balances to the new figures; deleting puts everything back. */
    public function test_edit_and_delete_reverse_the_posting(): void
    {
        $before = $this->fixBalance();

        $this->postFixing(['cashpayment' => 10985.00])->assertRedirect('/viewpurchasefixings');
        $row = $this->fixingRow();
        $this->assertEqualsWithDelta($before, $this->fixBalance(), 0.005, 'fully paid: nothing owed');

        // change the weight to 2,500 g: metal value 2,500 × 5.43360072 = 13,584.0018 → 13,584.00,
        // premium 147.65, gross 13,731.65, rounding −0.65 → net 13,731.00, unpaid now
        $this->post('/editpurchasefixing?id='.$row->id, $this->editData($row, [
            'grossweight' => 2500,
            'rounding' => -0.65,
            'cashpayment' => 0,
        ]))->assertRedirect('/viewpurchasefixings');

        $after = $this->fixingRow();
        $this->assertEqualsWithDelta(13731.00, (float) $after->net_amount, 0.005);
        $this->assertEqualsWithDelta($before - 13731.00, $this->fixBalance(), 0.005);
        // the old payment row was replaced (none now)
        $this->assertCount(0, DB::table('tbl_transaction_currency')->where('purchasefixingidpaid', $row->id)->get());

        // delete: everything back to before, the audit keeps the Deleted record
        $this->post('/ajax/ajaxdelete', ['id' => $row->id, 'type' => 45]);
        $this->assertEqualsWithDelta($before, $this->fixBalance(), 0.005);
        $this->assertNull(DB::table('tbl_purchase_fixing')->where('id', $row->id)->first());
        $this->assertTrue($this->trialBalance()['balanced']);
        $audit = DB::table('tbl_purchase_fixing_audit')->where('purchase_fixing_id', $row->id)->orderByDesc('id')->first();
        $this->assertSame('Deleted', $audit->action);
    }

    /**
     * A Hedge voucher posts once only: its tbl_fix_metal row (SELL: grams to the supplier's metal
     * account, money settled), never the voucher itself — no double count of money or grams.
     */
    public function test_hedge_posts_once_through_its_fixing(): void
    {
        $fixBefore = $this->fixBalance();
        $gramsBefore = $this->metalGrams()[$this->silver] ?? 0.0;

        // gross 10,985.32, rounding −0.30, charges +100 → net 11,085.02; fixing amount = net − charges
        $this->postFixing(['fixingtype' => 2, 'additionalcharges' => 100, 'rounding' => -0.30])
            ->assertRedirect('/viewpurchasefixings');
        $row = $this->fixingRow();

        $fixings = DB::table('tbl_fix_metal')->where('purchase_fixing_id', $row->id)->get();
        $this->assertCount(1, $fixings);
        $amount = (float) $fixings->first()->amount;
        $this->assertEqualsWithDelta(10985.02, $amount, 0.005);

        // money: exactly the fixing's amount, once — not the voucher's net on top of it
        $this->assertEqualsWithDelta($fixBefore + $amount, $this->fixBalance(), 0.005);

        // grams: exactly the fixing's 2,000 g, once (SELL: onto the supplier's silver account)
        $gramsAfter = $this->metalGrams()[$this->silver] ?? 0.0;
        $this->assertEqualsWithDelta(2000.0, abs($gramsAfter - $gramsBefore), 0.005);

        $this->assertTrue($this->trialBalance()['balanced'], 'still balanced after the hedge save');
    }

    /** Per-metal pure grams of the supplier's metal account (PartyBalanceService::metalBalances()). */
    private function metalGrams(): array
    {
        return array_map('floatval', PartyBalanceService::metalBalances([$this->party])[$this->party] ?? []);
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

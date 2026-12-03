<?php

namespace Tests\Feature;

use App\Models\User;
use App\Services\Deletion\LegacyDeleter;
use App\Services\TrialBalanceService;
use App\Support\BalanceCache;
use App\Support\CurrencyTransactionKind;
use Illuminate\Foundation\Http\Middleware\VerifyCsrfToken;
use Illuminate\Support\Facades\DB;
use Tests\TestCase;

/**
 * P2P currency transactions, core + Classic (App\Support\CurrencyTransactionKind): /entertransactionc with
 * kind=p2p, From Party -> To Party (no bank), same and different currencies; party balances, party
 * statements, the Trial Balance (Dr To / Cr From, the base difference on Exchange Difference), no bank
 * balance moved, edit (kind fixed), delete, From == To refused, normal transactions unchanged.
 *
 * Runs against the development MySQL database inside a transaction that is always rolled back:
 *
 *   APP_ENV=testing APP_CONFIG_CACHE=bootstrap/cache/none.php vendor/bin/phpunit --no-configuration tests/Feature/P2pCurrencyTransactionTest.php
 */
class P2pCurrencyTransactionTest extends TestCase
{
    private const BRANCH = 1;

    private const USD_RATE = 3.6725;

    private int $from = 0;

    private int $to = 0;

    protected function setUp(): void
    {
        parent::setUp();

        DB::beginTransaction();
        config(['cache.default' => 'array']);

        $this->withoutMiddleware(VerifyCsrfToken::class);
        $this->actingAs(User::query()->where('role', 1)->firstOrFail());

        [$this->from, $this->to] = DB::table('tbl_party')->where('branch', self::BRANCH)->where('is_system', 0)->orderBy('id')->limit(2)->pluck('id')->map(fn ($id) => (int) $id)->all();
        DB::table('tbl_party')->whereIn('id', [$this->from, $this->to])->update(['currency' => 1]);
        BalanceCache::flush();
    }

    protected function tearDown(): void
    {
        DB::rollBack();

        parent::tearDown();
    }

    /** The To party in a second currency (USX at 3.6725 AED). */
    private function toPartyInUsd(): int
    {
        $usd = (int) DB::table('tbl_currency')->insertGetId(['currency_abbreviation' => 'USX', 'exchange_rate' => self::USD_RATE, 'primary_currency' => 0]);
        DB::table('tbl_party')->where('id', $this->to)->update(['currency' => $usd]);

        return $usd;
    }

    private function p2p(array $extra = []): array
    {
        return $extra + [
            'saveentertransaction' => 1, 'kind' => 'p2p', 'date' => date('d/m/Y'),
            'party' => $this->from, 'toparty' => $this->to, 'amount' => 250, 'memo' => 'P2P core test',
            'entertransactioncbranch' => self::BRANCH, 'transactionrefnumber' => 'P2PC',
        ];
    }

    private function last(): ?object
    {
        return DB::table('tbl_transaction_currency')->where('memo', 'P2P core test')->orderByDesc('id')->first();
    }

    /** @return array{0: float, 1: float} fix (currency) balances of From and To */
    private function balances(): array
    {
        BalanceCache::flush();
        $b = fetchpartbals([$this->from, $this->to]);

        return [(float) $b[$this->from][2], (float) $b[$this->to][2]];
    }

    /** @return array<string, float> Trial Balance line => Debit − Credit (party detail) */
    private function trialBalance(): array
    {
        BalanceCache::flush();
        $tb = app(TrialBalanceService::class)->build(null, date('Y-m-d'), self::BRANCH, true);
        $lines = ['_debit' => (float) $tb['debit'], '_credit' => (float) $tb['credit']];
        foreach ($tb['rows'] as $row) {
            $key = ($row['link'][0] ?? '') === 'party' ? 'party:'.$row['link'][1] : $row['label'];
            $lines[$key] = ($lines[$key] ?? 0) + ($row['debit'] ?? 0) - ($row['credit'] ?? 0);
        }

        return $lines;
    }

    /** Bank / cash accounts (type 1); a shareholder account mirrors its party, so it is left out. */
    private function accountBalances(): array
    {
        BalanceCache::flush();

        return array_map(fn ($b) => (float) $b[1], fetchaccountbals(DB::table('tbl_account')->where('type', 1)->pluck('id')->all()));
    }

    public function test_same_currency_p2p_is_stored_without_bank_and_moves_both_balances(): void
    {
        [$from0, $to0] = $this->balances();
        $banks0 = $this->accountBalances();

        $response = $this->post('/entertransactionc?branch='.self::BRANCH, $this->p2p([
            // a P2P ignores whatever normal fields the form may post
            'type' => 1, 'method' => 1, 'bank_account' => 99999, 'currency' => 7,
        ]));
        $row = $this->last();

        $this->assertNotNull($row);
        $response->assertRedirect('/voucherc?id='.$row->id);
        $this->assertSame(CurrencyTransactionKind::P2P_TYPE, (int) $row->type);
        $this->assertSame([$this->from, $this->to], [(int) $row->party, (int) $row->to_party]);
        $this->assertSame([0, 0, 1], [(int) $row->method, (int) $row->bank_account, (int) $row->currency]);
        $this->assertEqualsWithDelta(250, (float) $row->to_amount, 1e-9);

        // From gives the money (like a Receive: −), To gets it (like a Pay: +)
        [$from1, $to1] = $this->balances();
        $this->assertEqualsWithDelta($from0 - 250, $from1, 1e-6);
        $this->assertEqualsWithDelta($to0 + 250, $to1, 1e-6);

        // no bank / cash account moved
        $this->assertEquals($banks0, $this->accountBalances());
    }

    public function test_cross_currency_p2p_keeps_the_to_amount_and_balances_the_trial_balance(): void
    {
        $usd = $this->toPartyInUsd();
        [$from0, $to0] = $this->balances();
        $tb0 = $this->trialBalance();

        $this->post('/entertransactionc?branch='.self::BRANCH, $this->p2p(['amount' => 400, 'to_amount' => 100, 'p2prate' => 0.25]))->assertRedirect();
        $row = $this->last();
        $this->assertEqualsWithDelta(100, (float) $row->to_amount, 1e-9);
        $this->assertSame(1, (int) $row->currency);

        [$from1, $to1] = $this->balances();
        $this->assertEqualsWithDelta($from0 - 400, $from1, 1e-6);
        $this->assertEqualsWithDelta($to0 + 100, $to1, 1e-6);
        $this->assertSame($usd, (int) fetchpartbal($this->to)[3]);

        // Dr To 100 USX x 3.6725 = 367.25, Cr From 400, the 32.75 to Exchange Difference; still in balance
        $tb1 = $this->trialBalance();
        $delta = fn (string $key) => ($tb1[$key] ?? 0) - ($tb0[$key] ?? 0);
        $this->assertEqualsWithDelta(-400, $delta('party:'.$this->from), 1e-6);
        $this->assertEqualsWithDelta(100 * self::USD_RATE, $delta('party:'.$this->to), 1e-6);
        $this->assertEqualsWithDelta(400 - 100 * self::USD_RATE, $delta('Exchange Difference'), 1e-6);
        $this->assertEqualsWithDelta($delta('_debit'), $delta('_credit'), 1e-6);
    }

    public function test_the_to_amount_follows_the_rate_when_none_is_posted(): void
    {
        $this->toPartyInUsd();

        $this->post('/entertransactionc?branch='.self::BRANCH, $this->p2p(['amount' => 367.25, 'p2prate' => 0.2722940776]))->assertRedirect();

        $this->assertEqualsWithDelta(100, (float) $this->last()->to_amount, 1e-9);
    }

    public function test_both_party_statements_show_it(): void
    {
        $this->toPartyInUsd();
        $this->post('/entertransactionc?branch='.self::BRANCH, $this->p2p(['amount' => 400, 'to_amount' => 100]))->assertRedirect();

        $range = '&fromdate='.date('d/m/Y', strtotime('-1 day')).'&todate='.date('d/m/Y');
        $this->get('/partystatement?id='.$this->from.$range)->assertOk()->assertSee('P2P to '.fetchpartyname($this->to));
        $this->get('/partystatement?id='.$this->to.$range)->assertOk()->assertSee('P2P from '.fetchpartyname($this->from));
    }

    public function test_classic_pages_show_the_p2p(): void
    {
        $this->post('/entertransactionc?branch='.self::BRANCH, $this->p2p())->assertRedirect();
        $id = (int) $this->last()->id;

        $this->get('/entertransactionc?branch='.self::BRANCH.'&kind=p2p')->assertOk()->assertSee('id="toparty"', false);
        $this->get('/edittransactionc?id='.$id)->assertOk()->assertSee('id="toparty"', false);
        $this->get('/viewtransactionc?id='.$id)->assertOk()->assertSee('P2P (Party to Party)');
        $this->get('/viewtransactionsc')->assertOk()->assertSee(fetchpartyname($this->from).' → '.fetchpartyname($this->to));
        $this->get('/voucherc?id='.$id)->assertOk()->assertSee('P2P Voucher')->assertSee('P2P-'.$id);
        $this->get('/dailyreport?branch='.self::BRANCH.'&fromdate='.date('d/m/Y').'&todate='.date('d/m/Y'))->assertOk()
            ->assertSee('(P2P to '.fetchpartyname($this->to).')')
            ->assertSee('(P2P from '.fetchpartyname($this->from).')');
    }

    public function test_edit_keeps_the_kind_and_updates_both_sides(): void
    {
        $this->post('/entertransactionc?branch='.self::BRANCH, $this->p2p())->assertRedirect();
        $id = (int) $this->last()->id;
        [$from0, $to0] = $this->balances();

        $this->post('/edittransactionc?id='.$id, [
            'saveedittransaction' => 1, 'kind' => 'normal', 'type' => 1, 'date' => date('d/m/Y'),
            'party' => $this->from, 'toparty' => $this->to, 'amount' => 300, 'memo' => 'P2P core test', 'transactionrefnumber' => 'P2PC2',
        ])->assertRedirect('/voucherc?id='.$id);

        $row = DB::table('tbl_transaction_currency')->where('id', $id)->first();
        $this->assertSame([2, $this->to, 0], [(int) $row->type, (int) $row->to_party, (int) $row->bank_account]);
        $this->assertEqualsWithDelta(300, (float) $row->to_amount, 1e-9);

        [$from1, $to1] = $this->balances();
        $this->assertEqualsWithDelta($from0 - 50, $from1, 1e-6);
        $this->assertEqualsWithDelta($to0 + 50, $to1, 1e-6);
        $this->assertSame(2, DB::table('tbl_transaction_currency_audit')->where('transaction_currency_id', $id)->count());
    }

    public function test_delete_reverses_both_balances(): void
    {
        [$from0, $to0] = $this->balances();
        $this->post('/entertransactionc?branch='.self::BRANCH, $this->p2p())->assertRedirect();
        $id = (int) $this->last()->id;

        app(LegacyDeleter::class)->deleteTransactionCurrency($id, 1);

        $this->assertNull(DB::table('tbl_transaction_currency')->where('id', $id)->first());
        [$from1, $to1] = $this->balances();
        $this->assertEqualsWithDelta($from0, $from1, 1e-6);
        $this->assertEqualsWithDelta($to0, $to1, 1e-6);
    }

    public function test_the_same_party_on_both_sides_is_refused(): void
    {
        $this->post('/entertransactionc?branch='.self::BRANCH, $this->p2p(['toparty' => $this->from]))->assertRedirect();
        $this->post('/entertransactionc?branch='.self::BRANCH, $this->p2p(['toparty' => '']))->assertRedirect();

        $this->assertNull($this->last());
        $this->assertSame('The From party and the To party must be different.', CurrencyTransactionKind::error($this->from, $this->from));
    }

    public function test_a_normal_transaction_is_unchanged(): void
    {
        $bank = (int) DB::table('tbl_account')->insertGetId([
            'name' => 'P2P test till', 'type' => 1, 'parentcategory' => 1, 'description' => '', 'currency' => 1,
            'branch' => self::BRANCH, 'opening_edit_date' => date('Y-m-d'), 'opening_editor' => 0, 'currency_opening_balance' => 0,
        ]);
        [$from0, $to0] = $this->balances();

        $this->post('/entertransactionc?branch='.self::BRANCH, [
            'saveentertransaction' => 1, 'type' => 2, 'method' => 1, 'date' => date('d/m/Y'),
            'party' => $this->from, 'currency' => 1, 'exchangerate' => 1, 'bank_account' => $bank, 'amount' => 250, 'memo' => 'P2P core test',
            'entertransactioncbranch' => self::BRANCH, 'transactionrefnumber' => '', 'chequenumber' => '', 'chequedate' => '',
        ])->assertRedirect();
        $row = $this->last();

        $this->assertSame([2, 0, $bank], [(int) $row->type, (int) $row->to_party, (int) $row->bank_account]);
        $this->assertNull($row->to_amount);
        [$from1, $to1] = $this->balances();
        $this->assertEqualsWithDelta($from0 - 250, $from1, 1e-6);
        $this->assertEqualsWithDelta($to0, $to1, 1e-6);
        $this->assertEqualsWithDelta(250, (float) fetchaccountbal($bank)[1], 1e-6);
    }
}

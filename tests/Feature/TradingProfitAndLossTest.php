<?php

namespace Tests\Feature;

use App\Filament\Pages\Reports\TradingProfitAndLoss;
use App\Models\User;
use App\Services\TradingProfitService;
use Illuminate\Support\Facades\DB;
use Livewire\Livewire;
use Tests\TestCase;

/**
 * The "Profit & Lose Calculation Guidance" sheet, figure by figure.
 *
 * ej:seed-pnl-guidance writes the sheet into a branch as real documents; the report must then
 * reproduce every number of the guidance, including the two rules that make it work: an Unfix
 * document contributes only its making (never the gold it is priced at) and its pure weight
 * stays out of "Total Pure Fix".
 *
 * Runs against the development MySQL database inside a transaction that is always rolled back:
 *
 *   APP_ENV=testing vendor/bin/phpunit --no-configuration tests/Feature/TradingProfitAndLossTest.php
 */
class TradingProfitAndLossTest extends TestCase
{
    /** A branch of its own, so the figures cannot be disturbed by other data. */
    private const BRANCH = 3;

    private const DATE = '2026-10-18';

    protected function setUp(): void
    {
        parent::setUp();

        DB::beginTransaction();

        $this->artisan('ej:seed-pnl-guidance', [
            '--branch' => self::BRANCH,
            '--date' => self::DATE,
            '--fresh' => true,
        ])->assertSuccessful();
    }

    protected function tearDown(): void
    {
        DB::rollBack();

        parent::tearDown();
    }

    public function test_the_report_reproduces_the_guidance_sheet(): void
    {
        $pnl = app(TradingProfitService::class)->summary(self::DATE, self::DATE, self::BRANCH);

        // ---- sell side: 300 g fixed out, 135,000 gold + 20,000 making = 155,000 ----
        $this->assertSame(
            [
                ['Sales', 'Fix', 100.0, true, 45000.0, 5000.0, 50000.0],
                ['Sales', 'Unfix', 125.0, false, 0.0, 6000.0, 6000.0],
                ['Purchase Return', 'Fix', 50.0, true, 22500.0, 1000.0, 23500.0],
                ['Purchase Return', 'Unfix', 125.0, false, 0.0, 8000.0, 8000.0],
                ['Metal Fixing', 'Sell Position', 150.0, true, 67500.0, 0.0, 67500.0],
            ],
            $this->shape($pnl['sell']['rows'])
        );

        $this->assertEqualsWithDelta(300.0, $pnl['sell']['totals']['pure'], 1e-9);
        $this->assertEqualsWithDelta(135000.0, $pnl['sell']['totals']['gold'], 1e-9);
        $this->assertEqualsWithDelta(20000.0, $pnl['sell']['totals']['making'], 1e-9);
        $this->assertEqualsWithDelta(155000.0, $pnl['sell']['totals']['total'], 1e-9);

        // ---- buy side: 300 g fixed in, 120,000 gold + 11,000 making = 131,000 ----
        $this->assertSame(
            [
                ['Purchase', 'Fix', 100.0, true, 40000.0, 2500.0, 42500.0],
                ['Purchase', 'Unfix', 125.0, false, 0.0, 3000.0, 3000.0],
                ['Sales Return', 'Fix', 50.0, true, 20000.0, 500.0, 20500.0],
                ['Sales Return', 'Unfix', 125.0, false, 0.0, 5000.0, 5000.0],
                ['Metal Fixing', 'Buy Position', 150.0, true, 60000.0, 0.0, 60000.0],
            ],
            $this->shape($pnl['buy']['rows'])
        );

        $this->assertEqualsWithDelta(300.0, $pnl['buy']['totals']['pure'], 1e-9);
        $this->assertEqualsWithDelta(131000.0, $pnl['buy']['totals']['total'], 1e-9);

        // ---- result ----
        $this->assertEqualsWithDelta(15000.0, $pnl['metal_margin'], 1e-9);
        $this->assertEqualsWithDelta(9000.0, $pnl['making_margin'], 1e-9);
        $this->assertEqualsWithDelta(24000.0, $pnl['gross_profit'], 1e-9);
        $this->assertEqualsWithDelta(4000.0, $pnl['expenses'], 1e-9);
        $this->assertEqualsWithDelta(20000.0, $pnl['net_profit'], 1e-9);

        $this->assertTrue($pnl['position']['balanced']);
    }

    /**
     * The unfixed documents are priced in the database (125 g of gold each), so a report that
     * simply read `subtotal` would show that gold. It must not: an unfixed document earns its
     * making only.
     */
    public function test_unfixed_documents_contribute_only_their_making(): void
    {
        $priced = (float) DB::table('tbl_invoice')
            ->where('branch', self::BRANCH)
            ->where('invoicetype', 1)
            ->sum(DB::raw('subtotal - subtotalmaking'));

        $this->assertEqualsWithDelta(56250.0, $priced, 1e-9, 'the unfixed sale must carry a gold value in the database');

        $rows = app(TradingProfitService::class)->summary(self::DATE, self::DATE, self::BRANCH)['sell']['rows'];

        $this->assertSame(0.0, $rows[1]['gold']);
        $this->assertFalse($rows[1]['pure_counted']);
    }

    public function test_both_pages_render_the_net_profit(): void
    {
        $admin = User::where('role', 1)->firstOrFail();

        $this->actingAs($admin)
            ->get('/tradingprofitandloss?fromdate=18/10/2026&todate=18/10/2026&branch='.self::BRANCH)
            ->assertOk()
            ->assertSee('Net Profit')
            ->assertSee('20,000.00');

        Livewire::actingAs($admin)
            ->test(TradingProfitAndLoss::class, ['filters' => ['fromdate' => self::DATE, 'todate' => self::DATE, 'branch' => self::BRANCH]])
            ->assertOk()
            ->assertSee('155,000.00')
            ->assertSee('131,000.00')
            ->assertSee('20,000.00');
    }

    /**
     * A document's metalozrate has to agree with the way every page values a line:
     *
     *     metalvalue = pweight / grams_per_ounce_rate * metalozrate
     *
     * cfg('grams_per_ounce_rate') is NOT 31.1035 — SiteConfig multiplies the stored value by
     * 0.27218291 (= 1 / $usd_aed_rate), so the USD -> AED conversion already sits in that divisor
     * and nothing may apply it a second time. The seeded documents are therefore written with
     * `metalozrate = rate per pure gram * cfg('grams_per_ounce_rate')`, and this pins that down:
     * get it wrong and the forms restate the making of every seeded document when it is reopened.
     */
    public function test_the_seeded_rates_value_the_gold_the_way_the_pages_do(): void
    {
        $gpo = (float) cfg('grams_per_ounce_rate');

        $this->assertEqualsWithDelta(
            31.1035 / (float) cfg('usd_aed_rate'),
            $gpo,
            0.0001,
            'the divisor every page uses already carries the $/AED conversion'
        );

        foreach ([['tbl_invoice', 450.0], ['tbl_bill', 400.0]] as [$table, $perPureGram]) {
            $row = DB::table($table)->where('branch', self::BRANCH)->first();

            // what the page works out for one pure gram from the stored rate
            $this->assertEqualsWithDelta(
                $perPureGram,
                (1 / $gpo) * (float) $row->metalozrate,
                0.0001,
                $table.' prices a pure gram at '.$perPureGram
            );

            // ... and it agrees with the gram rate stored next to it
            $this->assertEqualsWithDelta($perPureGram, (float) $row->metalgrate, 0.0001);
        }

        // the metal value of the seeded fix invoice is the 45,000 the guidance sheet shows
        $invoice = DB::table('tbl_invoice')->where('branch', self::BRANCH)->where('invoicetype', 2)->first();
        $this->assertEqualsWithDelta(
            45000.0,
            ((float) $invoice->totalpweight / $gpo) * (float) $invoice->metalozrate,
            0.01
        );
        $this->assertEqualsWithDelta(5000.0, (float) $invoice->subtotalmaking, 0.01);
    }

    /**
     * tbl_expense names its two account columns the opposite way round to what they hold.
     *
     * enterexpense.php fills `expense_account` from fetchselectaccount($branch, 1) — the BANK the
     * cheque is drawn on, which fetchaccountbals() subtracts the total from — and `bank_account`
     * from fetchselectaccount($branch, 2), the expense account being charged, which it adds to.
     * Reading `expense_account` for the cost of the period therefore always returns 0.
     */
    public function test_expenses_are_read_from_the_account_the_cheque_charges(): void
    {
        $line = DB::table('tbl_expense as e')
            ->join('tbl_expense_main as m', 'm.id', '=', 'e.expense_id')
            ->where('m.branch', self::BRANCH)
            ->select('e.expense_account', 'e.bank_account', 'e.subtotal')
            ->firstOrFail();

        $types = DB::table('tbl_account')->whereIn('id', [$line->expense_account, $line->bank_account])->pluck('type', 'id');

        $this->assertSame(1, (int) $types[$line->expense_account], 'expense_account holds the bank');
        $this->assertSame(2, (int) $types[$line->bank_account], 'bank_account holds the expense account');

        $this->assertEqualsWithDelta(
            4000.0,
            app(TradingProfitService::class)->summary(self::DATE, self::DATE, self::BRANCH)['expenses'],
            0.01
        );
    }

    /** A cheque counts for the branch of its document, not the branch its account was set up in. */
    public function test_expenses_follow_the_branch_of_the_cheque(): void
    {
        $service = app(TradingProfitService::class);

        $this->assertEqualsWithDelta(4000.0, $service->summary(self::DATE, self::DATE, self::BRANCH)['expenses'], 0.01);
        $this->assertEqualsWithDelta(4000.0, $service->summary(self::DATE, self::DATE, null)['expenses'], 0.01);

        // another branch's report must not pick it up
        $other = DB::table('tbl_branch')->where('id', '<>', self::BRANCH)->value('id');
        $this->assertEqualsWithDelta(0.0, $service->summary(self::DATE, self::DATE, $other)['expenses'], 0.01);
    }

    /** @return list<array{0:string,1:string,2:float,3:bool,4:float,5:float,6:float}> */
    private function shape(array $rows): array
    {
        return array_map(fn (array $r) => [
            $r['label'], $r['type'], round($r['pure'], 6), $r['pure_counted'],
            round($r['gold'], 6), round($r['making'], 6), round($r['total'], 6),
        ], $rows);
    }
}

<?php

namespace Tests\Feature;

use App\Filament\Pages\Reports\TrialBalance;
use App\Filament\Resources\FixMetals\Pages\CreateFixMetal;
use App\Filament\Resources\Parties\Pages\EditParty;
use App\Filament\Resources\Positions\Pages\ListPositions;
use App\Models\MetalRevaluation;
use App\Models\User;
use App\Services\MetalLedgerService;
use App\Support\BalanceCache;
use App\Support\Metal;
use Filament\Facades\Filament;
use Illuminate\Support\Facades\DB;
use Livewire\Livewire;
use Tests\Concerns\InsertsLegacyRows;
use Tests\TestCase;

/**
 * The metal sheets of the Trial Balance (App\Services\MetalLedgerService) on a branch of their own,
 * with three metal types (App\Support\Metal) — Gold, "ML Silver Bars", and "ML Platinum" standing
 * for a metal an administrator adds later — plus an item category also called "ML Silver Bars" on a
 * gold item, which must stay gold (a category is no metal): party openings of two metals, an Unfix
 * bill holding a gold and a silver line, a Fix bill (paid in money: Physical only), Unfix sales /
 * returns, metal paid / received, a P2P, stand-alone fixings of each metal, a fixing raised from the
 * mixed bill, positions, an exchange, a posted and a draft revaluation, a transfer to another
 * branch, a platinum purchase and fixing, and a stock Metal Opening (never on a sheet).
 *
 * Every gram of both pairs (Physical and Party) is worked out by hand; on top of that the Party
 * pairs of every metal together must be exactly what the party balances say (−Σ fetchpartbal()[1]),
 * so those pairs are the party metal account split by metal.
 *
 * Runs against the development MySQL database inside a transaction that is always rolled back:
 *
 *   APP_ENV=testing vendor/bin/phpunit --no-configuration tests/Feature/MetalLedgerTest.php
 */
class MetalLedgerTest extends TestCase
{
    use InsertsLegacyRows;

    private const OZ = 31.1035;

    private int $branch;

    /** The metals of this test: metal types (App\Support\Metal), Gold being Metal::GOLD. */
    private int $silver;

    /** Added the way an administrator adds a metal later: a metal type and its items, nothing else. */
    private int $platinum;

    /** @var array<string, int> item ids: gold, silver, platinum, gold_category */
    private array $item = [];

    /** @var array<string, int> party ids: supplier, customer, dealer */
    private array $party = [];

    private int $mixedBill;

    protected function setUp(): void
    {
        parent::setUp();

        DB::beginTransaction();
        BalanceCache::flush();

        $this->branch = $this->row('tbl_branch', ['name' => 'ML Test Branch']);

        $this->silver = $this->row('tbl_metal_type', ['name' => 'ML Silver Bars']);
        $this->platinum = $this->row('tbl_metal_type', ['name' => 'ML Platinum']);
        // the branch trades all three
        foreach ([Metal::GOLD, $this->silver, $this->platinum] as $metal) {
            DB::table('tbl_branch_metal_type')->insert(['branch_id' => $this->branch, 'metal_type_id' => $metal]);
        }
        // an item category named like a metal says nothing about the metal
        $category = $this->row('tbl_item_category', ['name' => 'ML Silver Bars']);
        Metal::flush();

        $bar = ['karat' => '24-9999', 'standard_purity' => 1, 'actual_purity' => 1, 'barcodeable' => 2];
        $this->item = [
            'gold' => $this->row('tbl_item', $bar + ['item_code' => 'ML-GOLD-BAR', 'description' => 'ML gold bar', 'metal_type_id' => Metal::GOLD]),
            // the same karat as the gold bar: only the metal type tells the metal
            'silver' => $this->row('tbl_item', $bar + ['item_code' => 'ML-SILVER-BAR', 'description' => 'ML bar', 'metal_type_id' => $this->silver]),
            'platinum' => $this->row('tbl_item', $bar + ['item_code' => 'ML-PT-BAR', 'description' => 'ML platinum bar', 'metal_type_id' => $this->platinum]),
            'gold_category' => $this->row('tbl_item', $bar + ['item_code' => 'ML-GOLD-RING', 'description' => 'ML ring', 'metal_type_id' => Metal::GOLD, 'category_id' => $category]),
        ];

        $this->party = [
            // 47 g of gold held for the supplier (credit), 10 g of silver owed by the customer (debit)
            'supplier' => $this->newParty('ML Supplier', 2, 47, 0, Metal::GOLD),
            'customer' => $this->newParty('ML Customer', 1, 10, 1, $this->silver),
            'dealer' => $this->newParty('ML Dealer', 2),
        ];

        $this->documents();
    }

    protected function tearDown(): void
    {
        DB::rollBack();
        BalanceCache::flush();
        Metal::flush();

        parent::tearDown();
    }

    // ------------------------------------------------------------------ tests

    public function test_the_gold_sheet_lists_every_record_that_moved_gold(): void
    {
        $gold = $this->build(Metal::GOLD);

        // type, party, physical (into + / out of − the company), party account (In + / Out −)
        $this->assertEqualsWithDelta([
            ['Party Opening', 'ML Supplier', 0.0, 47.0],
            ['Purchase (Unfix)', 'ML Supplier', 125.0, 125.0],
            // paid in money: the metal came in, the supplier is owed none of it
            ['Purchase (Fix)', 'ML Supplier', 100.0, 0.0],
            ['Sales (Unfix)', 'ML Customer', -25.0, -25.0],
            ['Sales Return (Unfix)', 'ML Customer', 5.0, 5.0],
            ['Metal Paid', 'ML Supplier', -20.0, -20.0],
            ['Metal Received', 'ML Customer', 3.0, 3.0],
            // a fixing prices metal without moving it
            ['Metal Fixing — Buy', 'ML Supplier', 0.0, -125.0],
            // the fixing raised from the mixed bill: 225 g × 125 / 1,125 of it is gold
            ['Metal Fixing — Buy', 'ML Supplier', 0.0, -25.0],
            ['Position — Buy', 'ML Supplier', 0.0, -self::OZ],
            ['Position Closed', 'ML Supplier', 0.0, self::OZ / 2],
            ['Exchange — In', 'ML Customer', 28.0, 0.0],
            ['Exchange — Out', 'ML Customer', -30.0, 0.0],
            // the posted revaluation only; the draft moved nothing
            ['Revaluation', '', 1.5, 0.0],
            ['Transfer Out', '', -7.0, 0.0],
            // a gold item in the category named "ML Silver Bars" is gold
            ['Sales (Unfix)', 'ML Customer', -6.0, -6.0],
        ], $this->shape($gold), 1e-9);

        $this->assertEqualsWithDelta(125 + 100 + 5 + 3 + 28 + 1.5, $gold['totals']['physical_in'], 1e-9);
        $this->assertEqualsWithDelta(25 + 20 + 30 + 7 + 6, $gold['totals']['physical_out'], 1e-9);
        $this->assertEqualsWithDelta(174.5, $gold['closing']['physical'], 1e-9);
        $this->assertEqualsWithDelta(47 + 125 + 5 + 3 + self::OZ / 2, $gold['totals']['party_in'], 1e-9);
        $this->assertEqualsWithDelta(25 + 20 + 125 + 25 + self::OZ + 6, $gold['totals']['party_out'], 1e-9);
        $this->assertEqualsWithDelta($gold['totals']['party_in'] - $gold['totals']['party_out'], $gold['closing']['party'], 1e-9);

        $transfer = array_values(array_filter($gold['rows'], fn ($r) => $r['type'] === 'Transfer Out'))[0];
        $this->assertSame('to '.fetchbranchname($this->otherBranch()), $transfer['note']);
    }

    public function test_the_silver_sheet_lists_every_record_that_moved_silver(): void
    {
        $silver = $this->build($this->silver);

        $this->assertEqualsWithDelta([
            ['Party Opening', 'ML Customer', 0.0, -10.0],
            ['Purchase (Unfix)', 'ML Supplier', 1000.0, 1000.0],
            ['Purchase Return (Unfix)', 'ML Supplier', -200.0, -200.0],
            // party to party: no metal passes through the company
            ['Metal P2P', 'ML Customer', 0.0, 50.0],
            ['Metal P2P', 'ML Dealer', 0.0, -50.0],
            ['Metal Fixing — Sell', 'ML Customer', 0.0, 10.0],
            ['Metal Fixing — Buy', 'ML Supplier', 0.0, -200.0],
            ['Position — Sell', 'ML Dealer', 0.0, 2 * self::OZ],
        ], $this->shape($silver), 1e-9);

        // the P2P names the other party on each side
        $p2p = array_values(array_filter($silver['rows'], fn ($r) => $r['type'] === 'Metal P2P'));
        $this->assertSame(['to ML Dealer', 'from ML Customer'], array_column($p2p, 'note'));

        $this->assertEqualsWithDelta(800.0, $silver['closing']['physical'], 1e-9);
        $this->assertEqualsWithDelta(662.207, $silver['closing']['party'], 1e-9);
    }

    public function test_a_metal_added_later_is_a_sheet_of_its_own(): void
    {
        // nothing but a metal type: the tab, the sheet and the Metal choice follow
        $this->assertSame(['ML Platinum', $this->platinum], MetalLedgerService::sheets()['metal-'.$this->platinum]);
        $this->assertSame('ML Platinum', Metal::options()[$this->platinum]);

        $platinum = $this->build($this->platinum);

        $this->assertEqualsWithDelta([
            ['Purchase (Unfix)', 'ML Dealer', 40.0, 40.0],
            ['Metal Fixing — Sell', 'ML Customer', 0.0, 15.0],
        ], $this->shape($platinum), 1e-9);
        $this->assertSame('ML Platinum', $platinum['label']);

        // and none of it is on the gold sheet
        $this->assertNotContains('ML Dealer', array_column(array_filter($this->build(Metal::GOLD)['rows'], fn ($r) => $r['type'] === 'Purchase (Unfix)'), 'party_name'));
    }

    public function test_an_item_category_is_no_metal_of_its_own(): void
    {
        $sheets = MetalLedgerService::sheets();

        $this->assertSame(Metal::GOLD, $sheets['gold'][1]);
        // the one tab named "ML Silver Bars" is the metal type's, not the category's
        $named = array_filter($sheets, fn ($sheet) => $sheet[0] === 'ML Silver Bars');
        $this->assertSame([$this->silver], array_values(array_map(fn ($sheet) => $sheet[1], $named)));
    }

    public function test_a_branch_only_shows_the_tabs_of_the_metals_it_trades(): void
    {
        $goldOnly = $this->otherBranch();
        DB::table('tbl_branch_metal_type')->where('branch_id', $goldOnly)->delete();
        DB::table('tbl_branch_metal_type')->insert(['branch_id' => $goldOnly, 'metal_type_id' => Metal::GOLD]);
        Metal::flush();

        $this->assertSame(['currency', 'gold'], array_keys(MetalLedgerService::sheets($goldOnly)));
        $this->assertSame('currency', MetalLedgerService::sheet('metal-'.$this->silver, $goldOnly));
        $this->assertSame('metal-'.$this->silver, MetalLedgerService::sheet('metal-'.$this->silver, $this->branch));
        // every branch: every metal
        $this->assertArrayHasKey('metal-'.$this->platinum, MetalLedgerService::sheets('branch'));
    }

    public function test_an_unknown_metal_reads_as_gold(): void
    {
        $this->fixing('2026-06-01', 1, $this->party['dealer'], 4, 999999);

        $this->assertContains('Metal Fixing — Sell', array_column(
            array_filter($this->build(Metal::GOLD)['rows'], fn ($r) => $r['party_name'] === 'ML Dealer'),
            'type'
        ));
        $this->assertSame(Metal::GOLD, Metal::normalise(999999));
    }

    public function test_every_metal_together_is_the_party_metal_balances(): void
    {
        $parties = 0.0;
        foreach ($this->party as $id) {
            $parties += (float) fetchpartbal($id)[1];
        }

        $sheets = 0.0;
        foreach (array_keys(Metal::options()) as $metal) {
            $sheets += $this->build($metal)['closing']['party'];
        }

        $this->assertEqualsWithDelta(-$parties, $sheets, 1e-9);
    }

    public function test_a_fix_document_moves_the_physical_pair_only_and_the_metal_opening_is_left_out(): void
    {
        $fix = array_values(array_filter($this->build(Metal::GOLD)['rows'], fn ($r) => $r['type'] === 'Purchase (Fix)'));

        $this->assertCount(1, $fix);
        $this->assertEqualsWithDelta(100.0, $fix[0]['physical_in'], 1e-9);
        $this->assertNull($fix[0]['party_in']);
        $this->assertNull($fix[0]['party_out']);

        foreach ([Metal::GOLD, $this->silver] as $metal) {
            $this->assertNotContains(999.0, array_column($this->build($metal)['rows'], 'physical_in'), 'the stock Metal Opening');
        }
    }

    public function test_records_before_the_from_date_are_brought_forward(): void
    {
        $gold = $this->build(Metal::GOLD, '2026-03-01');

        // physical: bill 125 + Fix bill 100 − sale 25 + return 5 − paid 20 + received 3
        // party: the same less the Fix bill; the undated opening stays a row of its own
        $this->assertEqualsWithDelta(['physical' => 188.0, 'party' => 88.0], $gold['brought_forward'], 1e-9);
        $this->assertSame('Party Opening', $gold['rows'][0]['type']);
        $this->assertSame('Metal Fixing — Buy', $gold['rows'][1]['type']);
        $this->assertEqualsWithDelta(47.0, $gold['rows'][0]['party_balance'], 1e-9);
        $this->assertEqualsWithDelta(['physical' => 188.0, 'party' => 47.0 + 88], $gold['brought_forward_balance'], 1e-9);
        $this->assertEqualsWithDelta(188.0, $gold['rows'][1]['physical_balance'], 1e-9);
        $this->assertEqualsWithDelta(47.0 + 88 - 125, $gold['rows'][1]['party_balance'], 1e-9);
        $this->assertEqualsWithDelta($this->build(Metal::GOLD)['closing'], $gold['closing'], 1e-9);
    }

    public function test_a_transfer_is_in_for_the_branch_it_reaches_and_cancels_across_all_branches(): void
    {
        $other = app(MetalLedgerService::class)->build(Metal::GOLD, null, '2026-12-31', $this->otherBranch());
        $in = array_values(array_filter($other['rows'], fn ($r) => $r['type'] === 'Transfer In' && $r['date'] === '2026-04-03'));
        $this->assertNotEmpty($in);
        $this->assertGreaterThanOrEqual(7.0, $in[0]['physical_in']);

        $all = app(MetalLedgerService::class)->build(Metal::GOLD, null, '2026-12-31');
        $this->assertNotContains('Transfer Out', array_column($all['rows'], 'type'));
        $this->assertNotContains('Transfer In', array_column($all['rows'], 'type'));
    }

    public function test_another_branch_never_sees_this_one(): void
    {
        $other = $this->otherBranch();

        foreach ([Metal::GOLD, $this->silver] as $metal) {
            $names = array_column(app(MetalLedgerService::class)->build($metal, null, '2026-12-31', $other)['rows'], 'party_name');
            $this->assertNotContains('ML Supplier', $names);
            $this->assertNotContains('ML Customer', $names);
        }
    }

    public function test_the_classic_page_shows_the_metal_sheets(): void
    {
        $admin = User::where('role', 1)->firstOrFail();

        $this->actingAs($admin)
            ->get('/trialbalance?dates=custom&fromdate=01/01/2026&todate=31/12/2026&sheet=gold&branch='.$this->branch)
            ->assertOk()
            ->assertSee('Gold Trial Balance')
            ->assertSee('Physical gold')
            ->assertSee('Party gold')
            ->assertSee('Purchase (Unfix)')
            ->assertSee('Purchase (Fix)')
            ->assertSee('Metal Fixing — Buy')
            ->assertSee('ML Supplier')
            ->assertSee('editfixing?id=', false)
            ->assertSee('174.500')
            // a tab per metal type the branch trades, the one added last included
            ->assertSee('sheet=metal-'.$this->silver, false)
            ->assertSee('sheet=metal-'.$this->platinum, false)
            ->assertSee('ML Platinum')
            ->assertDontSee('ML Silver Bars Trial Balance');

        $this->actingAs($admin)
            ->get('/trialbalance?dates=custom&fromdate=01/01/2026&todate=31/12/2026&sheet=metal-'.$this->silver.'&branch='.$this->branch)
            ->assertOk()
            ->assertSee('ML Silver Bars Trial Balance')
            ->assertSee('to ML Dealer')
            ->assertSee('800.000')
            ->assertSee('662.207');

        $this->actingAs($admin)
            ->get('/trialbalance?dates=custom&fromdate=01/01/2026&todate=31/12/2026&sheet=metal-'.$this->platinum.'&branch='.$this->branch)
            ->assertOk()
            ->assertSee('ML Platinum Trial Balance')
            ->assertSee('40.000');
    }

    public function test_the_filament_tabs_switch_sheets(): void
    {
        $admin = User::where('role', 1)->firstOrFail();
        Filament::setCurrentPanel(Filament::getPanel('admin'));

        Livewire::actingAs($admin)
            ->test(TrialBalance::class, ['filters' => ['dates' => 'custom', 'fromdate' => '2026-01-01', 'todate' => '2026-12-31', 'branch' => $this->branch]])
            ->assertSee('Trial Balance')
            ->assertDontSee('Gold Trial Balance')
            ->call('setSheet', 'gold')
            ->assertSet('filters.sheet', 'gold')
            ->assertSee('Gold Trial Balance')
            ->assertSee('Position Closed')
            ->assertSee('ML Platinum')
            ->call('setSheet', 'metal-'.$this->silver)
            ->assertSet('filters.sheet', 'metal-'.$this->silver)
            ->assertSee('ML Silver Bars Trial Balance')
            ->assertSee('Metal P2P')
            ->call('setSheet', 'metal-'.$this->platinum)
            ->assertSee('ML Platinum Trial Balance')
            // a sheet that does not exist is the currency one
            ->call('setSheet', 'metal-999999')
            ->assertSet('filters.sheet', 'currency');
    }

    public function test_the_classic_forms_store_the_metal(): void
    {
        $admin = User::where('role', 1)->firstOrFail();
        $party = $this->party['dealer'];

        $this->actingAs($admin)->post('/fixmetal?branch='.$this->branch, [
            'savefixmetal' => 1, 'typefixmetal' => 1, 'metal' => $this->silver, 'date' => '10/04/2026', 'party' => $party,
            'currency' => 1, 'exchangeratefixmetal' => 1, 'pweight' => 7, 'amount' => 70, 'fixmetalbranch' => $this->branch,
        ])->assertRedirect();
        $fixing = DB::table('tbl_fix_metal')->where('party', $party)->first();
        $this->assertNotNull($fixing, 'the fixing was saved');
        $this->assertSame($this->silver, (int) $fixing->metal_type_id);

        // the edit keeps the metal unless it is changed
        $this->actingAs($admin)->post('/editfixing?id='.$fixing->id, [
            'saveeditfixmetal' => 1, 'typefixmetal' => 1, 'metal' => Metal::GOLD, 'date' => '10/04/2026', 'party' => $party,
            'currency' => 1, 'exchangeratefixmetal' => 1, 'pweight' => 7, 'amount' => 70, 'fixmetalbranch' => $this->branch,
        ])->assertRedirect();
        $this->assertSame(Metal::GOLD, (int) DB::table('tbl_fix_metal')->where('id', $fixing->id)->value('metal_type_id'));

        // a fixing raised from a document is not edited on its own (DocumentFixingLockTest): its metal stays
        DB::table('tbl_fix_metal')->where('id', $fixing->id)->update(['bill_id' => $this->mixedBill, 'metal_type_id' => $this->silver]);
        $this->actingAs($admin)->post('/editfixing?id='.$fixing->id, [
            'saveeditfixmetal' => 1, 'typefixmetal' => 1, 'date' => '10/04/2026', 'party' => $party,
            'currency' => 1, 'exchangeratefixmetal' => 1, 'pweight' => 7, 'amount' => 70, 'fixmetalbranch' => $this->branch,
        ])->assertForbidden();
        $this->assertSame($this->silver, (int) DB::table('tbl_fix_metal')->where('id', $fixing->id)->value('metal_type_id'));

        // trading positions are Gold only: a silver one is refused, the form (no metal) stores Gold
        $position = ['dateopenposition' => '10/04/2026', 'typeopenposition' => 1, 'partyopenposition' => $party, 'metalozrateopenposition' => 31, 'quantityopenposition' => 3];
        $this->actingAs($admin)->post('/modals/modalopenposition', $position + ['metalopenposition' => $this->silver])->assertRedirect();
        $this->assertFalse(DB::table('tbl_position')->where('party', $party)->where('metalozrate', 31)->exists());
        $this->actingAs($admin)->post('/modals/modalopenposition', $position)->assertRedirect();
        $this->assertSame(Metal::GOLD, (int) DB::table('tbl_position')->where('party', $party)->where('metalozrate', 31)->value('metal_type_id'));

        $this->actingAs($admin)->post('/modals/modaleditpartyopening', [
            'editpartyopeningid' => $party, 'metalopeningbalance' => 12, 'metalopeningcreditdebitpartyopening' => 0,
            'metalopeningmetalpartyopening' => $this->silver, 'currencyopeningbalance' => 0, 'currencypartyopening' => 1,
            'currencyopeningcreditdebitpartyopening' => 1,
        ])->assertRedirect();
        $this->assertSame($this->silver, (int) DB::table('tbl_party')->where('id', $party)->value('metal_opening_metal_type_id'));
        $this->assertEqualsWithDelta(12.0, (float) DB::table('tbl_party')->where('id', $party)->value('metal_opening_balance'), 1e-9);
    }

    public function test_the_filament_forms_store_the_metal(): void
    {
        $admin = User::where('role', 1)->firstOrFail();
        Filament::setCurrentPanel(Filament::getPanel('admin'));
        $party = $this->party['dealer'];

        Livewire::actingAs($admin)
            ->test(CreateFixMetal::class)
            ->fillForm([
                'branch' => $this->branch, 'type' => 0, 'metal_type_id' => $this->silver, 'metalozrate' => 30, 'date' => '2026-04-10',
                'party' => $party, 'currency' => 1, 'exchangerate' => 1, 'pweight' => 9, 'amount' => 90,
            ])
            ->call('create')
            ->assertHasNoFormErrors();
        $this->assertSame($this->silver, (int) DB::table('tbl_fix_metal')->where('party', $party)->orderByDesc('id')->value('metal_type_id'));

        // trading positions are Gold only: the form has no metal, a position is always Gold
        Livewire::actingAs($admin)
            ->test(ListPositions::class)
            ->callAction('open', [
                'dateopenposition' => '2026-04-10', 'typeopenposition' => 1, 'metalopenposition' => $this->silver,
                'partyopenposition' => $party, 'metalozrateopenposition' => 32, 'quantityopenposition' => 1,
            ])
            ->assertHasNoFormErrors();
        $this->assertSame(Metal::GOLD, (int) DB::table('tbl_position')->where('party', $party)->where('metalozrate', 32)->value('metal_type_id'));

        Livewire::actingAs($admin)
            ->test(EditParty::class, ['record' => $party])
            ->callAction('opening', [
                'currency_opening_balance' => 0, 'currency' => 1, 'currency_opening_creditdebit' => 1,
                'metal_opening_balance' => 5, 'metal_opening_creditdebit' => 1, 'metal_opening_metal_type_id' => $this->silver,
            ])
            ->assertHasNoFormErrors();
        $this->assertSame($this->silver, (int) DB::table('tbl_party')->where('id', $party)->value('metal_opening_metal_type_id'));
    }

    // ------------------------------------------------------------------ data

    private function documents(): void
    {
        ['supplier' => $supplier, 'customer' => $customer, 'dealer' => $dealer] = $this->party;

        // Unfix bill: a 125 g gold line and a 1,000 g silver line
        $this->mixedBill = $this->document('tbl_bill', 'tbl_bill_details', 'bill_id', 'billtype', '2026-02-01', $supplier, 1, ['gold' => 125, 'silver' => 1000]);
        // Fix bill: settled in money, on no metal sheet
        $this->document('tbl_bill', 'tbl_bill_details', 'bill_id', 'billtype', '2026-02-02', $supplier, 2, ['gold' => 100]);
        $this->document('tbl_invoice', 'tbl_invoice_details', 'invoice_id', 'invoicetype', '2026-02-03', $customer, 1, ['gold' => 25]);
        $this->document('tbl_sales_return', 'tbl_sales_return_details', 'salesreturn_id', 'salesreturntype', '2026-02-04', $customer, 1, ['gold' => 5]);
        $this->document('tbl_purchase_return', 'tbl_purchase_return_details', 'purchasereturn_id', 'purchasereturntype', '2026-02-05', $supplier, 1, ['silver' => 200]);

        $this->metalTransaction('2026-02-06', 1, $supplier, 0, ['gold' => [20]]);
        // two lines of one voucher: one record
        $this->metalTransaction('2026-02-07', 2, $customer, 0, ['gold' => [2, 1]]);
        // P2P, type 2: the metal goes from the customer to the dealer
        $this->metalTransaction('2026-02-08', 2, $customer, $dealer, ['silver' => [50]]);

        $this->fixing('2026-03-01', 0, $supplier, 125, Metal::GOLD);
        $this->fixing('2026-03-02', 1, $customer, 10, $this->silver);
        // raised from the mixed bill and stored as Gold: split like the bill anyway
        $this->fixing('2026-03-03', 0, $supplier, 225, Metal::GOLD, $this->mixedBill);

        $buy = $this->row('tbl_position', ['type' => 1, 'party' => $supplier, 'date' => '2026-03-04', 'quantity' => 1, 'metalozrate' => 2000, 'metal_type_id' => Metal::GOLD]);
        $this->row('tbl_closed_position', ['positionid' => $buy, 'date' => '2026-03-05', 'metalozrate' => 2010, 'quantity' => 0.5]);
        $this->row('tbl_position', ['type' => 2, 'party' => $dealer, 'date' => '2026-03-06', 'quantity' => 2, 'metalozrate' => 30, 'metal_type_id' => $this->silver]);

        // the stock's Metal Opening: no party, never on the sheet
        $opening = $this->row('tbl_opening', ['date' => '2026-01-01', 'totalpweight' => 999, 'totalgweight' => 999, 'branch' => $this->branch]);
        $this->row('tbl_opening_details', ['opening_id' => $opening, 'item_id' => $this->item['gold'], 'pweight' => 999, 'gweight' => 999, 'branch' => $this->branch]);

        // an exchange with the customer: 30 g out of stock, 28 g back in
        $exchange = $this->row('tbl_exchange_metal', ['date' => '2026-04-01', 'party' => $customer, 'branch' => $this->branch]);
        $this->row('tbl_exchange_metal_details', ['exchange_metal_id' => $exchange, 'item_id' => $this->item['gold'], 'type' => 1, 'pweight' => 30, 'gweight' => 30, 'branch' => $this->branch]);
        $this->row('tbl_exchange_metal_details', ['exchange_metal_id' => $exchange, 'item_id' => $this->item['gold'], 'type' => 2, 'pweight' => 28, 'gweight' => 28, 'branch' => $this->branch]);

        // a posted revaluation re-weighs 50 g to 51.5 g; a draft one has moved nothing
        foreach ([MetalRevaluation::STATUS_POSTED => 51.5, MetalRevaluation::STATUS_DRAFT => 60] as $status => $new) {
            $revaluation = $this->row('tbl_metal_revaluation', ['date' => '2026-04-02', 'branch' => $this->branch, 'status' => $status]);
            $this->row('tbl_metal_revaluation_details', ['revaluation_id' => $revaluation, 'item_id' => $this->item['gold'], 'old_pweight' => 50, 'new_pweight' => $new, 'branch' => $this->branch]);
        }

        // 7 g sent to another branch
        $this->row('tbl_transfer_metal', ['date' => '2026-04-03', 'item_id' => $this->item['gold'], 'from_branch' => $this->branch, 'to_branch' => $this->otherBranch(), 'pweight' => 7, 'gweight' => 7]);

        // the metal added later: an Unfix platinum purchase and a stand-alone platinum fixing
        $this->document('tbl_bill', 'tbl_bill_details', 'bill_id', 'billtype', '2026-05-01', $dealer, 1, ['platinum' => 40]);
        $this->fixing('2026-05-03', 1, $customer, 15, $this->platinum);

        // a gold item in the category named "ML Silver Bars"
        $this->document('tbl_invoice', 'tbl_invoice_details', 'invoice_id', 'invoicetype', '2026-05-02', $customer, 1, ['gold_category' => 6]);
    }

    private function otherBranch(): int
    {
        return (int) DB::table('tbl_branch')->where('id', '!=', $this->branch)->orderBy('id')->value('id');
    }

    private function newParty(string $name, int $type, float $metalOpening = 0, int $creditDebit = 0, int $metal = Metal::GOLD): int
    {
        // contact_number is unique per branch
        return $this->row('tbl_party', [
            'party_name' => $name, 'contact_number' => 'ML-'.md5($name), 'type' => $type, 'currency' => 1, 'branch' => $this->branch,
            'metal_opening_balance' => $metalOpening, 'metal_opening_creditdebit' => $creditDebit, 'metal_opening_metal_type_id' => $metal,
        ]);
    }

    /** @param array<string, float> $lines item key => pure grams */
    private function document(string $table, string $details, string $key, string $typeColumn, string $date, int $party, int $type, array $lines): int
    {
        $id = $this->row($table, [$typeColumn => $type, 'date' => $date, 'party' => $party, 'currency' => 1, 'exchangerate' => 1, 'totalpweight' => array_sum($lines), 'branch' => $this->branch]);

        foreach ($lines as $item => $pweight) {
            $this->row($details, [$key => $id, 'item_id' => $this->item[$item], 'pweight' => $pweight, 'gweight' => $pweight, 'branch' => $this->branch]);
        }

        return $id;
    }

    /** @param array<string, array<float>> $lines item key => pure grams of each line */
    private function metalTransaction(string $date, int $type, int $party, int $toParty, array $lines): void
    {
        $main = $this->row('tbl_transaction_metal_main', ['type' => $type, 'date' => $date, 'party' => $party, 'to_party' => $toParty, 'branch' => $this->branch]);

        foreach ($lines as $item => $weights) {
            foreach ($weights as $pweight) {
                $this->row('tbl_transaction_metal', [
                    'transaction_metal_id' => $main, 'type' => $type, 'date' => $date, 'party' => $party, 'to_party' => $toParty,
                    'item_id' => $this->item[$item], 'pweight' => $pweight, 'gweight' => $pweight, 'branch' => $this->branch,
                ]);
            }
        }
    }

    private function fixing(string $date, int $type, int $party, float $pweight, int $metal, int $billId = 0): void
    {
        $this->row('tbl_fix_metal', ['type' => $type, 'date' => $date, 'party' => $party, 'currency' => 1, 'exchangerate' => 1, 'pweight' => $pweight, 'amount' => 0, 'metal_type_id' => $metal, 'bill_id' => $billId, 'branch' => $this->branch]);
    }

    // ------------------------------------------------------------------ helpers

    private function build(int $metal, ?string $from = null): array
    {
        BalanceCache::flush();

        return app(MetalLedgerService::class)->build($metal, $from, '2026-12-31', $this->branch);
    }

    /** @return array<int, array{0: string, 1: string, 2: float, 3: float}> type, party, physical grams, party-account grams (In positive) */
    private function shape(array $ledger): array
    {
        return array_map(fn (array $r) => [$r['type'], $r['party_name'], (float) $r['physical'], (float) $r['party_amount']], $ledger['rows']);
    }
}

<?php

namespace Tests\Feature;

use App\Filament\Pages\Reports\TrialBalance;
use App\Models\MetalRevaluation;
use App\Models\User;
use App\Services\MetalLedgerService;
use App\Support\BalanceCache;
use Filament\Facades\Filament;
use Illuminate\Support\Facades\DB;
use Livewire\Livewire;
use Tests\Concerns\InsertsLegacyRows;
use Tests\TestCase;

/**
 * The Gold sheet of the Trial Balance (App\Services\MetalLedgerService) on a branch of its own:
 * party openings (a credit and a debit), Unfix bills, a Fix bill (paid in money: Physical only),
 * Unfix sales / returns, metal paid / received, a P2P, fixings (one raised from a bill), positions,
 * an exchange, a posted and a draft revaluation, a transfer to another branch, and a stock Metal
 * Opening (never on the sheet).
 *
 * Every gram of both pairs (Physical and Party) is worked out by hand; on top of that the Party
 * pair must be exactly what the party balances say (−Σ fetchpartbal()[1]).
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

    /** @var array<string, int> item ids: bar, ring */
    private array $item = [];

    /** @var array<string, int> party ids: supplier, customer, dealer */
    private array $party = [];

    private int $bill;

    protected function setUp(): void
    {
        parent::setUp();

        DB::beginTransaction();
        BalanceCache::flush();

        $this->branch = $this->row('tbl_branch', ['name' => 'ML Test Branch']);

        $this->item = [
            'bar' => $this->row('tbl_item', ['karat' => '24-9999', 'item_code' => 'ML-BAR', 'description' => 'ML bar', 'standard_purity' => 1, 'actual_purity' => 1, 'barcodeable' => 2]),
            'ring' => $this->row('tbl_item', ['karat' => '18', 'item_code' => 'ML-RING', 'description' => 'ML ring', 'standard_purity' => 0.75, 'actual_purity' => 0.75, 'barcodeable' => 2]),
        ];

        $this->party = [
            // 47 g held for the supplier (credit), 10 g owed by the customer (debit)
            'supplier' => $this->newParty('ML Supplier', 2, 47, 0),
            'customer' => $this->newParty('ML Customer', 1, 10, 1),
            'dealer' => $this->newParty('ML Dealer', 2),
        ];

        $this->documents();
    }

    protected function tearDown(): void
    {
        DB::rollBack();
        BalanceCache::flush();

        parent::tearDown();
    }

    // ------------------------------------------------------------------ tests

    public function test_the_gold_sheet_lists_every_record_that_moved_gold(): void
    {
        $gold = $this->build();

        // type, party, physical (into + / out of − the company), party account (In + / Out −)
        $this->assertEqualsWithDelta([
            ['Party Opening', 'ML Supplier', 0.0, 47.0],
            ['Party Opening', 'ML Customer', 0.0, -10.0],
            // two lines, one record: the header weight
            ['Purchase (Unfix)', 'ML Supplier', 1125.0, 1125.0],
            // paid in money: the gold came in, the supplier is owed none of it
            ['Purchase (Fix)', 'ML Supplier', 100.0, 0.0],
            ['Sales (Unfix)', 'ML Customer', -25.0, -25.0],
            ['Sales Return (Unfix)', 'ML Customer', 5.0, 5.0],
            ['Purchase Return (Unfix)', 'ML Supplier', -200.0, -200.0],
            ['Metal Paid', 'ML Supplier', -20.0, -20.0],
            ['Metal Received', 'ML Customer', 3.0, 3.0],
            // party to party: no gold passes through the company
            ['Metal P2P', 'ML Customer', 0.0, 50.0],
            ['Metal P2P', 'ML Dealer', 0.0, -50.0],
            // a fixing prices gold without moving it
            ['Metal Fixing — Buy', 'ML Supplier', 0.0, -125.0],
            ['Metal Fixing — Sell', 'ML Customer', 0.0, 10.0],
            // the fixing raised from the bill
            ['Metal Fixing — Buy', 'ML Supplier', 0.0, -225.0],
            ['Position — Buy', 'ML Supplier', 0.0, -self::OZ],
            ['Position Closed', 'ML Supplier', 0.0, self::OZ / 2],
            ['Position — Sell', 'ML Dealer', 0.0, 2 * self::OZ],
            ['Exchange — In', 'ML Customer', 28.0, 0.0],
            ['Exchange — Out', 'ML Customer', -30.0, 0.0],
            // the posted revaluation only; the draft moved nothing
            ['Revaluation', '', 1.5, 0.0],
            ['Transfer Out', '', -7.0, 0.0],
            ['Purchase (Unfix)', 'ML Dealer', 40.0, 40.0],
            ['Sales (Unfix)', 'ML Customer', -6.0, -6.0],
            ['Metal Fixing — Sell', 'ML Customer', 0.0, 15.0],
        ], $this->shape($gold), 1e-9);

        $this->assertEqualsWithDelta(1125 + 100 + 5 + 3 + 28 + 1.5 + 40, $gold['totals']['physical_in'], 1e-9);
        $this->assertEqualsWithDelta(25 + 200 + 20 + 30 + 7 + 6, $gold['totals']['physical_out'], 1e-9);
        $this->assertEqualsWithDelta(1014.5, $gold['closing']['physical'], 1e-9);
        $this->assertEqualsWithDelta(47 + 1125 + 5 + 3 + 50 + 10 + self::OZ / 2 + 2 * self::OZ + 40 + 15, $gold['totals']['party_in'], 1e-9);
        $this->assertEqualsWithDelta(10 + 25 + 200 + 20 + 50 + 125 + 225 + self::OZ + 6, $gold['totals']['party_out'], 1e-9);
        $this->assertEqualsWithDelta(634 + 1.5 * self::OZ, $gold['closing']['party'], 1e-9);

        // the P2P names the other party on each side, a transfer the other branch
        $p2p = array_values(array_filter($gold['rows'], fn ($r) => $r['type'] === 'Metal P2P'));
        $this->assertSame(['to ML Dealer', 'from ML Customer'], array_column($p2p, 'note'));
        $transfer = array_values(array_filter($gold['rows'], fn ($r) => $r['type'] === 'Transfer Out'))[0];
        $this->assertSame('to '.fetchbranchname($this->otherBranch()), $transfer['note']);
    }

    public function test_the_party_pair_is_the_party_metal_balances(): void
    {
        $parties = 0.0;
        foreach ($this->party as $id) {
            $parties += (float) fetchpartbal($id)[1];
        }

        $this->assertEqualsWithDelta(-$parties, $this->build()['closing']['party'], 1e-9);
    }

    public function test_a_fix_document_moves_the_physical_pair_only_and_the_metal_opening_is_left_out(): void
    {
        $fix = array_values(array_filter($this->build()['rows'], fn ($r) => $r['type'] === 'Purchase (Fix)'));

        $this->assertCount(1, $fix);
        $this->assertEqualsWithDelta(100.0, $fix[0]['physical_in'], 1e-9);
        $this->assertNull($fix[0]['party_in']);
        $this->assertNull($fix[0]['party_out']);

        $this->assertNotContains(999.0, array_column($this->build()['rows'], 'physical_in'), 'the stock Metal Opening');
    }

    public function test_records_before_the_from_date_are_brought_forward(): void
    {
        $gold = $this->build('2026-03-01');

        // physical: bill 1,125 + Fix bill 100 − sale 25 + return 5 − purchase return 200 − paid 20 + received 3
        // party: the same less the Fix bill (the P2P nets out); the undated openings stay rows of their own
        $this->assertEqualsWithDelta(['physical' => 988.0, 'party' => 888.0], $gold['brought_forward'], 1e-9);
        $this->assertSame(['Party Opening', 'Party Opening', 'Metal Fixing — Buy'], array_column(array_slice($gold['rows'], 0, 3), 'type'));
        $this->assertEqualsWithDelta(47.0 - 10, $gold['rows'][1]['party_balance'], 1e-9);
        $this->assertEqualsWithDelta(['physical' => 988.0, 'party' => 37.0 + 888], $gold['brought_forward_balance'], 1e-9);
        $this->assertEqualsWithDelta(988.0, $gold['rows'][2]['physical_balance'], 1e-9);
        $this->assertEqualsWithDelta(37.0 + 888 - 125, $gold['rows'][2]['party_balance'], 1e-9);
        $this->assertEqualsWithDelta($this->build()['closing'], $gold['closing'], 1e-9);
    }

    public function test_a_transfer_is_in_for_the_branch_it_reaches_and_cancels_across_all_branches(): void
    {
        $other = app(MetalLedgerService::class)->build(null, '2026-12-31', $this->otherBranch());
        $in = array_values(array_filter($other['rows'], fn ($r) => $r['type'] === 'Transfer In' && $r['date'] === '2026-04-03'));
        $this->assertNotEmpty($in);
        $this->assertGreaterThanOrEqual(7.0, $in[0]['physical_in']);

        $all = app(MetalLedgerService::class)->build(null, '2026-12-31');
        $this->assertNotContains('Transfer Out', array_column($all['rows'], 'type'));
        $this->assertNotContains('Transfer In', array_column($all['rows'], 'type'));
    }

    public function test_another_branch_never_sees_this_one(): void
    {
        $names = array_column(app(MetalLedgerService::class)->build(null, '2026-12-31', $this->otherBranch())['rows'], 'party_name');

        $this->assertNotContains('ML Supplier', $names);
        $this->assertNotContains('ML Customer', $names);
    }

    public function test_the_tabs_are_currency_and_gold(): void
    {
        $this->assertSame(['currency', 'gold'], array_keys(MetalLedgerService::sheets()));
        $this->assertSame('gold', MetalLedgerService::sheet('gold'));
        $this->assertSame('currency', MetalLedgerService::sheet('silver'));
        $this->assertSame('currency', MetalLedgerService::sheet(null));
    }

    public function test_the_classic_page_shows_the_gold_sheet(): void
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
            ->assertSee('to ML Dealer')
            ->assertSee('editfixing?id=', false)
            ->assertSee('1,014.500')
            ->assertSee('sheet=currency', false);

        // the currency sheet is still the default
        $this->actingAs($admin)
            ->get('/trialbalance?dates=custom&fromdate=01/01/2026&todate=31/12/2026&branch='.$this->branch)
            ->assertOk()
            ->assertSee('sheet=gold', false)
            ->assertDontSee('Gold Trial Balance');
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
            ->assertSee('Metal P2P')
            // a sheet that does not exist is the currency one
            ->call('setSheet', 'silver')
            ->assertSet('filters.sheet', 'currency');
    }

    // ------------------------------------------------------------------ data

    private function documents(): void
    {
        ['supplier' => $supplier, 'customer' => $customer, 'dealer' => $dealer] = $this->party;

        // Unfix bill of two lines
        $this->bill = $this->document('tbl_bill', 'tbl_bill_details', 'bill_id', 'billtype', '2026-02-01', $supplier, 1, ['bar' => 125, 'ring' => 1000]);
        // Fix bill: settled in money, Physical only
        $this->document('tbl_bill', 'tbl_bill_details', 'bill_id', 'billtype', '2026-02-02', $supplier, 2, ['bar' => 100]);
        $this->document('tbl_invoice', 'tbl_invoice_details', 'invoice_id', 'invoicetype', '2026-02-03', $customer, 1, ['bar' => 25]);
        $this->document('tbl_sales_return', 'tbl_sales_return_details', 'salesreturn_id', 'salesreturntype', '2026-02-04', $customer, 1, ['bar' => 5]);
        $this->document('tbl_purchase_return', 'tbl_purchase_return_details', 'purchasereturn_id', 'purchasereturntype', '2026-02-05', $supplier, 1, ['ring' => 200]);

        $this->metalTransaction('2026-02-06', 1, $supplier, 0, [20]);
        // two lines of one voucher: one record
        $this->metalTransaction('2026-02-07', 2, $customer, 0, [2, 1]);
        // P2P, type 2: the gold goes from the customer to the dealer
        $this->metalTransaction('2026-02-08', 2, $customer, $dealer, [50]);

        $this->fixing('2026-03-01', 0, $supplier, 125);
        $this->fixing('2026-03-02', 1, $customer, 10);
        $this->fixing('2026-03-03', 0, $supplier, 225, $this->bill);

        $buy = $this->row('tbl_position', ['type' => 1, 'party' => $supplier, 'date' => '2026-03-04', 'quantity' => 1, 'metalozrate' => 2000]);
        $this->row('tbl_closed_position', ['positionid' => $buy, 'date' => '2026-03-05', 'metalozrate' => 2010, 'quantity' => 0.5]);
        $this->row('tbl_position', ['type' => 2, 'party' => $dealer, 'date' => '2026-03-06', 'quantity' => 2, 'metalozrate' => 30]);

        // the stock's Metal Opening: no party, never on the sheet
        $opening = $this->row('tbl_opening', ['date' => '2026-01-01', 'totalpweight' => 999, 'totalgweight' => 999, 'branch' => $this->branch]);
        $this->row('tbl_opening_details', ['opening_id' => $opening, 'item_id' => $this->item['bar'], 'pweight' => 999, 'gweight' => 999, 'branch' => $this->branch]);

        // an exchange with the customer: 30 g out of stock, 28 g back in
        $exchange = $this->row('tbl_exchange_metal', ['date' => '2026-04-01', 'party' => $customer, 'branch' => $this->branch]);
        $this->row('tbl_exchange_metal_details', ['exchange_metal_id' => $exchange, 'item_id' => $this->item['bar'], 'type' => 1, 'pweight' => 30, 'gweight' => 30, 'branch' => $this->branch]);
        $this->row('tbl_exchange_metal_details', ['exchange_metal_id' => $exchange, 'item_id' => $this->item['bar'], 'type' => 2, 'pweight' => 28, 'gweight' => 28, 'branch' => $this->branch]);

        // a posted revaluation re-weighs 50 g to 51.5 g; a draft one has moved nothing
        foreach ([MetalRevaluation::STATUS_POSTED => 51.5, MetalRevaluation::STATUS_DRAFT => 60] as $status => $new) {
            $revaluation = $this->row('tbl_metal_revaluation', ['date' => '2026-04-02', 'branch' => $this->branch, 'status' => $status]);
            $this->row('tbl_metal_revaluation_details', ['revaluation_id' => $revaluation, 'item_id' => $this->item['bar'], 'old_pweight' => 50, 'new_pweight' => $new, 'branch' => $this->branch]);
        }

        // 7 g sent to another branch
        $this->row('tbl_transfer_metal', ['date' => '2026-04-03', 'item_id' => $this->item['bar'], 'from_branch' => $this->branch, 'to_branch' => $this->otherBranch(), 'pweight' => 7, 'gweight' => 7]);

        $this->document('tbl_bill', 'tbl_bill_details', 'bill_id', 'billtype', '2026-05-01', $dealer, 1, ['bar' => 40]);
        $this->document('tbl_invoice', 'tbl_invoice_details', 'invoice_id', 'invoicetype', '2026-05-02', $customer, 1, ['ring' => 6]);
        $this->fixing('2026-05-03', 1, $customer, 15);
    }

    private function otherBranch(): int
    {
        return (int) DB::table('tbl_branch')->where('id', '!=', $this->branch)->orderBy('id')->value('id');
    }

    private function newParty(string $name, int $type, float $metalOpening = 0, int $creditDebit = 0): int
    {
        // contact_number is unique per branch
        return $this->row('tbl_party', [
            'party_name' => $name, 'contact_number' => 'ML-'.md5($name), 'type' => $type, 'currency' => 1, 'branch' => $this->branch,
            'metal_opening_balance' => $metalOpening, 'metal_opening_creditdebit' => $creditDebit,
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

    /** @param array<float> $weights pure grams of each line */
    private function metalTransaction(string $date, int $type, int $party, int $toParty, array $weights): void
    {
        $main = $this->row('tbl_transaction_metal_main', ['type' => $type, 'date' => $date, 'party' => $party, 'to_party' => $toParty, 'branch' => $this->branch]);

        foreach ($weights as $pweight) {
            $this->row('tbl_transaction_metal', [
                'transaction_metal_id' => $main, 'type' => $type, 'date' => $date, 'party' => $party, 'to_party' => $toParty,
                'item_id' => $this->item['bar'], 'pweight' => $pweight, 'gweight' => $pweight, 'branch' => $this->branch,
            ]);
        }
    }

    private function fixing(string $date, int $type, int $party, float $pweight, int $billId = 0): void
    {
        $this->row('tbl_fix_metal', ['type' => $type, 'date' => $date, 'party' => $party, 'currency' => 1, 'exchangerate' => 1, 'pweight' => $pweight, 'amount' => 0, 'bill_id' => $billId, 'branch' => $this->branch]);
    }

    // ------------------------------------------------------------------ helpers

    private function build(?string $from = null): array
    {
        BalanceCache::flush();

        return app(MetalLedgerService::class)->build($from, '2026-12-31', $this->branch);
    }

    /** @return array<int, array{0: string, 1: string, 2: float, 3: float}> type, party, physical grams, party-account grams (In positive) */
    private function shape(array $ledger): array
    {
        return array_map(fn (array $r) => [$r['type'], $r['party_name'], (float) $r['physical'], (float) $r['party_amount']], $ledger['rows']);
    }
}

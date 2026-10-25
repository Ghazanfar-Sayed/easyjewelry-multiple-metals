<?php

namespace Tests\Feature\GoldLedger;

use App\Models\User;
use App\Support\GoldLedger\EventKind;
use App\Support\GoldLedger\ExceptionKind;
use App\Support\GoldLedger\ItemMetal;
use App\Support\GoldLedger\SourceType;
use Illuminate\Support\Facades\DB;

/**
 * The Classic (AdminLTE) pages of the gold ledger — /goldtradingpnl, /goldmakingpnl,
 * /goldinventoryvaluation, /goldbusinesssummary, /goldobligations, /ledgerreconciliation — and
 * their AJAX endpoints (ajaxgoldledgerlayers, ajaxgoldledgermovements): they render the figures
 * of the report services, keep the two P&Ls apart, store a snapshot, and only the P&L audience
 * (an admin for the reconciliation) may open them:
 *
 *   APP_ENV=testing vendor/bin/phpunit --no-configuration tests/Feature/GoldLedger/ClassicReportsTest.php
 */
class ClassicReportsTest extends GoldLedgerTestCase
{
    private const PERIOD = '?period=custom&fromdate=01/01/2026&todate=31/12/2026';

    private function admin(): User
    {
        return User::where('role', 1)->firstOrFail();
    }

    private function amount(float $value): string
    {
        return number_format($value, (int) cfg('amount_accuracy'));
    }

    private function weight(float $value): string
    {
        return number_format($value, (int) cfg('weight_accuracy'));
    }

    /** A user of a role that may open just these legacy pages. */
    private function userWith(string $allowedurls, int $branch = 0): User
    {
        $role = (int) DB::table('tbl_role')->insertGetId(['name' => 'Classic gold ledger '.uniqid(), 'allowedurls' => $allowedurls]);
        $id = (int) DB::table('tbl_user')->insertGetId([
            'username' => 'Classic Ledger '.uniqid(), 'useremail' => 'classic.ledger.'.uniqid().'@example.com', 'password' => bcrypt('x'),
            'branch' => $branch, 'role' => $role,
        ]);

        return User::query()->findOrFail($id);
    }

    /**
     * 100 g pure bought at 100 and 200 g at 105, 150 g sold at 120 (gold realised 2,750); with the
     * ring, a barcode piece (100 g gross, 75 g pure) bought with 312 making and sold with 545 making
     * (making realised 233; its gold takes the 105 layer at 105, so the gold result stays 2,750).
     */
    private function trade(bool $ring = true): array
    {
        $bar = $this->item(2, ItemMetal::GOLD, 1.0, '24');
        $this->sync(SourceType::BILL, $bill1 = $this->bill('2026-01-01', [[$bar, 100, 100, 10000, 0]]));
        $this->sync(SourceType::BILL, $bill2 = $this->bill('2026-01-02', [[$bar, 200, 200, 21000, 0]]));
        $this->sync(SourceType::INVOICE, $invoice = $this->invoice('2026-01-04', [[$bar, 150, 150, 18000, 0]]));

        $ringBill = $ringSale = 0;
        if ($ring) {
            $ringItem = $this->item(1, ItemMetal::GOLD, 0.75, '18');
            $this->sync(SourceType::BILL, $ringBill = $this->bill('2026-02-01', [[$ringItem, 100, 75, 7500, 312, [100]]]));
            $this->sync(SourceType::INVOICE, $ringSale = $this->invoice('2026-02-02', [[$ringItem, 100, 75, 7875, 545, $this->piecesOf($ringBill)[0]]]));
        }

        return compact('bar', 'bill1', 'bill2', 'invoice', 'ringBill', 'ringSale');
    }

    public function test_the_gold_trading_page_shows_the_statement_the_lines_and_their_fifo_layers(): void
    {
        $t = $this->trade(false);

        $this->actingAs($this->admin())->get('/goldtradingpnl'.self::PERIOD)
            ->assertOk()
            ->assertSee('Gold Trading P&amp;L', false)
            ->assertSee($this->amount(18000))   // gold sales value
            ->assertSee($this->amount(15250))   // FIFO cost: 100 × 100 + 50 × 105
            ->assertSee($this->amount(2750))    // realised
            ->assertSee($this->amount(120))     // the agreed rate per pure gram
            ->assertSee('Invoice #'.$t['invoice'])
            ->assertSee(url('/viewinvoice?id='.$t['invoice']), false)
            ->assertSee('FIFO layers')
            ->assertDontSee('Not covered by priced gold');

        // the transaction type filter: no sell fixing in the period
        $this->get('/goldtradingpnl'.self::PERIOD.'&kind='.EventKind::SELL_FIXING)
            ->assertOk()
            ->assertDontSee('Invoice #'.$t['invoice']);

        $event = (int) $this->events(EventKind::FIX_SALE, SourceType::INVOICE, $t['invoice'])[0]->id;
        $layers = $this->getJson('/ajax/ajaxgoldledgerlayers?event='.$event)->assertOk()->json();

        $this->assertSame('Invoice #'.$t['invoice'], $layers['event']['reference']);
        $this->assertSame(['100.000000', '50.000000'], array_column(array_column($layers['rows'], 'raw'), 'qty'));
        $this->assertSame(['100.00000000', '105.00000000'], array_column(array_column($layers['rows'], 'raw'), 'unit_cost'));
        $this->assertSame(['Bill #'.$t['bill1'], 'Bill #'.$t['bill2']], array_column($layers['rows'], 'reference'));
        $this->assertSame(url('/viewbill?id='.$t['bill1']), $layers['rows'][0]['url']);
        $this->assertSame($this->amount(15250), $layers['totals']['cost']);
    }

    public function test_a_sale_no_priced_gold_covered_is_shown_apart(): void
    {
        $bar = $this->item(2, ItemMetal::GOLD, 1.0, '24');
        $this->sync(SourceType::BILL, $this->bill('2026-01-01', [[$bar, 10, 10, 1000, 0]]));
        // soft mode: 15 g sold against 10 g priced — 5 g (550 of revenue) stay out of the result
        $this->sync(SourceType::INVOICE, $this->invoice('2026-01-02', [[$bar, 15, 15, 1650, 0]]));

        $this->actingAs($this->admin())->get('/goldtradingpnl'.self::PERIOD)
            ->assertOk()
            ->assertSee('Not covered by priced gold')
            ->assertSee($this->weight(5))
            ->assertSee($this->amount(550))
            ->assertSee('Uncovered');
    }

    public function test_the_making_page_shows_the_making_result_only(): void
    {
        $t = $this->trade();

        $this->actingAs($this->admin())->get('/goldmakingpnl'.self::PERIOD)
            ->assertOk()
            ->assertSee('not a manufacturing profit')
            ->assertSee('A metal revaluation never changes this recorded cost')
            ->assertSee($this->amount(545))     // making revenue
            ->assertSee($this->amount(312))     // making cost
            ->assertSee($this->amount(233))     // making P&L
            ->assertSee($this->amount(5.45))    // customer making rate per gross g
            ->assertSee('Invoice #'.$t['ringSale'])
            ->assertDontSee($this->amount(2750)); // gold never enters it

        $event = (int) $this->events(EventKind::MAKING_SALE, SourceType::INVOICE, $t['ringSale'])[0]->id;
        $layers = $this->getJson('/ajax/ajaxgoldledgerlayers?event='.$event)->assertOk()->json();
        $this->assertCount(1, $layers['rows']);
        $this->assertSame('Bill #'.$t['ringBill'], $layers['rows'][0]['reference']);
        $this->assertSame('312.000000', $layers['rows'][0]['raw']['cost']);
        $this->assertNotSame('', $layers['rows'][0]['barcode']);
    }

    public function test_the_business_summary_never_adds_the_two_results(): void
    {
        $this->trade();

        $html = $this->actingAs($this->admin())->get('/goldbusinesssummary'.self::PERIOD)
            ->assertOk()
            ->assertSee('Gold trading and making are separate results and are not added together.')
            ->assertSee('Operating expenses')
            ->assertSee('Unrealized')
            ->assertSee(url('/goldtradingpnl'), false)
            ->assertSee(url('/goldmakingpnl'), false)
            ->assertSee(url('/goldinventoryvaluation'), false)
            ->getContent();

        $this->assertStringContainsString($this->amount(2750), $this->between($html, 'id="glgold"', '</div>'));
        $this->assertStringContainsString($this->amount(233), $this->between($html, 'id="glmaking"', '</div>'));
        $this->assertStringNotContainsString($this->amount(2750 + 233), $html, 'a combined gold + making profit is shown');
        $this->assertStringNotContainsString('Net Profit', $html);
    }

    public function test_the_valuation_page_and_its_snapshot(): void
    {
        $this->trade(false);

        // 150 g left at 105 = 15,750; at 110 the stock is worth 16,500
        $this->actingAs($this->admin())->get('/goldinventoryvaluation?rate=110')
            ->assertOk()
            ->assertSee('Unrealized')
            ->assertSee($this->weight(150))
            ->assertSee($this->amount(15750))
            ->assertSee($this->amount(16500))
            ->assertSee($this->amount(750))
            ->assertSee('Save snapshot')
            ->assertSee('No snapshot saved yet.');

        $layers = DB::table('tbl_ledger_layer')->orderBy('id')->get(['remaining_qty', 'remaining_cost'])->toArray();

        $this->post('/goldinventoryvaluation', ['savesnapshot' => '1', 'metal' => ItemMetal::GOLD, 'rate' => '110', 'note' => 'classic test'])
            ->assertRedirect(url('/goldinventoryvaluation?metal=1&rate=110'))
            ->assertSessionHas('swal', fn ($swal) => $swal['icon'] === 'success');

        $snapshot = DB::table('tbl_ledger_valuation_snapshot')->where('note', 'classic test')->first();
        $this->assertNotNull($snapshot);
        $this->assertEqualsWithDelta(750, (float) $snapshot->unrealized, 0.001);
        $this->assertEqualsWithDelta(150, (float) $snapshot->priced_qty, 0.0001);
        $this->assertSame(ItemMetal::GOLD, (int) $snapshot->metal);
        $this->assertEquals($layers, DB::table('tbl_ledger_layer')->orderBy('id')->get(['remaining_qty', 'remaining_cost'])->toArray(), 'a snapshot changed a layer');

        $this->get('/goldinventoryvaluation?rate=110')->assertOk()->assertSee('classic test');

        // silver has no current rate: nothing to value it at, so no snapshot
        $this->get('/goldinventoryvaluation?metal='.ItemMetal::SILVER)->assertOk()->assertSee('There is no current rate for silver');
        $this->post('/goldinventoryvaluation', ['savesnapshot' => '1', 'metal' => ItemMetal::SILVER, 'note' => 'no rate'])
            ->assertSessionHas('swal', fn ($swal) => $swal['icon'] === 'error');
        $this->assertFalse(DB::table('tbl_ledger_valuation_snapshot')->where('note', 'no rate')->exists());
    }

    public function test_the_obligations_page_and_the_movements_endpoint(): void
    {
        $chain = $this->item();
        $this->sync(SourceType::INVOICE, $invoice = $this->invoice('2026-01-01', [[$chain, 109.17, 100, 0, 0]], fix: false));
        $this->sync(SourceType::FIXING, $fixing = $this->fixing('2026-01-05', 1, 30, 3300));
        $name = (string) DB::table('tbl_party')->where('id', $this->party)->value('party_name');

        $this->actingAs($this->admin())->get('/goldobligations?todate=31/12/2026')
            ->assertOk()
            ->assertSee($name)
            ->assertSee($this->weight(70))
            ->assertSee('Owes the company')
            ->assertSee('01/Jan/2026')   // open since
            ->assertSee('Movements');

        $movements = $this->getJson('/ajax/ajaxgoldledgermovements?party='.$this->party.'&metal='.ItemMetal::GOLD.'&todate=2026-12-31')
            ->assertOk()->json();
        $this->assertSame($name, $movements['party']['name']);
        $this->assertSame(['70.000000', '0.000000'], array_column(array_column($movements['rows'], 'raw'), 'open'));
        $this->assertSame(['Invoice #'.$invoice, 'Fixing #'.$fixing], array_column($movements['rows'], 'reference'));
        $this->assertSame(url('/viewfixing?id='.$fixing), $movements['rows'][1]['url']);

        // up to the invoice date only the invoice is listed
        $early = $this->getJson('/ajax/ajaxgoldledgermovements?party='.$this->party.'&metal='.ItemMetal::GOLD.'&todate=2026-01-02')->json();
        $this->assertSame(['Invoice #'.$invoice], array_column($early['rows'], 'reference'));
    }

    public function test_the_reconciliation_page_is_for_admins_and_verifies_on_demand(): void
    {
        $bar = $this->item(2, ItemMetal::GOLD, 1.0, '24');
        $this->sync(SourceType::BILL, $this->bill('2026-01-01', [[$bar, 10, 10, 1000, 0]]));
        $this->sync(SourceType::INVOICE, $invoice = $this->invoice('2026-01-02', [[$bar, 15, 15, 1650, 0]]));
        $message = (string) DB::table('tbl_ledger_exception')->where('kind', ExceptionKind::UNCOVERED_GOLD)->value('message');
        $this->assertNotSame('', $message);

        $this->actingAs($this->admin())->get('/ledgerreconciliation')
            ->assertOk()
            ->assertSee('Soft mode')
            ->assertSee('Priced gold not covered')
            ->assertSee('Invoice #'.$invoice)
            ->assertSee($message)
            ->assertSee('Run verification')
            ->assertDontSee('Metal reconciliation');

        $this->get('/ledgerreconciliation?kind='.ExceptionKind::SYNC_FAILED)->assertOk()->assertDontSee($message);

        // the dev database's own documents are stale against the emptied ledger: never consistent here
        $this->get('/ledgerreconciliation?verify=1')
            ->assertOk()
            ->assertSee('Metal reconciliation (pure g)')
            ->assertSee('Stale documents')
            ->assertSee('Broken layers')
            ->assertSee('Barcodes without making')
            ->assertSee('Unexplained');
    }

    public function test_only_the_pnl_audience_may_open_the_pages_and_only_an_admin_the_reconciliation(): void
    {
        $t = $this->trade(false);
        $event = (int) $this->events(EventKind::FIX_SALE, SourceType::INVOICE, $t['invoice'])[0]->id;

        // the audience of the P&L pages
        $pnl = $this->userWith('profitandlosssheet.php');
        foreach (['/goldtradingpnl', '/goldmakingpnl', '/goldinventoryvaluation', '/goldbusinesssummary', '/goldobligations'] as $page) {
            $this->actingAs($pnl)->get($page)->assertOk();
        }
        $this->actingAs($pnl)->get('/ledgerreconciliation')->assertRedirect('/');
        $this->actingAs($pnl)->getJson('/ajax/ajaxgoldledgerlayers?event='.$event)->assertOk();

        $html = $this->actingAs($pnl)->get('/goldbusinesssummary')->getContent();
        $sidebar = $this->between($html, '<ul class="nav nav-pills nav-sidebar', '</aside>');
        $this->assertStringContainsString('<p>Gold Ledger', $sidebar);
        $this->assertStringContainsString(url('/goldtradingpnl'), $sidebar);
        $this->assertStringNotContainsString(url('/ledgerreconciliation'), $sidebar);
        $this->assertStringContainsString('data-section="reports"', $sidebar);
        // the links between the pages stay enabled (the alias of profitandlosssheet.php), the reconciliation not
        $this->assertStringNotContainsString('"goldtradingpnl":true', $html);
        $this->assertStringContainsString('"ledgerreconciliation":true', $html);

        // a role without the P&L pages
        $other = $this->userWith('viewinvoices.php');
        $this->actingAs($other)->get('/goldtradingpnl')->assertRedirect('/');
        $this->actingAs($other)->getJson('/ajax/ajaxgoldledgerlayers?event='.$event)->assertForbidden();
        $this->actingAs($other)->getJson('/ajax/ajaxgoldledgermovements?party='.$this->party)->assertForbidden();
        $sidebar = $this->between($this->actingAs($other)->get('/viewinvoices')->getContent(), '<ul class="nav nav-pills nav-sidebar', '</aside>');
        $this->assertStringNotContainsString('<p>Gold Ledger', $sidebar);

        // a branch user sees the lines of their own branch only
        $branchUser = $this->userWith('profitandlosssheet.php', $this->branch + 1);
        $this->actingAs($branchUser)->getJson('/ajax/ajaxgoldledgerlayers?event='.$event)->assertForbidden();
        $this->actingAs($branchUser)->get('/goldtradingpnl'.self::PERIOD)->assertOk()->assertDontSee('Invoice #'.$t['invoice']);

        // an admin sees the whole Gold Ledger group
        $sidebar = $this->between($this->actingAs($this->admin())->get('/goldtradingpnl')->getContent(), '<ul class="nav nav-pills nav-sidebar', '</aside>');
        foreach (['/goldtradingpnl', '/goldmakingpnl', '/goldinventoryvaluation', '/goldbusinesssummary', '/goldobligations', '/ledgerreconciliation'] as $page) {
            $this->assertStringContainsString(url($page), $sidebar);
        }
    }

    public function test_every_page_renders_without_ledger_data(): void
    {
        foreach (['/goldtradingpnl', '/goldmakingpnl', '/goldinventoryvaluation', '/goldbusinesssummary', '/goldobligations', '/ledgerreconciliation'] as $page) {
            $this->actingAs($this->admin())->get($page)->assertOk();
            $this->actingAs($this->admin())->get($page.'?period=all&metal='.ItemMetal::SILVER.'&branch=1&item=0&karat=22&barcode=X&kind=999')->assertOk();
        }
    }

    private function between(string $html, string $from, string $to): string
    {
        $start = strpos($html, $from);
        $this->assertNotFalse($start, $from.' is missing');
        $end = strpos($html, $to, $start + strlen($from));

        return substr($html, $start, ($end === false ? strlen($html) : $end) - $start);
    }
}

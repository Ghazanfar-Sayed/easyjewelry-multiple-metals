<?php

namespace Tests\Feature\GoldLedger;

use App\Filament\Pages\Reports\GoldLedger\GoldBusinessSummary;
use App\Filament\Pages\Reports\GoldLedger\GoldInventoryValuation;
use App\Filament\Pages\Reports\GoldLedger\GoldMakingPnl;
use App\Filament\Pages\Reports\GoldLedger\GoldObligations;
use App\Filament\Pages\Reports\GoldLedger\GoldTradingPnl;
use App\Filament\Pages\Reports\GoldLedger\LedgerReconciliation;
use App\Models\User;
use App\Support\GoldLedger\EventKind;
use App\Support\GoldLedger\ExceptionKind;
use App\Support\GoldLedger\ItemMetal;
use App\Support\GoldLedger\Ledger;
use App\Support\GoldLedger\SourceType;
use Filament\Actions\Testing\TestAction;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\DB;
use Livewire\Livewire;

/**
 * The Filament pages of the gold ledger (app/Filament/Pages/Reports/GoldLedger) render the figures
 * of the report services, keep the two P&Ls apart, and their actions work (FIFO layers modal,
 * Save snapshot, obligation movements, Run verification):
 *
 *   APP_ENV=testing vendor/bin/phpunit --no-configuration tests/Feature/GoldLedger/FilamentReportsTest.php
 */
class FilamentReportsTest extends GoldLedgerTestCase
{
    private const FILTERS = ['fromdate' => '2026-01-01', 'todate' => '2026-12-31'];

    private function admin(): User
    {
        return User::where('role', 1)->firstOrFail();
    }

    /**
     * 100 g pure bought at 100 and 200 g at 105, 150 g sold at 120 (gold realised 2,750); then a
     * barcode ring (100 g gross, 75 g pure) bought with 312 making and sold with 545 making
     * (making realised 233; its gold takes the 105 layer at 105, so the gold result stays 2,750).
     *
     * @return array{bar: int, ring: int, bill1: int, bill2: int, invoice: int, ringBill: int, ringSale: int}
     */
    private function trade(): array
    {
        $bar = $this->item(2, ItemMetal::GOLD, 1.0, '24');
        $this->sync(SourceType::BILL, $bill1 = $this->bill('2026-01-01', [[$bar, 100, 100, 10000, 0]]));
        $this->sync(SourceType::BILL, $bill2 = $this->bill('2026-01-02', [[$bar, 200, 200, 21000, 0]]));
        $this->sync(SourceType::INVOICE, $invoice = $this->invoice('2026-01-04', [[$bar, 150, 150, 18000, 0]]));

        $ring = $this->item(1, ItemMetal::GOLD, 0.75, '18');
        $this->sync(SourceType::BILL, $ringBill = $this->bill('2026-02-01', [[$ring, 100, 75, 7500, 312, [100]]]));
        $this->sync(SourceType::INVOICE, $ringSale = $this->invoice('2026-02-02', [[$ring, 100, 75, 7875, 545, $this->piecesOf($ringBill)[0]]]));

        return compact('bar', 'ring', 'bill1', 'bill2', 'invoice', 'ringBill', 'ringSale');
    }

    private function eventOf(int $kind, string $type, int $id): int
    {
        return (int) $this->events($kind, $type, $id)[0]->id;
    }

    public function test_the_gold_trading_page_shows_the_statement_and_the_lines(): void
    {
        $t = $this->trade();

        Livewire::actingAs($this->admin())
            ->test(GoldTradingPnl::class, ['filters' => self::FILTERS])
            ->assertOk()
            ->assertSee('Gold trading statement')
            ->assertSee('Fix sale')
            ->assertSee('18,000.00')   // the bar's gold value
            ->assertSee('15,250.00')   // its FIFO cost: 100 g at 100 + 50 g at 105
            ->assertSee('2,750.00')    // realised
            ->assertSee('120.00')      // selling rate per pure gram
            ->assertSee('Invoice #'.$t['invoice'])
            ->assertSee('Invoice #'.$t['ringSale'])
            ->assertDontSee('545.00')  // making never enters the gold P&L
            ->assertDontSee('Not covered by priced gold');

        // the item filter narrows the statement and the lines
        Livewire::actingAs($this->admin())
            ->test(GoldTradingPnl::class, ['filters' => self::FILTERS + ['item' => $t['ring']]])
            ->assertOk()
            ->assertSee('Invoice #'.$t['ringSale'])
            ->assertDontSee('Invoice #'.$t['invoice'])
            ->assertDontSee('2,750.00');
    }

    public function test_the_fifo_layers_modal_lists_the_layers_a_sale_consumed(): void
    {
        $t = $this->trade();
        $event = $this->eventOf(EventKind::FIX_SALE, SourceType::INVOICE, $t['invoice']);

        Livewire::actingAs($this->admin())
            ->test(GoldTradingPnl::class, ['filters' => self::FILTERS])
            ->mountAction(TestAction::make('layers')->table($event))
            ->assertActionMounted(TestAction::make('layers')->table($event))
            ->assertMountedActionModalSee('Bill #'.$t['bill1'])
            ->assertMountedActionModalSee('Bill #'.$t['bill2'])
            ->assertMountedActionModalSee('10,000.00')   // 100 g at 100
            ->assertMountedActionModalSee('5,250.00')    // 50 g at 105
            ->assertMountedActionModalSee('Document price');
    }

    public function test_a_sale_no_priced_gold_covered_is_shown_apart(): void
    {
        $bar = $this->item(2, ItemMetal::GOLD, 1.0, '24');
        $this->sync(SourceType::BILL, $this->bill('2026-01-01', [[$bar, 10, 10, 1000, 0]]));
        // soft mode: 15 g sold against 10 g priced — 5 g (550 of revenue) stay out of the result
        $this->sync(SourceType::INVOICE, $this->invoice('2026-01-02', [[$bar, 15, 15, 1650, 0]]));

        Livewire::actingAs($this->admin())
            ->test(GoldTradingPnl::class, ['filters' => self::FILTERS])
            ->assertOk()
            ->assertSee('Not covered by priced gold')
            ->assertSee('5.000')
            ->assertSee('550.00')
            ->assertSee('Uncovered');
    }

    public function test_the_making_page_shows_the_making_result_only(): void
    {
        $t = $this->trade();
        $event = $this->eventOf(EventKind::MAKING_SALE, SourceType::INVOICE, $t['ringSale']);

        Livewire::actingAs($this->admin())
            ->test(GoldMakingPnl::class, ['filters' => self::FILTERS])
            ->assertOk()
            ->assertSee('Making statement')
            ->assertSee('acquired making')
            ->assertSee('never changes this recorded cost')
            ->assertSee('545.00')    // making revenue
            ->assertSee('312.00')    // making paid for the piece
            ->assertSee('233.00')    // making P&L
            ->assertSee('5.45')      // making rate per gross gram
            ->assertDontSee('2,750.00')
            ->assertDontSee('18,000.00')
            ->mountAction(TestAction::make('layers')->table($event))
            ->assertMountedActionModalSee('Bill #'.$t['ringBill'])
            ->assertMountedActionModalSee('3.12');
    }

    public function test_the_business_summary_never_adds_the_two_results(): void
    {
        $this->trade();

        Livewire::actingAs($this->admin())
            ->test(GoldBusinessSummary::class, ['filters' => self::FILTERS + ['rate' => 110]])
            ->assertOk()
            ->assertSee('Gold trading and making are separate results and are not added together.')
            ->assertSee('Gold trading result')
            ->assertSee('Making result')
            ->assertSee('Operating expenses')
            ->assertSee('Unrealized gold')
            ->assertSee('2,750.00')
            ->assertSee('233.00')
            ->assertSee('1,125.00')     // unrealized: 150 g at 110 against 15,375
            ->assertDontSee('2,983.00') // gold + making
            ->assertSee(GoldTradingPnl::getUrl(), false)
            ->assertSee(GoldMakingPnl::getUrl(), false);
    }

    public function test_the_valuation_page_and_its_snapshot(): void
    {
        $this->trade();
        $layers = DB::table('tbl_ledger_layer')->orderBy('id')->get(['remaining_qty', 'remaining_cost'])->toArray();

        // left: 75 g of the 105 layer (7,875) + the ring's 75 g at 100 (7,500)
        $page = Livewire::actingAs($this->admin())
            ->test(GoldInventoryValuation::class, ['filters' => ['rate' => 110]])
            ->assertOk()
            ->assertSee('Priced gold')
            ->assertSee('150.000')
            ->assertSee('15,375.00')
            ->assertSee('102.50')      // average cost per pure gram
            ->assertSee('16,500.00')   // market at 110
            ->assertSee('1,125.00')
            ->assertSee('Unrealized gain / loss')
            ->assertSee('Making inventory at recorded cost')
            ->assertSee('Obligations memo')
            ->assertSee('No snapshot has been saved yet.');

        $page->callAction('snapshot', data: ['note' => 'FT valuation snapshot'])
            ->assertHasNoActionErrors()
            ->assertSee('FT valuation snapshot');

        $snapshot = DB::table('tbl_ledger_valuation_snapshot')->sole();
        $this->assertSame('FT valuation snapshot', $snapshot->note);
        $this->assertMoney(16500, $snapshot->market_value);
        $this->assertMoney(1125, $snapshot->unrealized);
        $this->assertSame((int) $this->admin()->userid, (int) $snapshot->user_id);

        // a snapshot touches no layer
        $this->assertEquals($layers, DB::table('tbl_ledger_layer')->orderBy('id')->get(['remaining_qty', 'remaining_cost'])->toArray());
    }

    public function test_the_obligations_page_and_the_movements_modal(): void
    {
        $chain = $this->item();
        $this->sync(SourceType::INVOICE, $invoice = $this->invoice('2026-01-01', [[$chain, 109.17, 100, 0, 0]], fix: false));
        $this->sync(SourceType::FIXING, $this->fixing('2026-01-05', 1, 30, 3300));
        $name = (string) DB::table('tbl_party')->where('id', $this->party)->value('party_name');

        Livewire::actingAs($this->admin())
            ->test(GoldObligations::class, ['filters' => ['todate' => '2026-12-31']])
            ->assertOk()
            ->assertSee($name)
            ->assertSee('70.000')
            ->assertSee('Owes the company')
            ->assertSee('01/01/2026')
            ->mountAction(TestAction::make('movements')->table($this->party))
            ->assertMountedActionModalSee('Invoice #'.$invoice)
            ->assertMountedActionModalSee('Unfix sale')
            ->assertMountedActionModalSee('Sell fixing')
            ->assertMountedActionModalSee('30.000');
    }

    public function test_the_reconciliation_page_is_for_admins_and_verifies_on_demand(): void
    {
        $bar = $this->item(2, ItemMetal::GOLD, 1.0, '24');
        $this->sync(SourceType::BILL, $this->bill('2026-01-01', [[$bar, 10, 10, 1000, 0]]));
        $this->sync(SourceType::INVOICE, $invoice = $this->invoice('2026-01-02', [[$bar, 15, 15, 1650, 0]]));
        $message = (string) DB::table('tbl_ledger_exception')->where('kind', ExceptionKind::UNCOVERED_GOLD)->value('message');
        $this->assertNotSame('', $message);

        Livewire::actingAs($this->admin())
            ->test(LedgerReconciliation::class)
            ->assertOk()
            ->assertSee('Soft mode')
            ->assertSee('Priced gold not covered')
            ->assertSee('Invoice #'.$invoice)
            ->assertSee($message)
            ->assertSee('Not run yet on this page')
            ->callAction('verify')
            ->assertHasNoActionErrors()
            ->assertSee('Metal reconciliation (pure g)')
            ->assertSee('Stale documents:') // the dev database's own documents are stale against the emptied ledger
            ->assertSee('Barcodes without making:')
            ->set('filters.kind', ExceptionKind::SYNC_FAILED)
            ->assertDontSee($message)
            ->assertSee('Metal reconciliation (pure g)'); // the verification stays until the next run

        // the P&L audience may open the reports, only an admin the reconciliation
        $role = (int) DB::table('tbl_role')->insertGetId(['name' => 'FT gold ledger', 'allowedurls' => 'profitandlosssheet.php']);
        $userId = (int) DB::table('tbl_user')->insertGetId([
            'username' => 'FT Ledger', 'useremail' => 'ft.ledger.'.uniqid().'@example.com', 'password' => bcrypt('x'), 'branch' => 0, 'role' => $role,
        ]);
        Auth::login(User::query()->findOrFail($userId));

        $this->assertTrue(GoldTradingPnl::canAccess());
        $this->assertTrue(GoldBusinessSummary::canAccess());
        $this->assertFalse(LedgerReconciliation::canAccess());

        Auth::login($this->admin());
        $this->assertTrue(LedgerReconciliation::canAccess());
    }

    public function test_every_page_renders_without_ledger_data(): void
    {
        foreach ([GoldTradingPnl::class, GoldMakingPnl::class, GoldInventoryValuation::class, GoldBusinessSummary::class, GoldObligations::class, LedgerReconciliation::class] as $page) {
            Livewire::actingAs($this->admin())->test($page)->assertOk();
        }

        $this->assertSame(0, DB::table('tbl_ledger_event')->where('status', Ledger::ACTIVE)->count());
    }
}

<?php

namespace Tests\Feature;

use App\Filament\Pages\Reports\PurchaseReport;
use App\Filament\Pages\Reports\PurchaseReportPartyDetail;
use App\Filament\Pages\Reports\SalesReport;
use App\Filament\Pages\Reports\SalesReportBranchDetail;
use App\Filament\Pages\Reports\SalesReportItemDetail;
use App\Filament\Pages\Reports\SalesReportPartyDetail;
use App\Models\User;
use App\Services\TradeReportMetal;
use App\Support\Metal;
use Filament\Facades\Filament;
use Illuminate\Support\Facades\DB;
use Livewire\Livewire;
use Tests\Concerns\InsertsLegacyRows;
use Tests\TestCase;

/**
 * The metal tabs of the Sales Report and the Purchase Report (App\Services\TradeReportMetal, the
 * Filament TabbedReportPage and the Classic salesreportby… / purchasereportby… pages): "All metals" is
 * the report as before (headers, money only), a metal tab counts only that metal's document lines,
 * Gold also keeping the header weight no line of another metal takes.
 *
 * A branch of its own trading Gold and "TRM Silver", with:
 *  - party "TRM Gold Only": invoice A (one gold line, 10 g / 9.1 g, header round off 0.5) and bill E
 *    (one gold line, 5 g / 4.6 g);
 *  - party "TRM Mixed": invoice B (a gold line 10 / 9 g, making 100, and a silver line 20 / 16 g,
 *    making 180), invoice C (header 5 / 4.5 g but only a silver line of 2 / 1.8 g: 3 / 2.7 g left for
 *    Gold) and bill D (a gold line 9 g pure, making 50, and a silver line 16 g pure, making 30).
 *
 * Runs against the development MySQL database inside a transaction that is always rolled back:
 *
 *   APP_ENV=testing vendor/bin/phpunit --no-configuration --bootstrap vendor/autoload.php tests/Feature/TradeReportMetalTabsTest.php
 */
class TradeReportMetalTabsTest extends TestCase
{
    use InsertsLegacyRows;

    private const DATE = '2031-05-10';

    private int $branch;

    private int $silver;

    private string $silverKey;

    /** @var array<string, int> */
    private array $party = [];

    /** @var array<string, int> */
    private array $item = [];

    /** @var array<string, int> */
    private array $doc = [];

    private int $salesman;

    private int $purchaser;

    private User $admin;

    protected function setUp(): void
    {
        parent::setUp();

        DB::beginTransaction();

        $this->branch = $this->row('tbl_branch', ['name' => 'TRM Mixed Branch']);
        $this->silver = $this->row('tbl_metal_type', ['name' => 'TRM Silver', 'rate' => 3.5]);
        $this->silverKey = 'metal-'.$this->silver;
        DB::table('tbl_branch_metal_type')->insert([
            ['branch_id' => $this->branch, 'metal_type_id' => Metal::GOLD],
            ['branch_id' => $this->branch, 'metal_type_id' => $this->silver],
        ]);
        Metal::flush();

        $this->item = [
            'gold' => $this->row('tbl_item', ['item_code' => 'TRM-G-'.uniqid(), 'description' => 'Gold ring', 'karat' => '22', 'metal_type_id' => Metal::GOLD]),
            'silver' => $this->row('tbl_item', ['item_code' => 'TRM-S-'.uniqid(), 'description' => 'Silver bar', 'karat' => '925', 'metal_type_id' => $this->silver]),
        ];
        $this->party = [
            'gold' => $this->row('tbl_party', ['party_name' => 'TRM Gold Only', 'contact_number' => 'TRM1-'.uniqid(), 'branch' => $this->branch, 'type' => 1, 'currency' => 1]),
            'mixed' => $this->row('tbl_party', ['party_name' => 'TRM Mixed', 'contact_number' => 'TRM2-'.uniqid(), 'branch' => $this->branch, 'type' => 1, 'currency' => 1]),
        ];
        $this->salesman = $this->row('tbl_salesman', ['name' => 'TRM Salesman', 'branch' => $this->branch, 'active' => 1]);
        $this->purchaser = $this->row('tbl_user', ['username' => 'trm-purchaser-'.uniqid(), 'useremail' => uniqid().'@trm.test', 'branch' => $this->branch, 'role' => 2]);

        $this->doc['A'] = $this->invoice('gold', ['totalgweight' => 10, 'totalpweight' => 9.1, 'totalmaking' => 100, 'subtotal' => 100, 'vat' => 5, 'roundoff' => 0.5, 'total' => 105.5], [
            ['gold', 10, 9.1, 100, 5],
        ]);
        $this->doc['B'] = $this->invoice('mixed', ['totalgweight' => 30, 'totalpweight' => 25, 'totalmaking' => 280, 'subtotal' => 280, 'vat' => 14, 'total' => 294], [
            ['gold', 10, 9, 100, 5],
            ['silver', 20, 16, 180, 9],
        ]);
        $this->doc['C'] = $this->invoice('mixed', ['totalgweight' => 5, 'totalpweight' => 4.5, 'totalmaking' => 20, 'subtotal' => 20, 'vat' => 1, 'total' => 21], [
            ['silver', 2, 1.8, 20, 1],
        ]);
        $this->doc['D'] = $this->bill('mixed', ['totalgweight' => 30, 'totalpweight' => 25, 'totalmaking' => 80, 'subtotal' => 80, 'vat' => 4, 'total' => 84], [
            ['gold', 10, 9, 50, 2.5],
            ['silver', 20, 16, 30, 1.5],
        ]);
        $this->doc['E'] = $this->bill('gold', ['totalgweight' => 5, 'totalpweight' => 4.6, 'totalmaking' => 40, 'subtotal' => 40, 'vat' => 2, 'total' => 42], [
            ['gold', 5, 4.6, 40, 2],
        ]);

        $this->admin = User::where('role', 1)->firstOrFail();
        $this->admin->branch = $this->branch;
        $this->actingAs($this->admin);
        Filament::setCurrentPanel(Filament::getPanel('admin'));
    }

    protected function tearDown(): void
    {
        DB::rollBack();
        Metal::flush();

        parent::tearDown();
    }

    /** An Unfix invoice (type 1) with lines [item, gweight, pweight, making, vat]. */
    private function invoice(string $party, array $header, array $lines): int
    {
        $id = $this->row('tbl_invoice', $header + [
            'invoicetype' => 1, 'date' => self::DATE, 'party' => $this->party[$party], 'currency' => 1, 'exchangerate' => 1,
            'branch' => $this->branch, 'salesman' => $this->salesman, 'creator' => $this->admin()->userid,
        ]);
        foreach ($lines as [$item, $g, $p, $making, $vat]) {
            $this->row('tbl_invoice_details', [
                'invoice_id' => $id, 'item_id' => $this->item[$item], 'description' => $item, 'quantity' => 1, 'gweight' => $g, 'pweight' => $p,
                'totalmaking' => $making, 'subtotal' => $making, 'vat' => $vat, 'total' => $making + $vat, 'branch' => $this->branch,
            ]);
        }

        return $id;
    }

    /** An Unfix bill (type 1) with lines [item, gweight, pweight, making, vat]. */
    private function bill(string $party, array $header, array $lines): int
    {
        $id = $this->row('tbl_bill', $header + [
            'billtype' => 1, 'date' => self::DATE, 'party' => $this->party[$party], 'currency' => 1, 'exchangerate' => 1,
            'branch' => $this->branch, 'purchaser' => $this->purchaser, 'creator' => $this->admin()->userid,
        ]);
        foreach ($lines as [$item, $g, $p, $making, $vat]) {
            $this->row('tbl_bill_details', [
                'bill_id' => $id, 'item_id' => $this->item[$item], 'description' => $item, 'quantity' => 1, 'gweight' => $g, 'pweight' => $p,
                'totalmaking' => $making, 'subtotal' => $making, 'vat' => $vat, 'total' => $making + $vat, 'branch' => $this->branch,
            ]);
        }

        return $id;
    }

    private function admin(): User
    {
        return $this->admin ?? User::where('role', 1)->firstOrFail();
    }

    /** sum of $columns of the header view of $kind for documents $ids. */
    private function sums(string $kind, ?int $metal, array $ids): object
    {
        return TradeReportMetal::headers($kind, $metal, self::DATE, self::DATE)
            ->whereIn('id', array_map(fn ($d) => $this->doc[$d], $ids))
            ->selectRaw('count(*) as n, sum(totalgweight) as g, sum(totalpweight) as p, sum(totalmaking) as making, sum(total) as total, sum(roundoff) as roundoff')
            ->first();
    }

    private function filters(): array
    {
        return ['fromdate' => self::DATE, 'todate' => self::DATE];
    }

    /** The row of a Filament report whose drill-down is $id. */
    private function rowOf(array $rows, int $id): array
    {
        foreach ($rows as $row) {
            if (($row['_detail'] ?? null) === $id) {
                return $row;
            }
        }

        $this->fail('no row for '.$id);
    }

    private function amount(float $value): string
    {
        return number_format($value, (int) cfg('amount_accuracy'));
    }

    private function weight(float $value): string
    {
        return number_format($value, (int) cfg('weight_accuracy'));
    }

    // ------------------------------------------------------------------ the line rule

    public function test_a_mixed_invoice_and_bill_split_by_metal_and_gold_keeps_the_leftover_header_weight(): void
    {
        $gold = $this->sums(TradeReportMetal::SALES, Metal::GOLD, ['B', 'C']);
        $this->assertSame(2, (int) $gold->n);
        $this->assertEqualsWithDelta(10 + 3, $gold->g, 0.0001);      // B's gold line + C's 3 g header leftover
        $this->assertEqualsWithDelta(9 + 2.7, $gold->p, 0.0001);
        $this->assertEqualsWithDelta(100, $gold->making, 0.0001);   // money: the gold lines only
        $this->assertEqualsWithDelta(105, $gold->total, 0.0001);

        $silver = $this->sums(TradeReportMetal::SALES, $this->silver, ['B', 'C']);
        $this->assertSame(2, (int) $silver->n);
        $this->assertEqualsWithDelta(20 + 2, $silver->g, 0.0001);
        $this->assertEqualsWithDelta(16 + 1.8, $silver->p, 0.0001);
        $this->assertEqualsWithDelta(180 + 20, $silver->making, 0.0001);
        $this->assertEqualsWithDelta(189 + 21, $silver->total, 0.0001);

        // the grams of the two tabs add up to the headers' (never added together on one tab)
        $all = $this->sums(TradeReportMetal::SALES, null, ['B', 'C']);
        $this->assertEqualsWithDelta((float) $all->g, $gold->g + $silver->g, 0.0001);
        $this->assertEqualsWithDelta((float) $all->p, $gold->p + $silver->p, 0.0001);

        $bill = $this->sums(TradeReportMetal::PURCHASES, $this->silver, ['D', 'E']);
        $this->assertSame(1, (int) $bill->n);
        $this->assertEqualsWithDelta(16, $bill->p, 0.0001);
        $this->assertEqualsWithDelta(30, $bill->making, 0.0001);
        $this->assertEqualsWithDelta(31.5, $bill->total, 0.0001);
        $this->assertEqualsWithDelta(9 + 4.6, $this->sums(TradeReportMetal::PURCHASES, Metal::GOLD, ['D', 'E'])->p, 0.0001);
    }

    public function test_on_gold_only_data_the_gold_tab_grams_are_the_header_grams_and_header_only_money_stays_on_all_metals(): void
    {
        $all = $this->sums(TradeReportMetal::SALES, null, ['A']);
        $gold = $this->sums(TradeReportMetal::SALES, Metal::GOLD, ['A']);

        $this->assertEqualsWithDelta((float) $all->g, $gold->g, 0.0001);
        $this->assertEqualsWithDelta((float) $all->p, $gold->p, 0.0001);
        $this->assertSame(0, (int) $this->sums(TradeReportMetal::SALES, $this->silver, ['A'])->n);
        // the header round off is on All metals only
        $this->assertEqualsWithDelta(105.5, $all->total, 0.0001);
        $this->assertEqualsWithDelta(105, $gold->total, 0.0001);
        $this->assertEqualsWithDelta(0, $gold->roundoff, 0.0001);

        $bill = $this->sums(TradeReportMetal::PURCHASES, Metal::GOLD, ['E']);
        $this->assertEqualsWithDelta(4.6, $bill->p, 0.0001);
        $this->assertEqualsWithDelta(5, $bill->g, 0.0001);

        // and so on the Filament party tab: Gold = the old header grams of the gold-only party
        $rows = Livewire::actingAs($this->admin)
            ->test(SalesReport::class, ['tab' => 'party', 'metal' => 'gold', 'filters' => $this->filters()])
            ->instance()->partyRows();
        $row = $this->rowOf($rows, $this->party['gold']);
        $this->assertStringContainsString($this->weight(10), $row['gweight']);
        $this->assertStringContainsString($this->weight(9.1), $row['pweight']);
    }

    // ------------------------------------------------------------------ Filament

    public function test_all_metals_is_the_old_money_without_gram_columns(): void
    {
        $page = Livewire::actingAs($this->admin)
            ->test(SalesReport::class, ['tab' => 'party', 'filters' => $this->filters()])
            ->assertSee('All metals')
            ->assertSee('TRM Silver')
            ->assertDontSee('G.Weight Amount')
            ->assertDontSee('P.Weight Amount');
        $this->assertNull($page->instance()->metalId());
        $this->assertTrue($page->instance()->isAllMetals());
        $this->assertSame('Sales Report', $page->instance()->getTitle());

        $rows = $page->instance()->partyRows();
        // the header making (Unfix), as before: A 100; B + C 280 + 20
        $this->assertStringContainsString($this->amount(100), $this->rowOf($rows, $this->party['gold'])['currencysales']);
        $this->assertStringContainsString($this->amount(300), $this->rowOf($rows, $this->party['mixed'])['currencysales']);

        // the salesman tab: the header totals incl. the round off
        $salesman = Livewire::actingAs($this->admin)
            ->test(SalesReport::class, ['tab' => 'salesman', 'filters' => $this->filters()])
            ->assertDontSee('G.Weight Amount Unfix')
            ->instance()->salesmanRows();
        $this->assertStringContainsString($this->amount(105.5 + 294 + 21), $this->rowOf($salesman, $this->salesman)['totalsales']);

        $purchases = Livewire::actingAs($this->admin)
            ->test(PurchaseReport::class, ['tab' => 'party', 'filters' => $this->filters()])
            ->assertDontSee('Metal Amount')
            ->instance()->partyRows();
        $this->assertStringContainsString($this->amount(84), $this->rowOf($purchases, $this->party['mixed'])['totalpurchase']);
    }

    public function test_a_metal_tab_shows_that_metals_lines_and_keeps_the_tab_everywhere(): void
    {
        $test = Livewire::actingAs($this->admin)
            ->test(SalesReport::class, ['tab' => 'party', 'metal' => $this->silverKey, 'filters' => $this->filters()])
            ->assertSee('Sales Report — TRM Silver')
            ->assertSee('G.Weight Amount')
            ->assertSee(TradeReportMetal::NOTE);
        $page = $test->instance();
        $this->assertSame($this->silver, $page->metalId());

        $rows = $page->partyRows();
        $mixed = $this->rowOf($rows, $this->party['mixed']);
        $this->assertStringContainsString($this->weight(22), $mixed['gweight']);
        $this->assertStringContainsString($this->weight(17.8), $mixed['pweight']);
        $this->assertStringContainsString($this->amount(200), $mixed['currencysales']);
        // the gold-only party has nothing on Silver
        $this->assertNotContains($this->party['gold'], array_column($rows, '_detail'));

        // the report tabs, the drill-downs and Print stay on Silver; the metal tabs stay on By Party
        foreach ($page->tabLinks() as $link) {
            $this->assertStringContainsString('metal='.$this->silverKey, $link['url']);
        }
        $this->assertStringContainsString('metal='.$this->silverKey, $page->detailUrl(SalesReportPartyDetail::class, $this->party['mixed']));
        $this->assertStringContainsString('metal='.$this->silverKey, $page->printUrl());
        foreach ($page->metalTabLinks() as $link) {
            $this->assertStringContainsString('tab=party', $link['url']);
        }

        // the salesman tab: Unfix grams of the silver lines; the Fix footer now adds up (0 here)
        $salesman = Livewire::actingAs($this->admin)
            ->test(SalesReport::class, ['tab' => 'salesman', 'metal' => $this->silverKey, 'filters' => $this->filters()])
            ->instance()->salesmanRows();
        $this->assertStringContainsString($this->weight(22), $this->rowOf($salesman, $this->salesman)['gweight']);
        $this->assertStringContainsString($this->amount(189 + 21), $this->rowOf($salesman, $this->salesman)['totalsales']);
        $this->assertStringContainsString($this->weight(0), end($salesman)['gweightfix']);

        // the purchaser tab and its footer (it showed 0.00 before)
        $purchaser = Livewire::actingAs($this->admin)
            ->test(PurchaseReport::class, ['tab' => 'purchaser', 'metal' => $this->silverKey, 'filters' => $this->filters()])
            ->assertSee('Purchase Report — TRM Silver')
            ->instance()->purchaserRows();
        $this->assertStringContainsString($this->weight(16), $this->rowOf($purchaser, $this->purchaser)['metalpurchase']);
        $this->assertStringContainsString($this->weight(16), end($purchaser)['metalpurchase']);
        $this->assertStringContainsString($this->amount(31.5), end($purchaser)['totalpurchase']);

        // By Item: only the silver item
        $items = Livewire::actingAs($this->admin)
            ->test(SalesReport::class, ['tab' => 'item', 'metal' => $this->silverKey, 'filters' => $this->filters()])
            ->instance()->itemRows();
        $this->assertSame([$this->item['silver']], array_values(array_unique(array_filter(array_column($items, '_detail')))));
    }

    public function test_the_detail_pages_carry_the_metal_and_filter_their_lines(): void
    {
        // a user of every branch (the party drill-down compares the branch with the PARTY id, a legacy quirk)
        $this->admin->branch = 0;

        $party =Livewire::withQueryParams(['id' => $this->party['mixed'], 'metal' => 'gold'] + ['filters' => $this->filters()])
            ->actingAs($this->admin)
            ->test(SalesReportPartyDetail::class)
            ->assertSee('Sales Report By Party Detail — Gold');
        $rows = $party->instance()->rows();
        $this->assertSame([$this->doc['B'], $this->doc['C']], array_values(array_filter(array_column($rows, '_invoice'))));
        $this->assertStringContainsString($this->weight(13), end($rows)['gweight']);
        $this->assertStringContainsString('metal=gold', $party->instance()->printUrl());

        $branch = Livewire::withQueryParams(['id' => $this->branch, 'metal' => $this->silverKey, 'filters' => $this->filters()])
            ->actingAs($this->admin)
            ->test(SalesReportBranchDetail::class);
        $this->assertSame([$this->doc['B'], $this->doc['C']], array_values(array_filter(array_column($branch->instance()->rows(), '_invoice'))));

        // an item drill-down: the gold item has no lines on Silver, the silver item shows its LINE's grams
        $this->assertSame([], array_filter(array_column(Livewire::withQueryParams(['id' => $this->item['gold'], 'metal' => $this->silverKey, 'filters' => $this->filters()])
            ->actingAs($this->admin)->test(SalesReportItemDetail::class)->instance()->rows(), '_invoice')));
        $silverItem = Livewire::withQueryParams(['id' => $this->item['silver'], 'metal' => $this->silverKey, 'filters' => $this->filters()])
            ->actingAs($this->admin)->test(SalesReportItemDetail::class)->instance()->rows();
        $this->assertStringContainsString($this->weight(22), end($silverItem)['gweight']);

        $bills = Livewire::withQueryParams(['id' => $this->party['mixed'], 'metal' => $this->silverKey, 'filters' => $this->filters()])
            ->actingAs($this->admin)
            ->test(PurchaseReportPartyDetail::class)
            ->instance()->rows();
        $this->assertStringContainsString($this->weight(16), end($bills)['metalpurchase']);
    }

    // ------------------------------------------------------------------ Classic

    public function test_the_classic_pages_have_the_metal_tabs(): void
    {
        $dates = 'fromdate=10/05/2031&todate=10/05/2031';

        $all = $this->get('/salesreportbyparty?'.$dates)->assertOk()
            ->assertSee('All metals')
            ->assertSee('metal='.$this->silverKey, false)
            ->assertDontSee('G.Weight Amount');
        $this->assertStringContainsString($this->amount(300), $all->getContent());

        $this->get('/salesreportbyparty?'.$dates.'&metal='.$this->silverKey)->assertOk()
            ->assertSee('Sales Report By Party — TRM Silver')
            ->assertSee('G.Weight Amount')
            ->assertSee($this->weight(17.8))
            ->assertSee(TradeReportMetal::NOTE)
            ->assertSee('/salesreportbypartydetail?id='.$this->party['mixed'].'&amp;metal='.$this->silverKey, false)
            ->assertDontSee('/salesreportbypartydetail?id='.$this->party['gold'].'&', false);

        // a branch user is sent to his branch's detail page on the same tab
        $this->get('/salesreportbybranch?metal='.$this->silverKey)
            ->assertRedirect('/salesreportbybranchdetail?id='.$this->branch.'&metal='.$this->silverKey);
        $this->get('/salesreportbybranchdetail?id='.$this->branch.'&'.$dates.'&metal='.$this->silverKey)->assertOk()
            ->assertSee($this->weight(22));

        $this->get('/salesreportbyitem?'.$dates.'&metal='.$this->silverKey)->assertOk()
            ->assertSee('/salesreportbyitemdetail?id='.$this->item['silver'].'&amp;metal='.$this->silverKey, false)
            ->assertDontSee('/salesreportbyitemdetail?id='.$this->item['gold'], false);

        $this->get('/salesreportbysalesman?'.$dates)->assertOk()->assertDontSee('G.Weight Amount Unfix');

        $this->get('/purchasereportbyparty?'.$dates.'&metal='.$this->silverKey)->assertOk()
            ->assertSee('Purchase Report By Party — TRM Silver')
            ->assertSee($this->weight(16));
        $this->get('/purchasereportbyparty?'.$dates)->assertOk()->assertDontSee('Metal Amount');

        // the purchaser footer shows the purchase totals (it printed 0.00 before)
        $this->get('/purchasereportbypurchaser?'.$dates.'&metal='.$this->silverKey)->assertOk()
            ->assertSee($this->amount(31.5));
        $this->get('/purchasereportbyitem?'.$dates.'&metal='.$this->silverKey)->assertOk()
            ->assertDontSee('/purchasereportbyitemdetail?id='.$this->item['gold'].'&', false);

        // a user of every branch (the party drill-down compares the branch with the PARTY id, a legacy quirk)
        $this->admin->branch = 0;
        $this->get('/salesreportbypartydetail?id='.$this->party['mixed'].'&'.$dates.'&metal=gold')->assertOk()
            ->assertSee('Sales Report By Party Detail — Gold')
            ->assertSee($this->weight(13));
    }
}

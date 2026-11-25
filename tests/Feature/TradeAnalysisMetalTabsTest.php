<?php

namespace Tests\Feature;

use App\Filament\Pages\Reports\PurchaseReport;
use App\Filament\Pages\Reports\SalesReport;
use App\Models\User;
use App\Services\MetalRates;
use App\Services\PurchaseAnalysisService as Purchases;
use App\Services\SalesAnalysisService as Sales;
use App\Services\TradeAnalysis;
use App\Support\BalanceCache;
use App\Support\Metal;
use Filament\Facades\Filament;
use Illuminate\Support\Facades\DB;
use Livewire\Livewire;
use ReflectionProperty;
use Tests\Concerns\InsertsLegacyRows;
use Tests\TestCase;

/**
 * The metal tabs of the trade analysis tabs of the Sales / Purchase Report (TradeAnalysis with a
 * ?int $metal, the Classic TradeAnalysisController pages and the Filament AnalysisTabs), on two
 * branches of their own:
 *
 *  - "TAM Mixed" trades Gold and "TAM Silver": a Fix invoice of a gold line (10 g, metal 3,000 +
 *    making 500) and a silver line (100 g, metal 350 + making 50), an Unfix invoice of gold (5 g,
 *    making 200), a Fix bill of gold (20 g, metal 6,000 + making 400) and silver (200 g, metal 700 +
 *    making 100), and one barcoded piece of each metal in stock from that bill;
 *  - "TAM Gold" trades Gold only: the same documents with gold lines only.
 *
 * All metals (null) must keep the figures of before the metal types, a metal tab sums only its lines,
 * and on Gold-only data the Gold tab equals All metals exactly.
 *
 * Runs against the development MySQL database inside a transaction that is always rolled back.
 */
class TradeAnalysisMetalTabsTest extends TestCase
{
    use InsertsLegacyRows;

    private const DATE = '2032-05-10';

    private int $mixed;

    private int $goldOnly;

    private int $silver;

    /** @var array<string, int> */
    private array $item = [];

    /** @var array<string, int> */
    private array $party = [];

    /** @var array<string, int> */
    private array $doc = [];

    private User $admin;

    protected function setUp(): void
    {
        parent::setUp();

        DB::beginTransaction();
        BalanceCache::flush();

        $this->mixed = $this->row('tbl_branch', ['name' => 'TAM Mixed']);
        $this->goldOnly = $this->row('tbl_branch', ['name' => 'TAM Gold']);
        $this->silver = $this->row('tbl_metal_type', ['name' => 'TAM Silver', 'rate' => 3.5]);
        DB::table('tbl_branch_metal_type')->insert([
            ['branch_id' => $this->mixed, 'metal_type_id' => Metal::GOLD],
            ['branch_id' => $this->mixed, 'metal_type_id' => $this->silver],
            ['branch_id' => $this->goldOnly, 'metal_type_id' => Metal::GOLD],
        ]);
        Metal::flush();

        $this->item = [
            'gold' => $this->row('tbl_item', ['item_code' => 'TAM-G22', 'description' => 'TAM gold', 'karat' => '22', 'standard_purity' => 0.92, 'actual_purity' => 0.92, 'barcodeable' => 2, 'metal_type_id' => Metal::GOLD]),
            'silver' => $this->row('tbl_item', ['item_code' => 'TAM-S925', 'description' => 'TAM silver', 'karat' => '925', 'standard_purity' => 0.925, 'actual_purity' => 0.925, 'barcodeable' => 2, 'metal_type_id' => $this->silver]),
        ];
        $this->party = [
            'customer' => $this->row('tbl_party', ['party_name' => 'TAM Customer', 'contact_number' => 'TAM-C', 'currency' => 1, 'nationality' => 'TAM-Land']),
            'supplier' => $this->row('tbl_party', ['party_name' => 'TAM Supplier', 'contact_number' => 'TAM-S', 'currency' => 1]),
        ];

        foreach ([$this->mixed => 'mixed', $this->goldOnly => 'gold'] as $branch => $key) {
            $silver = $key === 'mixed';
            // [item, qty, gweight, pweight, making, subtotal]
            $this->doc[$key.'_fix'] = $this->document('tbl_invoice', 'tbl_invoice_details', 'invoice_id', ['invoicetype' => 2, 'invoicetax' => 1, 'party' => $this->party['customer']], $branch, [
                ['gold', 1, 10, 9.2, 500, 3500],
                ...($silver ? [['silver', 1, 100, 92.5, 50, 400]] : []),
            ]);
            $this->doc[$key.'_unfix'] = $this->document('tbl_invoice', 'tbl_invoice_details', 'invoice_id', ['invoicetype' => 1, 'invoicetax' => 1, 'party' => $this->party['customer']], $branch, [
                ['gold', 1, 5, 4.6, 200, 1500],
            ]);
            $this->doc[$key.'_bill'] = $this->document('tbl_bill', 'tbl_bill_details', 'bill_id', ['billtype' => 2, 'billtax' => 1, 'party' => $this->party['supplier']], $branch, [
                ['gold', 1, 20, 18.4, 400, 6400],
                ...($silver ? [['silver', 1, 200, 185, 100, 800]] : []),
            ]);
        }

        // one barcoded piece of each metal in stock at the mixed branch, from the mixed bill
        foreach (['gold' => [12, 11, 10], 'silver' => [50, 46, 1]] as $metal => [$g, $p, $making]) {
            $this->row('tbl_item_barcode', ['barcode' => 'TAM-BC-'.$metal, 'item_id' => $this->item[$metal], 'gweight' => $g, 'pweight' => $p, 'unitmaking' => $making,
                'available' => 0, 'layaway' => 0, 'in_type' => 1, 'in_ref_id' => $this->doc['mixed_bill'], 'branch' => $this->mixed]);
        }

        // the admin, seeing the mixed branch only (not saved)
        $this->admin = User::where('role', 1)->firstOrFail();
        $this->admin->branch = $this->mixed;
    }

    protected function tearDown(): void
    {
        DB::rollBack();
        BalanceCache::flush();
        Metal::flush();
        (new ReflectionProperty(MetalRates::class, 'cache'))->setValue(null, null);

        parent::tearDown();
    }

    // ------------------------------------------------------------------ services

    public function test_all_metals_keeps_the_money_and_a_metal_tab_sums_only_its_lines(): void
    {
        foreach ([app(Sales::class), app(Purchases::class)] as $analysis) {
            $sales = $analysis instanceof Sales;
            $reports = fn (?int $metal): array => [
                'supplier' => $analysis->bySupplier(self::DATE, self::DATE, $this->mixed, $metal),
                'purity' => $analysis->byPurity(self::DATE, self::DATE, $this->mixed, $metal),
                'item' => $analysis->byItem(self::DATE, self::DATE, $this->mixed, metal: $metal),
                'month' => $analysis->byMonth(self::DATE, self::DATE, $this->mixed, metal: $metal),
                'party' => $analysis->byParty(self::DATE, self::DATE, $this->mixed, metal: $metal),
                'type' => $analysis->byPartyType(self::DATE, self::DATE, $this->mixed, $metal),
                'nationality' => $analysis->byNationality(self::DATE, self::DATE, $this->mixed, $metal),
                'documents' => $analysis->byDocument(self::DATE, self::DATE, $this->mixed, metal: $metal),
            ];
            $all = $reports(null);
            $gold = $reports(Metal::GOLD);
            $silver = $reports($this->silver);

            // All metals: every line, by hand (the old figures)
            [$metal, $making] = $sales ? [3000 + 350, 500 + 50 + 200] : [6000 + 700, 400 + 100];
            [$goldG, $silverG] = $sales ? [15.0, 100.0] : [20.0, 200.0];
            [$goldNet, $silverNet] = $sales ? [3000 + 500 + 200, 350 + 50] : [6000 + 400, 700 + 100];

            foreach ($all as $name => $report) {
                $this->assertEqualsWithDelta($metal + $making, $report['totals']['net'], 1e-9, $name);
                $this->assertEqualsWithDelta($goldNet, $gold[$name]['totals']['net'], 1e-9, $name);
                $this->assertEqualsWithDelta($silverNet, $silver[$name]['totals']['net'], 1e-9, $name);
                $this->assertEqualsWithDelta($goldG, $gold[$name]['totals']['gweight'], 1e-9, $name);
                $this->assertEqualsWithDelta($silverG, $silver[$name]['totals']['gweight'], 1e-9, $name);
            }

            // By Purity: by metal, then karat; the silver tab has its own purity only
            $this->assertSame([['22', Metal::GOLD, 'Gold'], ['925', $this->silver, 'TAM Silver']],
                array_map(fn ($r) => [$r['label'], $r['metal'], $r['metal_label']], $all['purity']['rows']));
            $this->assertSame(['925'], array_column($silver['purity']['rows'], 'label'));
            $this->assertEqualsWithDelta($sales ? 0.925 : 0.925, $silver['purity']['rows'][0]['purity'], 1e-9);

            // Fix documents: the mixed one on both tabs, its lines split; VAT / Amount stay the document's
            $fix = $this->doc['mixed_'.($sales ? 'fix' : 'bill')];
            $row = collect($silver['documents']['rows'])->firstWhere('id', $fix);
            $this->assertEqualsWithDelta($sales ? 350.0 : 700.0, $row['gold'], 1e-9);
            $this->assertEqualsWithDelta($sales ? 50.0 : 100.0, $row['making'], 1e-9);
            $this->assertSame(collect($all['documents']['rows'])->firstWhere('id', $fix)['value'], $row['value']);
            if ($sales) {
                // the Unfix invoice is gold only: not on the silver tab
                $this->assertSame([$fix], array_column($silver['documents']['rows'], 'id'));
            }

            // the karat filter of a tab offers that metal's karats only
            $this->assertArrayHasKey('925', $analysis->karatOptions($this->silver));
            $this->assertArrayNotHasKey('22', $analysis->karatOptions($this->silver));
            $this->assertArrayNotHasKey('925', $analysis->karatOptions(Metal::GOLD));
        }
    }

    public function test_on_gold_only_data_the_gold_tab_equals_all_metals(): void
    {
        foreach ([app(Sales::class), app(Purchases::class)] as $analysis) {
            foreach ([
                fn (?int $m) => $analysis->bySupplier(self::DATE, self::DATE, $this->goldOnly, $m),
                fn (?int $m) => $analysis->byPurity(self::DATE, self::DATE, $this->goldOnly, $m),
                fn (?int $m) => $analysis->byItem(self::DATE, self::DATE, $this->goldOnly, metal: $m),
                fn (?int $m) => $analysis->byMonth('2032-01-01', self::DATE, $this->goldOnly, measure: 'gweight', metal: $m),
                fn (?int $m) => $analysis->byParty(self::DATE, self::DATE, $this->goldOnly, metal: $m),
                fn (?int $m) => $analysis->byPartyType(self::DATE, self::DATE, $this->goldOnly, $m),
                fn (?int $m) => $analysis->byNationality(self::DATE, self::DATE, $this->goldOnly, $m),
                fn (?int $m) => $analysis->byDocument(self::DATE, self::DATE, $this->goldOnly, metal: $m),
                fn (?int $m) => $analysis->byDocument(self::DATE, self::DATE, $this->goldOnly, 2, 100.0, $m),
            ] as $i => $report) {
                $all = $report(null);
                $this->assertNotSame([], $all['rows'], 'report '.$i);
                $this->assertEquals($all, $report(Metal::GOLD), 'report '.$i);
            }
        }

        $purchases = app(Purchases::class);
        $this->assertEquals($purchases->barcodesByBill(self::DATE, self::DATE, $this->goldOnly, 2, 'all'), $purchases->barcodesByBill(self::DATE, self::DATE, $this->goldOnly, 2, 'all', Metal::GOLD));
    }

    public function test_stock_by_supplier_and_barcodes_by_metal(): void
    {
        $purchases = app(Purchases::class);

        $row = fn (array $report) => collect($report['rows'])->firstWhere('id', $this->party['supplier']);
        $all = $row($purchases->stockBySupplier($this->mixed));
        $gold = $row($purchases->stockBySupplier($this->mixed, null, Metal::GOLD));
        $silver = $row($purchases->stockBySupplier($this->mixed, null, $this->silver));

        $this->assertEqualsWithDelta(2.0, $all['qty'], 1e-9);
        $this->assertEqualsWithDelta(120.0 + 50.0, $all['making_cost'], 1e-9);
        $this->assertEquals([1.0, 12.0, 11.0, 120.0], [$gold['qty'], $gold['gweight'], $gold['pweight'], $gold['making_cost']]);
        $this->assertEquals([1.0, 50.0, 46.0, 50.0], [$silver['qty'], $silver['gweight'], $silver['pweight'], $silver['making_cost']]);

        $barcodes = fn (?int $metal) => array_column($purchases->barcodesByBill(self::DATE, self::DATE, $this->mixed, 2, 'stock', $metal)['rows'], 'barcode');
        $this->assertSame(['TAM-BC-gold', 'TAM-BC-silver'], $barcodes(null));
        $this->assertSame(['TAM-BC-silver'], $barcodes($this->silver));
        $this->assertSame(['TAM-BC-gold'], $barcodes(Metal::GOLD));
    }

    public function test_the_metal_value_label(): void
    {
        $this->assertSame('Metal Value', Sales::figureLabels()['gold']);
        $this->assertSame('Metal Value', Purchases::figureLabels()['gold']);
        $this->assertContains('gweight', TradeAnalysis::GRAM_FIGURES);
    }

    // ------------------------------------------------------------------ Classic

    public function test_the_classic_pages_have_metal_tabs(): void
    {
        $dates = 'fromdate=10/05/2032&todate=10/05/2032';
        $silverKey = 'metal-'.$this->silver;
        $w = fn (float $v) => number_format($v, (int) cfg('weight_accuracy')).' <b>g</b>';
        $a = fn (float $v) => number_format($v, (int) cfg('amount_accuracy'));

        // All metals: money only, the metal of each purity row, Metal Value
        $this->actingAs($this->admin)->get('/salesreportbypurity?'.$dates)
            ->assertOk()
            ->assertSee('metal-tabs', false)
            ->assertSee('All metals: money only')
            ->assertSee('<th>Metal Value</th>', false)
            ->assertDontSee('Gold Value')
            ->assertDontSee('<th>G.Weight</th>', false)
            ->assertSee('TAM Silver')
            ->assertSee($a(4100))
            ->assertSee('karat=925&amp;metal='.$silverKey, false);

        // the silver tab: only the silver lines, with their grams
        $this->actingAs($this->admin)->get('/salesreportbypurity?'.$dates.'&metal='.$silverKey)
            ->assertOk()
            ->assertSee('Sales Report By Purity — TAM Silver')
            ->assertSee('<th>TAM Silver Value</th>', false)
            ->assertSee('<th>G.Weight</th>', false)
            ->assertSee($w(100), false)
            ->assertDontSee('<td><b>22</b></td>', false)
            ->assertSee('<td><b>925</b></td>', false);

        $this->actingAs($this->admin)->get('/purchasereportbysupplier?'.$dates.'&metal=gold')
            ->assertOk()
            ->assertSee('Purchase Report By Supplier — Gold')
            ->assertSee($w(20), false)
            ->assertSee($a(6400));

        $this->actingAs($this->admin)->get('/salesreportbymonth?fromdate=01/05/2032&todate=10/05/2032&metal='.$silverKey)
            ->assertOk()
            ->assertSee('Sales Report By Month — TAM Silver')
            ->assertSee($a(400));

        $this->actingAs($this->admin)->get('/salesreportfixinvoices?'.$dates.'&metal='.$silverKey)
            ->assertOk()
            ->assertSee('Invoice #'.$this->doc['mixed_fix'])
            ->assertSee($a(350))
            // no VAT / Amount: the whole invoice's total (3,900 + 5 % VAT) is header money
            ->assertDontSee($a(4095));

        // header-only money: All metals only
        $this->actingAs($this->admin)->get('/salesreportexpensesbycustomer?'.$dates.'&metal='.$silverKey)
            ->assertOk()
            ->assertSee('listed on "All metals" only', false);

        $this->actingAs($this->admin)->get('/purchasereportstockbysupplier?metal='.$silverKey)
            ->assertOk()
            ->assertSee('TAM Supplier')
            ->assertSee($w(50), false);
    }

    // ------------------------------------------------------------------ Filament

    public function test_the_filament_tabs_have_metal_tabs(): void
    {
        Filament::setCurrentPanel(Filament::getPanel('admin'));
        $filters = ['fromdate' => self::DATE, 'todate' => self::DATE];
        $silverKey = 'metal-'.$this->silver;
        $a = fn (float $v) => number_format($v, (int) cfg('amount_accuracy'));

        Livewire::actingAs($this->admin)
            ->test(SalesReport::class, ['tab' => 'purity', 'filters' => $filters])
            ->assertOk()
            ->assertSee('All metals: money only')
            ->assertSee('Metal Value')
            ->assertDontSee('Gold Value')
            ->assertSee('TAM Silver')
            ->assertSee($a(4100));

        Livewire::actingAs($this->admin)
            ->test(SalesReport::class, ['tab' => 'purity', 'metal' => $silverKey, 'filters' => $filters])
            ->assertOk()
            ->assertSee('TAM Silver Value')
            ->assertSee('Only this metal')
            ->assertSee('0.925')
            ->assertSee($a(400))
            ->assertDontSee($a(4100));

        Livewire::actingAs($this->admin)
            ->test(PurchaseReport::class, ['tab' => 'supplier', 'metal' => 'gold', 'filters' => $filters])
            ->assertOk()
            ->assertSee('Gold Value')
            ->assertSee($a(6400));

        Livewire::actingAs($this->admin)
            ->test(SalesReport::class, ['tab' => 'fixinvoices', 'metal' => $silverKey, 'filters' => $filters])
            ->assertOk()
            ->assertSee('Invoice #'.$this->doc['mixed_fix'])
            ->assertSee($a(350));

        Livewire::actingAs($this->admin)
            ->test(SalesReport::class, ['tab' => 'expenses', 'metal' => $silverKey, 'filters' => $filters])
            ->assertOk()
            ->assertSee('belong to no metal');

        Livewire::actingAs($this->admin)
            ->test(PurchaseReport::class, ['tab' => 'stock', 'metal' => $silverKey])
            ->assertOk()
            ->assertSee('TAM Supplier');
    }

    /** A document of [item, qty, gweight, pweight, making, subtotal] lines on DATE, VAT 5 % on its subtotal. */
    private function document(string $header, string $details, string $parent, array $values, int $branch, array $lines): int
    {
        $subtotal = array_sum(array_column($lines, 5));
        $making = array_sum(array_column($lines, 4));

        $id = $this->row($header, $values + [
            'date' => self::DATE, 'currency' => 1, 'exchangerate' => 1, 'branch' => $branch,
            'totalquantity' => array_sum(array_column($lines, 1)), 'totalgweight' => array_sum(array_column($lines, 2)), 'totalpweight' => array_sum(array_column($lines, 3)),
            'subtotalmaking' => $making, 'totalmaking' => $making * 1.05, 'subtotal' => $subtotal, 'total' => $subtotal * 1.05,
        ]);

        foreach ($lines as [$item, $qty, $gweight, $pweight, $lineMaking, $lineSubtotal]) {
            $this->row($details, [
                // a non-barcoded invoice line stores its item id as item_details_id; a bill line has none
                $parent => $id, 'item_id' => $this->item[$item], ...($details === 'tbl_invoice_details' ? ['item_details_id' => $this->item[$item]] : []), 'quantity' => $qty, 'gweight' => $gweight, 'pweight' => $pweight,
                'unitmaking' => $lineMaking / $gweight, 'totalmaking' => $lineMaking, 'subtotal' => $lineSubtotal, 'total' => $lineSubtotal, 'branch' => $branch,
            ]);
        }

        return $id;
    }
}

<?php

namespace Tests\Feature;

use App\Filament\Pages\Reports\SalesReport;
use App\Models\PartyType;
use App\Models\User;
use App\Services\SalesAnalysisService as Sales;
use App\Services\TradingProfitService;
use Filament\Facades\Filament;
use Illuminate\Support\Facades\DB;
use Livewire\Livewire;
use Tests\Concerns\InsertsLegacyRows;
use Tests\TestCase;

/**
 * Sales By Supplier / By Purity / Item Summary on a branch and a date of their own.
 *
 * One Fix invoice sells a piece of every origin — bought from supplier A, bought from A and then
 * transferred between branches, taken in on a metal exchange with supplier B, opening stock, a
 * customer's sales return — and a non-barcoded line whose item_details_id (the item id) is also the
 * id of an unrelated barcode. An Unfix invoice sells another piece of A, a USD Fix invoice one of B.
 * Every figure below is worked out by hand from those lines, and the totals must equal the Sales
 * rows of the Profit & Loss Statement.
 *
 * Runs against the development MySQL database inside a transaction that is always rolled back:
 *
 *   APP_ENV=testing vendor/bin/phpunit --no-configuration tests/Feature/SalesAnalysisTest.php
 */
class SalesAnalysisTest extends TestCase
{
    use InsertsLegacyRows;

    private const BRANCH = 9;

    private const OTHER_BRANCH = 8;

    private const DATE = '2031-03-15';

    private const USD_RATE = 3.6725;

    /** @var array<string, int> */
    private array $party = [];

    /** @var array<string, int> */
    private array $item = [];

    /** @var array<string, int> */
    private array $type = [];

    /** @var array<string, int> the invoices on DATE and BRANCH */
    private array $invoice = [];

    protected function setUp(): void
    {
        parent::setUp();

        DB::beginTransaction();

        $this->documents();
    }

    protected function tearDown(): void
    {
        DB::rollBack();

        parent::tearDown();
    }

    public function test_by_supplier_traces_every_piece_to_the_document_it_came_in_with(): void
    {
        $report = app(Sales::class)->bySupplier(self::DATE, self::DATE, self::BRANCH);

        $this->assertSame(
            [
                // A: the bought piece, the transferred one and the Unfix one (making only)
                [$this->party['a'], 'SA Supplier A 0500', 3.0, 19.0, 17.48, 4500.0, 860.0, 5360.0],
                // B: the exchanged piece and the USD one at the invoice rate
                [$this->party['b'], 'SA Supplier B 0600', 2.0, 10.0, 7.5, 2367.25, 436.725, 2803.975],
                [Sales::OPENING, 'Opening stock (no supplier)', 1.0, 2.0, 1.5, 500.0, 100.0, 600.0],
                [Sales::SALES_RETURN, 'Customer returns (re-stocked)', 1.0, 1.0, 0.92, 300.0, 50.0, 350.0],
                [Sales::NON_BARCODED, 'Non-barcoded items (not traceable)', 3.0, 3.0, 2.64, 1200.0, 90.0, 1290.0],
            ],
            $this->shape($report['rows'], ['id', 'label', 'qty', 'gweight', 'pweight', 'gold', 'making', 'net'])
        );

        $this->assertEqualsWithDelta(10403.975, $report['totals']['net'], 1e-9);
        $this->assertEqualsWithDelta(5360 / 10403.975, $report['rows'][0]['share'], 1e-9);
        $this->assertEqualsWithDelta(860 / 19, $report['rows'][0]['making_per_g'], 1e-9);
    }

    public function test_by_purity_groups_by_karat_in_karat_order(): void
    {
        $report = app(Sales::class)->byPurity(self::DATE, self::DATE, self::BRANCH);

        $this->assertSame(
            [
                ['18', 3.0, 12.0, 9.0, 0.75, 2867.25, 536.725, 3403.975],
                ['21', 3.0, 3.0, 2.64, 0.88, 1200.0, 90.0, 1290.0],
                ['22', 4.0, 20.0, 18.4, 0.92, 4800.0, 910.0, 5710.0],
            ],
            $this->shape($report['rows'], ['label', 'qty', 'gweight', 'pweight', 'purity', 'gold', 'making', 'net'])
        );

        $this->assertEqualsWithDelta(10403.975, $report['totals']['net'], 1e-9);
    }

    public function test_item_summary_is_best_seller_first_and_narrows_to_a_supplier_or_karat(): void
    {
        $sales = app(Sales::class);

        $this->assertSame(
            [
                [$this->item['22'], 'SA-22-BC', '22', 4.0, 5710.0],
                [$this->item['18'], 'SA-18-BC', '18', 3.0, 3403.975],
                [$this->item['21'], 'SA-21-NB', '21', 3.0, 1290.0],
            ],
            $this->shape($sales->byItem(self::DATE, self::DATE, self::BRANCH)['rows'], ['id', 'label', 'karat', 'qty', 'net'])
        );

        $this->assertSame(
            [[$this->item['22'], 3.0, 5360.0]],
            $this->shape($sales->byItem(self::DATE, self::DATE, self::BRANCH, $this->party['a'])['rows'], ['id', 'qty', 'net'])
        );

        $this->assertSame(
            [[$this->item['18'], 2.0, 2803.975]],
            $this->shape($sales->byItem(self::DATE, self::DATE, self::BRANCH, $this->party['b'], '18')['rows'], ['id', 'qty', 'net'])
        );

        $this->assertSame(
            [[$this->item['18'], 1.0, 600.0]],
            $this->shape($sales->byItem(self::DATE, self::DATE, self::BRANCH, Sales::OPENING)['rows'], ['id', 'qty', 'net'])
        );

        $this->assertSame([], $sales->byItem(self::DATE, self::DATE, self::BRANCH, $this->party['a'], '18')['rows']);
    }

    public function test_by_month_compares_each_month_with_the_one_before_and_the_same_days_last_year(): void
    {
        $report = app(Sales::class)->byMonth('2031-02-01', self::DATE, self::BRANCH);

        $this->assertSame(
            [
                // February against all of January (500) and against February 2030 (nothing sold)
                ['2031-02', 'February 2031', '2031-02-01', '2031-02-28', 1100.0, 500.0, 1.2, 0.0, null],
                // 1–15 March against February, and against 1–15 March 2030 only: the 1,000 of the
                // 10th, not the 2,200 of the 20th
                ['2031-03', 'March 2031 (1–15)', '2031-03-01', self::DATE, 10403.975, 1100.0, 8.458159, 1000.0, 9.403975],
            ],
            $this->shape($report['rows'], ['id', 'label', 'from', 'to', 'net', 'previous', 'previous_change', 'last_year', 'last_year_change'])
        );

        $this->assertEqualsWithDelta(11503.975, $report['totals']['net'], 1e-9);
        $this->assertEqualsWithDelta(1000.0, $report['totals']['last_year'], 1e-9);
        $this->assertEqualsWithDelta(1100 / 11503.975, $report['rows'][0]['share'], 1e-9);
        $this->assertSame('new', Sales::changeLabel($report['rows'][0]['last_year_change'], $report['rows'][0]['net']));
        $this->assertSame('+120.0 %', Sales::changeLabel($report['rows'][0]['previous_change'], $report['rows'][0]['net']));
        $this->assertSame('−50.0 %', Sales::changeLabel(Sales::change(50.0, 100.0), 50.0));
        $this->assertSame('—', Sales::changeLabel(null, 0.0));
    }

    public function test_by_month_defaults_to_the_last_12_months(): void
    {
        $report = app(Sales::class)->byMonth(null, self::DATE, self::BRANCH);

        $this->assertSame('2030-04-01', $report['from']);
        $this->assertCount(12, $report['rows']);
        $this->assertSame('April 2030', $report['rows'][0]['label']);
        $this->assertSame('March 2031 (1–15)', $report['rows'][11]['label']);
        // the first row's previous month is the whole of March 2030
        $this->assertEqualsWithDelta(3200.0, $report['rows'][0]['previous'], 1e-9);
        $this->assertEqualsWithDelta(-1.0, $report['rows'][0]['previous_change'], 1e-9);
    }

    public function test_by_month_compares_one_supplier_on_another_figure(): void
    {
        $report = app(Sales::class)->byMonth('2031-02-01', self::DATE, self::BRANCH, $this->party['a'], null, 'gweight');

        $this->assertSame('gweight', $report['measure']);
        $this->assertSame(
            [
                ['2031-02', 2.0, 1.0, 1.0, 0.0, null],
                ['2031-03', 19.0, 2.0, 8.5, 2.0, 8.5],
            ],
            $this->shape($report['rows'], ['id', 'gweight', 'previous', 'previous_change', 'last_year', 'last_year_change'])
        );

        $this->assertSame([], app(Sales::class)->byMonth(self::DATE, '2031-03-01', self::BRANCH)['rows']);
    }

    public function test_by_customer_type_sums_the_customers_of_each_party_type(): void
    {
        $this->assertSame(
            [
                // the customer's Fix invoice (9,840) and Unfix invoice (160)
                [$this->type['walkin'], 'SA Walk-in', 1.0, 10000.0],
                [$this->type['trade'], 'SA Trade', 1.0, 403.975],
            ],
            $this->shape(app(Sales::class)->byPartyType(self::DATE, self::DATE, self::BRANCH)['rows'], ['id', 'label', 'parties', 'net'])
        );
    }

    public function test_profit_by_customer_sets_the_making_charged_against_the_making_cost(): void
    {
        $report = app(Sales::class)->byParty(self::DATE, self::DATE, self::BRANCH, null, 'making_profit');

        $this->assertSame(
            [
                // making 1,500; cost 200 + 75 + 240 (the pieces) + 30 (non-barcoded, 10 × 3) + 100 (the Unfix piece);
                // the opening and the returned piece carry no making
                [$this->party['customer'], 'SA Customer 0800', 'SA Walk-in', 2.0, 1500.0, 645.0, 855.0, 0.57],
                // 10 × 3.6725 charged, 5 × 2 cost
                [$this->party['business'], 'SA Business 0900', 'SA Trade', 1.0, 36.725, 10.0, 26.725, 0.727706],
            ],
            $this->shape($report['rows'], ['id', 'label', 'type', 'documents', 'making', 'making_cost', 'making_profit', 'margin'])
        );

        // the same making cost as the Profit & Loss Statement's Sales rows (Fix + Unfix)
        $pnl = app(TradingProfitService::class)->summary(self::DATE, self::DATE, self::BRANCH);
        $cost = array_sum(array_map(fn (array $row) => $row['making_cost'], array_filter($pnl['sell']['rows'], fn (array $row) => $row['label'] === 'Sales')));
        $this->assertEqualsWithDelta(655.0, $cost, 1e-9);
        $this->assertEqualsWithDelta($cost, $report['totals']['making_cost'], 1e-9);

        $this->assertSame(
            [$this->party['business']],
            array_column(app(Sales::class)->byParty(self::DATE, self::DATE, self::BRANCH, $this->type['trade'])['rows'], 'id')
        );
    }

    public function test_expenses_by_customer_lists_the_expense_cheques_paid_to_customers(): void
    {
        $report = app(Sales::class)->expensesByParty(self::DATE, self::DATE, self::BRANCH);

        // supplier A never bought (not a customer); the income line and the cheque without a party are no customer expense
        $this->assertSame(
            [
                [$this->party['business'], 'SA Business 0900', 1.0, 367.25, 0.0, 367.25],
                [$this->party['customer'], 'SA Customer 0800', 1.0, 300.0, 15.0, 315.0],
            ],
            $this->shape($report['rows'], ['id', 'label', 'cheques', 'amount', 'vat', 'total'])
        );
        $this->assertEqualsWithDelta(667.25, $report['totals']['amount'], 1e-9);
    }

    public function test_fix_and_unfix_invoices_list_one_row_per_invoice(): void
    {
        $sales = app(Sales::class);

        $this->assertSame(
            [
                // gold 3,000 + 1,500 + 2,000 + 500 + 300 + 1,200; making 1,340; no VAT (not a taxable invoice)
                [$this->invoice['fix'], 'Fix', 8.0, 29.0, 24.86, 8500.0, 1340.0, 0.0, 9840.0, 6000.0, 4000.0],
                [$this->invoice['usd'], 'Fix', 1.0, 2.0, 1.5, 367.25, 36.725, 0.0, 403.975, 0.0, 0.0],
            ],
            $this->shape($sales->byDocument(self::DATE, self::DATE, self::BRANCH, 2)['rows'], ['id', 'fix', 'qty', 'gweight', 'pweight', 'gold', 'making', 'vat', 'value', 'received', 'cash'])
        );

        // Unfix: no gold value, and its amount is its making (160), not its line subtotal
        $this->assertSame(
            [[$this->invoice['unfix'], 'Unfix', 0.0, 160.0, 160.0]],
            $this->shape($sales->byDocument(self::DATE, self::DATE, self::BRANCH, 1)['rows'], ['id', 'fix', 'gold', 'making', 'value'])
        );
    }

    public function test_over_a_threshold_lists_the_big_invoices_with_the_customer_kyc_details(): void
    {
        $sales = app(Sales::class);

        $this->assertSame(
            [[$this->invoice['fix'], 'SA Customer 0800', 'SA-Land A', 'SA-P-1', 'SA Resident', 9840.0, 4000.0]],
            $this->shape($sales->byDocument(self::DATE, self::DATE, self::BRANCH, null, 5000)['rows'], ['id', 'label', 'nationality', 'pid', 'residence', 'value', 'cash'])
        );
        $this->assertSame([], $sales->byDocument(self::DATE, self::DATE, self::BRANCH, null, 55000)['rows']);
    }

    public function test_repeat_customers_are_those_with_at_least_n_invoices(): void
    {
        $sales = app(Sales::class);

        $this->assertSame(
            [[$this->party['customer'], 'SA Customer 0800', 'SA-Land A', 2.0, self::DATE, self::DATE, 10000.0, 5000.0]],
            $this->shape($sales->byParty(self::DATE, self::DATE, self::BRANCH, null, 'documents', 2)['rows'], ['id', 'label', 'nationality', 'documents', 'first', 'last', 'net', 'average'])
        );

        $this->assertSame(
            [$this->party['business']],
            array_column($sales->byParty(self::DATE, self::DATE, self::BRANCH, null, 'documents', 1, 'SA-Land B')['rows'], 'id')
        );
    }

    public function test_by_nationality_sums_the_customers_of_each_nationality(): void
    {
        $this->assertSame(
            [
                ['SA-Land A', 1.0, 2.0, 10000.0],
                ['SA-Land B', 1.0, 1.0, 403.975],
            ],
            $this->shape(app(Sales::class)->byNationality(self::DATE, self::DATE, self::BRANCH)['rows'], ['label', 'parties', 'documents', 'net'])
        );
    }

    public function test_the_totals_equal_the_sales_rows_of_the_profit_and_loss(): void
    {
        $pnl = app(TradingProfitService::class)->summary(self::DATE, self::DATE, self::BRANCH);
        $sales = array_sum(array_map(
            fn (array $row) => $row['total'],
            array_filter($pnl['sell']['rows'], fn (array $row) => $row['label'] === 'Sales')
        ));

        foreach (['bySupplier', 'byPurity', 'byItem'] as $report) {
            $this->assertEqualsWithDelta($sales, app(Sales::class)->{$report}(self::DATE, self::DATE, self::BRANCH)['totals']['net'], 1e-6, $report);
        }
    }

    public function test_the_supplier_filter_lists_every_party_that_supplied_a_piece(): void
    {
        $options = app(Sales::class)->supplierOptions();

        $this->assertSame('SA Supplier A 0500', $options[$this->party['a']]);
        $this->assertSame('SA Supplier B 0600', $options[$this->party['b']]);
        $this->assertArrayNotHasKey($this->party['customer'], $options);
        $this->assertSame(array_keys(Sales::NO_SUPPLIER), array_slice(array_keys($options), -4));
    }

    public function test_the_classic_pages_render_the_reports(): void
    {
        $admin = User::where('role', 1)->firstOrFail();
        $dates = 'fromdate=15/03/2031&todate=15/03/2031';

        $this->actingAs($admin)
            ->get('/salesreportbysupplier?'.$dates)
            ->assertOk()
            ->assertSee('SA Supplier A 0500')
            ->assertSee('5,360.00')
            ->assertSee('SA Supplier C 0700')
            ->assertSee('salesreportbyitemsummary?fromdate=15%2F03%2F2031&amp;todate=15%2F03%2F2031&amp;supplier='.$this->party['a'], false);

        $this->actingAs($admin)
            ->get('/salesreportbypurity?'.$dates.'&metal=gold')
            ->assertOk()
            ->assertSee('0.880')
            ->assertSee('salesreportbyitemsummary?fromdate=15%2F03%2F2031&amp;todate=15%2F03%2F2031&amp;karat=22', false);

        $this->actingAs($admin)
            ->get('/salesreportbyitemsummary?'.$dates.'&supplier='.$this->party['a'])
            ->assertOk()
            // the item cells: the layout's global modals list every non-barcoded item anyway
            ->assertSee('<td><b>SA-22-BC</b></td>', false)
            ->assertDontSee('<td><b>SA-18-BC</b></td>', false)
            ->assertSee('salesreportbyitemdetail?id='.$this->item['22'], false);

        // supplier A's 1–15 March (5,360.00) against its February (1,100.00) and its 1–15 March 2030 (1,000.00)
        $this->actingAs($admin)
            ->get('/salesreportbymonth?fromdate=01/02/2031&todate=15/03/2031&supplier='.$this->party['a'])
            ->assertOk()
            ->assertSee('March 2031 (1–15)')
            ->assertSee('+387.3 %')
            ->assertSee('+436.0 %')
            ->assertSee('salesreportbyitemsummary?fromdate=01%2F03%2F2031&amp;todate=15%2F03%2F2031&amp;supplier='.$this->party['a'], false);

        // every branch here: the other branch's invoice adds 10.00 of making (no cost) to the customer
        $this->actingAs($admin)
            ->get('/salesreportprofitbycustomer?'.$dates)
            ->assertOk()
            ->assertSee('<td><b>SA Customer 0800</b></td>', false)
            ->assertSee('865.00')
            ->assertSee('salesreportbypartydetail?id='.$this->party['customer'], false);

        $this->actingAs($admin)
            ->get('/salesreportbycustomertype?'.$dates)
            ->assertOk()
            ->assertSee('SA Walk-in')
            ->assertSee('10,100.00')
            ->assertSee('salesreportprofitbycustomer?fromdate=15%2F03%2F2031&amp;todate=15%2F03%2F2031&amp;type='.$this->type['walkin'], false);

        $this->actingAs($admin)
            ->get('/salesreportexpensesbycustomer?'.$dates)
            ->assertOk()
            ->assertSee('<td><b>SA Business 0900</b></td>', false)
            ->assertSee('367.25')
            ->assertDontSee('<td><b>SA Supplier A 0500</b></td>', false);

        $this->actingAs($admin)
            ->get('/salesreportover55000?'.$dates.'&threshold=5000')
            ->assertOk()
            ->assertSee('SA-P-1')
            ->assertSee('4,000.00')
            ->assertSee('viewinvoice?id='.$this->invoice['fix'], false);

        $this->actingAs($admin)
            ->get('/salesreportfixinvoices?'.$dates)
            ->assertOk()
            ->assertSee('Invoice #'.$this->invoice['usd'])
            ->assertDontSee('Invoice #'.$this->invoice['unfix'].'<');

        $this->actingAs($admin)
            ->get('/salesreportrepeatcustomers?'.$dates)
            ->assertOk()
            ->assertSee('<td><b>SA Customer 0800</b></td>', false)
            ->assertDontSee('<td><b>SA Business 0900</b></td>', false);

        $this->actingAs($admin)
            ->get('/salesreportbynationality?'.$dates)
            ->assertOk()
            ->assertSee('SA-Land A')
            ->assertSee('salesreportrepeatcustomers?fromdate=15%2F03%2F2031&amp;todate=15%2F03%2F2031&amp;nationality=SA-Land+B&amp;mininvoices=1', false);
    }

    public function test_the_filament_tabs_render_the_reports(): void
    {
        $admin = User::where('role', 1)->firstOrFail();
        Filament::setCurrentPanel(Filament::getPanel('admin'));
        $filters = ['fromdate' => self::DATE, 'todate' => self::DATE];

        Livewire::actingAs($admin)
            ->test(SalesReport::class, ['tab' => 'supplier', 'filters' => $filters])
            ->assertOk()
            ->assertSee('SA Supplier A 0500')
            ->assertSee('Customer returns (re-stocked)')
            ->assertSee('5,360.00');

        Livewire::actingAs($admin)
            ->test(SalesReport::class, ['tab' => 'purity', 'metal' => 'gold', 'filters' => $filters])
            ->assertOk()
            ->assertSee('0.920');

        // February's 2 g against January's 1 g
        Livewire::actingAs($admin)
            ->test(SalesReport::class, ['tab' => 'month', 'metal' => 'gold', 'filters' => ['fromdate' => '2031-02-01', 'todate' => self::DATE, 'measure' => 'gweight']])
            ->assertOk()
            ->assertSee('compared on G.Weight')
            ->assertSee('March 2031 (1–15)')
            ->assertSee('+100.0 %');

        Livewire::actingAs($admin)
            ->test(SalesReport::class, ['tab' => 'profit', 'filters' => $filters])
            ->assertOk()
            ->assertSee('making charged − making cost of the pieces sold')
            ->assertSee('SA Customer 0800')
            ->assertSee('865.00');

        Livewire::actingAs($admin)
            ->test(SalesReport::class, ['tab' => 'partytype', 'filters' => $filters])
            ->assertOk()
            ->assertSee('SA Trade');

        Livewire::actingAs($admin)
            ->test(SalesReport::class, ['tab' => 'expenses', 'filters' => $filters])
            ->assertOk()
            ->assertSee('SA Business 0900')
            ->assertSee('367.25');

        Livewire::actingAs($admin)
            ->test(SalesReport::class, ['tab' => 'over55k', 'filters' => $filters + ['threshold' => 5000]])
            ->assertOk()
            ->assertSee('SA-P-1')
            ->assertSee('4,000.00');

        Livewire::actingAs($admin)
            ->test(SalesReport::class, ['tab' => 'fixinvoices', 'filters' => $filters])
            ->assertOk()
            ->assertSee('Invoice #'.$this->invoice['usd']);

        Livewire::actingAs($admin)
            ->test(SalesReport::class, ['tab' => 'repeat', 'filters' => $filters])
            ->assertOk()
            ->assertSee('SA Customer 0800');

        Livewire::actingAs($admin)
            ->test(SalesReport::class, ['tab' => 'nationality', 'filters' => $filters])
            ->assertOk()
            ->assertSee('SA-Land B');

        Livewire::actingAs($admin)
            ->test(SalesReport::class, ['tab' => 'zerorated', 'filters' => $filters])
            ->assertOk()
            // none of these invoices is taxable, so each is zero rated whole (the mixed case is in VatRegisterTest)
            ->assertSee('Tax-free invoice')
            ->assertSee('Invoice #'.$this->invoice['fix']);

        Livewire::actingAs($admin)
            ->test(SalesReport::class, ['tab' => 'itemsummary', 'filters' => $filters + ['karat' => '21']])
            ->assertOk()
            ->assertSee('SA-21-NB')
            ->assertDontSee('SA-22-BC')
            ->assertSee('Karat: 21');
    }

    // ------------------------------------------------------------------ data

    private function documents(): void
    {
        $this->type = [
            'walkin' => $this->row('tbl_party_type', ['name' => 'SA Walk-in']),
            'trade' => $this->row('tbl_party_type', ['name' => 'SA Trade']),
        ];
        PartyType::flush();

        $this->party = [
            'a' => $this->row('tbl_party', ['party_name' => 'SA Supplier A', 'contact_number' => '0500', 'currency' => 1]),
            'b' => $this->row('tbl_party', ['party_name' => 'SA Supplier B', 'contact_number' => '0600', 'currency' => 1]),
            'c' => $this->row('tbl_party', ['party_name' => 'SA Supplier C', 'contact_number' => '0700', 'currency' => 1]),
            'customer' => $this->row('tbl_party', ['party_name' => 'SA Customer', 'contact_number' => '0800', 'currency' => 1, 'type' => $this->type['walkin'], 'nationality' => 'SA-Land A', 'pid' => 'SA-P-1', 'resedentialstatus' => 'SA Resident']),
            'business' => $this->row('tbl_party', ['party_name' => 'SA Business', 'contact_number' => '0900', 'currency' => 1, 'type' => $this->type['trade'], 'nationality' => 'SA-Land B']),
        ];

        $this->item = [
            '22' => $this->row('tbl_item', ['item_code' => 'SA-22-BC', 'description' => 'SA 22K ring', 'karat' => '22', 'standard_purity' => 0.92, 'actual_purity' => 0.92, 'barcodeable' => 1, 'taxable' => 1]),
            '18' => $this->row('tbl_item', ['item_code' => 'SA-18-BC', 'description' => 'SA 18K chain', 'karat' => '18', 'standard_purity' => 0.75, 'actual_purity' => 0.75, 'barcodeable' => 1, 'taxable' => 1]),
            '21' => $this->row('tbl_item', ['item_code' => 'SA-21-NB', 'description' => 'SA 21K loose', 'karat' => '21', 'standard_purity' => 0.88, 'actual_purity' => 0.88, 'barcodeable' => 2, 'taxable' => 1]),
        ];

        $billA = $this->row('tbl_bill', ['party' => $this->party['a'], 'billtype' => 2, 'date' => '2031-01-10', 'branch' => self::OTHER_BRANCH]);
        $billC = $this->row('tbl_bill', ['party' => $this->party['c'], 'billtype' => 2, 'date' => '2031-01-10', 'branch' => self::OTHER_BRANCH]);
        $exchangeB = $this->row('tbl_exchange_metal', ['party' => $this->party['b'], 'date' => '2031-01-12', 'branch' => self::BRANCH]);

        // the making cost of a sold piece is its own unitmaking × gweight
        $bought = $this->barcode(1, $billA, '22', 'SA-P-0001', making: [20, 10]);
        // bought into the other branch, then transferred here under the same barcode
        $this->barcode(1, $billA, '22', 'SA-P-0002', self::OTHER_BRANCH);
        $transferred = $this->barcode(5, 777001, '22', 'SA-P-0002', making: [15, 5]);
        $exchanged = $this->barcode(3, $exchangeB, '18', 'SA-X-0001', making: [30, 8]);
        $opening = $this->barcode(4, 777002, '18', 'SA-O-0001');
        $returned = $this->barcode(7, 777003, '22', 'SA-R-0001');
        $unfixed = $this->barcode(1, $billA, '22', 'SA-P-0003', making: [25, 4]);
        $exchangedUsd = $this->barcode(3, $exchangeB, '18', 'SA-X-0002', making: [5, 2]);
        // …and of a non-barcoded line, the item + branch stock rate × the line gweight (10 × 3)
        $this->row('tbl_item_nonbarcode', ['item_id' => $this->item['21'], 'branch' => self::BRANCH, 'unitmaking' => 10, 'rem_gweight' => 50, 'rem_pweight' => 44, 'rem_qty' => 50]);
        $otherBranch = $this->barcode(1, $billC, '22', 'SA-C-0001', self::OTHER_BRANCH);
        $nextDay = $this->barcode(1, $billA, '22', 'SA-P-0004');

        // a non-barcoded line keeps its item id in item_details_id: make that id a barcode too, so
        // a join that does not look at tbl_item.barcodeable would hand the line to supplier C
        if (DB::table('tbl_item_barcode')->where('id', $this->item['21'])->doesntExist()) {
            $this->row('tbl_item_barcode', ['id' => $this->item['21'], 'in_type' => 1, 'in_ref_id' => $billC, 'item_id' => $this->item['22'], 'barcode' => 'SA-TRAP', 'branch' => self::BRANCH]);
        }

        // [item, item_details_id, qty, gweight, pweight, making, subtotal]
        $this->invoice['fix'] = $this->invoice(2, 1.0, self::DATE, self::BRANCH, [
            ['22', $bought, 1, 10, 9.2, 500, 3500],
            ['22', $transferred, 1, 5, 4.6, 200, 1700],
            ['18', $exchanged, 1, 8, 6, 400, 2400],
            ['18', $opening, 1, 2, 1.5, 100, 600],
            ['22', $returned, 1, 1, 0.92, 50, 350],
            ['21', $this->item['21'], 3, 3, 2.64, 90, 1290],
        ]);
        $this->invoice['unfix'] = $this->invoice(1, 1.0, self::DATE, self::BRANCH, [
            ['22', $unfixed, 1, 4, 3.68, 160, 1360],
        ]);
        $this->invoice['usd'] = $this->invoice(2, self::USD_RATE, self::DATE, self::BRANCH, [
            ['18', $exchangedUsd, 1, 2, 1.5, 10, 110],
        ], $this->party['business']);

        // received against the Fix invoice: 4,000 in cash and 2,000 by card; a payment out is not "received"
        foreach ([[2, 1, 4000], [2, 2, 2000], [1, 1, 999]] as [$type, $method, $amount]) {
            $this->row('tbl_transaction_currency', ['type' => $type, 'method' => $method, 'amount' => $amount, 'currency' => 1, 'party' => $this->party['customer'], 'invoiceidpaid' => $this->invoice['fix'], 'date' => self::DATE, 'branch' => self::BRANCH]);
        }

        // expense cheques: to the customer (300 + 15 VAT), to the business in USD (100), to supplier A,
        // who never bought (not a customer), and two that are no customer expense at all
        $bank = $this->row('tbl_account', ['name' => 'SA Bank', 'type' => 1, 'currency' => 1]);
        $expense = $this->row('tbl_account', ['name' => 'SA Delivery', 'type' => 2, 'currency' => 1]);
        $income = $this->row('tbl_account', ['name' => 'SA Other income', 'type' => 4, 'currency' => 1]);
        $this->cheque($this->party['customer'], $bank, [[$expense, 300, 15]]);
        $this->cheque($this->party['business'], $bank, [[$expense, 100, 0]], self::USD_RATE);
        $this->cheque($this->party['a'], $bank, [[$expense, 500, 0]]);
        $this->cheque($this->party['customer'], $bank, [[$income, 999, 0]]);
        $this->cheque(0, $bank, [[$expense, 777, 0]]);

        // outside the branch / the date: never counted on BRANCH and DATE
        $this->invoice(2, 1.0, self::DATE, self::OTHER_BRANCH, [['22', $otherBranch, 1, 1, 0.92, 10, 100]]);
        $this->invoice(2, 1.0, '2031-03-16', self::BRANCH, [['22', $nextDay, 1, 1, 0.92, 10, 100]]);

        // the months around DATE, all pieces of A: January, February, and March a year earlier —
        // once within 1–15 March, once after it
        $this->invoice(2, 1.0, '2031-01-20', self::BRANCH, [['22', $this->barcode(1, $billA, '22', 'SA-P-0101'), 1, 1, 0.92, 50, 500]]);
        $this->invoice(2, 1.0, '2031-02-10', self::BRANCH, [['22', $this->barcode(1, $billA, '22', 'SA-P-0102'), 1, 2, 1.84, 100, 1100]]);
        $this->invoice(2, 1.0, '2030-03-10', self::BRANCH, [['22', $this->barcode(1, $billA, '22', 'SA-P-0103'), 1, 2, 1.84, 100, 1000]]);
        $this->invoice(2, 1.0, '2030-03-20', self::BRANCH, [['22', $this->barcode(1, $billA, '22', 'SA-P-0104'), 1, 5, 4.6, 200, 2200]]);
    }

    /** A sold piece; $making = [unitmaking, gweight] of the piece. */
    private function barcode(int $inType, int $inRef, string $karat, string $barcode, int $branch = self::BRANCH, array $making = [0, 0]): int
    {
        return $this->row('tbl_item_barcode', [
            'in_type' => $inType,
            'in_ref_id' => $inRef,
            'item_id' => $this->item[$karat],
            'barcode' => $barcode,
            'branch' => $branch,
            'available' => 1,
            'out_type' => 2,
            'unitmaking' => $making[0],
            'gweight' => $making[1],
        ]);
    }

    /** An expense cheque drawn on $bank on DATE; $lines = [[account charged, VAT-free amount, VAT]]. */
    private function cheque(int $party, int $bank, array $lines, float $rate = 1.0): void
    {
        $id = $this->row('tbl_expense_main', ['date' => self::DATE, 'party' => $party, 'expense_account' => $bank, 'currency' => 1, 'exchangerate' => $rate, 'branch' => self::BRANCH]);

        foreach ($lines as [$account, $amount, $vat]) {
            // the account charged is `bank_account`, the bank `expense_account` (named backwards)
            $this->row('tbl_expense', [
                'expense_id' => $id, 'date' => self::DATE, 'party' => $party, 'currency' => 1, 'exchangerate' => $rate,
                'expense_account' => $bank, 'bank_account' => $account, 'subtotal' => $amount, 'vat' => $vat, 'total' => $amount + $vat,
            ]);
        }
    }

    /** An invoice whose header carries the sums of its lines, as InvoiceSaver writes them. */
    private function invoice(int $type, float $rate, string $date, int $branch, array $lines, ?int $party = null): int
    {
        $id = $this->row('tbl_invoice', [
            'invoicetype' => $type,
            'date' => $date,
            'party' => $party ?? $this->party['customer'],
            'currency' => 1,
            'exchangerate' => $rate,
            'totalquantity' => array_sum(array_column($lines, 2)),
            'totalgweight' => array_sum(array_column($lines, 3)),
            'totalpweight' => array_sum(array_column($lines, 4)),
            'subtotalmaking' => array_sum(array_column($lines, 5)),
            'totalmaking' => array_sum(array_column($lines, 5)),
            'subtotal' => array_sum(array_column($lines, 6)),
            'total' => array_sum(array_column($lines, 6)),
            'branch' => $branch,
        ]);

        foreach ($lines as [$karat, $detailsId, $qty, $gweight, $pweight, $making, $subtotal]) {
            $this->row('tbl_invoice_details', [
                'invoice_id' => $id,
                'item_id' => $this->item[$karat],
                'item_details_id' => $detailsId,
                'quantity' => $qty,
                'gweight' => $gweight,
                'pweight' => $pweight,
                'unitmaking' => $making / $gweight,
                'totalmaking' => $making,
                'subtotal' => $subtotal,
                'total' => $subtotal,
                'branch' => $branch,
            ]);
        }

        return $id;
    }

    /** The named fields of each row, floats rounded so hand-worked figures compare exactly. */
    private function shape(array $rows, array $fields): array
    {
        return array_map(fn (array $row) => array_map(
            fn (string $field) => is_float($row[$field]) ? round($row[$field], 6) : $row[$field],
            $fields
        ), $rows);
    }
}

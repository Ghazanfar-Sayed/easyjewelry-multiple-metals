<?php

namespace Tests\Feature;

use App\Filament\Pages\Reports\PurchaseReport;
use App\Models\PartyType;
use App\Models\User;
use App\Services\PurchaseAnalysisService as Purchases;
use Filament\Facades\Filament;
use Illuminate\Support\Facades\DB;
use Livewire\Livewire;
use Tests\Concerns\InsertsLegacyRows;
use Tests\TestCase;

/**
 * Purchase By Supplier / By Purity / By Month / Item Summary on a branch and a date of their own.
 *
 * Supplier A sends a Fix bill (a 22K and an 18K line) and an Unfix bill (making only), supplier B
 * a USD Fix bill, and one Fix bill carries no party; around them sit A's January and February
 * bills and two bills of March a year earlier — one within 1–15 March, one after it. In stock sit a
 * piece of A's, a piece of B's transferred in from the other branch, an opening piece and the
 * non-barcoded lines of the bills; expense cheques go to A, to a payee with no documents and to a
 * customer. Every figure below is worked out by hand from those documents.
 *
 * Runs against the development MySQL database inside a transaction that is always rolled back:
 *
 *   APP_ENV=testing vendor/bin/phpunit --no-configuration tests/Feature/PurchaseAnalysisTest.php
 */
class PurchaseAnalysisTest extends TestCase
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

    /** @var array<string, int> the bills of DATE on BRANCH */
    private array $bills = [];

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

    public function test_by_supplier_sums_the_bills_of_each_party(): void
    {
        $report = app(Purchases::class)->bySupplier(self::DATE, self::DATE, self::BRANCH);

        $this->assertSame(
            [
                // A: both lines of the Fix bill and the making of the Unfix one
                [$this->party['a'], 'SP Supplier A 0510', 4.0, 40.0, 35.1, 11000.0, 1700.0, 12700.0],
                // B: the USD bill at its rate
                [$this->party['b'], 'SP Supplier B 0610', 3.0, 6.0, 5.28, 734.5, 73.45, 807.95],
                [Purchases::UNKNOWN, 'No party on the bill', 1.0, 2.0, 1.5, 600.0, 50.0, 650.0],
            ],
            $this->shape($report['rows'], ['id', 'label', 'qty', 'gweight', 'pweight', 'gold', 'making', 'net'])
        );

        $this->assertEqualsWithDelta(14157.95, $report['totals']['net'], 1e-9);
        $this->assertEqualsWithDelta(1700 / 40, $report['rows'][0]['making_per_g'], 1e-9);
    }

    public function test_by_purity_groups_by_karat_in_karat_order(): void
    {
        $this->assertSame(
            [
                ['18', 2.0, 12.0, 9.0, 0.75, 3600.0, 350.0, 3950.0],
                ['21', 3.0, 6.0, 5.28, 0.88, 734.5, 73.45, 807.95],
                ['22', 3.0, 30.0, 27.6, 0.92, 8000.0, 1400.0, 9400.0],
            ],
            $this->shape(
                app(Purchases::class)->byPurity(self::DATE, self::DATE, self::BRANCH)['rows'],
                ['label', 'qty', 'gweight', 'pweight', 'purity', 'gold', 'making', 'net']
            )
        );
    }

    public function test_item_summary_is_biggest_first_and_narrows_to_a_supplier_or_karat(): void
    {
        $purchases = app(Purchases::class);

        $this->assertSame(
            [
                [$this->item['22'], 'SP-22-BC', 9400.0],
                [$this->item['18'], 'SP-18-NB', 3950.0],
                [$this->item['21'], 'SP-21-NB', 807.95],
            ],
            $this->shape($purchases->byItem(self::DATE, self::DATE, self::BRANCH)['rows'], ['id', 'label', 'net'])
        );

        $this->assertSame(
            [[$this->item['22'], 9400.0], [$this->item['18'], 3300.0]],
            $this->shape($purchases->byItem(self::DATE, self::DATE, self::BRANCH, $this->party['a'])['rows'], ['id', 'net'])
        );

        $this->assertSame(
            [[$this->item['18'], 650.0]],
            $this->shape($purchases->byItem(self::DATE, self::DATE, self::BRANCH, Purchases::UNKNOWN, '18')['rows'], ['id', 'net'])
        );
    }

    public function test_by_month_compares_each_month_with_the_one_before_and_the_same_days_last_year(): void
    {
        $report = app(Purchases::class)->byMonth('2031-02-01', self::DATE, self::BRANCH);

        $this->assertSame(
            [
                ['February 2031', 2200.0, 1000.0, 1.2, 0.0, null],
                // 1–15 March 2030 holds the 1,600 of the 5th, not the 5,000 of the 25th
                ['March 2031 (1–15)', 14157.95, 2200.0, 5.435432, 1600.0, 7.848719],
            ],
            $this->shape($report['rows'], ['label', 'net', 'previous', 'previous_change', 'last_year', 'last_year_change'])
        );

        $this->assertSame('Net Purchases', Purchases::measures()['net']);
    }

    public function test_the_supplier_filter_lists_every_party_that_sent_a_bill(): void
    {
        $options = app(Purchases::class)->supplierOptions();

        $this->assertSame('SP Supplier A 0510', $options[$this->party['a']]);
        $this->assertSame('No party on the bill', $options[Purchases::UNKNOWN]);
        $this->assertArrayNotHasKey(Purchases::OPENING, $options);
    }

    public function test_by_supplier_type_sums_the_suppliers_of_each_party_type(): void
    {
        $this->assertSame(
            [
                [$this->type['bullion'], 'SP Bullion', 1.0, 12700.0],
                [$this->type['workshop'], 'SP Workshop', 1.0, 807.95],
                [0, 'No type', 1.0, 650.0],
            ],
            $this->shape(app(Purchases::class)->byPartyType(self::DATE, self::DATE, self::BRANCH)['rows'], ['id', 'label', 'parties', 'net'])
        );
    }

    public function test_fix_bills_and_unfix_bills_list_each_bill_of_their_own_type(): void
    {
        $fix = app(Purchases::class)->byDocument(self::DATE, self::DATE, self::BRANCH, 2);

        $this->assertSame(
            [
                // A's two lines: gold = 8,000 + 3,000; B's USD bill at 3.6725; the bill without a party
                [$this->bills['fix_a'], 'SP Supplier A 0510', 30.0, 25.9, 11000.0, 1300.0, 12300.0],
                [$this->bills['fix_b'], 'SP Supplier B 0610', 6.0, 5.28, 734.5, 73.45, 807.95],
                [$this->bills['fix_none'], 'No party on the bill', 2.0, 1.5, 600.0, 50.0, 650.0],
            ],
            $this->shape($fix['rows'], ['id', 'label', 'gweight', 'pweight', 'gold', 'making', 'value'])
        );
        $this->assertEqualsWithDelta(13757.95, $fix['totals']['value'], 0.001);

        // the Unfix bill: no gold, its amount is its making
        $this->assertSame(
            [[$this->bills['unfix_a'], 'SP Supplier A 0510', 10.0, 9.2, 0.0, 400.0, 400.0]],
            $this->shape(app(Purchases::class)->byDocument(self::DATE, self::DATE, self::BRANCH, 1)['rows'], ['id', 'label', 'gweight', 'pweight', 'gold', 'making', 'value'])
        );
    }

    public function test_fix_and_unfix_barcodes_list_each_piece_of_their_bills_where_it_is_now(): void
    {
        $this->piece(1, $this->bills['unfix_a'], 'SP-S-0006', 0, self::BRANCH, [10, 9.2, 40]);
        $barcodes = fn (int $type, string $availability, int|string|null $branch = self::BRANCH): array => array_column(
            app(Purchases::class)->barcodesByBill(self::DATE, self::DATE, $branch, $type, $availability)['rows'], 'barcode'
        );

        // on BRANCH: A's piece, B's piece transferred in; never the opening piece (no bill)
        $this->assertSame(['SP-S-0001', 'SP-S-0002'], $barcodes(2, 'stock'));
        $this->assertSame(['SP-S-0004'], $barcodes(2, 'out'));
        // oldest bill first: A's pieces, then B's
        $this->assertSame(['SP-S-0001', 'SP-S-0004', 'SP-S-0002'], $barcodes(2, 'all'));
        // every branch: B's piece once (its bill row on OTHER_BRANCH left with the transfer), A's piece on OTHER_BRANCH
        $this->assertSame(['SP-S-0001', 'SP-S-0005', 'SP-S-0002'], $barcodes(2, 'stock', null));
        $this->assertSame(['SP-S-0001', 'SP-S-0004', 'SP-S-0005', 'SP-S-0002'], $barcodes(2, 'all', null));
        // the Unfix bill's piece is on the Unfix list only
        $this->assertSame(['SP-S-0006'], $barcodes(1, 'all', null));

        $row = app(Purchases::class)->barcodesByBill(self::DATE, self::DATE, self::BRANCH, 2, 'stock')['rows'][1];
        $this->assertSame(
            [$this->bills['fix_b'], 'Bill #'.$this->bills['fix_b'], 'SP Supplier B 0610', 'SP Workshop', 'SP-S-0002', 'SP-22-BC', '22', 5.0, 4.6, 30.0, 150.0, true, ''],
            [$row['bill'], $row['document'], $row['label'], $row['type'], $row['barcode'], $row['item_code'], $row['karat'], $row['gweight'], $row['pweight'], $row['unitmaking'], $row['making'], $row['available'], $row['out']]
        );
        $this->assertEqualsWithDelta(0.92, $row['purity'], 0.0001);

        // a bill outside the dates lists nothing
        $this->assertSame([], app(Purchases::class)->barcodesByBill('2031-03-16', '2031-03-16', self::BRANCH, 2, 'all')['rows']);
    }

    public function test_expenses_by_supplier_lists_the_expense_cheques_paid_to_suppliers(): void
    {
        // A sent bills, the utility neither sold nor bought; the customer bought, so is no supplier
        $this->assertSame(
            [
                [$this->party['a'], 'SP Supplier A 0510', 500.0, 0.0, 500.0],
                [$this->party['utility'], 'SP Utility 0910', 200.0, 10.0, 210.0],
            ],
            $this->shape(app(Purchases::class)->expensesByParty(self::DATE, self::DATE, self::BRANCH)['rows'], ['id', 'label', 'amount', 'vat', 'total'])
        );
    }

    public function test_stock_by_supplier_counts_what_is_on_hand_by_where_it_came_from(): void
    {
        $report = app(Purchases::class)->stockBySupplier(self::BRANCH);

        $this->assertSame(
            [
                // A's piece: 20 × 10 making; B's piece came in from the other branch: 30 × 5
                [$this->party['a'], 1.0, 10.0, 9.2, 200.0],
                [$this->party['b'], 1.0, 5.0, 4.6, 150.0],
                [Purchases::OPENING, 1.0, 3.0, 2.76, 0.0],
                // the non-barcoded bill lines of SP-18 (2 pcs, 12 g at the stock rate 12) and SP-21 (3 pcs, 6 g, no rate)
                [Purchases::NON_BARCODED, 5.0, 18.0, 14.28, 144.0],
            ],
            $this->shape($report['rows'], ['id', 'qty', 'gweight', 'pweight', 'making_cost'])
        );
        $this->assertEqualsWithDelta(9.2 / 30.84, $report['rows'][0]['share'], 1e-9);

        $this->assertSame(
            [[Purchases::NON_BARCODED, 2.0, 12.0, 144.0]],
            $this->shape(app(Purchases::class)->stockBySupplier(self::BRANCH, '18')['rows'], ['id', 'qty', 'gweight', 'making_cost'])
        );
    }

    public function test_the_classic_pages_render_the_reports(): void
    {
        $admin = User::where('role', 1)->firstOrFail();
        $dates = 'fromdate=15/03/2031&todate=15/03/2031';

        $this->actingAs($admin)
            ->get('/purchasereportbysupplier?'.$dates)
            ->assertOk()
            ->assertSee('Purchase Report By Supplier')
            ->assertSee('Net Purchases')
            ->assertSee('SP Supplier A 0510')
            ->assertSee('12,700.00')
            ->assertSee('No party on the bill')
            ->assertSee('purchasereportbyitemsummary?fromdate=15%2F03%2F2031&amp;todate=15%2F03%2F2031&amp;supplier='.$this->party['a'], false);

        $this->actingAs($admin)
            ->get('/purchasereportbypurity?'.$dates.'&metal=gold')
            ->assertOk()
            ->assertSee('0.880')
            ->assertSee('purchasereportbyitemsummary?fromdate=15%2F03%2F2031&amp;todate=15%2F03%2F2031&amp;karat=22', false);

        $this->actingAs($admin)
            ->get('/purchasereportbyitemsummary?'.$dates.'&supplier='.$this->party['a'])
            ->assertOk()
            // the item cells: the layout's global modals list every non-barcoded item anyway
            ->assertSee('<td><b>SP-22-BC</b></td>', false)
            ->assertSee('<td><b>SP-18-NB</b></td>', false)
            ->assertDontSee('<td><b>SP-21-NB</b></td>', false)
            ->assertSee('purchasereportbyitemdetail?id='.$this->item['22'], false);

        // A's February (2,200.00) against its January (1,000.00); its 1–15 March (12,700.00)
        // against February and against 1–15 March 2030 (1,600.00)
        $this->actingAs($admin)
            ->get('/purchasereportbymonth?fromdate=01/02/2031&todate=15/03/2031&supplier='.$this->party['a'])
            ->assertOk()
            ->assertSee('Purchase Report By Month')
            ->assertSee('+120.0 %')
            ->assertSee('+477.3 %')
            ->assertSee('+693.8 %');

        $this->actingAs($admin)
            ->get('/purchasereportfixbills?'.$dates)
            ->assertOk()
            ->assertSee('Purchase Report — Fix Bills')
            ->assertSee('Bill #'.$this->bills['fix_b'].'<', false)
            ->assertSee('12,300.00')
            ->assertSee('807.95')
            ->assertSee('viewbill?id='.$this->bills['fix_a'], false)
            ->assertDontSee('Bill #'.$this->bills['unfix_a'].'<', false);

        $this->actingAs($admin)
            ->get('/purchasereportunfixbills?'.$dates)
            ->assertOk()
            ->assertSee('Purchase Report — Unfix Bills')
            ->assertSee('Bill #'.$this->bills['unfix_a'].'<', false)
            ->assertDontSee('Bill #'.$this->bills['fix_a'].'<', false);

        // the layout's barcode modals list every barcode in stock: the asserts look at the report's cells
        $this->piece(1, $this->bills['unfix_a'], 'SP-S-0006', 0, self::BRANCH, [10, 9.2, 40]);

        $this->actingAs($admin)
            ->get('/purchasereportfixbarcodes?'.$dates)
            ->assertOk()
            ->assertSee('Purchase Report — Fix Barcodes')
            ->assertSee('<td><b>SP-S-0002</b></td>', false)
            ->assertSee('SP Supplier B 0610')
            ->assertSee('viewbill?id='.$this->bills['fix_b'], false)
            ->assertSee('barcodehistory?barcode=SP-S-0001', false)
            ->assertDontSee('<td><b>SP-S-0004</b></td>', false)
            ->assertDontSee('<td><b>SP-S-0003</b></td>', false)
            ->assertDontSee('<td><b>SP-S-0006</b></td>', false);

        $this->actingAs($admin)
            ->get('/purchasereportfixbarcodes?'.$dates.'&available=out')
            ->assertOk()
            ->assertSee('<td><b>SP-S-0004</b></td>', false)
            ->assertDontSee('<td><b>SP-S-0001</b></td>', false);

        $this->actingAs($admin)
            ->get('/purchasereportunfixbarcodes?'.$dates)
            ->assertOk()
            ->assertSee('Purchase Report — Unfix Barcodes')
            ->assertSee('<td><b>SP-S-0006</b></td>', false)
            ->assertDontSee('<td><b>SP-S-0001</b></td>', false);

        $this->actingAs($admin)
            ->get('/purchasereportbysuppliertype?'.$dates)
            ->assertOk()
            ->assertSee('SP Bullion')
            // the Fix / Unfix per-supplier page is gone, so a supplier type opens nothing
            ->assertDontSee('purchasereportfixunfix')
            ->assertDontSee('fas fa-users"></i> Suppliers', false);

        $this->actingAs($admin)->get('/purchasereportfixunfix?'.$dates)->assertNotFound();

        $this->actingAs($admin)
            ->get('/purchasereportexpensesbysupplier?'.$dates)
            ->assertOk()
            ->assertSee('<td><b>SP Utility 0910</b></td>', false)
            ->assertSee('210.00')
            ->assertDontSee('<td><b>SP Customer 0810</b></td>', false);

        $this->actingAs($admin)
            ->get('/purchasereportstockbysupplier')
            ->assertOk()
            ->assertSee('<td><b>SP Supplier B 0610</b></td>', false)
            ->assertSee('Opening stock (no supplier)')
            ->assertSee('Non-barcoded stock (not traceable)');
    }

    public function test_the_filament_tabs_render_the_reports(): void
    {
        $admin = User::where('role', 1)->firstOrFail();
        Filament::setCurrentPanel(Filament::getPanel('admin'));
        $filters = ['fromdate' => self::DATE, 'todate' => self::DATE];

        Livewire::actingAs($admin)
            ->test(PurchaseReport::class, ['tab' => 'supplier', 'filters' => $filters])
            ->assertOk()
            ->assertSee('Purchase Report By Supplier — net purchases, VAT free, metal value on Fix bills only')
            ->assertSee('SP Supplier A 0510')
            ->assertSee('No party on the bill')
            ->assertSee('12,700.00');

        Livewire::actingAs($admin)
            ->test(PurchaseReport::class, ['tab' => 'month', 'filters' => ['fromdate' => '2031-02-01', 'todate' => self::DATE]])
            ->assertOk()
            ->assertSee('compared on Net Purchases')
            ->assertSee('March 2031 (1–15)');

        Livewire::actingAs($admin)
            ->test(PurchaseReport::class, ['tab' => 'itemsummary', 'filters' => $filters + ['karat' => '21']])
            ->assertOk()
            ->assertSee('SP-21-NB')
            ->assertDontSee('SP-22-BC');

        $this->assertArrayNotHasKey('fixunfix', PurchaseReport::tabDefinitions());

        $this->piece(1, $this->bills['unfix_a'], 'SP-S-0006', 0, self::BRANCH, [10, 9.2, 40]);

        Livewire::actingAs($admin)
            ->test(PurchaseReport::class, ['tab' => 'fixbarcodes', 'filters' => $filters])
            ->assertOk()
            ->assertSee('Purchase Report Fix Barcodes')
            ->assertSee('In stock')
            ->assertSee('SP-S-0002')
            ->assertSee('SP Supplier B 0610')
            ->assertDontSee('SP-S-0004')
            ->assertDontSee('SP-S-0006');

        Livewire::actingAs($admin)
            ->test(PurchaseReport::class, ['tab' => 'fixbarcodes', 'filters' => $filters + ['available' => 'out']])
            ->assertOk()
            ->assertSee('SP-S-0004')
            ->assertDontSee('SP-S-0001');

        Livewire::actingAs($admin)
            ->test(PurchaseReport::class, ['tab' => 'unfixbarcodes', 'filters' => $filters])
            ->assertOk()
            ->assertSee('SP-S-0006')
            ->assertDontSee('SP-S-0001');

        Livewire::actingAs($admin)
            ->test(PurchaseReport::class, ['tab' => 'fixinvoices', 'filters' => $filters])
            ->assertOk()
            ->assertSee('Purchase Report Fix Bills')
            ->assertSee('Bill #'.$this->bills['fix_b'])
            ->assertSee('12,300.00')
            ->assertSee('807.95')
            ->assertDontSee('Bill #'.$this->bills['unfix_a'].'<', false);

        Livewire::actingAs($admin)
            ->test(PurchaseReport::class, ['tab' => 'unfixinvoices', 'filters' => $filters])
            ->assertOk()
            ->assertSee('Purchase Report Unfix Bills')
            ->assertSee('Bill #'.$this->bills['unfix_a'])
            ->assertDontSee('Bill #'.$this->bills['fix_a'].'<', false);

        Livewire::actingAs($admin)
            ->test(PurchaseReport::class, ['tab' => 'partytype', 'filters' => $filters])
            ->assertOk()
            ->assertSee('SP Workshop');

        Livewire::actingAs($admin)
            ->test(PurchaseReport::class, ['tab' => 'expenses', 'filters' => $filters])
            ->assertOk()
            ->assertSee('SP Utility 0910')
            ->assertSee('210.00');

        Livewire::actingAs($admin)
            ->test(PurchaseReport::class, ['tab' => 'stock'])
            ->assertOk()
            ->assertSee('on hand now')
            ->assertSee('SP Supplier B 0610')
            ->assertSee('Non-barcoded stock (not traceable)');

        // a legacy tab
        Livewire::actingAs($admin)
            ->test(PurchaseReport::class, ['tab' => 'item', 'filters' => $filters])
            ->assertOk()
            ->assertSee('Purchase Report By Item');
    }

    public function test_by_party_lists_only_the_parties_with_something_in_the_period(): void
    {
        $admin = User::where('role', 1)->firstOrFail();

        $response = $this->actingAs($admin)->get('/purchasereportbyparty?fromdate=15/03/2031&todate=15/03/2031')->assertOk();

        $this->assertEqualsCanonicalizing(
            [$this->party['a'], $this->party['b'], $this->party['c']],
            array_map(fn (array $row) => (int) $row['rowparty']->id, $response->viewData('rows')),
            'the payee and the customer have no bill, and neither does any other party of the database'
        );

        // the totals are worked out by hand from the bills, so a left-out row cannot have moved them
        $this->assertEqualsWithDelta(9.2, $response->viewData('totalmetalpurchase'), 1e-9);
        $this->assertEqualsWithDelta(13020.0, $response->viewData('totalcurrencypurchase'), 1e-9);
        $this->assertEqualsWithDelta(17020.0, $response->viewData('totaltotalpurchase'), 1e-9);

        Filament::setCurrentPanel(Filament::getPanel('admin'));
        Livewire::actingAs($admin)
            ->test(PurchaseReport::class, ['tab' => 'party', 'filters' => ['fromdate' => self::DATE, 'todate' => self::DATE]])
            ->assertOk()
            ->assertSee('SP Supplier A 0510')
            ->assertSee('SP Supplier C 0710')
            ->assertDontSee('SP Utility')
            ->assertDontSee('SP Customer')
            ->assertSee('13,020.00')
            ->assertSee('17,020.00');

        // the grams on the Gold tab ("All metals" is money only)
        Livewire::actingAs($admin)
            ->test(PurchaseReport::class, ['tab' => 'party', 'metal' => 'gold', 'filters' => ['fromdate' => self::DATE, 'todate' => self::DATE]])
            ->assertOk()
            ->assertSee('9.200')
            ->assertSee('13,020.00')
            ->assertSee('17,020.00');
    }

    public function test_the_same_party_comes_and_goes_with_the_period(): void
    {
        $admin = User::where('role', 1)->firstOrFail();

        $rows = $this->actingAs($admin)->get('/purchasereportbyparty?fromdate=25/03/2030&todate=25/03/2030')->assertOk()->viewData('rows');

        $this->assertSame([$this->party['b']], array_map(fn (array $row) => (int) $row['rowparty']->id, $rows));
    }

    /** Whatever the bill would print decides: metal with no money stays, a bill of nothing does not. */
    public function test_a_party_stays_on_any_figure_and_goes_when_its_bills_add_up_to_nothing(): void
    {
        $date = '2031-05-01';
        $metalOnly = $this->row('tbl_party', ['party_name' => 'SP Metal Only', 'contact_number' => '1010', 'currency' => 1]);
        $nothing = $this->row('tbl_party', ['party_name' => 'SP Nothing', 'contact_number' => '1110', 'currency' => 1]);

        $this->bill($metalOnly, 1, 1.0, $date, self::BRANCH, [['22', 1, 5, 4.6, 0, 0]]);
        $this->row('tbl_bill', ['billtype' => 2, 'date' => $date, 'party' => $nothing, 'currency' => 1, 'exchangerate' => 1, 'branch' => self::BRANCH]);

        $rows = $this->actingAs(User::where('role', 1)->firstOrFail())
            ->get('/purchasereportbyparty?fromdate=01/05/2031&todate=01/05/2031')
            ->assertOk()
            ->viewData('rows');

        $this->assertSame([$metalOnly], array_map(fn (array $row) => (int) $row['rowparty']->id, $rows));
    }

    public function test_by_item_lists_only_the_items_bought_in_the_period(): void
    {
        $this->row('tbl_item', ['item_code' => 'SP-IDLE', 'description' => 'SP never bought', 'karat' => '22', 'standard_purity' => 0.92, 'actual_purity' => 0.92, 'barcodeable' => 2, 'taxable' => 1]);
        $admin = User::where('role', 1)->firstOrFail();

        $rows = $this->actingAs($admin)->get('/purchasereportbyitem?fromdate=15/03/2031&todate=15/03/2031')->assertOk()->viewData('rows');

        $this->assertEqualsCanonicalizing(
            ['SP-22-BC', 'SP-18-NB', 'SP-21-NB'],
            array_map(fn (array $row) => $row['rowitem']->item_code, $rows)
        );

        Filament::setCurrentPanel(Filament::getPanel('admin'));
        Livewire::actingAs($admin)
            ->test(PurchaseReport::class, ['tab' => 'item', 'filters' => ['fromdate' => self::DATE, 'todate' => self::DATE]])
            ->assertOk()
            ->assertSee('SP-22-BC')
            ->assertDontSee('SP-IDLE');
    }

    public function test_by_branch_lists_only_the_branches_that_bought_in_the_period(): void
    {
        // Housekeeping deletes branches beyond the licence limit after every request
        config(['legacy.branch_limit' => 100]);

        $active = $this->row('tbl_branch', ['name' => 'SP Active Branch']);
        $this->row('tbl_branch', ['name' => 'SP Idle Branch']);
        $this->bill($this->party['a'], 2, 1.0, '2031-04-01', $active, [['22', 1, 1, 0.92, 10, 100]]);
        $admin = User::where('role', 1)->firstOrFail();

        $rows = $this->actingAs($admin)->get('/purchasereportbybranch?fromdate=01/04/2031&todate=01/04/2031')->assertOk()->viewData('rows');

        $this->assertSame(['SP Active Branch'], array_map(fn (array $row) => $row['rowbranch']->name, $rows));

        Filament::setCurrentPanel(Filament::getPanel('admin'));
        Livewire::actingAs($admin)
            ->test(PurchaseReport::class, ['tab' => 'branch', 'filters' => ['fromdate' => '2031-04-01', 'todate' => '2031-04-01']])
            ->assertOk()
            ->assertSee('SP Active Branch')
            ->assertDontSee('SP Idle Branch');
    }

    public function test_by_purchaser_lists_only_the_users_who_bought_in_the_period(): void
    {
        $admin = User::where('role', 1)->firstOrFail();
        $this->row('tbl_user', ['username' => 'SP Idle Buyer']);
        $bill = $this->bill($this->party['a'], 2, 1.0, '2031-04-02', self::BRANCH, [['22', 1, 1, 0.92, 10, 100]]);
        DB::table('tbl_bill')->where('id', $bill)->update(['purchaser' => $admin->userid]);

        $rows = $this->actingAs($admin)->get('/purchasereportbypurchaser?fromdate=02/04/2031&todate=02/04/2031')->assertOk()->viewData('rows');

        $this->assertSame([(int) $admin->userid], array_map(fn (array $row) => (int) $row['rowpurchaser']->userid, $rows));

        Filament::setCurrentPanel(Filament::getPanel('admin'));
        Livewire::actingAs($admin)
            ->test(PurchaseReport::class, ['tab' => 'purchaser', 'filters' => ['fromdate' => '2031-04-02', 'todate' => '2031-04-02']])
            ->assertOk()
            ->assertSee(e((string) $admin->username), false)
            ->assertDontSee('SP Idle Buyer');
    }

    /** With no row left there is nothing to total: Filament's footer is a row, so it goes too. */
    public function test_a_period_without_purchases_shows_an_empty_table(): void
    {
        $admin = User::where('role', 1)->firstOrFail();
        Filament::setCurrentPanel(Filament::getPanel('admin'));

        foreach (['party', 'item', 'branch', 'purchaser'] as $tab) {
            $this->assertSame(
                [],
                $this->actingAs($admin)->get('/purchasereportby'.$tab.'?fromdate=01/01/2035&todate=01/01/2035')->assertOk()->viewData('rows'),
                'Classic '.$tab
            );

            Livewire::actingAs($admin)
                ->test(PurchaseReport::class, ['tab' => $tab, 'filters' => ['fromdate' => '2035-01-01', 'todate' => '2035-01-01']])
                ->assertOk()
                ->assertSee('No purchases in this period')
                ->assertDontSee('0.00');
        }
    }

    public function test_a_row_is_zero_only_when_every_figure_prints_as_zero(): void
    {
        $gram = 10 ** -(int) cfg('weight_accuracy');
        $money = 10 ** -(int) cfg('amount_accuracy');

        $this->assertTrue(report_row_is_zero([0, 0.0], [0]));
        $this->assertTrue(report_row_is_zero([1e-13], [-1e-13]), 'the residue of a float sum');
        $this->assertTrue(report_row_is_zero([0.4 * $gram], [0.4 * $money]), 'both print as zero');
        $this->assertFalse(report_row_is_zero([$gram], [0]), 'the smallest weight it prints');
        $this->assertFalse(report_row_is_zero([0], [$money]), 'the smallest amount it prints');
        $this->assertFalse(report_row_is_zero([-5], [0]), 'a negative figure is a figure');
    }

    // ------------------------------------------------------------------ data

    private function documents(): void
    {
        $this->type = [
            'bullion' => $this->row('tbl_party_type', ['name' => 'SP Bullion']),
            'workshop' => $this->row('tbl_party_type', ['name' => 'SP Workshop']),
        ];
        PartyType::flush();

        $this->party = [
            'a' => $this->row('tbl_party', ['party_name' => 'SP Supplier A', 'contact_number' => '0510', 'currency' => 1, 'type' => $this->type['bullion']]),
            'b' => $this->row('tbl_party', ['party_name' => 'SP Supplier B', 'contact_number' => '0610', 'currency' => 1, 'type' => $this->type['workshop']]),
            'c' => $this->row('tbl_party', ['party_name' => 'SP Supplier C', 'contact_number' => '0710', 'currency' => 1]),
            'utility' => $this->row('tbl_party', ['party_name' => 'SP Utility', 'contact_number' => '0910', 'currency' => 1]),
            'customer' => $this->row('tbl_party', ['party_name' => 'SP Customer', 'contact_number' => '0810', 'currency' => 1]),
        ];

        $this->item = [
            '22' => $this->row('tbl_item', ['item_code' => 'SP-22-BC', 'description' => 'SP 22K bangle', 'karat' => '22', 'standard_purity' => 0.92, 'actual_purity' => 0.92, 'barcodeable' => 1, 'taxable' => 1]),
            '18' => $this->row('tbl_item', ['item_code' => 'SP-18-NB', 'description' => 'SP 18K scrap', 'karat' => '18', 'standard_purity' => 0.75, 'actual_purity' => 0.75, 'barcodeable' => 2, 'taxable' => 1]),
            '21' => $this->row('tbl_item', ['item_code' => 'SP-21-NB', 'description' => 'SP 21K loose', 'karat' => '21', 'standard_purity' => 0.88, 'actual_purity' => 0.88, 'barcodeable' => 2, 'taxable' => 1]),
        ];

        // [item, qty, gweight, pweight, making, subtotal]
        $billA = $this->bill($this->party['a'], 2, 1.0, self::DATE, self::BRANCH, [
            ['22', 2, 20, 18.4, 1000, 9000],
            ['18', 1, 10, 7.5, 300, 3300],
        ]);
        $unfixA = $this->bill($this->party['a'], 1, 1.0, self::DATE, self::BRANCH, [['22', 1, 10, 9.2, 400, 4400]]);
        $billB = $this->bill($this->party['b'], 2, self::USD_RATE, self::DATE, self::BRANCH, [['21', 3, 6, 5.28, 20, 220]]);
        $noParty = $this->bill(0, 2, 1.0, self::DATE, self::BRANCH, [['18', 1, 2, 1.5, 50, 650]]);
        $this->bills = ['fix_a' => $billA, 'unfix_a' => $unfixA, 'fix_b' => $billB, 'fix_none' => $noParty];

        // outside the branch / the date: never counted on BRANCH and DATE
        $this->bill($this->party['c'], 2, 1.0, self::DATE, self::OTHER_BRANCH, [['22', 1, 1, 0.92, 10, 100]]);
        $this->bill($this->party['a'], 2, 1.0, '2031-03-16', self::BRANCH, [['22', 1, 1, 0.92, 10, 100]]);

        // the months around DATE
        $this->bill($this->party['a'], 2, 1.0, '2031-01-20', self::BRANCH, [['22', 1, 2, 1.84, 100, 1000]]);
        $this->bill($this->party['a'], 2, 1.0, '2031-02-10', self::BRANCH, [['22', 1, 5, 4.6, 200, 2200]]);
        $this->bill($this->party['a'], 2, 1.0, '2030-03-05', self::BRANCH, [['22', 1, 4, 3.68, 100, 1600]]);
        $this->bill($this->party['b'], 2, 1.0, '2030-03-25', self::BRANCH, [['22', 1, 9, 8.28, 500, 5000]]);

        // in stock on BRANCH: A's piece, B's piece transferred in, an opening piece; not: a sold piece, one elsewhere
        $this->piece(1, $billA, 'SP-S-0001', 0, self::BRANCH, [10, 9.2, 20]);
        $this->piece(1, $billB, 'SP-S-0002', 1, self::OTHER_BRANCH, [5, 4.6, 30]);
        $this->piece(5, 888001, 'SP-S-0002', 0, self::BRANCH, [5, 4.6, 30]);
        $this->piece(4, 888002, 'SP-S-0003', 0, self::BRANCH, [3, 2.76, 0]);
        $this->piece(1, $billA, 'SP-S-0004', 1, self::BRANCH, [7, 6.44, 20]);
        $this->piece(1, $billA, 'SP-S-0005', 0, self::OTHER_BRANCH, [7, 6.44, 20]);
        // the stock rate of the non-barcoded SP-18 on BRANCH
        $this->row('tbl_item_nonbarcode', ['item_id' => $this->item['18'], 'branch' => self::BRANCH, 'unitmaking' => 12, 'rem_gweight' => 12, 'rem_pweight' => 9, 'rem_qty' => 2]);

        // expense cheques: to A, to a payee with no documents, to a customer (who bought, so is no supplier)
        $this->row('tbl_invoice', ['party' => $this->party['customer'], 'date' => '2031-01-01', 'branch' => self::BRANCH, 'invoicetype' => 2, 'exchangerate' => 1]);
        $bank = $this->row('tbl_account', ['name' => 'SP Bank', 'type' => 1, 'currency' => 1]);
        $expense = $this->row('tbl_account', ['name' => 'SP Freight', 'type' => 2, 'currency' => 1]);
        $this->cheque($this->party['a'], $bank, $expense, 500, 0);
        $this->cheque($this->party['utility'], $bank, $expense, 200, 10);
        $this->cheque($this->party['customer'], $bank, $expense, 999, 0);
    }

    /** A barcoded SP-22 piece; $weights = [gweight, pweight, unitmaking]. */
    private function piece(int $inType, int $inRef, string $barcode, int $available, int $branch, array $weights): int
    {
        return $this->row('tbl_item_barcode', [
            'in_type' => $inType, 'in_ref_id' => $inRef, 'item_id' => $this->item['22'], 'barcode' => $barcode,
            'available' => $available, 'branch' => $branch,
            'gweight' => $weights[0], 'pweight' => $weights[1], 'unitmaking' => $weights[2],
        ]);
    }

    /** An expense cheque drawn on $bank on DATE, charging $account (`bank_account`: the columns are named backwards). */
    private function cheque(int $party, int $bank, int $account, float $amount, float $vat): void
    {
        $id = $this->row('tbl_expense_main', ['date' => self::DATE, 'party' => $party, 'expense_account' => $bank, 'currency' => 1, 'exchangerate' => 1, 'branch' => self::BRANCH]);

        $this->row('tbl_expense', [
            'expense_id' => $id, 'date' => self::DATE, 'party' => $party, 'currency' => 1, 'exchangerate' => 1,
            'expense_account' => $bank, 'bank_account' => $account, 'subtotal' => $amount, 'vat' => $vat, 'total' => $amount + $vat,
        ]);
    }

    /** A bill whose header carries the sums of its lines. */
    private function bill(int $party, int $type, float $rate, string $date, int $branch, array $lines): int
    {
        $id = $this->row('tbl_bill', [
            'billtype' => $type,
            'date' => $date,
            'party' => $party,
            'currency' => 1,
            'exchangerate' => $rate,
            'totalquantity' => array_sum(array_column($lines, 1)),
            'totalgweight' => array_sum(array_column($lines, 2)),
            'totalpweight' => array_sum(array_column($lines, 3)),
            'subtotalmaking' => array_sum(array_column($lines, 4)),
            'totalmaking' => array_sum(array_column($lines, 4)),
            'subtotal' => array_sum(array_column($lines, 5)),
            'total' => array_sum(array_column($lines, 5)),
            'branch' => $branch,
        ]);

        foreach ($lines as [$karat, $qty, $gweight, $pweight, $making, $subtotal]) {
            $this->row('tbl_bill_details', [
                'bill_id' => $id,
                'item_id' => $this->item[$karat],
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

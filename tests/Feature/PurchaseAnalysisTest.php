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

    public function test_fix_unfix_splits_each_suppliers_bills(): void
    {
        $report = app(Purchases::class)->byParty(self::DATE, self::DATE, self::BRANCH);

        $this->assertSame(
            [
                // A: the Fix bill's two lines, the Unfix bill's one; fixed = 25.9 of 35.1 pure grams
                [$this->party['a'], 'SP Supplier A 0510', 2.0, 30.0, 25.9, 11000.0, 1300.0, 10.0, 9.2, 400.0, 0.737892],
                [$this->party['b'], 'SP Supplier B 0610', 1.0, 6.0, 5.28, 734.5, 73.45, 0.0, 0.0, 0.0, 1.0],
                [0, 'No party on the bill', 1.0, 2.0, 1.5, 600.0, 50.0, 0.0, 0.0, 0.0, 1.0],
            ],
            $this->shape($report['rows'], ['id', 'label', 'documents', 'fix_gweight', 'fix_pweight', 'fix_gold', 'fix_making', 'unfix_gweight', 'unfix_pweight', 'unfix_making', 'fixed_share'])
        );

        $this->assertSame(
            [$this->party['b']],
            array_column(app(Purchases::class)->byParty(self::DATE, self::DATE, self::BRANCH, $this->type['workshop'])['rows'], 'id')
        );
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
            ->get('/purchasereportbypurity?'.$dates)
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
            ->get('/purchasereportfixunfix?'.$dates)
            ->assertOk()
            ->assertSee('<td><b>SP Supplier A 0510</b></td>', false)
            ->assertSee('73.8 %')
            ->assertSee('purchasereportbypartydetail?id='.$this->party['a'], false);

        $this->actingAs($admin)
            ->get('/purchasereportbysuppliertype?'.$dates)
            ->assertOk()
            ->assertSee('SP Bullion')
            ->assertSee('purchasereportfixunfix?fromdate=15%2F03%2F2031&amp;todate=15%2F03%2F2031&amp;type='.$this->type['bullion'], false);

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
            ->assertSee('Purchase Report By Supplier — net purchases, VAT free, gold value on Fix bills only')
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

        Livewire::actingAs($admin)
            ->test(PurchaseReport::class, ['tab' => 'fixunfix', 'filters' => $filters])
            ->assertOk()
            ->assertSee('Fixed % = Fix P.Weight')
            ->assertSee('SP Supplier A 0510')
            ->assertSee('73.8 %');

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

        // the legacy tabs are untouched
        Livewire::actingAs($admin)
            ->test(PurchaseReport::class, ['tab' => 'item', 'filters' => $filters])
            ->assertOk()
            ->assertSee('Purchase Report By Item');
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
        $this->bill($this->party['a'], 1, 1.0, self::DATE, self::BRANCH, [['22', 1, 10, 9.2, 400, 4400]]);
        $billB = $this->bill($this->party['b'], 2, self::USD_RATE, self::DATE, self::BRANCH, [['21', 3, 6, 5.28, 20, 220]]);
        $this->bill(0, 2, 1.0, self::DATE, self::BRANCH, [['18', 1, 2, 1.5, 50, 650]]);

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

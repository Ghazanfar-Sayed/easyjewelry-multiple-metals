<?php

namespace Tests\Feature;

use App\Filament\Pages\DailyReport\MetalTransactions;
use App\Filament\Pages\DailyReport\Purchases;
use App\Filament\Pages\DailyReport\Sales;
use App\Filament\Pages\Reports\AccountStatement;
use App\Filament\Pages\Reports\FixingReport;
use App\Filament\Pages\Reports\MakingPnlByBarcode;
use App\Filament\Pages\Reports\PartyStatement;
use App\Filament\Pages\Reports\PurchaseReportBranchDetail;
use App\Filament\Pages\Reports\PurchaseReportItemDetail;
use App\Filament\Pages\Reports\PurchaseReportPartyDetail;
use App\Filament\Pages\Reports\PurchaseReportPurchaserDetail;
use App\Filament\Pages\Reports\ReportDetailPage;
use App\Filament\Pages\Reports\SalesReport;
use App\Filament\Pages\Reports\SalesReportBranchDetail;
use App\Filament\Pages\Reports\SalesReportItemDetail;
use App\Filament\Pages\Reports\SalesReportPartyDetail;
use App\Filament\Pages\Reports\SalesReportSalesmanDetail;
use App\Filament\Pages\Reports\SoldOutByVendor;
use App\Filament\Pages\Reports\VatReportDetail;
use App\Filament\Pages\Reports\XReport;
use App\Models\User;
use App\Services\MetalLedgerService;
use App\Services\SalesAnalysisService;
use App\Services\VatRegisterService;
use App\Support\BalanceCache;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;
use Tests\Concerns\InsertsLegacyRows;
use Tests\TestCase;

/**
 * Every report that lists dated rows lists them oldest first, by date and then by the time they
 * were entered, in the classic pages and the Filament ones. Each list gets four rows entered in an
 * order that is neither that of their dates and times nor its reverse, so a report that sorted by
 * id (either way) or left the order to the database would fail.
 *
 * Runs against the development MySQL database inside a transaction that is always rolled back:
 *
 *   APP_ENV=testing vendor/bin/phpunit --no-configuration tests/Feature/ReportDateTimeOrderTest.php
 */
class ReportDateTimeOrderTest extends TestCase
{
    use InsertsLegacyRows;

    /** Days the seeders leave empty, so the reports hold only this test's rows. */
    private const DAY1 = '2001-03-04';

    private const DAY2 = '2001-03-05';

    private const RANGE = '?fromdate=04/03/2001&todate=05/03/2001';

    /** In the order they are entered: [date, created_at]. "backdated" was entered last but one, for the day before. */
    private const ENTERED = [
        'late' => [self::DAY2, self::DAY2.' 15:00:00'],
        'early' => [self::DAY2, self::DAY2.' 09:00:00'],
        'backdated' => [self::DAY1, self::DAY2.' 18:00:00'],
        'middle' => [self::DAY2, self::DAY2.' 12:00:00'],
    ];

    /** ENTERED as the Date & Time column prints it, in the order of the report. */
    private const SHOWN = ['04/Mar/2001 06:00 PM', '05/Mar/2001 09:00 AM', '05/Mar/2001 12:00 PM', '05/Mar/2001 03:00 PM'];

    private int $branch;

    private int $party;

    private int $account;

    private int $item;

    private int $user;

    protected function setUp(): void
    {
        parent::setUp();

        DB::beginTransaction();
        BalanceCache::flush();

        $admin = User::where('role', 1)->firstOrFail();
        $this->actingAs($admin);

        $this->user = (int) $admin->userid;
        $this->branch = $this->row('tbl_branch', ['name' => 'RO Test Branch']);
        $this->party = $this->row('tbl_party', ['party_name' => 'RO Party', 'branch' => $this->branch, 'currency' => 1, 'type' => 1]);
        $this->account = $this->row('tbl_account', ['name' => 'RO Bank', 'branch' => $this->branch, 'currency' => 1, 'type' => 1]);
        $this->item = $this->row('tbl_item', ['karat' => '18', 'item_code' => 'RO-ITEM', 'description' => 'RO item', 'standard_purity' => 0.75, 'actual_purity' => 0.75, 'barcodeable' => 2]);
    }

    protected function tearDown(): void
    {
        DB::rollBack();
        BalanceCache::flush();

        parent::tearDown();
    }

    // ------------------------------------------------------------------ fixtures

    /**
     * The four rows of a table, and their ids in the order a report must list them.
     *
     * @return array{0: array<string, int>, 1: array<int, int>}
     */
    private function entered(string $table, array $values, ?callable $after = null): array
    {
        $ids = [];
        foreach (self::ENTERED as $key => [$date, $created]) {
            $ids[$key] = $this->row($table, array_merge($values, ['date' => $date, 'created_at' => $created]));
            if ($after !== null) {
                $after($ids[$key], $key);
            }
        }

        return [$ids, [$ids['backdated'], $ids['early'], $ids['middle'], $ids['late']]];
    }

    /** @return array<int, int> the invoices, in the order a report must list them */
    private function invoices(): array
    {
        return $this->entered('tbl_invoice', [
            'party' => $this->party, 'branch' => $this->branch, 'salesman' => 77, 'invoicetype' => 2, 'invoicetax' => 1,
            'currency' => 1, 'exchangerate' => 1, 'subtotal' => 100, 'total' => 105, 'totalpweight' => 1, 'totalgweight' => 1,
        ], fn (int $id) => $this->row('tbl_invoice_details', [
            'invoice_id' => $id, 'item_id' => $this->item, 'description' => 'RO', 'quantity' => 1, 'gweight' => 1, 'pweight' => 1,
            'subtotal' => 100, 'vat' => 5, 'total' => 105,
        ]))[1];
    }

    /** @return array<int, int> the bills, in the order a report must list them */
    private function bills(): array
    {
        return $this->entered('tbl_bill', [
            'party' => $this->party, 'branch' => $this->branch, 'purchaser' => $this->user, 'billtype' => 2, 'billtax' => 1,
            'currency' => 1, 'exchangerate' => 1, 'subtotal' => 100, 'total' => 105, 'totalpweight' => 1, 'totalgweight' => 1,
        ], fn (int $id) => $this->row('tbl_bill_details', [
            'bill_id' => $id, 'item_id' => $this->item, 'description' => 'RO', 'quantity' => 1, 'gweight' => 1, 'pweight' => 1,
            'subtotal' => 100, 'vat' => 5, 'total' => 105,
        ]))[1];
    }

    /** The view data of a classic report. */
    private function classic(string $url, string $key): array
    {
        return $this->get($url)->assertOk()->viewData($key);
    }

    /** A classic report prints a Date & Time column, the time of each row in report order. */
    private function showsTheTimes(string $url): void
    {
        $this->get($url)->assertOk()->assertSee('Date &amp; Time', false)->assertSeeInOrder(self::SHOWN);
    }

    /** The Date & Time cells of Filament rows that carry the raw date and created_at. */
    private static function times(array $rows): array
    {
        return array_map(fn (array $row): string => report_datetime($row['date'], $row['created_at']), $rows);
    }

    /** A Filament drill-down, as its table reads it. */
    private function drillDown(string $page, int $id): array
    {
        /** @var ReportDetailPage $detail */
        $detail = new $page;
        $detail->recordId = $id;
        $detail->filters = ['fromdate' => self::DAY1, 'todate' => self::DAY2];

        return $detail->rows();
    }

    // ------------------------------------------------------------------ the statements

    public function test_a_party_statement_mixes_its_tables_by_date_and_time(): void
    {
        $invoices = $this->invoices();
        $bill = $this->row('tbl_bill', ['party' => $this->party, 'branch' => $this->branch, 'billtype' => 2, 'currency' => 1, 'exchangerate' => 1, 'total' => 20, 'date' => self::DAY2, 'created_at' => self::DAY2.' 10:00:00']);
        $fixing = $this->row('tbl_fix_metal', ['party' => $this->party, 'branch' => $this->branch, 'type' => 1, 'pweight' => 1, 'amount' => 10, 'currency' => 1, 'exchangerate' => 1, 'date' => self::DAY2, 'created_at' => self::DAY2.' 08:00:00']);
        $payment = $this->row('tbl_transaction_currency', ['party' => $this->party, 'branch' => $this->branch, 'type' => 2, 'amount' => 30, 'currency' => 1, 'date' => self::DAY2, 'created_at' => self::DAY2.' 13:00:00']);
        $journal = $this->row('tbl_journal', ['to_account' => $this->party, 'to_party' => 1, 'from_party' => 0, 'branch' => $this->branch, 'amount' => 40, 'currency' => 1, 'exchangerate' => 1, 'date' => self::DAY2, 'created_at' => self::DAY2.' 16:00:00']);
        $metal = $this->row('tbl_transaction_metal_main', ['party' => $this->party, 'branch' => $this->branch, 'type' => 2, 'date' => self::DAY2]);
        $this->row('tbl_transaction_metal', ['transaction_metal_id' => $metal, 'party' => $this->party, 'branch' => $this->branch, 'type' => 2, 'item_id' => $this->item, 'quantity' => 1, 'gweight' => 2, 'pweight' => 2, 'date' => self::DAY2, 'created_at' => self::DAY2.' 11:00:00']);

        $expected = [
            ['Metal Sales', $invoices[0]],
            ['Metal Fixing', $fixing],
            ['Metal Sales', $invoices[1]],
            ['Metal Purchase', $bill],
            ['Metal Transaction', $metal],
            ['Metal Sales', $invoices[2]],
            ['Currency Transaction', $payment],
            ['Metal Sales', $invoices[3]],
            ['Journal', $journal],
        ];
        $shape = fn (array $rows, string $id): array => array_map(
            fn (array $row): array => [trim(preg_replace('/ \(.*$/', '', (string) $row['type'])), (int) $row[$id]],
            $rows,
        );

        $statement = PartyStatement::build($this->party, self::DAY1, self::DAY2);
        $this->assertSame($expected, $shape(array_slice($statement['rows'], 1), 'doc_id'));
        $this->assertSame('Opening Balance', $statement['rows'][0]['type']);

        // the running balance walks the sorted rows and still ends on the closing balance
        $this->assertEqualsWithDelta($statement['balance'][2], end($statement['rows'])['currency_balance'], 0.01);

        $this->assertSame($expected, $shape($this->classic('/partystatement'.self::RANGE.'&id='.$this->party, 'rows'), 'id'));
        $this->assertSame($expected, $shape($this->classic('/partystatement1'.self::RANGE.'&id='.$this->party, 'rows'), 'id'));
    }

    public function test_an_account_statement_mixes_its_tables_by_date_and_time(): void
    {
        [, $expected] = $this->entered('tbl_transaction_currency', ['bank_account' => $this->account, 'party' => $this->party, 'branch' => $this->branch, 'type' => 2, 'amount' => 30, 'currency' => 1]);

        // a cheque takes its time from its header: the lines of tbl_expense have none
        $cheque = $this->row('tbl_expense_main', ['branch' => $this->branch, 'currency' => 1, 'exchangerate' => 1, 'total' => 5, 'subtotal' => 5, 'date' => self::DAY2, 'created_at' => self::DAY2.' 10:00:00']);
        $this->row('tbl_expense', ['expense_id' => $cheque, 'bank_account' => $this->account, 'total' => 5, 'subtotal' => 5, 'date' => self::DAY2]);
        $journal = $this->row('tbl_journal', ['from_account' => $this->account, 'from_party' => 0, 'to_party' => 0, 'branch' => $this->branch, 'amount' => 7, 'currency' => 1, 'exchangerate' => 1, 'date' => self::DAY2, 'created_at' => self::DAY2.' 16:00:00']);

        array_splice($expected, 2, 0, [$cheque]);
        $expected[] = $journal;

        $statement = AccountStatement::build($this->account, self::DAY1, self::DAY2);
        $this->assertSame($expected, array_map('intval', array_column(array_slice($statement['rows'], 1), 'doc_id')));
        $this->assertEqualsWithDelta($statement['balance'][1], end($statement['rows'])['currency_balance'], 0.01);

        $this->assertSame($expected, array_map('intval', array_column($this->classic('/accountstatement'.self::RANGE.'&id='.$this->account, 'rows'), 'id')));
    }

    // ------------------------------------------------------------------ the document lists

    public function test_the_fixing_report(): void
    {
        [, $expected] = $this->entered('tbl_fix_metal', ['party' => $this->party, 'branch' => $this->branch, 'type' => 1, 'pweight' => 1, 'amount' => 10, 'currency' => 1, 'exchangerate' => 1]);

        $this->assertSame($expected, array_column(FixingReport::build(self::DAY1, self::DAY2)['rows'], 'id'));
        $this->assertSame($expected, array_map(fn (array $row): int => (int) $row['fixing']->id, $this->classic('/fixingreport'.self::RANGE, 'rows')));

        $this->assertSame(self::SHOWN, self::times(FixingReport::build(self::DAY1, self::DAY2)['rows']));
        $this->showsTheTimes('/fixingreport'.self::RANGE);
    }

    public function test_the_x_report(): void
    {
        $expected = $this->invoices();

        $this->assertSame($expected, array_map('intval', array_column(array_filter(XReport::build(self::DAY1, self::DAY2), fn (array $row): bool => $row['is_invoice']), 'doc_id')));
        $this->assertSame($expected, array_map(fn (array $row): int => (int) $row['invoice']->id, $this->classic('/xreport'.self::RANGE, 'rows')));

        $this->assertSame(self::SHOWN, self::times(array_values(array_filter(XReport::build(self::DAY1, self::DAY2), fn (array $row): bool => $row['is_invoice']))));
        $this->showsTheTimes('/xreport'.self::RANGE);
    }

    public function test_the_filament_pages_print_the_date_and_time(): void
    {
        $this->invoices();
        $this->entered('tbl_fix_metal', ['party' => $this->party, 'branch' => $this->branch, 'type' => 1, 'pweight' => 1, 'amount' => 10, 'currency' => 1, 'exchangerate' => 1]);

        foreach (['/admin/reports/x-report'.self::RANGE, '/admin/reports/fixing-report'.self::RANGE, '/admin/reports/vat/detail'.self::RANGE.'&type=1&branch='.$this->branch] as $url) {
            $this->get($url)->assertOk()->assertSee('Date &amp; Time', false)->assertSeeInOrder(self::SHOWN);
        }
    }

    public function test_the_vat_report_detail(): void
    {
        $expected = $this->invoices();

        $this->assertSame($expected, array_map('intval', array_column(VatReportDetail::build(1, self::DAY1, self::DAY2, $this->branch)['rows'], 'id')));
        $this->assertSame($expected, array_map('intval', array_column($this->classic('/vatreportdetail'.self::RANGE.'&type=1&branch='.$this->branch, 'report_data'), 'id')));

        $this->assertSame(self::SHOWN, self::times(VatReportDetail::build(1, self::DAY1, self::DAY2, $this->branch)['rows']));
        $this->showsTheTimes('/vatreportdetail'.self::RANGE.'&type=1&branch='.$this->branch);
    }

    public function test_the_daily_report_lists_one_day_by_time(): void
    {
        $day = [self::DAY2, self::DAY2];
        $url = '/dailyreport?fromdate=05/03/2001&branch='.$this->branch;
        // the backdated document is on the other day
        $today = fn (array $ids): array => array_slice($ids, 1);
        $ids = fn (array $rows): array => array_map(fn (array $row): int => (int) $row['row']->id, $rows);

        $invoices = $today($this->invoices());
        $this->assertSame($invoices, array_column(Sales::rows($day, $this->branch), '_id'));
        $this->assertSame($invoices, $ids($this->classic($url, 'sales')));

        $bills = $today($this->bills());
        $this->assertSame($bills, array_column(Purchases::rows($day, $this->branch), '_id'));
        $this->assertSame($bills, $ids($this->classic($url, 'purchases')));

        // a metal voucher has no created_at: its time is that of its first line
        [, $metal] = $this->entered('tbl_transaction_metal', ['party' => $this->party, 'branch' => $this->branch, 'type' => 2, 'item_id' => $this->item, 'quantity' => 1, 'gweight' => 1, 'pweight' => 1], function (int $line, string $key): void {
            DB::table('tbl_transaction_metal')->where('id', $line)->update([
                'transaction_metal_id' => DB::table('tbl_transaction_metal_main')->insertGetId([
                    'party' => $this->party, 'branch' => $this->branch, 'type' => 2, 'date' => self::ENTERED[$key][0], 'to_party' => 0, 'transactionrefnumber' => '', 'memo' => '', 'creator' => 1,
                ]),
            ]);
        });
        $vouchers = array_map(fn (int $line): int => (int) DB::table('tbl_transaction_metal')->where('id', $line)->value('transaction_metal_id'), $today($metal));

        $this->assertSame($vouchers, array_column(array_filter(MetalTransactions::rows($day, $this->branch), fn (array $row): bool => isset($row['_id'])), '_id'));
        $this->assertSame($vouchers, $ids($this->classic($url, 'metaltransactions')));
    }

    public function test_the_sales_drill_downs(): void
    {
        $expected = $this->invoices();
        $ids = fn (array $rows): array => array_map(fn (array $row): int => (int) $row['rowinvoice']->id, $rows);

        $this->assertSame($expected, array_column($this->drillDown(SalesReportPartyDetail::class, $this->party), '_invoice'));
        $this->assertSame($expected, array_column($this->drillDown(SalesReportBranchDetail::class, $this->branch), '_invoice'));
        $this->assertSame($expected, array_column($this->drillDown(SalesReportSalesmanDetail::class, 77), '_invoice'));
        $this->assertSame($expected, array_column($this->drillDown(SalesReportItemDetail::class, $this->item), '_invoice'));

        $this->assertSame($expected, $ids($this->classic('/salesreportbypartydetail'.self::RANGE.'&id='.$this->party, 'rows')));
        $this->assertSame($expected, $ids($this->classic('/salesreportbybranchdetail'.self::RANGE.'&id='.$this->branch, 'rows')));
        $this->assertSame($expected, $ids($this->classic('/salesreportbysalesmandetail'.self::RANGE.'&id=77', 'rows')));
        $this->assertSame($expected, array_map(fn (array $row): int => (int) $row['rowsales']->id, $this->classic('/salesreportbyitemdetail'.self::RANGE.'&id='.$this->item, 'rows')));

        $this->assertSame(self::SHOWN, array_values(array_map(fn (array $row): string => strip_tags($row['date']), array_filter($this->drillDown(SalesReportBranchDetail::class, $this->branch), fn (array $row): bool => isset($row['_invoice'])))));
        $this->assertSame(self::SHOWN, array_values(array_map(fn (array $row): string => strip_tags($row['date']), array_filter($this->drillDown(SalesReportItemDetail::class, $this->item), fn (array $row): bool => isset($row['_invoice'])))));
        $this->showsTheTimes('/salesreportbypartydetail'.self::RANGE.'&id='.$this->party);
        $this->showsTheTimes('/salesreportbybranchdetail'.self::RANGE.'&id='.$this->branch);
        $this->showsTheTimes('/salesreportbysalesmandetail'.self::RANGE.'&id=77');
        $this->showsTheTimes('/salesreportbyitemdetail'.self::RANGE.'&id='.$this->item);
        $this->showsTheTimes('/salesreportbyitem'.self::RANGE);
    }

    public function test_the_purchase_drill_downs(): void
    {
        $expected = $this->bills();
        $ids = fn (array $rows): array => array_map(fn (array $row): int => (int) $row['rowbill']->id, $rows);

        $this->assertSame($expected, array_column($this->drillDown(PurchaseReportPartyDetail::class, $this->party), '_bill'));
        $this->assertSame($expected, array_column($this->drillDown(PurchaseReportBranchDetail::class, $this->branch), '_bill'));
        $this->assertSame($expected, array_column($this->drillDown(PurchaseReportPurchaserDetail::class, $this->user), '_bill'));
        $this->assertSame($expected, array_column($this->drillDown(PurchaseReportItemDetail::class, $this->item), '_bill'));

        $this->assertSame($expected, $ids($this->classic('/purchasereportbypartydetail'.self::RANGE.'&id='.$this->party, 'rows')));
        $this->assertSame($expected, $ids($this->classic('/purchasereportbybranchdetail'.self::RANGE.'&id='.$this->branch, 'rows')));
        $this->assertSame($expected, $ids($this->classic('/purchasereportbypurchaserdetail'.self::RANGE.'&id='.$this->user, 'rows')));
        $this->assertSame($expected, array_map(fn (array $row): int => (int) $row['rowpurchase']->id, $this->classic('/purchasereportbyitemdetail'.self::RANGE.'&id='.$this->item, 'rows')));

        $this->assertSame(self::SHOWN, array_values(array_map(fn (array $row): string => strip_tags($row['date']), array_filter($this->drillDown(PurchaseReportPartyDetail::class, $this->party), fn (array $row): bool => isset($row['_bill'])))));
        $this->showsTheTimes('/purchasereportbypartydetail'.self::RANGE.'&id='.$this->party);
        $this->showsTheTimes('/purchasereportbybranchdetail'.self::RANGE.'&id='.$this->branch);
        $this->showsTheTimes('/purchasereportbypurchaserdetail'.self::RANGE.'&id='.$this->user);
        $this->showsTheTimes('/purchasereportbyitemdetail'.self::RANGE.'&id='.$this->item);
    }

    public function test_the_sales_report_by_item_starts_with_the_oldest_month(): void
    {
        $invoices = $this->invoices();
        $older = $this->row('tbl_invoice', ['party' => $this->party, 'branch' => $this->branch, 'invoicetype' => 2, 'currency' => 1, 'exchangerate' => 1, 'total' => 1, 'date' => '2001-02-20', 'created_at' => '2001-02-20 10:00:00']);
        $this->row('tbl_invoice_details', ['invoice_id' => $older, 'item_id' => $this->item, 'description' => 'RO', 'quantity' => 1, 'total' => 1]);

        $page = new SalesReport;
        $page->filters = ['fromdate' => '2001-02-01', 'todate' => self::DAY2];
        $rows = $page->itemRows();

        $this->assertStringContainsString('February 2001', (string) $rows[0]['date']);
        $this->assertSame([$older, ...$invoices], array_column($rows, '_invoice'));

        $classic = $this->get('/salesreportbyitem?fromdate=01/02/2001&todate=05/03/2001')->assertOk();
        $this->assertSame([$older, ...$invoices], array_map(fn (object $row): int => (int) $row->invoice_id, $classic->viewData('rows')));
    }

    public function test_the_analysis_tabs_and_the_vat_registers(): void
    {
        $expected = $this->invoices();

        $this->assertSame($expected, array_column(app(SalesAnalysisService::class)->byDocument(self::DAY1, self::DAY2, $this->branch)['rows'], 'id'));

        $vat = app(VatRegisterService::class);
        $this->assertSame($expected, array_column($vat->report('sales', self::DAY1, self::DAY2, $this->branch)['rows'], 'id'));
        $this->assertSame($expected, array_column($vat->lines('sales', self::DAY1, self::DAY2, $this->branch)['rows'], 'id'));

        $this->assertSame(self::SHOWN, self::times(app(SalesAnalysisService::class)->byDocument(self::DAY1, self::DAY2, $this->branch)['rows']));
        $this->assertSame(self::SHOWN, self::times($vat->report('sales', self::DAY1, self::DAY2, $this->branch)['rows']));
        $this->showsTheTimes('/salesreportfixinvoices'.self::RANGE.'&branch='.$this->branch);
        $this->showsTheTimes('/vatreportsales'.self::RANGE.'&branch='.$this->branch);

        // Zero Rated mixes invoices and sales returns: entered at 13:00, the return comes before the sale of 15:00
        $zeroRated = function (string $table, string $details, string $parent, array $values, string $time): int {
            $id = $this->row($table, $values + ['party' => $this->party, 'branch' => $this->branch, 'currency' => 1, 'exchangerate' => 1, 'subtotal' => 100, 'total' => 100, 'date' => self::DAY2, 'created_at' => self::DAY2.' '.$time]);
            $this->row($details, [$parent => $id, 'item_id' => $this->item, 'description' => 'RO', 'quantity' => 1, 'subtotal' => 100, 'total' => 100]);

            return $id;
        };
        $morning = $zeroRated('tbl_invoice', 'tbl_invoice_details', 'invoice_id', ['invoicetype' => 2, 'invoicetax' => 0], '09:00:00');
        $evening = $zeroRated('tbl_invoice', 'tbl_invoice_details', 'invoice_id', ['invoicetype' => 2, 'invoicetax' => 0], '15:00:00');
        $return = $zeroRated('tbl_sales_return', 'tbl_sales_return_details', 'salesreturn_id', ['salesreturntype' => 2, 'salesreturntax' => 0], '13:00:00');
        $this->assertSame([$morning, $return, $evening], array_column($vat->report('zerorated', self::DAY2, self::DAY2, $this->branch)['rows'], 'id'));

        [, $paid] = $this->entered('tbl_transaction_currency', ['party' => 0, 'branch' => $this->branch, 'type' => 1, 'amount' => 30, 'currency' => 1]);
        $this->assertSame($paid, array_column($vat->report('paid', self::DAY1, self::DAY2, $this->branch)['rows'], 'id'));
        $this->assertSame(self::SHOWN, self::times($vat->report('paid', self::DAY1, self::DAY2, $this->branch)['rows']));

        [, $cheques] = $this->entered('tbl_expense_main', ['branch' => $this->branch, 'currency' => 1, 'exchangerate' => 1, 'subtotal' => 100, 'total' => 105]);
        $this->assertSame($cheques, array_column($vat->report('expenses', self::DAY1, self::DAY2, $this->branch)['rows'], 'id'));
        $this->assertSame(self::SHOWN, self::times($vat->report('expenses', self::DAY1, self::DAY2, $this->branch)['rows']));
    }

    public function test_the_gold_sheet_mixes_its_kinds_by_date_and_time(): void
    {
        $invoices = $this->invoices();
        // a fixing at 10:00 sits between two sales, though a fixing comes after a document on a tie
        $fixing = $this->row('tbl_fix_metal', ['party' => $this->party, 'branch' => $this->branch, 'type' => 1, 'pweight' => 1, 'amount' => 10, 'currency' => 1, 'exchangerate' => 1, 'date' => self::DAY2, 'created_at' => self::DAY2.' 10:00:00']);

        $rows = app(MetalLedgerService::class)->build(\App\Support\Metal::GOLD, self::DAY1, self::DAY2, $this->branch)['rows'];

        $this->assertSame(
            [['document', $invoices[0]], ['document', $invoices[1]], ['fixing', $fixing], ['document', $invoices[2]], ['document', $invoices[3]]],
            array_map(fn (array $row): array => [$row['kind'], $row['id']], $rows),
        );
    }

    public function test_the_barcode_reports_follow_the_sale(): void
    {
        // sold in this order of barcodes, which is neither the order of the sales nor its reverse
        $vendor = $this->row('tbl_bill', ['party' => $this->party, 'branch' => $this->branch, 'date' => self::DAY1]);
        $barcodes = [];
        $this->entered('tbl_invoice', ['party' => $this->party, 'branch' => $this->branch, 'invoicetype' => 2, 'currency' => 1, 'exchangerate' => 1], function (int $invoice, string $key) use ($vendor, &$barcodes): void {
            $barcodes[$key] = 'RO-'.$key;
            $piece = $this->row('tbl_item_barcode', ['item_id' => $this->item, 'barcode' => $barcodes[$key], 'in_type' => 1, 'in_ref_id' => $vendor, 'out_ref_id' => $invoice, 'gweight' => 1, 'pweight' => 1, 'branch' => $this->branch]);
            $this->row('tbl_invoice_details', ['invoice_id' => $invoice, 'item_id' => $this->item, 'item_details_id' => $piece, 'description' => 'RO', 'quantity' => 1, 'totalmaking' => 5]);
        });
        $expected = [$barcodes['backdated'], $barcodes['early'], $barcodes['middle'], $barcodes['late']];

        $this->assertSame($expected, array_column(MakingPnlByBarcode::build(self::DAY1, self::DAY2)['rows'], 'barcode'));
        $this->assertSame($expected, array_map(fn (array $row): string => (string) $row['barcode']->barcode, $this->classic('/makingpnlbybarcode'.self::RANGE, 'rows')));

        $this->assertSame(self::SHOWN, array_column(MakingPnlByBarcode::build(self::DAY1, self::DAY2)['rows'], 'date'));
        $this->showsTheTimes('/makingpnlbybarcode'.self::RANGE);

        // the Shopify catalogue is not this test's business
        Cache::setDefaultDriver('array');
        Cache::put('shopify:sku-handles', [], 600);

        $this->assertSame($expected, array_column(SoldOutByVendor::build(self::DAY1, self::DAY2), 'barcode'));
    }
}

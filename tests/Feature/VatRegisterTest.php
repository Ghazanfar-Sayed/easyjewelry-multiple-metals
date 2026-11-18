<?php

namespace Tests\Feature;

use App\Filament\Pages\Reports\FtaAuditFile;
use App\Filament\Pages\Reports\Vat\VatOnExpense;
use App\Filament\Pages\Reports\Vat\VatOnPurchaseReturn;
use App\Filament\Pages\Reports\Vat\VatOnSales;
use App\Filament\Pages\Reports\Vat\VatOnSalesReturn;
use App\Filament\Pages\Reports\Vat\VatPaid;
use App\Filament\Pages\Reports\Vat\VatReceived;
use App\Filament\Pages\Reports\Vat\VatRegisterPage;
use App\Filament\Pages\Reports\Vat\ZeroRatedSales;
use App\Filament\Pages\Reports\VatReport;
use App\Filament\Pages\Reports\VatReportDetail;
use App\Filament\Pages\Reports\VatReturn;
use App\Filament\Pages\Reports\VoidedDocuments;
use App\Models\User;
use App\Providers\Filament\AdminPanelProvider;
use App\Services\VatRegisterService;
use App\Support\AccountCodes;
use Filament\Facades\Filament;
use Illuminate\Support\Facades\DB;
use Livewire\Livewire;
use Tests\Concerns\InsertsLegacyRows;
use Tests\TestCase;

/**
 * The VAT registers on a branch and a date of their own: a mixed invoice (a taxable and a
 * non-taxable line), an Unfix invoice whose line subtotal still carries a metal value, a tax-free
 * USD invoice and a sales return; a taxable and a tax-free bill and a purchase return; a cheque
 * charging two accounts and one without VAT; a VAT payment and a refund. Every figure below is
 * worked out by hand, and each register's VAT must equal its lines of the VAT Report.
 *
 * Runs against the development MySQL database inside a transaction that is always rolled back:
 *
 *   APP_ENV=testing vendor/bin/phpunit --no-configuration tests/Feature/VatRegisterTest.php
 */
class VatRegisterTest extends TestCase
{
    use InsertsLegacyRows;

    private const BRANCH = 9;

    private const DATE = '2031-06-15';

    private const USD_RATE = 3.6725;

    /** @var array<string, int> */
    private array $id = [];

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

    public function test_vat_on_sales_lists_the_invoices_with_vat(): void
    {
        $report = app(VatRegisterService::class)->report('sales', self::DATE, self::DATE, self::BRANCH);

        $this->assertSame(
            [
                // the taxable line of the mixed invoice; the other line is zero rated
                ['invoice', $this->id['mixed'], 'VR Customer 0501', 'TRN-C-100', 'Fix', 1000.0, 50.0, 1050.0],
                // Unfix: the making (300), not the line subtotal that still carries a metal value
                ['invoice', $this->id['unfix'], 'VR Customer 0501', 'TRN-C-100', 'Unfix', 300.0, 15.0, 315.0],
            ],
            $this->shape($report['rows'], ['kind', 'id', 'label', 'trn', 'fix', 'standard', 'vat', 'total'])
        );
        $this->assertSame(['standard' => 1300.0, 'vat' => 65.0, 'total' => 1365.0], $report['totals']['net']);

        // = VAT on Sales of the VAT Report
        $this->assertSame(65.0, $this->vatReport('VAT on Sales'));
    }

    public function test_vat_on_sales_return_lists_the_credit_notes_with_vat(): void
    {
        $report = app(VatRegisterService::class)->report('salesreturns', self::DATE, self::DATE, self::BRANCH);

        // positive, as the VAT Report's line
        $this->assertSame(
            [['salesreturn', $this->id['salesreturn'], 'VR Customer 0501', 'TRN-C-100', 200.0, 10.0, 210.0]],
            $this->shape($report['rows'], ['kind', 'id', 'label', 'trn', 'standard', 'vat', 'total'])
        );
        $this->assertSame(10.0, $report['totals']['net']['vat']);
        $this->assertSame(10.0, $this->vatReport('VAT on Sales Return'));
    }

    public function test_zero_rated_sales_take_the_lines_without_vat(): void
    {
        $report = app(VatRegisterService::class)->zeroRated(self::DATE, self::DATE, self::BRANCH);

        $this->assertSame(
            [
                ['invoice', $this->id['mixed'], 'Non-taxable items', 500.0],
                ['invoice', $this->id['taxfree'], 'Tax-free invoice', 3672.5],
            ],
            $this->shape($report['rows'], ['kind', 'id', 'reason', 'zero'])
        );
        $this->assertSame(['zero' => 4172.5], $report['totals']['net']);
    }

    public function test_vat_on_purchases_lists_the_bills_with_vat(): void
    {
        $report = app(VatRegisterService::class)->report('purchases', self::DATE, self::DATE, self::BRANCH);

        // the tax-free bill is left out
        $this->assertSame(
            [['bill', $this->id['bill'], 'VR Supplier 0601', 'TRN-S-200', 2000.0, 100.0]],
            $this->shape($report['rows'], ['kind', 'id', 'label', 'trn', 'standard', 'vat'])
        );
        $this->assertSame(100.0, $this->vatReport('VAT on Purchase'));
    }

    public function test_vat_on_purchase_return_lists_the_debit_notes_with_vat(): void
    {
        $report = app(VatRegisterService::class)->report('purchasereturns', self::DATE, self::DATE, self::BRANCH);

        $this->assertSame(
            [['purchasereturn', $this->id['purchasereturn'], 'VR Supplier 0601', 'TRN-S-200', 400.0, 20.0, 420.0]],
            $this->shape($report['rows'], ['kind', 'id', 'label', 'trn', 'standard', 'vat', 'total'])
        );
        $this->assertSame(20.0, $this->vatReport('VAT on Purchase Return'));
    }

    public function test_vat_on_expenses_lists_the_cheques_with_vat(): void
    {
        $report = app(VatRegisterService::class)->expenses(self::DATE, self::DATE, self::BRANCH);

        $this->assertSame(
            [['expense', $this->id['cheque'], 'VR Supplier 0601', 'VR Rent, VR Utilities', 500.0, 25.0, 525.0]],
            $this->shape($report['rows'], ['kind', 'id', 'label', 'accounts', 'net', 'vat', 'total'])
        );
        $this->assertSame(25.0, $this->vatReport('VAT on Expense'));
    }

    public function test_vat_paid_and_vat_received_list_the_payments_without_a_party(): void
    {
        $service = app(VatRegisterService::class);
        $paid = $service->report('paid', self::DATE, self::DATE, self::BRANCH);
        $received = $service->report('received', self::DATE, self::DATE, self::BRANCH);

        // the receipt from the customer has a party: not VAT
        $this->assertSame(
            [['VAT Payment #'.$this->id['payment'], 'VR Bank', 'Cheque', 'CHQ-77', 1000.0]],
            $this->shape($paid['rows'], ['document', 'bank', 'method', 'cheque', 'amount'])
        );
        $this->assertSame(
            [['VAT Refund #'.$this->id['refund'], 'VR Bank', 200.0]],
            $this->shape($received['rows'], ['document', 'bank', 'amount'])
        );
        $this->assertSame([1000.0, 200.0], [$paid['totals']['net']['amount'], $received['totals']['net']['amount']]);
        $this->assertSame([1000.0, 200.0], [$this->vatReport('VAT Paid'), $this->vatReport('VAT Received')]);
    }

    /** Every register's title is its VAT Report line, in the VAT Report's order. */
    public function test_there_is_one_register_per_line_of_the_vat_report(): void
    {
        $lines = array_column(array_filter(VatReport::build(self::DATE, self::DATE, self::BRANCH)['rows'], fn (array $row) => $row['type'] !== AccountCodes::vatPayableLabel(false, true)), 'type');

        $this->assertSame($lines, array_column(VatRegisterService::REGISTERS, 'title'));
        $this->assertSame(array_keys(VatRegisterService::REGISTERS), array_keys(VatRegisterPage::PAGES));
    }

    /** One row per item line, adding up to the documents; the item and its VAT rate on each. */
    public function test_the_line_view_adds_up_to_the_documents(): void
    {
        $service = app(VatRegisterService::class);

        foreach (['sales', 'zerorated', 'salesreturns', 'purchases', 'purchasereturns', 'expenses'] as $register) {
            $this->assertSame(
                array_map(fn ($sum) => round($sum, 6), $service->report($register, self::DATE, self::DATE, self::BRANCH)['totals']['net']),
                array_map(fn ($sum) => round($sum, 6), $service->lines($register, self::DATE, self::DATE, self::BRANCH)['totals']['net']),
                $register
            );
        }

        $this->assertSame(
            [
                [$this->id['mixed'], 'VR-22', '5%', 1000.0, 50.0],
                [$this->id['unfix'], 'VR-22', '5%', 300.0, 15.0],
            ],
            $this->shape($service->lines('sales', self::DATE, self::DATE, self::BRANCH)['rows'], ['id', 'item', 'vatrate', 'standard', 'vat'])
        );

        // the mixed invoice's non-taxable line and the tax-free USD invoice
        $this->assertSame(
            [[$this->id['mixed'], 500.0], [$this->id['taxfree'], 3672.5]],
            $this->shape($service->lines('zerorated', self::DATE, self::DATE, self::BRANCH)['rows'], ['id', 'zero'])
        );

        // one row per account the cheque charged
        $this->assertSame(
            [['VR Rent', 300.0, 15.0], ['VR Utilities', 200.0, 10.0]],
            $this->shape($service->lines('expenses', self::DATE, self::DATE, self::BRANCH)['rows'], ['account', 'net', 'vat'])
        );
    }

    /** A Fix invoice whose VAT carries a roundoff: one adjustment row keeps the line view on the document VAT. */
    public function test_the_line_view_adds_the_roundoff_of_a_document(): void
    {
        $customer = (int) DB::table('tbl_party')->where('trn', 'TRN-C-100')->value('id');
        $item = (int) DB::table('tbl_item')->where('item_code', 'VR-22')->value('id');
        $id = $this->document('invoice', $customer, 2, 1, 1.0, $item, [[100, 0, 5], [100, 0, 5]], '2031-07-01');
        DB::table('tbl_invoice')->where('id', $id)->update(['roundoff' => 0.4]);

        $service = app(VatRegisterService::class);
        $lines = $service->lines('sales', '2031-07-01', '2031-07-01', self::BRANCH);

        $this->assertSame(
            [['VR-22', 100.0, 5.0], ['VR-22', 100.0, 5.0], ['', 0.0, 0.4]],
            $this->shape($lines['rows'], ['item', 'standard', 'vat'])
        );
        $this->assertSame(10.4, round($lines['totals']['net']['vat'], 6));
        $this->assertSame(10.4, round($service->report('sales', '2031-07-01', '2031-07-01', self::BRANCH)['totals']['net']['vat'], 6));
    }

    public function test_the_summary_adds_the_register_up_by_month_and_by_type(): void
    {
        $service = app(VatRegisterService::class);
        $rows = $service->report('sales', self::DATE, '2031-06-16', self::BRANCH)['rows'];

        $this->assertSame(
            ['2031-06' => ['label' => 'Jun 2031', 'count' => 3, 'standard' => 2299.0, 'vat' => 114.95, 'total' => 2413.95]],
            array_map(fn (array $month) => array_map(fn ($value) => is_float($value) ? round($value, 6) : $value, $month), $service->byMonth($rows, ['standard', 'vat', 'total']))
        );
        $this->assertSame(
            ['Fix' => 2, 'Unfix' => 1],
            array_map(fn (array $group) => $group['count'], $service->breakdown($rows, 'fix', ['vat']))
        );
    }

    public function test_the_classic_pages_render_the_registers(): void
    {
        $admin = User::where('role', 1)->firstOrFail();
        $query = 'fromdate=15/06/2031&todate=15/06/2031&branch='.self::BRANCH;

        $this->actingAs($admin)
            ->get('/vatreportsales?'.$query)
            ->assertOk()
            ->assertSee('TRN-C-100')
            ->assertDontSee('Sales Return #'.$this->id['salesreturn'])
            ->assertSee('1,365.00')
            ->assertSee('viewinvoice?id='.$this->id['mixed'], false)
            ->assertSee('By Month')
            ->assertSee('Jun 2031')
            ->assertSee('adds up to <b>VAT on Sales</b>', false);

        $this->actingAs($admin)->get('/vatreportsales?'.$query.'&show=lines')->assertOk()->assertSee('<td>VR-22</td>', false)->assertSee('5%')->assertSee('1,365.00');

        $this->actingAs($admin)->get('/vatreportzerorated?'.$query)->assertOk()->assertSee('4,172.50')->assertSee('Tax-free invoice');
        $this->actingAs($admin)->get('/vatreportsalesreturns?'.$query)->assertOk()->assertSee('Sales Return #'.$this->id['salesreturn'])->assertSee('210.00')->assertSee('viewsalesreturn?id='.$this->id['salesreturn'], false);
        $this->actingAs($admin)->get('/vatreportpurchases?'.$query)->assertOk()->assertSee('TRN-S-200')->assertSee('viewbill?id='.$this->id['bill'], false);
        $this->actingAs($admin)->get('/vatreportpurchasereturns?'.$query)->assertOk()->assertSee('420.00')->assertSee('viewpurchasereturn?id='.$this->id['purchasereturn'], false);
        $this->actingAs($admin)->get('/vatreportexpenses?'.$query)->assertOk()->assertSee('VR Rent, VR Utilities')->assertSee('viewexpense?id='.$this->id['cheque'], false);
        $this->actingAs($admin)->get('/vatreportpaid?'.$query)->assertOk()->assertSee('VAT Payment #'.$this->id['payment'])->assertDontSee('VAT Refund #')->assertSee('1,000.00');
        $this->actingAs($admin)->get('/vatreportreceived?'.$query)->assertOk()->assertSee('VAT Refund #'.$this->id['refund'])->assertDontSee('VAT Payment #');

        // the VAT Report's lines open their pages
        $this->actingAs($admin)->get('/vatreport?'.$query)->assertOk()->assertSee('vatreportreceived?fromdate=15%2F06%2F2031', false);
    }

    /** The VAT Center of both sidebars: VAT Filing, VAT Codes and VAT Registers (one page per VAT line). */
    public function test_the_sidebars_have_a_vat_center(): void
    {
        $admin = User::where('role', 1)->firstOrFail();

        $html = $this->actingAs($admin)->get('/vatreportsales')->assertOk()->getContent();
        $center = strpos($html, 'data-section="vat"');
        $group = strpos($html, '<p>VAT Registers<i');
        $this->assertNotFalse($center);
        $this->assertNotFalse($group);
        $this->assertGreaterThan($center, $group);
        $this->assertLessThan(strpos($html, 'data-section="admin"'), $group);
        foreach (array_keys(VatRegisterService::REGISTERS) as $register) {
            $this->assertStringContainsString(url('/vatreport'.$register).'"', substr($html, $group, 6000), $register);
        }
        // one name for the filing group in both UIs: "VAT Filing" (the Classic sidebar said "Tax Filing")
        $filing = strpos($html, '<p>VAT Filing<i');
        $this->assertNotFalse($filing);
        $this->assertGreaterThan($center, $filing);
        $this->assertLessThan($group, $filing);
        $this->assertStringNotContainsString('Tax Filing', $html);
        $this->assertStringContainsString(url('/vatreturn').'"', substr($html, $filing, 3000));
        foreach (['/vatreturn', '/ftaauditfile', '/voideddocuments', '/viewvatcodes'] as $link) {
            $at = strpos($html, url($link).'"');
            $this->assertGreaterThan($center, $at, $link);
            $this->assertLessThan(strpos($html, 'data-section="admin"'), $at, $link);
        }

        $this->assertSame('VAT Registers', VatReport::getNavigationGroup());
        foreach (VatRegisterPage::PAGES as $page) {
            $this->assertSame('VAT Registers', $page::getNavigationGroup());
        }
        foreach ([VatReturn::class, FtaAuditFile::class, VoidedDocuments::class] as $page) {
            $this->assertSame('VAT Filing', $page::getNavigationGroup(), $page);
        }
        $this->assertSame(['VAT Filing', 'VAT Codes', 'VAT Registers'], AdminPanelProvider::CENTERS['vat']['groups']);
        $at = array_search('VAT Filing', AdminPanelProvider::GROUPS, true);
        $this->assertSame(['VAT Filing', 'VAT Codes', 'VAT Registers'], array_slice(AdminPanelProvider::GROUPS, $at, 3));
    }

    public function test_the_filament_pages_render_the_registers(): void
    {
        $admin = User::where('role', 1)->firstOrFail();
        Filament::setCurrentPanel(Filament::getPanel('admin'));
        $filters = ['fromdate' => self::DATE, 'todate' => self::DATE, 'branch' => self::BRANCH];

        Livewire::actingAs($admin)
            ->test(VatOnSales::class, ['filters' => $filters])
            ->assertOk()
            ->assertSee('TRN-C-100')
            ->assertSee('1,365.00')
            ->assertSee('Jun 2031')
            ->assertSee('Lines (every item)');

        Livewire::actingAs($admin)
            ->test(VatOnSales::class, ['filters' => $filters, 'show' => 'lines'])
            ->assertOk()
            ->assertSee('VR-22')
            ->assertSee('5%')
            ->assertSee('1,365.00');

        Livewire::actingAs($admin)
            ->test(VatOnSalesReturn::class, ['filters' => $filters])
            ->assertOk()
            ->assertSee('Sales Return #'.$this->id['salesreturn'])
            ->assertSee('210.00');

        Livewire::actingAs($admin)
            ->test(VatOnPurchaseReturn::class, ['filters' => $filters])
            ->assertOk()
            ->assertSee('Purchase Return #'.$this->id['purchasereturn'])
            ->assertSee('420.00');

        Livewire::actingAs($admin)
            ->test(ZeroRatedSales::class, ['filters' => $filters])
            ->assertOk()
            ->assertSee('Non-taxable items')
            ->assertSee('4,172.50');

        Livewire::actingAs($admin)
            ->test(VatOnExpense::class, ['filters' => $filters])
            ->assertOk()
            ->assertSee('By Account')
            ->assertSee('VR Utilities');

        Livewire::actingAs($admin)
            ->test(VatPaid::class, ['filters' => $filters])
            ->assertOk()
            ->assertSee('VAT Payment #'.$this->id['payment'])
            ->assertSee('CHQ-77')
            ->assertDontSee('VAT Refund #');

        Livewire::actingAs($admin)
            ->test(VatReceived::class, ['filters' => $filters])
            ->assertOk()
            ->assertSee('VAT Refund #'.$this->id['refund'])
            ->assertSee('200.00');

        // the old tabbed page's links still land on the register
        $this->actingAs($admin)
            ->get('/admin/reports/vat-registers?tab=paid')
            ->assertRedirect(VatPaid::getUrl());
    }

    /** The VAT code of the item on every line, the codes of its lines on every document, and a breakdown per code. */
    public function test_the_registers_show_the_vat_codes_of_the_items(): void
    {
        $service = app(VatRegisterService::class);

        $sales = $service->report('sales', self::DATE, self::DATE, self::BRANCH);
        $this->assertSame(['VR-SR', 'VR-SR'], array_column($sales['rows'], 'vatcodes'));
        $this->assertSame(['VR-SR', 'VR-SR'], array_column($service->report('zerorated', self::DATE, self::DATE, self::BRANCH)['rows'], 'zerocodes'));
        $this->assertSame(['VR-SR', 'VR-SR'], array_column($service->lines('sales', self::DATE, self::DATE, self::BRANCH)['rows'], 'vatcode'));

        $byCode = $service->breakdowns('sales', $sales, fn () => $service->lines('sales', self::DATE, self::DATE, self::BRANCH))['VAT Code'];
        $this->assertSame(['VR-SR'], array_keys($byCode));
        $this->assertSame(['VR-SR — VR Standard (5%)', 2, 65.0], [$byCode['VR-SR']['label'], $byCode['VR-SR']['count'], round($byCode['VR-SR']['vat'], 6)]);

        // an item without a code
        DB::table('tbl_item')->where('item_code', 'VR-22')->update(['vat_code_id' => null]);
        $this->assertSame(
            [VatRegisterService::NO_VAT_CODE],
            array_keys($service->breakdowns('sales', $sales, fn () => $service->lines('sales', self::DATE, self::DATE, self::BRANCH))['VAT Code'])
        );
    }

    /** The VAT Report per VAT code: sales and purchases net of their returns, the VAT on its lines. */
    public function test_the_vat_report_splits_sales_and_purchases_by_vat_code(): void
    {
        $byCode = app(VatRegisterService::class)->byVatCode(self::DATE, self::DATE, self::BRANCH);

        $this->assertSame(['VR-SR'], array_keys($byCode));
        $this->assertSame(
            // sales: 1000 + 500 (mixed) + 300 (Unfix making) + 3672.5 (tax-free USD) − 200 (return); purchases: 2000 + 700 − 400
            ['label' => 'VR-SR — VR Standard (5%)', 'sales' => 5272.5, 'sales_vat' => 55.0, 'purchases' => 2300.0, 'purchases_vat' => 80.0],
            array_map(fn ($value) => is_float($value) ? round($value, 6) : $value, $byCode['VR-SR'])
        );
        // = VAT on Sales − VAT on Sales Return, VAT on Purchase − VAT on Purchase Return
        $this->assertSame(
            [55.0, 80.0],
            [$this->vatReport('VAT on Sales') - $this->vatReport('VAT on Sales Return'), $this->vatReport('VAT on Purchase') - $this->vatReport('VAT on Purchase Return')]
        );

        $admin = User::where('role', 1)->firstOrFail();
        $query = 'fromdate=15/06/2031&todate=15/06/2031&branch='.self::BRANCH;
        $this->actingAs($admin)->get('/vatreport?'.$query)->assertOk()->assertSee('By VAT Code')->assertSee('VR-SR — VR Standard (5%)')->assertSee('5,272.50');
        $this->actingAs($admin)->get('/vatreportsales?'.$query)->assertOk()->assertSee('By VAT Code')->assertSee('VR-SR — VR Standard (5%)');
        $this->actingAs($admin)->get('/vatreportsales?'.$query.'&show=lines')->assertOk()->assertSee('<td>VR-SR</td>', false);

        Filament::setCurrentPanel(Filament::getPanel('admin'));
        Livewire::actingAs($admin)
            ->test(VatReport::class, ['filters' => ['fromdate' => self::DATE, 'todate' => self::DATE, 'branch' => self::BRANCH]])
            ->assertOk()
            ->assertSee('By VAT Code')
            ->assertSee('5,272.50');
        Livewire::actingAs($admin)
            ->test(VatOnSales::class, ['filters' => ['fromdate' => self::DATE, 'todate' => self::DATE, 'branch' => self::BRANCH]])
            ->assertOk()
            ->assertSee('By VAT Code')
            ->assertSee('VR-SR — VR Standard (5%)');
    }

    /** Zero Rated Sales has a View too: detail type 8 lists the invoices of the row and adds up to it. */
    public function test_the_zero_rated_line_opens_its_detail(): void
    {
        $vatReport = VatReport::build(self::DATE, self::DATE, self::BRANCH);
        $row = collect($vatReport['rows'])->firstWhere('type', 'Zero Rated Sales');
        $this->assertNotNull($row['url']);
        $this->assertStringContainsString('type=8', $row['url']);

        $detail = VatReportDetail::build(8, self::DATE, self::DATE, self::BRANCH);
        // FTA plan F11: the Zero Rated Sales register — the non-taxable line of the mixed invoice (500)
        // and the tax-free USD invoice (1000 x 3.6725); the legacy rule (invoicetax = 0) missed both
        $this->assertSame([$this->id['mixed'], $this->id['taxfree']], array_map('intval', array_column($detail['rows'], 'id')));
        $this->assertSame(4172.5, round($detail['total'], 6));
        $this->assertSame(0.0, (float) $detail['vatbalance']);
        $this->assertSame('4,172.50', explode(' ', strip_tags($row['net']))[0]);

        $admin = User::where('role', 1)->firstOrFail();
        $this->actingAs($admin)->get('/vatreport?fromdate=15/06/2031&todate=15/06/2031&branch='.self::BRANCH)->assertOk()->assertSee('type=8', false);
        $this->actingAs($admin)->get('/vatreportdetail?fromdate=2031-06-15&todate=2031-06-15&branch='.self::BRANCH.'&type=8')->assertOk()->assertSee('Zero Rated Sales')->assertSee('3,672.50');
    }

    // ------------------------------------------------------------------ data

    /** The VAT Amount of one line of the VAT Report on DATE and BRANCH. */
    private function vatReport(string $line): float
    {
        foreach (VatReport::build(self::DATE, self::DATE, self::BRANCH)['rows'] as $row) {
            if ($row['type'] === $line) {
                return (float) str_replace(',', '', strip_tags(explode(' ', $row['vat'])[0]));
            }
        }

        return NAN;
    }

    private function documents(): void
    {
        $customer = $this->row('tbl_party', ['party_name' => 'VR Customer', 'contact_number' => '0501', 'trn' => 'TRN-C-100', 'currency' => 1]);
        $supplier = $this->row('tbl_party', ['party_name' => 'VR Supplier', 'contact_number' => '0601', 'trn' => 'TRN-S-200', 'currency' => 1]);
        $this->id['vatcode'] = $this->row('tbl_vat_code', ['code' => 'VR-SR', 'name' => 'VR Standard', 'rate' => 5]);
        $item = $this->row('tbl_item', ['item_code' => 'VR-22', 'description' => 'VR item', 'karat' => '22', 'barcodeable' => 2, 'taxable' => 1, 'vat_code_id' => $this->id['vatcode']]);

        // [subtotal, totalmaking, vat] per line; the header carries their sums
        $this->id['mixed'] = $this->document('invoice', $customer, 2, 1, 1.0, $item, [[1000, 200, 50], [500, 100, 0]]);
        $this->id['unfix'] = $this->document('invoice', $customer, 1, 1, 1.0, $item, [[2300, 300, 15]]);
        $this->id['taxfree'] = $this->document('invoice', $customer, 2, 2, self::USD_RATE, $item, [[1000, 100, 0]]);
        $this->id['salesreturn'] = $this->document('salesreturn', $customer, 2, 1, 1.0, $item, [[200, 50, 10]]);
        $this->document('invoice', $customer, 2, 1, 1.0, $item, [[999, 0, 49.95]], '2031-06-16');
        $this->document('invoice', $customer, 2, 1, 1.0, $item, [[999, 0, 49.95]], self::DATE, 8);

        $this->id['bill'] = $this->document('bill', $supplier, 2, 1, 1.0, $item, [[2000, 300, 100]]);
        $this->document('bill', $supplier, 2, 2, 1.0, $item, [[700, 0, 0]]);
        $this->id['purchasereturn'] = $this->document('purchasereturn', $supplier, 2, 1, 1.0, $item, [[400, 0, 20]]);

        $bank = $this->row('tbl_account', ['name' => 'VR Bank', 'type' => 1, 'currency' => 1]);
        $rent = $this->row('tbl_account', ['name' => 'VR Rent', 'type' => 2, 'currency' => 1]);
        $utilities = $this->row('tbl_account', ['name' => 'VR Utilities', 'type' => 2, 'currency' => 1]);
        $this->id['cheque'] = $this->cheque($supplier, $bank, [[$rent, 300, 15], [$utilities, 200, 10]]);
        $this->cheque($supplier, $bank, [[$rent, 50, 0]]);

        foreach (['payment' => [1, 0, 1000, 4], 'refund' => [2, 0, 200, 5], 'receipt' => [2, $customer, 5000, 1]] as $key => [$type, $party, $amount, $method]) {
            $this->id[$key] = $this->row('tbl_transaction_currency', [
                'type' => $type, 'party' => $party, 'amount' => $amount, 'currency' => 1, 'method' => $method,
                'chequenumber' => $method === 4 ? 'CHQ-77' : '', 'bank_account' => $bank, 'date' => self::DATE, 'branch' => self::BRANCH,
            ]);
        }
    }

    /** A document of VatRegisterService::DOCUMENTS whose header carries the sums of its lines. */
    private function document(string $kind, int $party, int $type, int $tax, float $rate, int $item, array $lines, string $date = self::DATE, int $branch = self::BRANCH): int
    {
        [$header, $details, $parent, $typeColumn, $taxColumn] = VatRegisterService::DOCUMENTS[$kind];
        $subtotal = array_sum(array_column($lines, 0));
        $making = array_sum(array_column($lines, 1));
        $vat = array_sum(array_column($lines, 2));

        $id = $this->row($header, [
            $typeColumn => $type, $taxColumn => $tax, 'date' => $date, 'party' => $party, 'currency' => 1, 'exchangerate' => $rate,
            'subtotal' => $subtotal, 'vat' => $vat, 'total' => $subtotal + $vat,
            // an Unfix document's VAT is on its making: totalmaking = subtotalmaking + that VAT
            'subtotalmaking' => $making, 'totalmaking' => $making + ($type === 1 ? $vat : 0), 'branch' => $branch,
        ]);

        foreach ($lines as [$lineSubtotal, $lineMaking, $lineVat]) {
            $this->row($details, [
                $parent => $id, 'item_id' => $item, 'quantity' => 1, 'gweight' => 1, 'pweight' => 0.92,
                'subtotal' => $lineSubtotal, 'totalmaking' => $lineMaking, 'vat' => $lineVat, 'total' => $lineSubtotal + $lineVat, 'branch' => $branch,
            ]);
        }

        return $id;
    }

    /** An expense cheque on DATE; $lines = [[account charged, VAT-free amount, VAT]] (`bank_account` is the account charged). */
    private function cheque(int $party, int $bank, array $lines): int
    {
        $subtotal = array_sum(array_column($lines, 1));
        $vat = array_sum(array_column($lines, 2));

        $id = $this->row('tbl_expense_main', [
            'date' => self::DATE, 'party' => $party, 'expense_account' => $bank, 'currency' => 1, 'exchangerate' => 1,
            'subtotal' => $subtotal, 'vat' => $vat, 'total' => $subtotal + $vat, 'branch' => self::BRANCH,
        ]);

        foreach ($lines as [$account, $amount, $lineVat]) {
            $this->row('tbl_expense', [
                'expense_id' => $id, 'date' => self::DATE, 'party' => $party, 'currency' => 1, 'exchangerate' => 1,
                'expense_account' => $bank, 'bank_account' => $account, 'subtotal' => $amount, 'vat' => $lineVat, 'total' => $amount + $lineVat,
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

<?php

namespace Tests\Feature;

use App\Filament\Pages\Reports\EInvoicing;
use App\Filament\Pages\Reports\ReceivedEInvoices;
use App\Http\Controllers\Pages\EinvoicingController;
use App\Models\Role;
use App\Models\User;
use App\Services\EInvoice\EInvoiceExport;
use App\Services\EInvoice\Inbound\InboundMatcher;
use App\Services\EInvoice\Inbound\InboundSync;
use App\Services\EInvoice\PostingService;
use App\Services\SiteConfig;
use App\Support\ClosingDate;
use App\Support\LegacyAccess;
use App\Support\PostedDocument;
use Filament\Facades\Filament;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;
use Livewire\Features\SupportTesting\Testable;
use Livewire\Livewire;
use PhpOffice\PhpSpreadsheet\IOFactory;
use PhpOffice\PhpSpreadsheet\Shared\Date as ExcelDate;
use PhpOffice\PhpSpreadsheet\Worksheet\Worksheet;
use Tests\Concerns\InsertsLegacyRows;
use Tests\TestCase;

/**
 * The Excel / CSV export of the e-invoicing register and of "Received e-invoices", in both UIs: every row of the
 * page's filters (not only the page shown), one value per column, real dates and numbers in Excel with the TRN kept
 * as text, logged, and only for a user who may open the page.
 *
 *   APP_ENV=testing vendor/bin/phpunit --no-configuration tests/Feature/EInvoiceExportTest.php
 */
class EInvoiceExportTest extends TestCase
{
    use InsertsLegacyRows;

    private const SHOP_TRN = '100123456700003';

    private User $admin;

    private int $customer;

    private int $item;

    protected function setUp(): void
    {
        parent::setUp();

        DB::beginTransaction();
        DB::table('tbl_config')->where('id', 1)->update(['classic_ui' => 1, 'closing_date' => null, 'amount_accuracy' => 2, 'trn' => self::SHOP_TRN,
            'einvoice_start_date' => '2026-10-01']);
        DB::table('tbl_branch')->update(['closing_date' => null]);
        DB::table('tbl_vat_return')->delete();
        DB::table('tbl_einvoice_inbound')->delete();
        config(['einvoice.provider' => 'sample']);
        Storage::fake('local');
        $this->refreshCaches();
        Filament::setCurrentPanel(Filament::getPanel('admin'));

        $this->admin = User::where('role', Role::ADMIN)->firstOrFail();
        $this->actingAs($this->admin);

        $this->customer = $this->party('EExp Customer', '100200300400500');
        $this->item = $this->row('tbl_item', ['item_code' => 'EEXP-GRAMS', 'description' => 'Loose gold', 'barcodeable' => 2, 'taxable' => 1, 'standard_purity' => 1, 'actual_purity' => 1]);
    }

    protected function tearDown(): void
    {
        DB::rollBack();
        $this->refreshCaches();

        parent::tearDown();
    }

    private function refreshCaches(): void
    {
        app(SiteConfig::class)->refresh();
        ClosingDate::instance()->refresh();
        ClosingDate::instance()->refreshFiled();
        PostedDocument::forget();
        LegacyAccess::flush();
    }

    // ---- helpers --------------------------------------------------------------------------------

    private function party(string $name, string $trn): int
    {
        return $this->row('tbl_party', ['party_name' => $name, 'type' => 1, 'contact_number' => 'EX'.uniqid(), 'currency' => 1, 'branch' => 1, 'trn' => $trn]);
    }

    private function invoice(?string $date = null, int $branch = 1): int
    {
        $id = $this->row('tbl_invoice', ['invoicetype' => 2, 'invoicetax' => 1, 'date' => $date ?? date('Y-m-d'), 'party' => $this->customer,
            'currency' => 1, 'exchangerate' => 1, 'totalquantity' => 1, 'totalgweight' => 10, 'totalpweight' => 10, 'subtotal' => 1000, 'vat' => 50, 'total' => 1050,
            'subtotalmaking' => 100, 'totalmaking' => 100, 'roundoff' => 0, 'branch' => $branch, 'invoicerefnumber' => 'EEXP', 'memo' => '']);
        $this->row('tbl_invoice_details', ['invoice_id' => $id, 'item_id' => $this->item, 'item_details_id' => 0, 'description' => 'Loose gold 10 g', 'quantity' => 1,
            'gweight' => 10, 'pweight' => 10, 'subtotal' => 1000, 'vat' => 50, 'total' => 1050, 'totalmaking' => 100, 'branch' => $branch, 'vat_code' => 'SR', 'vat_rate' => 5]);

        return $id;
    }

    private function bill(int $party, string $date): int
    {
        $id = $this->row('tbl_bill', ['billtype' => 1, 'billtax' => 1, 'date' => $date, 'party' => $party, 'currency' => 1, 'exchangerate' => 1,
            'totalgweight' => 10, 'subtotal' => 9700, 'vat' => 485, 'total' => 10185, 'subtotalmaking' => 9700, 'totalmaking' => 10185, 'roundoff' => 0, 'branch' => 1, 'billrefnumber' => 'AN-INV-2026-0142']);
        $this->row('tbl_bill_details', ['bill_id' => $id, 'item_id' => $this->item, 'description' => 'Grams bought', 'quantity' => 1, 'gweight' => 10, 'pweight' => 10,
            'subtotal' => 9700, 'vat' => 485, 'total' => 10185, 'totalmaking' => 9700, 'branch' => 1, 'vat_code' => 'SR', 'vat_rate' => 5]);

        return $id;
    }

    private function number(string $type, int $id): string
    {
        return PostedDocument::number($type, PostedDocument::row($type, $id));
    }

    private function classic(string $url): string
    {
        $response = $this->get($url)->assertOk();
        $this->assertStringContainsString('attachment', (string) $response->headers->get('Content-Disposition'));

        return $response->streamedContent();
    }

    private function panelFile(Testable $page): string
    {
        return base64_decode((string) data_get($page->effects, 'download.content'));
    }

    /** @return list<array<string, string>> the CSV's rows, by heading (company, title and made lines above them) */
    private function csvRows(string $csv): array
    {
        $lines = array_map(fn (string $line): array => str_getcsv($line, escape: ''), explode("\n", trim($csv)));
        $headers = $lines[5];

        return array_map(fn (array $line): array => array_combine($headers, $line), array_slice($lines, 6));
    }

    private function sheet(string $xlsx): Worksheet
    {
        $tmp = tempnam(sys_get_temp_dir(), 'ejt');
        file_put_contents($tmp, $xlsx);
        $sheet = IOFactory::load($tmp)->getActiveSheet();
        @unlink($tmp);

        return $sheet;
    }

    // ---- the register ----------------------------------------------------------------------------

    public function test_the_classic_register_exports_every_row_of_the_filters_not_only_the_page(): void
    {
        $count = EinvoicingController::PER_PAGE + 1;
        for ($i = 0; $i < $count; $i++) {
            $this->invoice();
        }

        $rows = $this->csvRows($this->classic('/einvoicing?export=csv&party='.$this->customer));

        $this->assertCount($count, $rows);
        $this->assertCount($count, array_unique(array_column($rows, 'Number')));
    }

    public function test_the_register_file_follows_the_status_filter_and_has_one_value_per_column(): void
    {
        $draft = $this->invoice(date('Y-m-d', strtotime('-3 days')));
        $late = $this->invoice(date('Y-m-d', strtotime('-20 days')));
        app(PostingService::class)->post('invoice', $late, (int) $this->admin->userid, 'Waited for the customer');

        $needs = $this->csvRows($this->classic('/einvoicing?export=csv&party='.$this->customer));
        $this->assertSame([$this->number('invoice', $draft)], array_column($needs, 'Number'), 'the page opens on "Needs posting"');
        $this->assertSame('10', $needs[0]['Days left']);
        $this->assertSame(date('d/m/Y', strtotime('+10 days')), $needs[0]['Deadline']);
        $this->assertSame('', $needs[0]['Posted at']);

        $csv = $this->classic('/einvoicing?export=csv&status=posted&party='.$this->customer.'&cols='.implode(',', array_keys(EInvoiceExport::REGISTER_COLUMNS)));
        $this->assertStringContainsString('Status: Posted (on time and late)', $csv);
        $posted = $this->csvRows($csv);
        $this->assertSame([$this->number('invoice', $late)], array_column($posted, 'Number'));
        $this->assertSame(['7', 'Waited for the customer', $this->admin->username, 'Ready to send', ''],
            [$posted[0]['Days late'], $posted[0]['Late reason'], $posted[0]['Posted by'], $posted[0]['FTA'], $posted[0]['Days left']]);
        $this->assertSame(['1000.00', '50.00', '1050.00'], [$posted[0]['Net'], $posted[0]['VAT'], $posted[0]['Total']]);
    }

    public function test_the_making_column_shows_what_the_vat_is_charged_on(): void
    {
        $fix = $this->invoice(); // Fix W/O Hedge: 5% of the whole 1,000
        $hedged = $this->invoice(); // Fix + Hedge: 5% of the 15,000 making, the gold VAT-free
        DB::table('tbl_invoice')->where('id', $hedged)->update(['invoicehedgetype' => 1, 'subtotal' => 403000, 'subtotalmaking' => 15000, 'totalmaking' => 15750, 'vat' => 750, 'total' => 403750]);
        $zero = $this->invoice(); // no VAT
        DB::table('tbl_invoice')->where('id', $zero)->update(['invoicetype' => 1, 'totalmaking' => 100, 'vat' => 0, 'total' => 1000]);
        $expense = $this->row('tbl_expense_main', ['taxtype' => 1, 'date' => date('Y-m-d'), 'party' => $this->customer, 'currency' => 1, 'exchangerate' => 1,
            'memo' => 'Rent', 'subtotal' => 100, 'vat' => 5, 'total' => 105, 'branch' => 1, 'expense_account' => 1, 'closeschemedetailsidpaid' => 0]);

        $rows = array_column($this->csvRows($this->classic('/einvoicing?export=csv&party='.$this->customer)), null, 'Number');
        $shown = fn (string $type, int $id): array => array_values(array_intersect_key($rows[$this->number($type, $id)], array_flip(['Net', 'Making', 'VAT', 'VAT charged'])));
        $this->assertSame(['1000.00', '100.00', '50.00', 'On full amount'], $shown('invoice', $fix));
        $this->assertSame(['403000.00', '15000.00', '750.00', 'On making'], $shown('invoice', $hedged));
        $this->assertSame(['100.00', '100.00', '0.00', ''], $shown('invoice', $zero));
        $this->assertSame(['100.00', '', '5.00', 'On full amount'], $shown('expense', $expense));

        $this->get('/einvoicing?party='.$this->customer)->assertOk()->assertSeeInOrder(['Net', 'Making', 'VAT', 'Total'])->assertSeeInOrder(['403,000.00', '15,000.00', '750.00', 'on making', '403,750.00']);
        Livewire::withQueryParams(['party' => $this->customer])->test(EInvoicing::class)
            ->assertTableColumnFormattedStateSet('making', '15,000.00', 'invoice-'.$hedged)
            ->assertTableColumnHasDescription('vat', 'on making', 'invoice-'.$hedged)
            ->assertTableColumnHasDescription('vat', 'on full amount', 'invoice-'.$fix)
            ->sortTable('making')->assertOk();
    }

    public function test_the_description_column_names_the_items_with_their_gross_weight(): void
    {
        DB::table('tbl_config')->where('id', 1)->update(['weight_accuracy' => 3]);
        $this->refreshCaches();
        $line = fn (int $invoice, string $description, float $grams): int => $this->row('tbl_invoice_details', ['invoice_id' => $invoice, 'item_id' => $this->item,
            'description' => $description, 'quantity' => 1, 'gweight' => $grams, 'vat_code' => 'SR', 'vat_rate' => 5, 'branch' => 1]);

        $grouped = $this->invoice(); // "Loose gold 10 g", 10 g
        $line($grouped, "21K Gold Jewelry\r\n", 100.25);
        $line($grouped, '21k gold  jewelry', 25.25); // the same item, typed differently
        $line($grouped, '', 5); // no description of its own: the item's, "Loose gold"
        $many = $this->invoice();
        foreach (['Ring', 'Chain', 'Bangle', 'Pendant'] as $description) {
            $line($many, $description, 1);
        }
        $expense = $this->row('tbl_expense_main', ['taxtype' => 1, 'date' => date('Y-m-d'), 'party' => $this->customer, 'currency' => 1, 'exchangerate' => 1,
            'memo' => 'Rent', 'subtotal' => 100, 'vat' => 5, 'total' => 105, 'branch' => 1, 'expense_account' => 1, 'closeschemedetailsidpaid' => 0]);
        $this->row('tbl_expense', ['expense_id' => $expense, 'taxtype' => 1, 'date' => date('Y-m-d'), 'party' => $this->customer, 'currency' => 1, 'exchangerate' => 1,
            'bank_account' => 1, 'expense_account' => 1, 'memo' => 'Shop rent', 'subtotal' => 100, 'vat' => 5, 'total' => 105, 'vat_code' => 'SR', 'vat_rate' => 5, 'closeschemedetailsidpaid' => 0]);

        $rows = array_column($this->csvRows($this->classic('/einvoicing?export=csv&party='.$this->customer)), null, 'Number');
        $shown = fn (string $type, int $id): array => [$rows[$this->number($type, $id)]['Description'], $rows[$this->number($type, $id)]['Gross weight (g)']];
        $this->assertSame(['Loose gold 10 g · 10.000 g; 21K Gold Jewelry · 125.500 g; Loose gold · 5.000 g', '140.500'], $shown('invoice', $grouped));
        $this->assertSame(['Loose gold 10 g · 10.000 g; Ring · 1.000 g; Chain · 1.000 g; Bangle · 1.000 g; Pendant · 1.000 g', '14.000'], $shown('invoice', $many), 'the file names every item');
        $this->assertSame(['Shop rent', ''], $shown('expense', $expense));

        $this->get('/einvoicing?party='.$this->customer)->assertOk()->assertSeeInOrder(['Party', 'Description', 'Net'])
            ->assertSee('<div>21K Gold Jewelry · 125.500 g</div>', false)->assertSee('<div>+ 2 more</div>', false)->assertSee('<div>Shop rent</div>', false);
        Livewire::withQueryParams(['party' => $this->customer])->test(EInvoicing::class)
            ->assertTableColumnStateSet('description', ['Loose gold 10 g · 10.000 g', 'Ring · 1.000 g', 'Chain · 1.000 g', '+ 2 more'], 'invoice-'.$many)
            ->assertSee('21K Gold Jewelry · 125.500 g')->assertSee('Shop rent');
    }

    public function test_the_register_shows_the_payment_terms_due_date_and_salesman(): void
    {
        DB::table('tbl_config')->where('id', 1)->update(['einvoice_payment_terms' => 30]);
        $this->refreshCaches();
        $salesman = $this->row('tbl_salesman', ['name' => 'EExp Salesman', 'branch' => 1, 'active' => 1]);
        $dated = $this->invoice('2026-12-01');
        DB::table('tbl_invoice')->where('id', $dated)->update(['due_date' => '2026-12-15', 'salesman' => $salesman]);
        $blank = $this->invoice('2026-12-01'); // no due date of its own: its date + the 30 default days
        $now = $this->invoice('2026-12-01');
        DB::table('tbl_invoice')->where('id', $now)->update(['due_date' => '2026-12-01']);
        $expense = $this->row('tbl_expense_main', ['taxtype' => 1, 'date' => '2026-12-01', 'party' => $this->customer, 'currency' => 1, 'exchangerate' => 1,
            'memo' => 'Rent', 'subtotal' => 100, 'vat' => 5, 'total' => 105, 'branch' => 1, 'expense_account' => 1, 'closeschemedetailsidpaid' => 0]);

        $rows = array_column($this->csvRows($this->classic('/einvoicing?export=csv&status=all&party='.$this->customer)), null, 'Number');
        $shown = fn (string $type, int $id): array => array_values(array_intersect_key($rows[$this->number($type, $id)], array_flip(['Payment terms', 'Due date', 'Salesman'])));
        $this->assertSame(['Net 14 days', '15/12/2026', 'EExp Salesman'], $shown('invoice', $dated));
        $this->assertSame(['Net 30 days', '31/12/2026', ''], $shown('invoice', $blank));
        $this->assertSame(['Due on receipt', '01/12/2026', ''], $shown('invoice', $now));
        $this->assertSame(['', '', ''], $shown('expense', $expense), 'an expense is paid when it is entered');

        $this->get('/einvoicing?status=all&party='.$this->customer)->assertOk()->assertSeeInOrder(['Party', 'Payment terms', 'Due date', 'Salesman', 'Description'])
            ->assertSeeInOrder(['Net 14 days', '15/12/2026', 'EExp Salesman']);
        Livewire::withQueryParams(['status' => 'all', 'party' => $this->customer])->test(EInvoicing::class)
            ->assertTableColumnFormattedStateSet('terms_days', 'Net 14 days', 'invoice-'.$dated)
            ->assertTableColumnFormattedStateSet('due_date', '31/12/2026', 'invoice-'.$blank)
            ->assertTableColumnStateSet('salesman_name', 'EExp Salesman', 'invoice-'.$dated)
            ->sortTable('due_date')->assertOk();
    }

    public function test_the_register_in_excel_has_real_dates_and_numbers_and_the_trn_as_text(): void
    {
        $this->invoice();

        $sheet = $this->sheet($this->classic('/einvoicing?export=xlsx&party='.$this->customer));

        $this->assertSame(['Type', 'Number', 'Issue date'], [$sheet->getCell('A5')->getValue(), $sheet->getCell('B5')->getValue(), $sheet->getCell('C5')->getValue()]);
        $this->assertSame(date('Y-m-d'), ExcelDate::excelToDateTimeObject($sheet->getCell('C6')->getValue())->format('Y-m-d'));
        $this->assertSame(date('d/m/Y'), $sheet->getCell('C6')->getFormattedValue());
        $this->assertSame('100200300400500', $sheet->getCell('G6')->getValue(), 'the TRN is text');
        $this->assertEqualsWithDelta(1050.0, $sheet->getCell('Q6')->getValue(), 0.001);
        $this->assertSame('1,050.00', $sheet->getCell('Q6')->getFormattedValue());
    }

    public function test_the_panel_register_exports_the_same_rows_as_the_classic_page_and_logs_it(): void
    {
        $this->invoice(date('Y-m-d', strtotime('-5 days')));
        $this->invoice();

        $logged = (int) DB::table('tbl_change_log')->max('id');

        $page = Livewire::withQueryParams(['party' => $this->customer])->test(EInvoicing::class)
            ->assertActionExists('exportXlsx')->assertActionExists('exportCsv')->assertActionDoesNotExist('exportPdf')
            ->callAction('exportCsv');
        $rows = $this->csvRows($this->panelFile($page));

        $this->assertCount(2, $rows);
        $this->assertSame($this->csvRows($this->classic('/einvoicing?export=csv&party='.$this->customer)), $rows);
        $this->assertSame(2, DB::table('tbl_change_log')->where('action', 'Exported')->where('label', 'like', 'Report: E-Invoicing (%Needs posting%) as CSV')
            ->where('id', '>', $logged)->count(), 'both files are in the System Audit Log');
    }

    // ---- the columns shown (the Columns menu, as View Invoices) -------------------------------------------

    /** @return list<string> the CSV's column headings */
    private function csvHeaders(string $csv): array
    {
        return str_getcsv(explode("\n", trim($csv))[5], escape: '');
    }

    public function test_the_classic_file_has_only_the_columns_ticked_in_the_columns_menu(): void
    {
        $this->invoice();
        $default = $this->csvHeaders($this->classic('/einvoicing?export=csv&party='.$this->customer));
        $this->assertSame(['Type', 'Number', 'Issue date', 'Deadline', 'Days left', 'Party', 'TRN', 'Payment terms', 'Due date', 'Salesman', 'Description', 'Gross weight (g)', 'Net', 'Making', 'VAT', 'VAT charged', 'Total',
            'Status', 'Posted by', 'Posted at', 'Sent as', 'Supplier e-invoice', 'FTA', 'To fix before sending'], $default, 'Branch and Days late start hidden');

        $this->assertSame(['Number', 'Party', 'TRN', 'Branch'],
            $this->csvHeaders($this->classic('/einvoicing?export=csv&party='.$this->customer.'&cols=branch,party_name,doc_number')), 'in the table\'s order, Party with its TRN');
        $this->assertSame($default, $this->csvHeaders($this->classic('/einvoicing?export=csv&party='.$this->customer.'&cols=nothing,known')), 'unknown columns: the default ones');

        $page = $this->get('/einvoicing?party='.$this->customer)->assertOk()
            ->assertSee('ej.columns.einvoicing');
        $this->assertMatchesRegularExpression('/value="late_days"\s+data-default="0"\s*>/', $page->getContent(), 'Days late starts unticked');
        $this->assertMatchesRegularExpression('/value="net"\s+data-default="1"\s+checked/', $page->getContent());
        $page->assertSee('<th data-col="branch" class="d-none">Branch</th>', false)->assertSee('<th data-col="net" class="text-right">Net</th>', false);
        $this->assertSame(2, substr_count($page->getContent(), 'ej-export-link"'));

        $received = $this->csvHeaders($this->classic('/einvoicereceived?export=csv&tab=waiting&cols=doc_number,total'));
        $this->assertSame(['Number', 'Total'], $received);
    }

    public function test_the_panel_columns_can_be_hidden_and_the_file_follows_them(): void
    {
        $id = $this->invoice();

        $page = Livewire::withQueryParams(['party' => $this->customer])->test(EInvoicing::class)
            ->assertCanRenderTableColumn('net')->assertCanNotRenderTableColumn('branch')->assertCanNotRenderTableColumn('late_days');
        $this->assertSame($this->csvHeaders($this->classic('/einvoicing?export=csv&party='.$this->customer)), $this->csvHeaders($this->panelFile($page->callAction('exportCsv'))));

        $shown = ['doc_number', 'party_name', 'vat', 'branch'];
        $state = array_map(fn (array $column): array => ['isToggled' => in_array($column['name'], $shown, true)] + $column, $page->get('tableColumns'));
        $page->call('applyTableColumnManager', $state)
            ->assertCanNotRenderTableColumn('net')->assertCanRenderTableColumn('branch')
            ->assertTableColumnFormattedStateSet('branch', DB::table('tbl_branch')->where('id', 1)->value('name'), 'invoice-'.$id);

        $file = $this->panelFile($page->callAction('exportCsv'));
        $this->assertSame(['Number', 'Party', 'TRN', 'VAT', 'VAT charged', 'Branch'], $this->csvHeaders($file));
        $this->assertSame([$this->number('invoice', $id), '100200300400500', '50.00'], array_values(array_intersect_key($this->csvRows($file)[0], array_flip(['Number', 'TRN', 'VAT']))));
    }

    public function test_a_branch_user_exports_their_own_branch_only(): void
    {
        $other = $this->row('tbl_branch', ['name' => 'EExp other branch']);
        $mine = $this->invoice();
        $this->invoice(branch: $other);
        $clerk = $this->user('vatreport.php', 1);

        $rows = $this->csvRows($this->actingAs($clerk)->classic('/einvoicing?export=csv&branch='.$other.'&party='.$this->customer));

        $this->assertSame([$this->number('invoice', $mine)], array_column($rows, 'Number'));
    }

    public function test_a_user_without_the_vat_report_gets_no_file(): void
    {
        $this->actingAs($this->user('viewinvoices.php', 1));

        foreach (['/einvoicing?export=xlsx', '/einvoicereceived?export=csv'] as $url) {
            $response = $this->get($url);
            $this->assertStringNotContainsString('attachment', (string) $response->headers->get('Content-Disposition'));
            $this->assertNotSame(200, $response->getStatusCode());
        }
        Livewire::test(EInvoicing::class)->assertForbidden();
    }

    public function test_the_pages_show_the_buttons_and_an_unknown_format_shows_the_page(): void
    {
        $this->get('/einvoicing?status=all&search=EExp&export=pdf')->assertOk()
            ->assertSee('/einvoicing?export=xlsx&amp;status=all&amp;search=EExp', false)
            ->assertSee('/einvoicing?export=csv&amp;status=all&amp;search=EExp', false);
        $this->get('/einvoicereceived?tab=waiting')->assertOk()->assertSee('/einvoicereceived?export=xlsx&amp;tab=waiting', false);
    }

    // ---- received e-invoices -----------------------------------------------------------------------

    public function test_the_received_tabs_export_their_own_columns_in_both_uis(): void
    {
        $supplier = $this->party('EExp Refinery', '100987654300003');
        $bill = $this->bill($supplier, '2026-11-18');
        $waiting = $this->bill($supplier, '2026-11-10');
        $id = (new InboundSync)->importXml((string) file_get_contents($this->fixturePath()), (int) $this->admin->userid, 'invoice.xml')['id'];

        $review = $this->csvRows($this->classic('/einvoicereceived?export=csv'));
        $this->assertCount(1, $review);
        $this->assertStringStartsWith('EExp Refinery', $review[0]['From']);
        $this->assertSame(['100987654300003', 'Yes', 'AN-INV-2026-0142', '18/11/2026', '10185.00', $this->number('bill', $bill)],
            [$review[0]['TRN'], $review[0]['In your parties'], $review[0]['Their number'], $review[0]['Issue date'], $review[0]['Total'], $review[0]['Best match']]);
        $this->assertSame($review, $this->csvRows($this->panelFile(Livewire::test(ReceivedEInvoices::class)->callAction('exportCsv'))));

        $this->assertTrue(InboundMatcher::match($id, 'bill', $bill, (int) $this->admin->userid)['ok']);
        $matched = $this->csvRows($this->panelFile(Livewire::test(ReceivedEInvoices::class, ['tab' => 'matched'])->callAction('exportCsv')));
        $this->assertSame([$this->number('bill', $bill), date('d/m/Y')], [$matched[0]['Matched to'], $matched[0]['Matched on']]);

        $url = '/einvoicereceived?export=csv&tab=waiting&party='.$supplier;
        $left = $this->csvRows($this->classic($url));
        $this->assertSame([$this->number('bill', $waiting)], array_column($left, 'Number'), 'the matched bill no longer waits');
        $this->assertSame($left, $this->csvRows($this->panelFile(Livewire::withQueryParams(['tab' => 'waiting', 'party' => $supplier])->test(ReceivedEInvoices::class)->callAction('exportCsv'))));
        $this->assertGreaterThan(0, (int) $left[0]['Days waiting']);
    }

    private function fixturePath(): string
    {
        return base_path('tests/Fixtures/einvoice/ubl/invoice.xml');
    }

    private function user(string $allowedUrls, int $branch): User
    {
        $role = (int) DB::table('tbl_role')->insertGetId(['name' => 'EExp role', 'allowedurls' => $allowedUrls]);
        $id = (int) DB::table('tbl_user')->insertGetId(['username' => 'eexp-user', 'useremail' => 'eexp@example.com', 'password' => 'x',
            'branch' => $branch, 'role' => $role, 'deleted' => 0]);
        LegacyAccess::flush();

        return User::where('userid', $id)->firstOrFail();
    }
}

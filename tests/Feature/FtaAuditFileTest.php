<?php

namespace Tests\Feature;

use App\Filament\Pages\Reports\FtaAuditFile;
use App\Models\User;
use App\Services\FafExportService;
use App\Services\SiteConfig;
use Filament\Facades\Filament;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;
use Livewire\Livewire;
use Tests\Concerns\InsertsLegacyRows;
use Tests\TestCase;

/**
 * FTA plan F15: the FTA Audit File (FafExportService, Appendix 5 of the FTA requirements) and its
 * pages. On dates of their own (March 2032):
 *   02/03  invoice to a local customer, Fix, two lines: 1000 + 50 VAT (SR) and 200 (ZR)
 *   03/03  invoice to a customer in India, Fix, 500 USD at 3.6725 (ZR, export)
 *   04/03  sales return of the first line, 100 + 5 VAT
 *   05/03  bill from a supplier with customs declaration, Fix, 400 + 20 VAT, description with commas
 *   06/03  purchase return, 40 + 2 VAT
 *   07/03  expense cheque, rent 300 + 15 VAT
 *
 *   APP_ENV=testing vendor/bin/phpunit --no-configuration tests/Feature/FtaAuditFileTest.php
 */
class FtaAuditFileTest extends TestCase
{
    use InsertsLegacyRows;

    private const FROM = '2032-03-01';

    private const TO = '2032-03-31';

    private User $admin;

    private int $invoice;

    protected function setUp(): void
    {
        parent::setUp();

        DB::beginTransaction();

        $this->admin = User::where('role', 1)->firstOrFail();
        DB::table('tbl_config')->where('id', 1)->update(['trn' => '100555666700003', 'company_name' => 'Gold Souk Jewellers, LLC', 'company_name_ar' => 'مجوهرات سوق الذهب',
            'tax_agency_name' => 'Tax Partners', 'tan' => '20012345', 'tax_agent_name' => 'A. Agent', 'taan' => '30012345']);
        app(SiteConfig::class)->refresh();

        $usd = (int) (DB::table('tbl_currency')->where('currency_abbreviation', 'USD')->value('id')
            ?? $this->row('tbl_currency', ['currency_abbreviation' => 'USD', 'exchange_rate' => 3.6725, 'primary_currency' => 0]));
        $customer = $this->row('tbl_party', ['party_name' => 'FAF Customer', 'type' => 1, 'contact_number' => '0509', 'currency' => 1, 'branch' => 1, 'trn' => '100111222300003', 'country' => 'AE']);
        $exporter = $this->row('tbl_party', ['party_name' => 'FAF Mumbai Buyer', 'type' => 1, 'contact_number' => '0510', 'currency' => $usd, 'branch' => 1, 'country' => 'IN']);
        $supplier = $this->row('tbl_party', ['party_name' => 'FAF Supplier', 'type' => 2, 'contact_number' => '0610', 'currency' => 1, 'branch' => 1, 'trn' => '100999888700003']);
        $bank = $this->row('tbl_account', ['name' => 'FAF Bank', 'type' => 1, 'currency' => 1, 'branch' => 1]);
        $rent = $this->row('tbl_account', ['name' => 'FAF Rent', 'type' => 5, 'currency' => 1, 'branch' => 1]);

        $this->invoice = $this->row('tbl_invoice', ['invoicetype' => 2, 'invoicetax' => 1, 'date' => '2032-03-02', 'party' => $customer, 'currency' => 1, 'exchangerate' => 1, 'subtotal' => 1200, 'vat' => 50, 'total' => 1250, 'subtotalmaking' => 0, 'totalmaking' => 0, 'roundoff' => 0, 'branch' => 1]);
        $this->row('tbl_invoice_details', ['invoice_id' => $this->invoice, 'description' => 'Ring 21K', 'quantity' => 1, 'subtotal' => 1000, 'vat' => 50, 'total' => 1050, 'totalmaking' => 0, 'vat_code' => 'SR', 'vat_rate' => 5, 'branch' => 1]);
        $this->row('tbl_invoice_details', ['invoice_id' => $this->invoice, 'description' => 'Gold bar 999', 'quantity' => 1, 'subtotal' => 200, 'vat' => 0, 'total' => 200, 'totalmaking' => 0, 'vat_code' => 'ZR', 'vat_rate' => 0, 'branch' => 1]);

        $export = $this->row('tbl_invoice', ['invoicetype' => 2, 'invoicetax' => 1, 'date' => '2032-03-03', 'party' => $exporter, 'currency' => $usd, 'exchangerate' => 3.6725, 'subtotal' => 500, 'vat' => 0, 'total' => 500, 'subtotalmaking' => 0, 'totalmaking' => 0, 'roundoff' => 0, 'branch' => 1]);
        $this->row('tbl_invoice_details', ['invoice_id' => $export, 'description' => 'Necklace', 'quantity' => 1, 'subtotal' => 500, 'vat' => 0, 'total' => 500, 'totalmaking' => 0, 'vat_code' => 'ZR', 'vat_rate' => 0, 'branch' => 1]);

        $return = $this->row('tbl_sales_return', ['salesreturntype' => 2, 'salesreturntax' => 1, 'original_invoice_id' => $this->invoice, 'date' => '2032-03-04', 'party' => $customer, 'currency' => 1, 'exchangerate' => 1, 'subtotal' => 100, 'vat' => 5, 'total' => 105, 'subtotalmaking' => 0, 'totalmaking' => 0, 'roundoff' => 0, 'branch' => 1]);
        $this->row('tbl_sales_return_details', ['salesreturn_id' => $return, 'description' => 'Ring 21K', 'quantity' => 1, 'subtotal' => 100, 'vat' => 5, 'total' => 105, 'totalmaking' => 0, 'vat_code' => 'SR', 'vat_rate' => 5, 'branch' => 1]);

        $bill = $this->row('tbl_bill', ['billtype' => 2, 'billtax' => 1, 'billrefnumber' => 'SUP-77', 'customs_declaration_no' => '101-2032-555', 'date' => '2032-03-05', 'party' => $supplier, 'currency' => 1, 'exchangerate' => 1, 'subtotal' => 400, 'vat' => 20, 'total' => 420, 'subtotalmaking' => 0, 'totalmaking' => 0, 'roundoff' => 0, 'branch' => 1]);
        $this->row('tbl_bill_details', ['bill_id' => $bill, 'description' => "Chain, 18K,\n\"Italian\"", 'quantity' => 1, 'subtotal' => 400, 'vat' => 20, 'total' => 420, 'totalmaking' => 0, 'vat_code' => 'SR', 'vat_rate' => 5, 'branch' => 1]);

        $purchaseReturn = $this->row('tbl_purchase_return', ['purchasereturntype' => 2, 'purchasereturntax' => 1, 'original_bill_id' => $bill, 'date' => '2032-03-06', 'party' => $supplier, 'currency' => 1, 'exchangerate' => 1, 'subtotal' => 40, 'vat' => 2, 'total' => 42, 'subtotalmaking' => 0, 'totalmaking' => 0, 'roundoff' => 0, 'branch' => 1]);
        $this->row('tbl_purchase_return_details', ['purchasereturn_id' => $purchaseReturn, 'description' => 'Chain', 'quantity' => 1, 'subtotal' => 40, 'vat' => 2, 'total' => 42, 'totalmaking' => 0, 'vat_code' => 'SR', 'vat_rate' => 5, 'branch' => 1]);

        $cheque = $this->row('tbl_expense_main', ['taxtype' => 1, 'date' => '2032-03-07', 'expense_account' => $bank, 'party' => $supplier, 'currency' => 1, 'exchangerate' => 1, 'subtotal' => 300, 'vat' => 15, 'total' => 315, 'branch' => 1]);
        $this->row('tbl_expense', ['expense_id' => $cheque, 'taxtype' => 1, 'date' => '2032-03-07', 'expense_account' => $bank, 'bank_account' => $rent, 'party' => $supplier, 'currency' => 1, 'exchangerate' => 1, 'memo' => 'March rent', 'subtotal' => 300, 'vat' => 15, 'total' => 315, 'vat_code' => 'SR', 'vat_rate' => 5]);
    }

    protected function tearDown(): void
    {
        DB::rollBack();
        app(SiteConfig::class)->refresh();

        parent::tearDown();
    }

    public function test_the_file_has_the_four_tables_by_the_ftas_rules(): void
    {
        $service = app(FafExportService::class);
        $data = $service->build(self::FROM, self::TO);
        $this->assertSame([], $service->check($data));
        $rows = array_map(fn ($l) => explode(',', $l), explode("\r\n", rtrim($service->csv($data), "\r\n")));
        $markers = array_values(array_filter(array_map(fn ($r) => $r[0], $rows), fn ($v) => str_ends_with($v, 'Start') || str_ends_with($v, 'End')));
        $this->assertSame(['CompInfoStart', 'CompInfoEnd', 'PurcDataStart', 'PurcDataEnd', 'SuppDataStart', 'SuppDataEnd', 'GLDataStart', 'GLDataEnd'], $markers);

        $table = function (string $tag) use ($rows): array {
            $start = array_search([$tag.'Start'], $rows, true);
            $end = (int) collect($rows)->search(fn ($r) => $r[0] === $tag.'End');
            $fields = $rows[$start + 1];

            return [array_map(fn ($r) => array_combine($fields, $r), array_slice($rows, $start + 2, $end - $start - 2)), $rows[$end]];
        };

        // company: no comma left in the name, dates DD-MM-YYYY, the software and FAF version
        [[$company]] = $table('CompInfo');
        $this->assertSame(['Gold Souk Jewellers LLC', 'مجوهرات سوق الذهب', '100555666700003', '20012345', '30012345', '01-03-2032', '31-03-2032', date('d-m-Y'), 'FAFv1.0.0'],
            [$company['TaxablePersonNameEn'], $company['TaxablePersonNameAr'], $company['TRN'], $company['TAN'], $company['TAAN'], $company['PeriodStart'], $company['PeriodEnd'], $company['FAFCreationDate'], $company['FAFVersion']]);
        $this->assertStringStartsWith('Easy Jewelry', $company['ProductVersion']);

        // purchases: bill (supplier's number, permit no., commas and quotes and line breaks gone), return negative, expense
        [$purchases, $purchaseEnd] = $table('PurcData');
        $this->assertSame(['SUP-77', '101-2032-555', '05-03-2032', 'Chain 18K Italian', '400.00', '20.00', 'SR', '100999888700003'],
            [$purchases[0]['InvoiceNo'], $purchases[0]['PermitNo'], $purchases[0]['InvoiceDate'], $purchases[0]['ProductDescription'], $purchases[0]['PurchaseValueAED'], $purchases[0]['VATValueAED'], $purchases[0]['TaxCode'], $purchases[0]['SupplierTRN']]);
        $this->assertSame(['-40.00', '-2.00', '', '1'], [$purchases[1]['PurchaseValueAED'], $purchases[1]['VATValueAED'], $purchases[1]['PermitNo'], $purchases[1]['LineNo']]);
        $this->assertSame(['FAF Rent March rent', '300.00', '15.00', ''], [$purchases[2]['ProductDescription'], $purchases[2]['PurchaseValueAED'], $purchases[2]['VATValueAED'], $purchases[2]['FCYCode']]);
        $this->assertSame(['PurcDataEnd', '660.00', '33.00', '3'], $purchaseEnd, '400 − 40 + 300; 20 − 2 + 15');

        // supplies: line numbers per invoice, the export in USD with its AED value and the buyer's country
        [$supplies, $supplyEnd] = $table('SuppData');
        $this->assertSame([['1', '1000.00', '50.00', 'SR'], ['2', '200.00', '0.00', 'ZR']],
            [[$supplies[0]['LineNo'], $supplies[0]['SupplyValueAED'], $supplies[0]['VATValueAED'], $supplies[0]['TaxCode']], [$supplies[1]['LineNo'], $supplies[1]['SupplyValueAED'], $supplies[1]['VATValueAED'], $supplies[1]['TaxCode']]]);
        $this->assertSame(['', '100111222300003'], [$supplies[0]['Country'], $supplies[0]['CustomerTRN']]);
        $this->assertSame(['USD', '500.00', '1836.25', 'India', '0.00'], [$supplies[2]['FCYCode'], $supplies[2]['SupplyFCY'], $supplies[2]['SupplyValueAED'], $supplies[2]['Country'], $supplies[2]['VATFCY']]);
        $this->assertSame(['-100.00', '-5.00'], [$supplies[3]['SupplyValueAED'], $supplies[3]['VATValueAED']]);
        $this->assertSame(['SuppDataEnd', '2936.25', '45.00', '4'], $supplyEnd);

        // general ledger: sorted by date, debit = credit, footer count = lines, AED
        [$gl, $glEnd] = $table('GLData');
        $dates = array_map(fn ($l) => implode('-', array_reverse(explode('-', $l['TransactionDate']))), $gl);
        $this->assertSame($dates, collect($dates)->sort()->values()->all());
        $this->assertSame(['GLDataEnd', (string) count($gl), 'AED'], [$glEnd[0], $glEnd[3], $glEnd[4]]);
        $this->assertSame($glEnd[1], $glEnd[2]);
        $this->assertSame(number_format(array_sum(array_map(fn ($l) => (float) $l['Debit'], $gl)), 2, '.', ''), $glEnd[1]);
        $this->assertContains('INVOICE-'.$this->invoice, array_column($gl, 'TransactionID'));
    }

    public function test_the_self_check_stops_a_file_with_problems(): void
    {
        DB::table('tbl_config')->where('id', 1)->update(['trn' => '12345', 'company_name_ar' => '']);
        app(SiteConfig::class)->refresh();

        $service = app(FafExportService::class);
        $problems = $service->check($service->build(self::FROM, self::TO));
        $this->assertCount(2, $problems);
        $this->assertStringContainsString('TRN', $problems[0]);
        $this->assertStringContainsString('Arabic', $problems[1]);

        $this->actingAs($this->admin)->get('/ftaauditfile?fromdate='.self::FROM.'&todate='.self::TO.'&download=1')->assertRedirect();
    }

    public function test_both_pages_and_the_download(): void
    {
        Storage::fake('local');
        $this->actingAs($this->admin)->get('/ftaauditfile?fromdate='.self::FROM.'&todate='.self::TO)->assertOk()
            ->assertSee('FTA Audit File')->assertSee('Self-check passed')->assertSee('Download FAF (.csv)');

        $response = $this->actingAs($this->admin)->get('/ftaauditfile?fromdate='.self::FROM.'&todate='.self::TO.'&download=1');
        $response->assertOk()->assertHeader('Content-Disposition', 'attachment; filename="FAF_100555666700003_2032-03-01_2032-03-31.csv"');
        $csv = $response->getContent();
        $this->assertStringStartsWith("CompInfoStart\r\n", $csv);
        $this->assertSame(hash('sha256', $csv), $response->headers->get('X-Content-SHA256'));
        $kept = Storage::disk('local')->files('faf');
        $this->assertCount(2, $kept, 'the file and its .sha256');

        Filament::setCurrentPanel(Filament::getPanel('admin'));
        Livewire::actingAs($this->admin)->test(FtaAuditFile::class)
            ->set('fromdate', self::FROM)->set('todate', self::TO)
            ->assertSee('Self-check passed')->assertSee('2,936.25');
    }
}

<?php

namespace Tests\Feature;

use App\Models\User;
use App\Services\SiteConfig;
use App\Services\VatReturnFile\VatReturnFile;
use App\Services\VatReturnService;
use App\Support\VatPeriods;
use Illuminate\Support\Facades\DB;
use PhpOffice\PhpSpreadsheet\IOFactory;
use Tests\Concerns\InsertsLegacyRows;
use Tests\TestCase;

/**
 * FTA plan F13: the VAT return file of a period — a protected .xlsx and an .xml carrying the credentials
 * (vendor registration number, vendor name, software name and version, taxpayer TRN), the boxes and a
 * SHA-256 of the return; the XML's signature shows when the file was changed. Both UIs download it.
 *
 *   APP_ENV=testing vendor/bin/phpunit --no-configuration tests/Feature/FtaVatReturnFileTest.php
 */
class FtaVatReturnFileTest extends TestCase
{
    use InsertsLegacyRows;

    private const FROM = '2031-06-01';

    private const TO = '2031-06-30';

    private User $admin;

    protected function setUp(): void
    {
        parent::setUp();

        DB::beginTransaction();

        $this->admin = User::where('role', 1)->firstOrFail();
        DB::table('tbl_config')->where('id', 1)->update(['trn' => '100555666700003', 'company_name' => 'Gold Souk Jewellers LLC', 'company_name_ar' => 'مجوهرات سوق الذهب', 'emirate' => 'DXB', 'vat_rate' => 5]);
        app(SiteConfig::class)->refresh();
        config(['fta.vendor_name' => 'Example Software LLC', 'fta.vendor_registration_number' => 'TAS-0042']);

        $branch = $this->row('tbl_branch', ['name' => 'VF Dubai '.uniqid(), 'email' => '', 'landline_number' => '', 'mobile_number' => '', 'address' => '', 'emirate' => 'DXB']);
        $party = $this->row('tbl_party', ['party_name' => 'VF Buyer', 'contact_number' => '0501112223', 'currency' => 1, 'branch' => $branch]);
        $sr = DB::table('tbl_vat_code')->where('code', 'SR')->value('id');
        $item = $this->row('tbl_item', ['item_code' => 'VF'.uniqid(), 'description' => 'Ring', 'karat' => '22', 'barcodeable' => 2, 'taxable' => 1, 'vat_code_id' => $sr]);
        $invoice = $this->row('tbl_invoice', ['invoicetype' => 2, 'invoicetax' => 1, 'date' => '2031-06-15', 'party' => $party, 'currency' => 1, 'exchangerate' => 1, 'subtotal' => 1000, 'vat' => 50, 'total' => 1050, 'subtotalmaking' => 0, 'totalmaking' => 0, 'branch' => $branch]);
        $this->row('tbl_invoice_details', ['invoice_id' => $invoice, 'item_id' => $item, 'description' => 'Ring', 'quantity' => 1, 'gweight' => 5, 'pweight' => 4.6, 'subtotal' => 1000, 'totalmaking' => 0, 'vat' => 50, 'total' => 1050, 'branch' => $branch]);
    }

    protected function tearDown(): void
    {
        DB::rollBack();
        app(SiteConfig::class)->refresh();

        parent::tearDown();
    }

    public function test_the_payload_carries_the_credentials_and_the_boxes(): void
    {
        $payload = app(VatReturnFile::class)->payload(self::FROM, self::TO);

        $this->assertSame(['vendor_registration_number' => 'TAS-0042', 'vendor_name' => 'Example Software LLC', 'software_name' => 'Easy Jewelry',
            'software_version' => trim((string) file_get_contents(base_path('VERSION'))), 'taxpayer_trn' => '100555666700003'], $payload['credentials']);
        $this->assertSame('DRAFT', $payload['status']);
        $box = collect($payload['boxes'])->firstWhere('box', '1b');
        $this->assertSame([1000.0, 50.0], [$box['amount'], $box['vat']]);
        $this->assertSame(50.0, $payload['totals']['due']);
        $this->assertSame(VatReturnFile::hash($payload), $payload['integrity']['sha256']);
    }

    public function test_the_xml_file_is_signed_and_a_changed_file_is_detected(): void
    {
        [$name, $type, $xml] = app(VatReturnFile::class)->render('xml', self::FROM, self::TO);

        $this->assertSame('VAT201_100555666700003_2031-06-01_2031-06-30_DRAFT.xml', $name);
        $this->assertSame('application/xml', $type);
        $this->assertStringContainsString('<VendorRegistrationNumber>TAS-0042</VendorRegistrationNumber>', $xml);
        $this->assertStringContainsString('<Box id="1b" description="Standard rated supplies in Dubai" amount="1000.00" vat="50.00" adjustment="0.00"/>', $xml);
        $this->assertTrue(VatReturnFile::verifyXml($xml));

        $this->assertFalse(VatReturnFile::verifyXml(str_replace('vat="50.00"', 'vat="40.00"', $xml)), 'a changed figure');
        $this->assertFalse(VatReturnFile::verifyXml(str_replace('100555666700003', '100555666700004', $xml)), 'a changed TRN');
        $this->assertFalse(VatReturnFile::verifyXml('<html/>'));
    }

    public function test_the_xlsx_file_is_protected_and_a_filed_return_is_named_so(): void
    {
        app(VatReturnService::class)->markFiled(self::FROM, self::TO, [], '2031-07-20', 'REF-77', (int) $this->admin->userid);
        [$name, , $content] = app(VatReturnFile::class)->render('xlsx', self::FROM, self::TO);
        $this->assertSame('VAT201_100555666700003_2031-06-01_2031-06-30.xlsx', $name);

        $path = tempnam(sys_get_temp_dir(), 'vat').'.xlsx';
        file_put_contents($path, $content);
        $book = IOFactory::load($path);
        $sheet = $book->getActiveSheet();
        @unlink($path);

        $this->assertTrue($sheet->getProtection()->isProtectionEnabled(), 'the sheet is protected');
        $this->assertTrue($book->getSecurity()->getLockStructure(), 'the workbook structure is locked');
        $this->assertSame('FILED', $sheet->getCell('B1')->getValue());
        $this->assertSame('TAS-0042', $sheet->getCell('B4')->getValue());
        $this->assertSame('100555666700003', (string) $sheet->getCell('B8')->getValue());

        $values = $sheet->toArray(null, false, false);
        $box = collect($values)->first(fn ($row) => ($row[0] ?? null) === '1b');
        $this->assertEquals([1000, 50], [$box[2], $box[3]]);
        $this->assertContains('REF-77', array_column($values, 1));
    }

    public function test_both_uis_download_it(): void
    {
        VatPeriods::save(VatPeriods::MONTHLY);

        $this->actingAs($this->admin)->get('/vatreturn?year=2031&period=5')->assertOk()
            ->assertSee('/vatreturnfile?year=2031&amp;period=5&amp;format=xlsx', false);
        $xlsx = $this->actingAs($this->admin)->get('/vatreturnfile?year=2031&period=5&format=xlsx')->assertOk();
        $this->assertStringContainsString('spreadsheetml', (string) $xlsx->headers->get('Content-Type'));
        $this->assertStringContainsString('_DRAFT.xlsx', (string) $xlsx->headers->get('Content-Disposition'));
        $xml = $this->actingAs($this->admin)->get('/vatreturnfile?year=2031&period=5&format=xml')->assertOk();
        $this->assertTrue(VatReturnFile::verifyXml($xml->getContent()));
        $this->actingAs($this->admin)->get('/vatreturnfile?year=2031&period=5&format=pdf')->assertNotFound();
    }
}

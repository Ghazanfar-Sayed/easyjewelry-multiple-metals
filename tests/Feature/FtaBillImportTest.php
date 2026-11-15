<?php

namespace Tests\Feature;

use App\Filament\Resources\Bills\Support\BillWriter;
use App\Filament\Support\BillMath;
use App\Models\User;
use App\Support\BillImport;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;
use Tests\TestCase;

/**
 * FTA plan F5: a purchase bill keeps its import details — the customs declaration / permit number
 * (FTA Audit File PermitNo), the import VAT paid at customs (VAT return Box 6) and the country of
 * origin — with the same rules (App\Support\BillImport) on the classic bill pages and the panel.
 *
 * Runs against the development MySQL database inside a transaction that is always rolled back:
 *
 *   APP_ENV=testing vendor/bin/phpunit --no-configuration tests/Feature/FtaBillImportTest.php
 */
class FtaBillImportTest extends TestCase
{
    private User $admin;

    private int $party;

    private int $item;

    protected function setUp(): void
    {
        parent::setUp();

        DB::beginTransaction();

        $this->admin = User::where('role', 1)->firstOrFail();
        $this->actingAs($this->admin);
        $this->party = (int) DB::table('tbl_party')->min('id');
        $this->item = (int) DB::table('tbl_item')->insertGetId([
            'karat' => '22', 'item_code' => 'FTAIMP'.uniqid(), 'description' => 'Import test item', 'standard_purity' => 0.916,
            'actual_purity' => 0.916, 'barcodeable' => 1, 'taxable' => 1,
        ]);
    }

    protected function tearDown(): void
    {
        DB::rollBack();

        parent::tearDown();
    }

    public function test_the_rules(): void
    {
        [$values] = BillImport::fromInput(['customs_declaration_no' => ' 101-2031-0007 ', 'import_vat_paid' => '1,250.50', 'country_of_origin' => 'ch']);
        $this->assertSame(['customs_declaration_no' => '101-2031-0007', 'import_vat_paid' => 1250.5, 'country_of_origin' => 'CH'], $values);

        $this->assertSame(['customs_declaration_no' => '', 'import_vat_paid' => 0.0, 'country_of_origin' => ''], BillImport::fromInput([])[0]);
        $this->assertSame('customs_declaration_no', BillImport::fromInput(['import_vat_paid' => 10])[1]['field'], 'VAT paid needs the declaration');
        $this->assertSame('customs_declaration_no', BillImport::fromInput(['customs_declaration_no' => str_repeat('9', 21)])[1]['field']);
        $this->assertSame('import_vat_paid', BillImport::fromInput(['customs_declaration_no' => 'X', 'import_vat_paid' => -1])[1]['field']);
        $this->assertSame('country_of_origin', BillImport::fromInput(['country_of_origin' => 'ZZ'])[1]['field']);
    }

    public function test_the_classic_pages_save_the_import_details(): void
    {
        $this->get('/enterbill?branch=1')->assertOk()->assertSee('name="customsdeclarationno"', false)->assertSee('name="countryoforigin"', false);

        // refused: import VAT without the declaration number
        $billId = (int) DB::table('tbl_bill')->max('id') + 1;
        $this->post('/enterbill?branch=1', $this->classicBill($billId, ['importvatpaid' => '50']));
        $this->assertFalse(DB::table('tbl_bill')->where('id', $billId)->exists());

        $this->post('/enterbill?branch=1', $this->classicBill($billId, ['customsdeclarationno' => '101-55', 'importvatpaid' => '150.25', 'countryoforigin' => 'CH']))->assertRedirect();
        $bill = DB::table('tbl_bill')->where('id', $billId)->first();
        $this->assertNotNull($bill);
        $this->assertSame(['101-55', 150.25, 'CH'], [$bill->customs_declaration_no, (float) $bill->import_vat_paid, $bill->country_of_origin]);

        // the edit page shows them
        $this->get('/editbill?id='.$billId)->assertOk()->assertSee('value="101-55"', false)->assertSee('value="150.25"', false);
    }

    public function test_the_panel_saves_the_import_details(): void
    {
        $id = BillWriter::create($this->panelBill(['customs_declaration_no' => 'DXB-9', 'import_vat_paid' => 75, 'country_of_origin' => 'IN']), (int) $this->admin->userid)['id'];
        $bill = DB::table('tbl_bill')->where('id', $id)->first();
        $this->assertSame(['DXB-9', 75.0, 'IN'], [$bill->customs_declaration_no, (float) $bill->import_vat_paid, $bill->country_of_origin]);

        // a bill without them (the AI assistant's drafts, older callers) saves blanks
        $plain = BillWriter::create($this->panelBill([]), (int) $this->admin->userid)['id'];
        $this->assertSame(['', 0.0, ''], [DB::table('tbl_bill')->where('id', $plain)->value('customs_declaration_no'), (float) DB::table('tbl_bill')->where('id', $plain)->value('import_vat_paid'), DB::table('tbl_bill')->where('id', $plain)->value('country_of_origin')]);

        $this->expectException(ValidationException::class);
        BillWriter::create($this->panelBill(['import_vat_paid' => 75]), (int) $this->admin->userid);
    }

    /** The fields enterbill.blade.php posts for one barcodeable line with one piece. */
    private function classicBill(int $billId, array $import): array
    {
        return $import + [
            'saveenterbill' => 1, 'billnumber' => $billId, 'enterbillbranch' => 1,
            'billtype' => 2, 'billhedgetype' => 2, 'billtax' => 2, 'billrefnumber' => 'FTA-IMP',
            'metalozrate' => 2400, 'metalgrate' => 0, 'metalexchangerate' => 3.6725,
            'date' => date('d/m/Y'), 'party' => $this->party, 'currency' => 1, 'exchangerateenterbill' => 1,
            'billpurchaser' => 0, 'roundingamount' => 0,
            'totalquantityshow' => 1, 'totalgweightshow' => 9.8, 'totalpweightshow' => 8.977,
            'subtotalamountshow' => 3000, 'vatamountshow' => 0, 'totalamountshow' => 3000,
            'item_id' => [$this->item], 'productdesc' => ['Ring'], 'productpurity' => [0.916], 'productqty' => [1],
            'productgweight' => [9.8], 'productpweight' => [8.977], 'productunitmaking' => [12.24], 'producttotalmaking' => [120],
            'productsubtotal' => [3000], 'productvat' => [0], 'producttotal' => [3000], 'productbarcodeable' => [1],
            'dproductid' => [$this->item], 'countrowtypes' => [0], 'dgweight' => [9.8], 'dgweighttag' => [9.8],
            'dremarks' => [''], 'dlocation' => [0],
        ];
    }

    /** CreateBill's data after mutateFormDataBeforeCreate(). */
    private function panelBill(array $import): array
    {
        // each bill its own supplier invoice number (FTA plan F10 refuses a repeated one)
        return BillWriter::normalize($import + [
            'branch' => 1, 'billtype' => 2, 'billhedgetype' => 2, 'billtax' => 2, 'billrefnumber' => 'FTA-IMP-'.uniqid(),
            'metalozrate' => 2400, 'metalgrate' => 0, 'metalexchangerate' => 3.6725, 'date' => date('d/m/Y'),
            'party' => $this->party, 'currency' => 1, 'exchangerate' => 1, 'purchaser' => 0, 'roundoff' => 0, 'payments' => [],
            'details' => [[
                'item_id' => $this->item, 'description' => 'Ring', 'purity' => 0.916, 'quantity' => 1, 'gweight' => 9.8,
                'taxable' => 1, 'subtotal' => 3000, 'totalmaking' => 120, 'barcodeable' => 1,
                'pieces' => [['dbarcode' => 'NEW', 'dgweight' => 9.8, 'dgweighttag' => 9.8, 'dremarks' => '', 'dlocation' => 0]],
            ]],
        ], BillMath::RETAIL, 'create');
    }
}

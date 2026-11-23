<?php

namespace Tests\Feature;

use App\Filament\Resources\Bills\Support\BillWriter;
use App\Filament\Support\BillMath;
use App\Models\User;
use App\Support\BillReference;
use App\Support\InvoiceNumber;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;
use Tests\TestCase;

/**
 * FTA plan F10: invoice numbers are taken inside the save transaction with the counter row locked
 * (App\Support\InvoiceNumber), skipping numbers in use and moving the counter of the invoice's own
 * branch; a supplier's invoice number is entered on one bill only (App\Support\BillReference), in the
 * panel and on the classic pages.
 *
 * Runs against the development MySQL database inside a transaction that is always rolled back:
 *
 *   APP_ENV=testing vendor/bin/phpunit --no-configuration tests/Feature/FtaNumberingTest.php
 */
class FtaNumberingTest extends TestCase
{
    private User $admin;

    protected function setUp(): void
    {
        parent::setUp();

        DB::beginTransaction();

        $this->admin = User::where('role', 1)->firstOrFail();
        $this->actingAs($this->admin);
    }

    protected function tearDown(): void
    {
        DB::rollBack();

        parent::tearDown();
    }

    public function test_a_number_is_taken_once_and_numbers_in_use_are_skipped(): void
    {
        $start = (int) DB::table('tbl_invoice')->max('id') + 1000;
        DB::table('tbl_invoice_number')->where('id', 1)->update(['branch_1' => $start]);
        // someone already has the next two numbers
        foreach ([$start, $start + 1] as $used) {
            DB::table('tbl_invoice')->insert(['id' => $used, 'invoicetype' => 2, 'invoicetax' => 1, 'date' => '2031-06-15', 'party' => 0, 'currency' => 1, 'exchangerate' => 1, 'subtotal' => 0, 'vat' => 0, 'total' => 0, 'subtotalmaking' => 0, 'totalmaking' => 0, 'branch' => 1]);
        }

        $this->assertSame($start + 2, InvoiceNumber::next(1));
        $this->assertSame($start + 2, InvoiceNumber::take(1, $start), 'the shown number is taken: the next free one');
        $this->assertSame($start + 3, (int) DB::table('tbl_invoice_number')->where('id', 1)->value('branch_1'), 'the counter moved past it');

        // a shown number that is still free is kept
        $this->assertSame($start + 10, InvoiceNumber::take(1, $start + 10));
        $this->assertSame($start + 11, (int) DB::table('tbl_invoice_number')->where('id', 1)->value('branch_1'));

        $this->assertNull(InvoiceNumber::take(9), 'no counter for branch 9');
    }

    public function test_the_classic_page_counts_the_branch_the_invoice_is_saved_in(): void
    {
        $base = (int) DB::table('tbl_invoice')->max('id') + 5000;
        DB::table('tbl_invoice_number')->where('id', 1)->update(['branch_1' => $base, 'branch_2' => $base + 900]);
        $source = file_get_contents(app_path('Http/Controllers/Pages/CreateinvoiceController.php'));

        // the number comes from the chosen branch's counter, inside the transaction
        $this->assertStringContainsString('InvoiceNumber::take($createinvoicebranch)', $source);
        $this->assertStringNotContainsString('->increment($branch_name)', $source);
        foreach (['Createinvoice1Controller', 'Createinvoice2Controller', 'CreateinvoicewholesaleController'] as $controller) {
            $this->assertStringContainsString('InvoiceNumber::take($createinvoicebranch, $invoice_id)', file_get_contents(app_path("Http/Controllers/Pages/{$controller}.php")));
        }

        $this->assertSame($base + 900, InvoiceNumber::take(2));
        $this->assertSame($base, (int) DB::table('tbl_invoice_number')->where('id', 1)->value('branch_1'), 'branch 1 untouched');
    }

    public function test_a_supplier_invoice_number_is_entered_on_one_bill_only(): void
    {
        $party = (int) DB::table('tbl_party')->insertGetId(['party_name' => 'Ref Supplier', 'type' => 2, 'contact_number' => '05'.random_int(10000000, 99999999), 'currency' => 1, 'branch' => 1]);
        $other = (int) DB::table('tbl_party')->insertGetId(['party_name' => 'Other Supplier', 'type' => 2, 'contact_number' => '05'.random_int(10000000, 99999999), 'currency' => 1, 'branch' => 1]);
        $item = (int) DB::table('tbl_item')->insertGetId(['karat' => '22', 'item_code' => 'REF'.uniqid(), 'description' => 'Ref item', 'standard_purity' => 0.916, 'actual_purity' => 0.916, 'barcodeable' => 1, 'taxable' => 1]);

        $first = BillWriter::create($this->panelBill($party, $item, 'INV-778'), (int) $this->admin->userid)['id'];

        $this->assertStringContainsString('already entered on bill', (string) BillReference::duplicateError($party, ' INV-778 '));
        $this->assertNull(BillReference::duplicateError($party, 'INV-778', $first), 'the bill itself');
        $this->assertNull(BillReference::duplicateError($other, 'INV-778'), 'another supplier');
        $this->assertNull(BillReference::duplicateError($party, ''), 'blank');

        // the classic page refuses it
        $billId = (int) DB::table('tbl_bill')->max('id') + 1;
        $this->post('/enterbill?branch=1', [
            'saveenterbill' => 1, 'billnumber' => $billId, 'enterbillbranch' => 1, 'billtype' => 2, 'billhedgetype' => 2, 'billtax' => 2,
            'billrefnumber' => 'INV-778', 'party' => $party, 'currency' => 1, 'exchangerateenterbill' => 1, 'date' => date('d/m/Y'),
            'item_id' => [$item], 'productqty' => [1],
        ]);
        $this->assertFalse(DB::table('tbl_bill')->where('id', $billId)->exists());

        // the panel too
        $this->expectException(ValidationException::class);
        BillWriter::create($this->panelBill($party, $item, 'INV-778'), (int) $this->admin->userid);
    }

    private function panelBill(int $party, int $item, string $ref): array
    {
        return BillWriter::normalize([
            'branch' => 1, 'billtype' => 2, 'billhedgetype' => 2, 'billtax' => 2, 'billrefnumber' => $ref,
            'metalozrate' => 2400, 'metalgrate' => 0, 'metalexchangerate' => 3.6725, 'date' => date('d/m/Y'),
            'party' => $party, 'currency' => 1, 'exchangerate' => 1, 'purchaser' => 0, 'roundoff' => 0, 'payments' => [],
            'details' => [[
                'item_id' => $item, 'description' => 'Ring', 'purity' => 0.916, 'quantity' => 1, 'gweight' => 9.8,
                'taxable' => 1, 'subtotal' => 3000, 'totalmaking' => 120, 'barcodeable' => 1,
                'pieces' => [['dbarcode' => 'NEW', 'dgweight' => 9.8, 'dgweighttag' => 9.8, 'dremarks' => '', 'dlocation' => 0]],
            ]],
        ], BillMath::RETAIL, 'create');
    }
}

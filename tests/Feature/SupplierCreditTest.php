<?php

namespace Tests\Feature;

use App\Filament\Resources\Bills\Pages\CreateBill;
use App\Filament\Resources\Bills\Pages\EditBill;
use App\Filament\Resources\Bills\Pages\ViewBill;
use App\Filament\Resources\Bills\Support\BillWriter;
use App\Filament\Support\BillMath;
use App\Models\User;
use App\Services\Deletion\LegacyDeleter;
use App\Services\SiteConfig;
use App\Services\TrialBalanceService;
use App\Support\BalanceCache;
use App\Support\ClosingDate;
use App\Support\SupplierCredit;
use App\Support\VoidRegister;
use Filament\Facades\Filament;
use Illuminate\Support\Facades\DB;
use Illuminate\Testing\TestResponse;
use Illuminate\Validation\ValidationException;
use Livewire\Livewire;
use Tests\Concerns\InsertsLegacyRows;
use Tests\TestCase;

/**
 * A purchase bill paid, fully or partly, with supplier credit (App\Support\SupplierCredit — QuickBooks
 * "Apply credits"): the supplier has money credit in our favour (here an advance paid in cash), a bill is
 * settled partly from it and partly in cash. The credit only allocates: the supplier ends at the figure
 * the bill and the cash leave, cash moves by the cash row only, the Trial Balance stays balanced, and
 * the credit is refused beyond what the supplier has / the bill owes, for another supplier, and given
 * back when the bill is edited or deleted.
 *
 * Runs against the development MySQL database inside a transaction that is always rolled back:
 *
 *   APP_ENV=testing vendor/bin/phpunit --no-configuration tests/Feature/SupplierCreditTest.php
 */
class SupplierCreditTest extends TestCase
{
    use InsertsLegacyRows;

    private User $admin;

    private int $branch;

    private int $supplier;

    private int $other;

    private int $cash;

    private int $item;

    private string $today;

    protected function setUp(): void
    {
        parent::setUp();

        DB::beginTransaction();
        BalanceCache::flush();

        $this->admin = User::where('role', 1)->firstOrFail();
        $this->actingAs($this->admin);
        $this->today = date('Y-m-d');

        $this->branch = $this->row('tbl_branch', ['name' => 'SC Test Branch']);
        $this->supplier = $this->row('tbl_party', ['party_name' => 'SC Supplier', 'type' => 2, 'contact_number' => 'SC-'.uniqid(), 'currency' => 1, 'branch' => $this->branch]);
        $this->other = $this->row('tbl_party', ['party_name' => 'SC Other Supplier', 'type' => 2, 'contact_number' => 'SC-'.uniqid(), 'currency' => 1, 'branch' => $this->branch]);
        $this->cash = $this->row('tbl_account', ['name' => 'SC Cash', 'type' => 1, 'parentcategory' => 1, 'currency' => 1, 'branch' => $this->branch]);
        $this->item = $this->row('tbl_item', ['karat' => '22', 'item_code' => 'SC'.uniqid(), 'description' => 'SC test item', 'standard_purity' => 0.916,
            'actual_purity' => 0.916, 'barcodeable' => 2, 'taxable' => 1]);

        // the credit: an advance of 1,000 paid in cash to the supplier
        $this->row('tbl_transaction_currency', ['type' => 1, 'method' => 1, 'date' => $this->today, 'party' => $this->supplier, 'currency' => 1,
            'bank_account' => $this->cash, 'amount' => 1000, 'memo' => 'SC advance', 'branch' => $this->branch]);
    }

    protected function tearDown(): void
    {
        DB::rollBack();
        app(SiteConfig::class)->refresh();
        BalanceCache::flush();

        parent::tearDown();
    }

    // ------------------------------------------------------------------ classic

    public function test_a_classic_bill_is_paid_partly_by_credit_and_partly_in_cash(): void
    {
        $this->assertEqualsWithDelta(1000, $this->supplierBalance(), 0.001);
        $this->assertEqualsWithDelta(-1000, $this->cashBalance(), 0.001);
        $this->assertEqualsWithDelta(1000, SupplierCredit::available($this->supplier), 0.001);
        $this->assertTrialBalanceBalanced();

        $this->get('/enterbill?branch='.$this->branch)->assertOk()->assertSee('name="suppliercredit"', false)->assertSee('Paid by Supplier Credit');
        $this->getJson('/ajax/ajaxgetsuppliercredit?party='.$this->supplier.'&branch='.$this->branch)
            ->assertOk()->assertJson(['party' => $this->supplier, 'available' => 1000]);

        $bill = $this->postClassicBill(['suppliercredit' => '1,000.00', 'suppliercreditparty' => $this->supplier]);

        $row = DB::table('tbl_bill')->where('id', $bill)->first();
        $this->assertNotNull($row, 'the bill was saved');
        $this->assertEqualsWithDelta(1000, (float) $row->supplier_credit, 0.001);
        $this->assertSame(['Paid (part by supplier credit)', 0.0], [SupplierCredit::summary($row)['status'], SupplierCredit::summary($row)['unpaid']]);

        // 1,000 credit - 3,000 bill + 2,000 cash = 0; the cash account only lost the 2,000 cash row
        $this->assertEqualsWithDelta(0, $this->supplierBalance(), 0.001);
        $this->assertEqualsWithDelta(-3000, $this->cashBalance(), 0.001);
        $this->assertSame(1, DB::table('tbl_transaction_currency')->where('billidpaid', $bill)->count(), 'the credit is not a payment row');
        $this->assertEqualsWithDelta(0, SupplierCredit::available($this->supplier), 0.001, 'the credit used is not offered again');
        $this->assertTrialBalanceBalanced();

        // the view and print pages show it
        $this->get('/viewbill?id='.$bill)->assertOk()->assertSee('Paid by Supplier Credit')->assertSee('1,000.00')->assertSee('Paid (part by supplier credit)');
        $this->get('/bill?id='.$bill)->assertOk()->assertSee('Paid by Supplier Credit');
        $this->get('/admin/print/bill/'.$bill)->assertOk()->assertSee('Paid by Supplier Credit');

        // the audit row of the bill carries it
        $audit = DB::table('tbl_bill_audit')->where('bill_id', $bill)->where('action', 'Added')->latest('id')->first();
        $this->assertNotNull($audit);
        $this->assertEqualsWithDelta(1000, (float) json_decode($audit->snapshot_json, true)['supplier_credit'], 0.001);
    }

    public function test_the_classic_pages_refuse_too_much_credit_and_another_suppliers_credit(): void
    {
        $count = DB::table('tbl_bill')->count();

        // more than the supplier has (1,000)
        $this->postClassicBill(['suppliercredit' => '1500', 'suppliercreditparty' => $this->supplier], payments: 1500)
            ->assertSessionHas('swal', fn ($swal) => str_contains($swal['text'], 'Only 1,000.00'));
        // more than the bill still owes after its payments (3,000 - 2,500)
        $this->postClassicBill(['suppliercredit' => '600', 'suppliercreditparty' => $this->supplier], payments: 2500)
            ->assertSessionHas('swal', fn ($swal) => str_contains($swal['text'], 'only 500.00 left to pay'));
        // the credit the page loaded for the supplier, posted on another supplier's bill
        $this->postClassicBill(['suppliercredit' => '1000', 'suppliercreditparty' => $this->supplier, 'party' => $this->other])
            ->assertSessionHas('swal', fn ($swal) => str_contains($swal['text'], 'belonged to another supplier'));
        // another supplier, who has no credit of its own
        $this->postClassicBill(['suppliercredit' => '1000', 'suppliercreditparty' => $this->other, 'party' => $this->other])
            ->assertSessionHas('swal', fn ($swal) => str_contains($swal['text'], 'Only 0.00'));

        $this->assertSame($count, DB::table('tbl_bill')->count(), 'nothing was saved');
        $this->assertEqualsWithDelta(1000, $this->supplierBalance(), 0.001);
    }

    public function test_a_supplier_of_another_branch_keeps_its_credit_there(): void
    {
        $elsewhere = $this->row('tbl_branch', ['name' => 'SC Other Branch']);

        $this->assertSame(
            'The credit of SC Supplier belongs to branch SC Test Branch: a bill of branch SC Other Branch cannot use it.',
            SupplierCredit::error($this->supplier, $elsewhere, 1, 100, 3000, 0),
        );
        $this->assertNull(SupplierCredit::error($this->supplier, $this->branch, 1, 100, 3000, 0));
    }

    public function test_editing_or_deleting_a_classic_bill_gives_the_credit_back(): void
    {
        $bill = $this->postClassicBill(['suppliercredit' => '1000', 'suppliercreditparty' => $this->supplier]);
        $this->assertEqualsWithDelta(0, SupplierCredit::available($this->supplier), 0.001);

        // the edit page offers the bill its own credit back, and keeps it when saved unchanged
        $this->assertEqualsWithDelta(1000, SupplierCredit::available($this->supplier, $bill), 0.001);
        $this->get('/editbill?id='.$bill)->assertOk()->assertSee('value="1000.00"', false);
        $this->post('/editbill?id='.$bill, $this->classicFields(['saveeditbill' => 1, 'editbillbranch' => $this->branch, 'exchangerateeditbill' => 1,
            'suppliercredit' => '1000', 'suppliercreditparty' => $this->supplier]))->assertRedirect();
        $this->assertEqualsWithDelta(1000, (float) DB::table('tbl_bill')->where('id', $bill)->value('supplier_credit'), 0.001);

        // saved with 400 less credit (and 400 more cash): 400 is available again
        $this->post('/editbill?id='.$bill, $this->classicFields(['saveeditbill' => 1, 'editbillbranch' => $this->branch, 'exchangerateeditbill' => 1,
            'suppliercredit' => '600', 'suppliercreditparty' => $this->supplier, 'paymentamount' => [2400]]))->assertRedirect();
        $this->assertEqualsWithDelta(600, (float) DB::table('tbl_bill')->where('id', $bill)->value('supplier_credit'), 0.001);
        $this->assertEqualsWithDelta(400, SupplierCredit::available($this->supplier), 0.001);
        $this->assertEqualsWithDelta(400, $this->supplierBalance(), 0.001);

        $edited = DB::table('tbl_bill_audit')->where('bill_id', $bill)->where('action', 'Edited')->latest('id')->first();
        $this->assertStringContainsString('Paid by supplier credit', (string) $edited->changes_json);

        // deleted (voided with a reason): the whole credit is back
        VoidRegister::setReason('SC test');
        app(LegacyDeleter::class)->delete(16, $bill, (int) $this->admin->userid);
        $this->assertEqualsWithDelta(1000, SupplierCredit::available($this->supplier), 0.001);
        $this->assertEqualsWithDelta(1000, $this->supplierBalance(), 0.001);
    }

    public function test_credit_is_applied_to_a_saved_bill_from_its_classic_view_page(): void
    {
        // saved unpaid: the supplier's 1,000 is netted off but nothing is applied yet
        $bill = $this->postClassicBill([], payments: 0);
        $this->assertEqualsWithDelta(-2000, $this->supplierBalance(), 0.001);
        $this->get('/viewbill?id='.$bill)->assertOk()->assertSee('Apply supplier credit')->assertSee('Unpaid');

        $this->post('/applysuppliercredit', ['id' => $bill, 'suppliercreditamount' => '1200', 'saveapplysuppliercredit' => 1])
            ->assertSessionHas('swal', fn ($swal) => str_contains($swal['text'], 'Only 1,000.00'));
        $this->post('/applysuppliercredit', ['id' => $bill, 'suppliercreditamount' => '1000', 'saveapplysuppliercredit' => 1])
            ->assertSessionHas('swal', fn ($swal) => $swal['icon'] === 'success');

        $row = DB::table('tbl_bill')->where('id', $bill)->first();
        $this->assertEqualsWithDelta(1000, (float) $row->supplier_credit, 0.001);
        $this->assertSame('Part-paid (supplier credit)', SupplierCredit::summary($row)['status']);
        $this->assertEqualsWithDelta(-2000, $this->supplierBalance(), 0.001, 'applying moves no balance');
        $this->assertEqualsWithDelta(-1000, $this->cashBalance(), 0.001);
        $this->assertTrialBalanceBalanced();
        $this->assertSame(1, DB::table('tbl_bill_audit')->where('bill_id', $bill)->where('action', 'Edited')->count());
    }

    public function test_a_closed_period_still_asks_for_the_closing_date_password(): void
    {
        ClosingDate::instance()->saveSettings('31/12', 'sc-secret');
        $closedDay = date('d/m/Y', strtotime(date('Y').'-01-01 -1 day'));
        $closedBill = $this->row('tbl_bill', ['billtype' => 2, 'billtax' => 2, 'date' => todbdate($closedDay), 'party' => $this->supplier, 'currency' => 1,
            'exchangerate' => 1, 'subtotal' => 500, 'total' => 500, 'branch' => $this->branch]);

        // a new bill dated in the closed year
        $count = DB::table('tbl_bill')->count();
        $this->postClassicBill(['suppliercredit' => '1000', 'suppliercreditparty' => $this->supplier, 'date' => $closedDay])->assertSessionHas('swal');
        $this->assertSame($count, DB::table('tbl_bill')->count());

        // credit applied to a bill of the closed year, from its view page
        $this->post('/applysuppliercredit', ['id' => $closedBill, 'suppliercreditamount' => '500', 'saveapplysuppliercredit' => 1])->assertSessionHas('swal');
        $this->assertEqualsWithDelta(0, (float) DB::table('tbl_bill')->where('id', $closedBill)->value('supplier_credit'), 0.001);

        $this->post('/applysuppliercredit', ['id' => $closedBill, 'suppliercreditamount' => '500', 'saveapplysuppliercredit' => 1, 'closing_password' => 'sc-secret'])
            ->assertSessionHas('swal', fn ($swal) => $swal['icon'] === 'success');
        $this->assertEqualsWithDelta(500, (float) DB::table('tbl_bill')->where('id', $closedBill)->value('supplier_credit'), 0.001);

        // the panel's action asks for it too (a new request: the password above unlocked that one only)
        app()->forgetInstance(ClosingDate::class);
        Filament::setCurrentPanel(Filament::getPanel('admin'));
        $another = $this->row('tbl_bill', ['billtype' => 2, 'billtax' => 2, 'date' => todbdate($closedDay), 'party' => $this->supplier, 'currency' => 1,
            'exchangerate' => 1, 'subtotal' => 300, 'total' => 300, 'branch' => $this->branch]);
        Livewire::test(ViewBill::class, ['record' => $another])
            ->callAction('applySupplierCredit', data: ['amount' => 300]);
        $this->assertEqualsWithDelta(0, (float) DB::table('tbl_bill')->where('id', $another)->value('supplier_credit'), 0.001);
        Livewire::test(ViewBill::class, ['record' => $another])
            ->callAction('applySupplierCredit', data: ['amount' => 300, 'closing_password' => 'sc-secret']);
        $this->assertEqualsWithDelta(300, (float) DB::table('tbl_bill')->where('id', $another)->value('supplier_credit'), 0.001);
    }

    // ------------------------------------------------------------------ panel

    public function test_a_panel_bill_is_paid_partly_by_credit_and_partly_in_cash(): void
    {
        Filament::setCurrentPanel(Filament::getPanel('admin'));

        $page = $this->panelBillPage(credit: 1000)->call('create')->assertHasNoErrors();

        $bill = (int) DB::table('tbl_bill')->where('party', $this->supplier)->max('id');
        $row = DB::table('tbl_bill')->where('id', $bill)->first();
        $this->assertEqualsWithDelta(3000, (float) $row->total, 0.001);
        $this->assertEqualsWithDelta(1000, (float) $row->supplier_credit, 0.001);
        $this->assertEqualsWithDelta(0, $this->supplierBalance(), 0.001);
        $this->assertEqualsWithDelta(-3000, $this->cashBalance(), 0.001);
        $this->assertTrialBalanceBalanced();

        $audit = DB::table('tbl_bill_audit')->where('bill_id', $bill)->where('action', 'Added')->latest('id')->first();
        $this->assertEqualsWithDelta(1000, (float) json_decode($audit->snapshot_json, true)['supplier_credit'], 0.001);

        Livewire::test(ViewBill::class, ['record' => $bill])->assertSee('Paid by supplier credit')->assertSee('Paid (part by supplier credit)');

        // the edit page: less credit gives it back
        Livewire::test(EditBill::class, ['record' => $bill])
            ->assertSet('data.supplier_credit', 1000.0)
            ->set('data.supplier_credit', 250)
            ->set('data.payments', ['p1' => ['method' => 1, 'bank_account' => $this->cash, 'amount' => 2750]])
            ->call('save')->assertHasNoErrors();
        $this->assertEqualsWithDelta(250, (float) DB::table('tbl_bill')->where('id', $bill)->value('supplier_credit'), 0.001);
        $this->assertEqualsWithDelta(750, SupplierCredit::available($this->supplier), 0.001);
    }

    public function test_the_panel_refuses_too_much_credit_and_another_suppliers_credit(): void
    {
        Filament::setCurrentPanel(Filament::getPanel('admin'));
        $count = DB::table('tbl_bill')->count();

        $this->panelBillPage(credit: 1200, cash: 1000)->call('create')->assertHasErrors(['data.supplier_credit']);
        $this->panelBillPage(credit: 1000, cash: 2500)->call('create')->assertHasErrors(['data.supplier_credit']);
        $this->panelBillPage(credit: 500, cash: 0, party: $this->other)->call('create')->assertHasErrors(['data.supplier_credit']);

        $this->assertSame($count, DB::table('tbl_bill')->count());

        // BillWriter refuses it whatever calls it
        $this->expectException(ValidationException::class);
        BillWriter::create(BillWriter::normalize($this->panelData(['supplier_credit' => 1001]), BillMath::RETAIL, 'create'), (int) $this->admin->userid);
    }

    public function test_vat_is_not_affected(): void
    {
        $plain = $this->postClassicBill([], payments: 3000);
        $credited = $this->postClassicBill(['suppliercredit' => '1000', 'suppliercreditparty' => $this->supplier]);

        $columns = ['subtotal', 'vat', 'total', 'billtax', 'totalmaking'];
        $this->assertEquals(
            (array) DB::table('tbl_bill')->where('id', $plain)->first($columns),
            (array) DB::table('tbl_bill')->where('id', $credited)->first($columns),
            'the credit settles the bill: its taxable amount and VAT are the same',
        );
    }

    // ------------------------------------------------------------------ helpers

    /** Post a Fix, tax-free bill of 3,000 (one non-barcoded line) with a cash row of $payments; returns the bill id. */
    private function postClassicBill(array $extra, float $payments = 2000): int|TestResponse
    {
        $billId = (int) DB::table('tbl_bill')->max('id') + 1;
        $response = $this->post('/enterbill?branch='.$this->branch, $this->classicFields(['saveenterbill' => 1, 'billnumber' => $billId,
            'enterbillbranch' => $this->branch, 'exchangerateenterbill' => 1, 'billrefnumber' => 'SC-'.uniqid(),
            'paymentmethod' => $payments > 0 ? [1] : [], 'paymentbank' => $payments > 0 ? [$this->cash] : [], 'paymentamount' => $payments > 0 ? [$payments] : []] + $extra));

        return DB::table('tbl_bill')->where('id', $billId)->exists() ? $billId : $response;
    }

    private function classicFields(array $override): array
    {
        return $override + [
            'billtype' => 2, 'billhedgetype' => 2, 'billtax' => 2, 'billrefnumber' => 'SC-REF',
            'metalozrate' => 2400, 'metalgrate' => 0, 'metalexchangerate' => 3.6725,
            'date' => date('d/m/Y'), 'party' => $this->supplier, 'currency' => 1,
            'billpurchaser' => 0, 'roundingamount' => 0,
            'totalquantityshow' => 1, 'totalgweightshow' => 9.8, 'totalpweightshow' => 8.977,
            'subtotalamountshow' => 3000, 'vatamountshow' => 0, 'totalamountshow' => 3000,
            'item_id' => [$this->item], 'productdesc' => ['Chain'], 'productpurity' => [0.916], 'productqty' => [1],
            'productgweight' => [9.8], 'productpweight' => [8.977], 'productunitmaking' => [12.24], 'producttotalmaking' => [120],
            'productsubtotal' => [3000], 'productvat' => [0], 'producttotal' => [3000], 'productbarcodeable' => [2],
            'paymentmethod' => [1], 'paymentbank' => [$this->cash], 'paymentamount' => [2000],
        ];
    }

    private function panelBillPage(float $credit, float $cash = 2000, ?int $party = null)
    {
        $page = Livewire::test(CreateBill::class, ['branch' => $this->branch])
            ->set('data.party', $party ?? $this->supplier)
            ->set('data.billtype', 2)
            ->set('data.billtax', 2)
            ->set('data.billrefnumber', 'SC-P-'.uniqid())
            ->set('data.metalozrate', 2400)
            ->set('data.details', ['l1' => $this->panelLine()]);

        if ($cash > 0) {
            $page->set('data.payments', ['p1' => ['method' => 1, 'bank_account' => $this->cash, 'amount' => $cash]]);
        }

        return $page->set('data.supplier_credit', $credit);
    }

    private function panelLine(): array
    {
        return ['item_id' => $this->item, 'description' => 'Chain', 'purity' => 0.916, 'quantity' => 1, 'gweight' => 9.8, 'taxable' => 1,
            'karat' => '22', 'subtotal' => 3000, 'totalmaking' => 120, 'barcodeable' => 2, 'indetailsid' => null, 'tid' => 0, 'pieces' => []];
    }

    private function panelData(array $extra): array
    {
        return $extra + [
            'branch' => $this->branch, 'billtype' => 2, 'billhedgetype' => 2, 'billtax' => 2, 'billrefnumber' => 'SC-W-'.uniqid(),
            'metalozrate' => 2400, 'metalgrate' => 0, 'metalexchangerate' => 3.6725, 'date' => date('d/m/Y'),
            'party' => $this->supplier, 'currency' => 1, 'exchangerate' => 1, 'purchaser' => 0, 'roundoff' => 0,
            'payments' => [['method' => 1, 'bank_account' => $this->cash, 'amount' => 2000]],
            'details' => [$this->panelLine()],
        ];
    }

    private function supplierBalance(): float
    {
        BalanceCache::flush();

        return (float) fetchpartbal($this->supplier)[2];
    }

    private function cashBalance(): float
    {
        BalanceCache::flush();

        return (float) fetchaccountbal($this->cash)[1];
    }

    private function assertTrialBalanceBalanced(): void
    {
        BalanceCache::flush();
        $tb = app(TrialBalanceService::class)->build(null, $this->today, $this->branch, true);

        $this->assertEqualsWithDelta($tb['debit'], $tb['credit'], 0.001, 'the Trial Balance of the branch is balanced');
    }
}

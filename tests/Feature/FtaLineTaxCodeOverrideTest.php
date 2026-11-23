<?php

namespace Tests\Feature;

use App\Filament\Resources\Bills\Pages\CreateBill;
use App\Filament\Resources\Invoices\Pages\CreateInvoice;
use App\Filament\Resources\Invoices\Pages\EditInvoice;
use App\Filament\Support\ItemPicker;
use App\Models\Role;
use App\Models\User;
use App\Services\SiteConfig;
use App\Services\VatReturnService;
use App\Support\LegacyAccess;
use App\Support\TaxCodeOverride;
use App\Support\TaxCodeStamper;
use Filament\Actions\Testing\TestAction;
use Filament\Facades\Filament;
use Illuminate\Foundation\Http\Middleware\VerifyCsrfToken;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Hash;
use Livewire\Livewire;
use Tests\Concerns\InsertsLegacyRows;
use Tests\TestCase;

/**
 * FTA plan R1.1: a user with the permission gives one line of an invoice / bill / return another tax
 * code than the rules, with a reason (App\Support\TaxCodeOverride). The line's VAT follows the code
 * (worked out on the server), the line keeps the code with its reason, the VAT return puts the line in
 * the box of its code, and the audit log shows it before / after.
 *
 * Unfix lines (Rate (Ounce) 0): the subtotal is the making, 5 % VAT on taxable items. Dated in March
 * 2032 so the VAT return of that month holds only these documents.
 *
 *   APP_ENV=testing vendor/bin/phpunit --no-configuration tests/Feature/FtaLineTaxCodeOverrideTest.php
 */
class FtaLineTaxCodeOverrideTest extends TestCase
{
    use InsertsLegacyRows;

    private const DATE = '15/03/2032';

    private const FROM = '2032-03-01';

    private const TO = '2032-03-31';

    private User $admin;

    private int $home;

    private int $item;

    private int $party;

    private int $supplier;

    private int $salesman;

    private int $cash;

    protected function setUp(): void
    {
        parent::setUp();

        DB::beginTransaction();
        $this->withoutMiddleware(VerifyCsrfToken::class);
        $this->admin = User::where('role', Role::ADMIN)->firstOrFail();
        $this->actingAs($this->admin);

        DB::table('tbl_config')->where('id', 1)->update(['vat_rate' => 5, 'amount_accuracy' => 2, 'weight_accuracy' => 3, 'closing_date' => null, 'emirate' => 'DXB']);
        DB::table('tbl_branch')->update(['closing_date' => null]);
        app(SiteConfig::class)->refresh();

        $this->home = (int) DB::table('tbl_branch')->orderBy('id')->value('id');
        DB::table('tbl_branch')->where('id', $this->home)->update(['emirate' => 'SHJ']);
        DB::table('tbl_invoice_number')->update(['branch_'.$this->home => (int) DB::table('tbl_invoice')->max('id') + 1]);
        $this->item = $this->row('tbl_item', ['karat' => '', 'item_code' => 'LTC-CHAIN', 'description' => 'LTC chain', 'standard_purity' => 0.916, 'actual_purity' => 0.916, 'barcodeable' => 2, 'taxable' => 1]);
        $this->party = $this->row('tbl_party', ['party_name' => 'LTC Customer', 'type' => 1, 'contact_number' => 'LTC-'.uniqid(), 'currency' => 1, 'branch' => $this->home, 'country' => 'AE']);
        $this->supplier = $this->row('tbl_party', ['party_name' => 'LTC Supplier', 'type' => 2, 'contact_number' => 'LTC-'.uniqid(), 'currency' => 1, 'branch' => $this->home, 'country' => 'AE', 'vat_registered' => 1, 'trn' => '100200300400503']);
        $this->salesman = $this->row('tbl_salesman', ['name' => 'LTC Salesman', 'branch' => $this->home, 'active' => 1]);
        $this->cash = $this->row('tbl_account', ['name' => 'LTC Cash', 'type' => 1, 'parentcategory' => 1, 'currency' => 1, 'branch' => $this->home]);
    }

    protected function tearDown(): void
    {
        DB::rollBack();
        app(SiteConfig::class)->refresh();

        parent::tearDown();
    }

    /** Two lines of 1000 making each; $extra overrides the post (line_tax_code / line_tax_reason …). */
    private function invoiceForm(array $extra = []): array
    {
        return $extra + [
            'savecreateinvoice' => '', 'createinvoicebranch' => $this->home, 'date' => self::DATE, 'party' => $this->party, 'currency' => 1,
            'exchangeratecreateinvoice' => 1, 'metalozrate' => 0, 'metalgrate' => 0, 'metalexchangerate' => 0,
            'invoicetype' => 1, 'invoicehedgetype' => 2, 'invoicetax' => 1, 'invoiceterm' => 1, 'invoicesalesman' => $this->salesman,
            'item_id' => [$this->item, $this->item], 'productdetailsid' => [0, 0], 'productbarcodeable' => [2, 2], 'productdesc' => ['LTC ring', 'LTC gift'],
            'productpurity' => [0.916, 0.916], 'productqty' => [1, 1], 'productgweight' => [10, 10], 'productpweight' => [9.16, 9.16],
            'productunitmaking' => [100, 100], 'producttotalmaking' => [1000, 1000], 'productsubtotal' => [1000, 1000],
            'productvat' => [50, 50], 'producttotal' => [1050, 1050],
            'subtotalamountshow' => 2000, 'vatamountshow' => 100, 'totalamountshow' => 2100, 'roundingamount' => 0,
            'totalquantityshow' => 2, 'totalgweightshow' => 20, 'totalpweightshow' => 18.32,
        ];
    }

    private function newestInvoice(): object
    {
        return DB::table('tbl_invoice')->where('party', $this->party)->orderByDesc('id')->first();
    }

    /** @return list<object> */
    private function lines(string $table, string $key, int $id): array
    {
        return DB::table($table)->where($key, $id)->orderBy('id')->get()->all();
    }

    /** The lines of one document in one box of the March 2032 return. */
    private function boxLines(array $return, string $box, string $kind, int $id): array
    {
        return array_values(array_filter($return['lines'][$box], fn ($l) => $l['kind'] === $kind && (int) $l['id'] === $id));
    }

    // ------------------------------------------------------------------ classic

    public function test_a_classic_invoice_line_given_another_code_carries_its_vat_its_box_and_its_audit(): void
    {
        $this->get('/createinvoice?branch='.$this->home)->assertOk()
            ->assertSee('Line tax codes')->assertSee('id="ejLineTaxCodesModal"', false);

        // the browser still says 50 VAT on the second line: the server follows the chosen code
        $this->post('/createinvoice?branch='.$this->home, $this->invoiceForm([
            'line_tax_code' => ['', 'zr'], 'line_tax_reason' => ['', 'Gift voucher sold abroad'],
        ]))->assertRedirect();

        $invoice = $this->newestInvoice();
        [$first, $second] = $this->lines('tbl_invoice_details', 'invoice_id', (int) $invoice->id);
        $this->assertSame(['SR', 0, 50.0], [$first->vat_code, (int) $first->vat_code_override, (float) $first->vat]);
        $this->assertSame(['ZR', 1, 'Gift voucher sold abroad', 0.0, 1000.0, 0.0], [$second->vat_code, (int) $second->vat_code_override, $second->vat_code_reason, (float) $second->vat, (float) $second->total, (float) $second->vat_rate]);
        $this->assertSame([2000.0, 50.0, 2050.0], [(float) $invoice->subtotal, (float) $invoice->vat, (float) $invoice->total]);
        // unfix: the making incl. VAT taxes the first line only
        $this->assertEqualsWithDelta(2050.0, (float) $invoice->totalmaking, 0.001);

        // the VAT return: the first line in Sharjah (1c), the second zero rated (box 4)
        $return = app(VatReturnService::class)->compute(self::FROM, self::TO);
        $this->assertSame([[1000.0, 50.0]], array_map(fn ($l) => [$l['amount'], $l['vat']], $this->boxLines($return, '1c', 'invoice', (int) $invoice->id)));
        $this->assertSame([[1000.0, 0.0]], array_map(fn ($l) => [$l['amount'], $l['vat']], $this->boxLines($return, '4', 'invoice', (int) $invoice->id)));

        // the audit row shows the code of each line and the reason of the override
        $audit = DB::table('tbl_invoice_audit')->where('invoice_id', $invoice->id)->where('action', 'Added')->first();
        $this->assertSame(['SR', 'ZR (override: Gift voucher sold abroad)'], array_column(json_decode($audit->snapshot_json, true)['lines'], 'tax_code'));

        // the nightly stamp leaves the chosen code alone
        TaxCodeStamper::stampMissing('invoice', true);
        $this->assertSame('ZR', DB::table('tbl_invoice_details')->where('id', $second->id)->value('vat_code'));

        // the edit page brings the override back; saving it again keeps it, without a change logged
        $this->get('/editinvoice?id='.$invoice->id)->assertOk()->assertSee('Gift voucher sold abroad');
        $edit = ['saveeditinvoice' => '', 'editinvoicebranch' => $this->home, 'exchangerateeditinvoice' => 1, 'credit' => 0]
            + array_diff_key($this->invoiceForm(['line_tax_code' => ['', 'ZR'], 'line_tax_reason' => ['', 'Gift voucher sold abroad']]), array_flip(['savecreateinvoice', 'createinvoicebranch', 'exchangeratecreateinvoice']));
        $this->post('/editinvoice?id='.$invoice->id, $edit)->assertRedirect();
        $this->assertSame(['ZR', 1], [DB::table('tbl_invoice_details')->where('invoice_id', $invoice->id)->orderByDesc('id')->value('vat_code'), (int) DB::table('tbl_invoice_details')->where('invoice_id', $invoice->id)->orderByDesc('id')->value('vat_code_override')]);

        // back to the rules: SR with its VAT, and the change is in the audit log (before / after)
        $edit['line_tax_code'] = ['', ''];
        $edit['line_tax_reason'] = ['', ''];
        $this->post('/editinvoice?id='.$invoice->id, $edit)->assertRedirect();
        $last = DB::table('tbl_invoice_details')->where('invoice_id', $invoice->id)->orderByDesc('id')->first();
        $this->assertSame(['SR', 0, null, 50.0], [$last->vat_code, (int) $last->vat_code_override, $last->vat_code_reason, (float) $last->vat]);
        $this->assertEqualsWithDelta(100.0, (float) DB::table('tbl_invoice')->where('id', $invoice->id)->value('vat'), 0.001);
        $edited = DB::table('tbl_invoice_audit')->where('invoice_id', $invoice->id)->where('action', 'Edited')->orderByDesc('id')->first();
        $this->assertStringContainsString('Tax code: ZR (override: Gift voucher sold abroad) -> SR', $edited->summary);
        $this->assertStringContainsString('VAT: 0.00 -> 50.00', $edited->summary);
        // the audit detail page shows the codes before and after
        $this->get('/invoiceauditdetail?id='.$edited->id)->assertOk()->assertSee('Tax code')->assertSee('ZR (override: Gift voucher sold abroad)');
    }

    public function test_a_classic_bill_line_under_the_reverse_charge_goes_to_boxes_3_and_10(): void
    {
        $billId = (int) DB::table('tbl_bill')->max('id') + 1;
        $this->post('/enterbill?branch='.$this->home, [
            'saveenterbill' => 1, 'billnumber' => $billId, 'enterbillbranch' => $this->home, 'exchangerateenterbill' => 1, 'billrefnumber' => 'LTC-'.uniqid(),
            'billtype' => 2, 'billhedgetype' => 2, 'billtax' => 1, 'metalozrate' => 0, 'metalgrate' => 0, 'metalexchangerate' => 3.6725,
            'date' => self::DATE, 'party' => $this->supplier, 'currency' => 1, 'billpurchaser' => 0, 'roundingamount' => 0,
            'totalquantityshow' => 1, 'totalgweightshow' => 10, 'totalpweightshow' => 9.16,
            'subtotalamountshow' => 1000, 'vatamountshow' => 50, 'totalamountshow' => 1050,
            'item_id' => [$this->item], 'productdesc' => ['LTC gold'], 'productpurity' => [0.916], 'productqty' => [1],
            'productgweight' => [10], 'productpweight' => [9.16], 'productunitmaking' => [100], 'producttotalmaking' => [1000],
            'productsubtotal' => [1000], 'productvat' => [50], 'producttotal' => [1050], 'productbarcodeable' => [2],
            'paymentmethod' => [], 'paymentbank' => [], 'paymentamount' => [],
            'line_tax_code' => ['RC'], 'line_tax_reason' => ['Gold from a registered dealer under CD 127/2024'],
        ])->assertRedirect();

        $line = DB::table('tbl_bill_details')->where('bill_id', $billId)->first();
        $this->assertNotNull($line, 'the bill was saved');
        $this->assertSame(['RC', 1, 0.0, 5.0], [$line->vat_code, (int) $line->vat_code_override, (float) $line->vat, (float) $line->vat_rate]);
        $this->assertSame([0.0, 1000.0], [(float) DB::table('tbl_bill')->where('id', $billId)->value('vat'), (float) DB::table('tbl_bill')->where('id', $billId)->value('total')]);

        $return = app(VatReturnService::class)->compute(self::FROM, self::TO);
        $this->assertSame([[1000.0, 50.0]], array_map(fn ($l) => [$l['amount'], $l['vat']], $this->boxLines($return, '3', 'bill', $billId)));
        $this->assertSame([[1000.0, 50.0]], array_map(fn ($l) => [$l['amount'], $l['vat']], $this->boxLines($return, '10', 'bill', $billId)));
        $this->assertSame([], $this->boxLines($return, '9', 'bill', $billId));

        $audit = DB::table('tbl_bill_audit')->where('bill_id', $billId)->where('action', 'Added')->first();
        $this->assertSame(['RC (override: Gold from a registered dealer under CD 127/2024)'], array_column(json_decode($audit->snapshot_json, true)['lines'], 'tax_code'));
    }

    public function test_a_classic_sales_return_line_can_be_exempt(): void
    {
        $id = (int) DB::table('tbl_sales_return')->max('id') + 1;
        $this->post('/entersalesreturn?branch='.$this->home, [
            'saveentersalesreturn' => 1, 'entersalesreturnbranch' => $this->home, 'party' => $this->party, 'date' => self::DATE,
            'salesreturntax' => 2, 'salesreturntype' => 2, 'salesreturnrefnumber' => 'LTC-SR', 'currency' => 1, 'exchangerateentersalesreturn' => 1,
            'metalozrate' => 0, 'metalgrate' => 0, 'metalexchangerate' => 3.6725, 'roundingamount' => 0,
            'item_id' => [$this->item], 'productdesc' => ['LTC returned'], 'productpurity' => [0.916], 'productqty' => [1],
            'productgweight' => [10], 'productpweight' => [9.16], 'productunitmaking' => [10], 'producttotalmaking' => [100],
            'productsubtotal' => [100], 'productvat' => [0], 'producttotal' => [100], 'productbarcodeable' => [2],
            'subtotalamountshow' => 100, 'vatamountshow' => 0, 'totalamountshow' => 100, 'totalquantityshow' => 1, 'totalgweightshow' => 10, 'totalpweightshow' => 9.16,
            'line_tax_code' => ['EX'], 'line_tax_reason' => ['Exempt supply returned'],
        ])->assertRedirect();

        $line = DB::table('tbl_sales_return_details')->where('salesreturn_id', '>=', $id)->orderByDesc('id')->first();
        $this->assertNotNull($line, 'the sales return was saved');
        $this->assertSame(['EX', 1, 'Exempt supply returned'], [$line->vat_code, (int) $line->vat_code_override, $line->vat_code_reason]);

        $return = app(VatReturnService::class)->compute(self::FROM, self::TO);
        $this->assertSame([[-100.0, 0.0]], array_map(fn ($l) => [$l['amount'], $l['vat']], $this->boxLines($return, '5', 'salesreturn', (int) $line->salesreturn_id)));
    }

    public function test_classic_refusals_save_nothing_and_say_why(): void
    {
        $before = (int) DB::table('tbl_invoice')->max('id');
        $cases = [
            'give the reason' => ['line_tax_code' => ['', 'ZR'], 'line_tax_reason' => ['', '']],
            'is not a tax code a line may have' => ['line_tax_code' => ['', 'XX'], 'line_tax_reason' => ['', 'A made-up code']],
            'adjustment codes are not line codes' => ['line_tax_code' => ['OA', ''], 'line_tax_reason' => ['An amendment', '']],
            'cannot be standard rated' => ['invoicetax' => 2, 'line_tax_code' => ['SR', ''], 'line_tax_reason' => ['Standard rated anyway', '']],
        ];
        foreach ($cases as $message => $extra) {
            $expected = $message === 'adjustment codes are not line codes' ? 'is not a tax code a line may have' : $message;
            $this->post('/createinvoice?branch='.$this->home, $this->invoiceForm($extra))
                ->assertRedirect()->assertSessionHas('swal', fn ($swal) => str_contains($swal['text'], $expected));
        }
        $this->assertSame($before, (int) DB::table('tbl_invoice')->max('id'), 'nothing was saved');
    }

    public function test_only_a_role_with_the_permission_changes_a_code_but_anyone_keeps_one(): void
    {
        $this->post('/createinvoice?branch='.$this->home, $this->invoiceForm(['line_tax_code' => ['', 'EX'], 'line_tax_reason' => ['', 'Exempt by ruling']]))->assertRedirect();
        $invoice = (int) $this->newestInvoice()->id;

        $clerk = $this->userWith(['invoice.view', 'invoice.create', 'invoice.edit']);
        $this->actingAs($clerk);
        $this->assertFalse(TaxCodeOverride::allowed());
        $this->assertStringNotContainsString('id="ejLineTaxCodesBtn"', view('partials.line-tax-codes', ['kind' => 'invoice', 'taxField' => 'invoicetax'])->render());

        $new = ['item_id' => $this->item, 'code' => 'ZR', 'reason' => 'Mine'];
        $this->assertStringContainsString('permission', (string) TaxCodeOverride::error('invoice', true, [1 => $new]));
        // the override someone else gave stays when the clerk saves the invoice
        $this->assertNull(TaxCodeOverride::error('invoice', true, TaxCodeOverride::existing('invoice', $invoice), $invoice));
        // … but the clerk may not change it
        $this->assertNotNull(TaxCodeOverride::error('invoice', true, [1 => ['item_id' => $this->item, 'code' => 'ZR', 'reason' => 'Exempt by ruling']], $invoice));

        $role = (int) $clerk->role;
        DB::table('tbl_role_permission')->insert(['role_id' => $role, 'permission' => TaxCodeOverride::PERMISSION]);
        LegacyAccess::flush();
        $this->assertTrue(TaxCodeOverride::allowed());
        $this->assertNull(TaxCodeOverride::error('invoice', true, [1 => $new]));
    }

    // ------------------------------------------------------------------ panel

    public function test_a_panel_invoice_line_given_another_code_and_the_refusals(): void
    {
        Filament::setCurrentPanel(Filament::getPanel('admin'));

        $line = fn (array $extra = []) => $extra + [
            'pid' => ItemPicker::encode(ItemPicker::NONBARCODE, $this->item), 'item_id' => $this->item, 'item_details_id' => $this->item, 'barcodeable' => 2, 'taxable' => 1, 'karat' => '',
            'description' => 'LTC panel', 'purity' => '0.916', 'quantity' => 1, 'gweight' => '10.000', 'pweight' => '9.160',
            'unitmaking' => '100.00', 'totalmaking' => '1000.00', 'subtotal' => '1000.00', 'vat' => '50.00', 'total' => '1050.00',
        ];
        $page = fn (array $items) => Livewire::test(CreateInvoice::class)
            ->set('data.branch', $this->home)
            ->set('data.party', $this->party)
            ->set('data.date', '2032-03-15')
            ->set('data.salesman', $this->salesman)
            ->set('data.invoicetype', 1)
            ->set('data.invoicetax', 1)
            ->set('data.metalozrate', 0)
            ->set('data.items', $items)
            ->set('data.payments', []);

        // no reason: refused on the lines
        $count = DB::table('tbl_invoice')->count();
        $refused = $page(['a' => $line(), 'b' => $line(['tax_code' => 'EX'])])->call('create');
        $this->assertArrayHasKey('data.items', $refused->errors()->toArray(), 'refused for the missing reason, not something else: '.json_encode($refused->errors()->toArray()));
        $this->assertSame($count, DB::table('tbl_invoice')->count());

        $page(['a' => $line(), 'b' => $line(['tax_code' => 'EX', 'tax_code_reason' => 'Exempt financial service'])])->call('create')->assertHasNoErrors();
        $invoice = $this->newestInvoice();
        [$first, $second] = $this->lines('tbl_invoice_details', 'invoice_id', (int) $invoice->id);
        $this->assertSame(['SR', 50.0], [$first->vat_code, (float) $first->vat]);
        $this->assertSame(['EX', 1, 'Exempt financial service', 0.0], [$second->vat_code, (int) $second->vat_code_override, $second->vat_code_reason, (float) $second->vat]);
        $this->assertSame([50.0, 2050.0], [(float) $invoice->vat, (float) $invoice->total]);

        $return = app(VatReturnService::class)->compute(self::FROM, self::TO);
        $this->assertSame([[1000.0, 0.0]], array_map(fn ($l) => [$l['amount'], $l['vat']], $this->boxLines($return, '5', 'invoice', (int) $invoice->id)));

        // the edit page shows it again, and the row button changes it (VAT worked out in the form)
        $edit = Livewire::test(EditInvoice::class, ['record' => $invoice->id]);
        $items = $edit->get('data.items');
        $keys = array_keys($items);
        $this->assertSame(['EX', 'Exempt financial service'], [$items[$keys[1]]['tax_code'], $items[$keys[1]]['tax_code_reason']]);

        $edit->callAction(TestAction::make('taxCode')->schemaComponent('items')->arguments(['item' => $keys[0]]), data: ['tax_code' => 'ZR', 'tax_code_reason' => 'Export with proof'])
            ->assertHasNoActionErrors();
        $this->assertSame(['ZR', '0.00'], [$edit->get('data.items')[$keys[0]]['tax_code'], $edit->get('data.items')[$keys[0]]['vat']]);
    }

    public function test_a_panel_bill_line_given_another_code(): void
    {
        Filament::setCurrentPanel(Filament::getPanel('admin'));

        $line = ['item_id' => $this->item, 'description' => 'LTC bill', 'purity' => 0.916, 'quantity' => 1, 'gweight' => 10, 'taxable' => 1,
            'karat' => '', 'subtotal' => 1000, 'totalmaking' => 1000, 'barcodeable' => 2, 'indetailsid' => null, 'tid' => 0, 'pieces' => [],
            'tax_code' => 'ZR', 'tax_code_reason' => 'Investment gold 99.9'];
        Livewire::test(CreateBill::class, ['branch' => $this->home])
            ->set('data.party', $this->supplier)
            ->set('data.date', '2032-03-15')
            ->set('data.billtype', 2)
            ->set('data.billtax', 1)
            ->set('data.billrefnumber', 'LTC-P-'.uniqid())
            ->set('data.metalozrate', 0)
            ->set('data.details', ['l1' => $line])
            ->set('data.payments', ['p1' => ['method' => 1, 'bank_account' => $this->cash, 'amount' => 1000]])
            ->call('create')->assertHasNoErrors();

        $bill = (int) DB::table('tbl_bill')->where('party', $this->supplier)->max('id');
        $row = DB::table('tbl_bill_details')->where('bill_id', $bill)->first();
        $this->assertSame(['ZR', 1, 0.0], [$row->vat_code, (int) $row->vat_code_override, (float) $row->vat]);
        $this->assertSame(0.0, (float) DB::table('tbl_bill')->where('id', $bill)->value('vat'));
        // a zero-rated purchase is in no box
        $return = app(VatReturnService::class)->compute(self::FROM, self::TO);
        foreach (['3', '9', '10'] as $box) {
            $this->assertSame([], $this->boxLines($return, $box, 'bill', $bill));
        }
    }

    /** A role with these permissions (no tax code override) and a user wearing it. */
    private function userWith(array $permissions): User
    {
        $role = Role::create(['name' => 'LTC clerk', 'allowedurls' => 'viewinvoices,createinvoice,editinvoice']);
        foreach ($permissions as $permission) {
            DB::table('tbl_role_permission')->insert(['role_id' => $role->id, 'permission' => $permission]);
        }

        return User::create([
            'username' => 'ltc.clerk', 'useremail' => 'ltc.clerk@example.com', 'password' => Hash::make('secret'),
            'role' => $role->id, 'branch' => 0, 'deleted' => 0, 'last_activity' => now(),
            'ipv4' => '', 'info' => '', 'notes' => '', 'color' => '', 'dppicid' => 0,
        ]);
    }
}

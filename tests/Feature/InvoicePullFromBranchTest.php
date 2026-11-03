<?php

namespace Tests\Feature;

use App\Exceptions\BranchStockPullException;
use App\Filament\Resources\Invoices\Pages\CreateInvoice;
use App\Filament\Resources\Invoices\Pages\EditInvoice;
use App\Filament\Support\ItemPicker;
use App\Models\Role;
use App\Models\User;
use App\Services\BranchStockPull;
use App\Support\ClosingDate;
use Filament\Facades\Filament;
use Illuminate\Foundation\Http\Middleware\VerifyCsrfToken;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Hash;
use Livewire\Livewire;
use Tests\Concerns\InsertsLegacyRows;
use Tests\TestCase;

/**
 * Create Invoice: a barcode in stock in another branch is offered and marked on its line; saving the
 * invoice asks, then records one multiple transfer of those barcodes to the invoice branch with the
 * invoice, which sells their new copies (App\Services\BranchStockPull).
 *
 * Runs against the development MySQL database inside a transaction that is always rolled back:
 *
 *   APP_ENV=testing vendor/bin/phpunit --no-configuration tests/Feature/InvoicePullFromBranchTest.php
 */
class InvoicePullFromBranchTest extends TestCase
{
    use InsertsLegacyRows;

    private int $home;

    private int $other;

    private int $item;

    /** An existing customer of the home branch: InvoiceForm::partyOptions() caches a branch's list for the run. */
    private int $party;

    private int $salesman;

    protected function setUp(): void
    {
        parent::setUp();

        DB::beginTransaction();

        Filament::setCurrentPanel(Filament::getPanel('admin'));
        $this->withoutMiddleware(VerifyCsrfToken::class);
        $this->actingAs(User::where('role', Role::ADMIN)->firstOrFail());

        // an existing branch: invoices need its invoice-number counter (moved past every invoice id)
        $this->home = (int) DB::table('tbl_branch')->orderBy('id')->value('id');
        DB::table('tbl_invoice_number')->update(['branch_'.$this->home => (int) DB::table('tbl_invoice')->max('id') + 1]);
        $this->other = $this->row('tbl_branch', ['name' => 'IPB Other Branch']);
        $this->item = $this->row('tbl_item', ['karat' => '22K', 'item_code' => 'IPB-RING', 'description' => 'IPB ring', 'standard_purity' => 916, 'actual_purity' => 916, 'barcodeable' => 1, 'taxable' => 1]);
        $this->party = (int) DB::table('tbl_party')->where('branch', $this->home)->where('currency', 1)->orderBy('id')->value('id');
        $this->salesman = $this->row('tbl_salesman', ['name' => 'IPB Salesman', 'branch' => $this->home, 'active' => 1]);
    }

    protected function tearDown(): void
    {
        DB::rollBack();

        parent::tearDown();
    }

    private function barcode(string $code, int $branch, array $overrides = []): int
    {
        return $this->row('tbl_item_barcode', $overrides + [
            'item_id' => $this->item, 'barcode' => $code, 'in_type' => 4, 'in_ref_id' => 1, 'gweight' => 10, 'pweight' => 9.16, 'purity' => 916,
            'branch' => $branch, 'available' => 0, 'layaway' => 0, 'soldtoshopify' => 0, 'description' => 'IPB ring', 'remarks' => '',
            'location' => 0, 'gweighttag' => 0, 'unitmaking' => 3,
        ]);
    }

    private function user(bool $mayTransfer, int $branch = 0): User
    {
        $role = Role::create(['name' => 'IPB test role', 'allowedurls' => 'createinvoice.php']);
        $permissions = ['invoice.create', ...($mayTransfer ? ['transfer_metal.create'] : [])];
        foreach ($permissions as $permission) {
            DB::table('tbl_role_permission')->insert(['role_id' => $role->id, 'permission' => $permission]);
        }

        return User::create([
            'username' => 'ipb.test', 'useremail' => 'ipb.test@example.com', 'password' => Hash::make('secret'), 'role' => $role->id, 'branch' => $branch,
            'deleted' => 0, 'last_activity' => now(), 'ipv4' => '', 'info' => '', 'notes' => '', 'color' => '', 'dppicid' => 0,
        ]);
    }

    /** The Classic createinvoice post of barcoded lines (no payment, no hedge). */
    private function classicInvoice(array $barcodeIds, array $extra = []): array
    {
        $lines = count($barcodeIds);

        return $extra + [
            'savecreateinvoice' => '', 'createinvoicebranch' => $this->home, 'date' => date('d/m/Y'), 'party' => $this->party, 'currency' => 1,
            'invoicetype' => 1, 'invoicehedgetype' => 2, 'invoicetax' => 2, 'invoiceterm' => 1, 'invoicesalesman' => $this->salesman,
            'item_id' => array_fill(0, $lines, $this->item), 'productdetailsid' => $barcodeIds, 'productbarcodeable' => array_fill(0, $lines, 1),
            'productdesc' => array_fill(0, $lines, 'IPB ring'), 'productpurity' => array_fill(0, $lines, 916), 'productqty' => array_fill(0, $lines, 1),
            'productgweight' => array_fill(0, $lines, 10), 'productpweight' => array_fill(0, $lines, 9.16), 'productunitmaking' => array_fill(0, $lines, 0),
            'producttotalmaking' => array_fill(0, $lines, 0), 'productsubtotal' => array_fill(0, $lines, 100), 'productvat' => array_fill(0, $lines, 0),
            'producttotal' => array_fill(0, $lines, 100), 'totalamountshow' => 100 * $lines, 'subtotalamountshow' => 100 * $lines,
        ];
    }

    private function invoiceNumber(): int
    {
        return (int) DB::table('tbl_invoice_number')->where('id', 1)->value('branch_'.$this->home);
    }

    // ------------------------------------------------------------------ finding it

    public function test_the_barcode_is_found_in_stock_in_other_branches_only(): void
    {
        $there = $this->barcode('IPB-7701', $this->other);
        $this->barcode('IPB-7702', $this->other, ['available' => 1]);
        $this->barcode('IPB-7703', $this->other, ['layaway' => 1]);
        $this->barcode('IPB-7704', $this->other, ['soldtoshopify' => 1]);
        $this->barcode('IPB-7705', $this->home);

        $this->assertSame([$there], BranchStockPull::elsewhere('IPB-7701', $this->home)->pluck('id')->all());
        $this->assertSame('IPB Other Branch', BranchStockPull::elsewhere(' IPB-7701 ', $this->home)->first()->branchname);
        foreach (['IPB-7702', 'IPB-7703', 'IPB-7704', 'IPB-7705', 'IPB-77', ''] as $code) {
            $this->assertCount(0, BranchStockPull::elsewhere($code, $this->home), $code);
        }
        // an all-branches invoice lists every branch's stock already
        $this->assertCount(0, BranchStockPull::elsewhere('IPB-7701', 0));

        $label = 'IPB-7701 — in IPB Other Branch · transfer on save';
        $this->assertSame(['T'.$there => $label], ItemPicker::searchOtherBranches('IPB-7701', $this->home));
        $this->assertSame([], ItemPicker::searchOtherBranches('IPB-7701', $this->home, ['T'.$there]));
        $this->assertSame($label, ItemPicker::label('T'.$there));
        $this->assertNull(ItemPicker::decode('T'.$there));
        $this->assertTrue(ItemPicker::isDuplicate([['pid' => 'T'.$there], ['pid' => 'T'.$there]], 'T'.$there));

        $this->getJson('/ajax/ajaxfindbarcodeelsewhere?barcode=IPB-7701&branch='.$this->home)
            ->assertOk()
            ->assertExactJson([['value' => (string) $there, 'text' => $label, 'barcode' => 'IPB-7701', 'branchname' => 'IPB Other Branch']]);
        $this->get('/createinvoice?branch='.$this->home)->assertOk()->assertSee('ajaxfindbarcodeelsewhere', false);
    }

    public function test_nothing_is_offered_or_moved_without_the_transfer_permission(): void
    {
        $there = $this->barcode('IPB-7701', $this->other);

        $this->actingAs($this->user(false));

        $this->assertCount(0, BranchStockPull::elsewhere('IPB-7701', $this->home));
        $this->getJson('/ajax/ajaxfindbarcodeelsewhere?barcode=IPB-7701&branch='.$this->home)->assertOk()->assertExactJson([]);

        $this->expectException(BranchStockPullException::class);
        BranchStockPull::pullMany([$there], $this->home, date('Y-m-d'));
    }

    // ------------------------------------------------------------------ moving them

    public function test_the_lines_are_moved_in_one_multiple_transfer_dated_like_the_invoice(): void
    {
        $one = $this->barcode('IPB-7701', $this->other);
        $two = $this->barcode('IPB-7702', $this->other);

        $map = BranchStockPull::pullMany([$one, $two], $this->home, '2026-11-02');

        $this->assertSame([$one, $two], array_keys($map));
        foreach ($map as $old => $new) {
            $transfer = DB::table('tbl_transfer_metal')->where('item_details_id', $old)->first();
            $this->assertSame([1, $this->other, $this->home, '2026-11-02'], [(int) $transfer->type, (int) $transfer->from_branch, (int) $transfer->to_branch, (string) $transfer->date]);
            $this->assertSame([1, 5], [(int) DB::table('tbl_item_barcode')->where('id', $old)->value('available'), (int) DB::table('tbl_item_barcode')->where('id', $old)->value('out_type')]);
            $copy = DB::table('tbl_item_barcode')->where('id', $new)->first();
            $this->assertSame([$this->home, 0, (int) $transfer->id], [(int) $copy->branch, (int) $copy->available, (int) $copy->in_ref_id]);
            $this->assertSame(1, DB::table('tbl_transfer_metal_audit')->where('transfer_metal_id', $transfer->id)->count());
        }
    }

    public function test_all_or_nothing_when_one_is_no_longer_in_stock(): void
    {
        $one = $this->barcode('IPB-7701', $this->other);
        $two = $this->barcode('IPB-7702', $this->other, ['available' => 1]);

        try {
            BranchStockPull::pullMany([$one, $two], $this->home, '2026-11-02');
            $this->fail('moved with a sold barcode');
        } catch (BranchStockPullException $e) {
            $this->assertStringContainsString('Not in stock any more: IPB-7702', $e->getMessage());
        }
        $this->assertSame(0, DB::table('tbl_transfer_metal')->whereIn('item_details_id', [$one, $two])->count());
        $this->assertSame(0, (int) DB::table('tbl_item_barcode')->where('id', $one)->value('available'));
    }

    public function test_a_closed_period_is_not_moved(): void
    {
        $there = $this->barcode('IPB-7701', $this->other);
        DB::table('tbl_branch')->where('id', $this->other)->update(['closing_date' => '12-31']);
        ClosingDate::instance()->refresh();

        $this->expectException(BranchStockPullException::class);
        $this->expectExceptionMessage('closed up to 31/12/2025');

        BranchStockPull::pullMany([$there], $this->home, '2025-06-01');
    }

    public function test_a_branch_user_pulls_into_their_own_branch_only(): void
    {
        $there = $this->barcode('IPB-7701', $this->home);

        $this->actingAs($this->user(true, $this->home));

        $this->expectException(BranchStockPullException::class);
        BranchStockPull::pullMany([$there], $this->other, '2026-11-02');
    }

    // ------------------------------------------------------------------ the Classic save

    public function test_the_classic_save_refuses_lines_of_other_branches_until_agreed(): void
    {
        $there = $this->barcode('IPB-7701', $this->other);
        $number = $this->invoiceNumber();

        $this->from('/createinvoice?branch='.$this->home)
            ->post('/createinvoice?branch='.$this->home, $this->classicInvoice([$there]))
            ->assertRedirect('/createinvoice?branch='.$this->home)
            ->assertSessionHas('swal.title', 'Not saved');

        $this->assertSame(0, DB::table('tbl_invoice')->where('id', $number)->count());
        $this->assertSame(0, DB::table('tbl_transfer_metal')->where('item_details_id', $there)->count());
    }

    public function test_the_classic_save_transfers_and_sells_the_new_copies(): void
    {
        $there = $this->barcode('IPB-7701', $this->other);
        $here = $this->barcode('IPB-7709', $this->home);
        $number = $this->invoiceNumber();

        $this->post('/createinvoice?branch='.$this->home, $this->classicInvoice([$there, $here], ['transferbarcodes' => 1]))
            ->assertRedirect('/invoice?id='.$number);

        $copy = (int) DB::table('tbl_item_barcode')->where('barcode', 'IPB-7701')->where('branch', $this->home)->value('id');
        $this->assertGreaterThan(0, $copy);
        $this->assertSame([$copy, $here], DB::table('tbl_invoice_details')->where('invoice_id', $number)->orderBy('id')->pluck('item_details_id')->map(fn ($id) => (int) $id)->all());
        foreach ([$copy, $here] as $sold) {
            $this->assertSame([1, 2, $number], [(int) DB::table('tbl_item_barcode')->where('id', $sold)->value('available'), (int) DB::table('tbl_item_barcode')->where('id', $sold)->value('out_type'), (int) DB::table('tbl_item_barcode')->where('id', $sold)->value('out_ref_id')]);
        }
        $this->assertSame(1, DB::table('tbl_transfer_metal')->where('item_details_id', $there)->count());
    }

    public function test_a_failed_transfer_saves_no_invoice(): void
    {
        $there = $this->barcode('IPB-7701', $this->other);
        $number = $this->invoiceNumber();
        // sold elsewhere after it was picked
        DB::table('tbl_item_barcode')->where('id', $there)->update(['available' => 1]);

        $this->from('/createinvoice?branch='.$this->home)
            ->post('/createinvoice?branch='.$this->home, $this->classicInvoice([$there], ['transferbarcodes' => 1]))
            ->assertRedirect('/createinvoice?branch='.$this->home)
            ->assertSessionHas('swal.title', 'Not saved');

        $this->assertSame(0, DB::table('tbl_invoice')->where('id', $number)->count());
        $this->assertSame($number, $this->invoiceNumber());
    }

    // ------------------------------------------------------------------ the edit (Classic)

    /** An invoice of the home branch selling $here, saved like the Classic page does. */
    private function savedInvoice(int $here): int
    {
        $number = $this->invoiceNumber();
        $this->post('/createinvoice?branch='.$this->home, $this->classicInvoice([$here]))->assertRedirect('/invoice?id='.$number);

        return $number;
    }

    private function classicEdit(int $invoice, array $barcodeIds, array $extra = []): array
    {
        $data = $this->classicInvoice($barcodeIds, $extra);
        unset($data['savecreateinvoice'], $data['createinvoicebranch']);

        return $data + ['saveeditinvoice' => '', 'editinvoicebranch' => $this->home, 'exchangerateeditinvoice' => 1];
    }

    public function test_the_classic_edit_refuses_an_added_line_of_another_branch_until_agreed(): void
    {
        $here = $this->barcode('IPB-7709', $this->home);
        $there = $this->barcode('IPB-7701', $this->other);
        $invoice = $this->savedInvoice($here);

        $this->from('/editinvoice?id='.$invoice)
            ->post('/editinvoice?id='.$invoice, $this->classicEdit($invoice, [$here, $there]))
            ->assertRedirect('/editinvoice?id='.$invoice)
            ->assertSessionHas('swal.title', 'Not saved');

        $this->assertSame([$here], DB::table('tbl_invoice_details')->where('invoice_id', $invoice)->pluck('item_details_id')->map(fn ($id) => (int) $id)->all());
        $this->assertSame(0, DB::table('tbl_transfer_metal')->where('item_details_id', $there)->count());
    }

    public function test_the_classic_edit_transfers_an_added_line_and_sells_its_copy(): void
    {
        $here = $this->barcode('IPB-7709', $this->home);
        $there = $this->barcode('IPB-7701', $this->other);
        $invoice = $this->savedInvoice($here);

        $this->post('/editinvoice?id='.$invoice, $this->classicEdit($invoice, [$here, $there], ['transferbarcodes' => 1]))
            ->assertRedirect('/invoice?id='.$invoice);

        $copy = (int) DB::table('tbl_item_barcode')->where('barcode', 'IPB-7701')->where('branch', $this->home)->value('id');
        $this->assertGreaterThan(0, $copy);
        $this->assertSame([$here, $copy], DB::table('tbl_invoice_details')->where('invoice_id', $invoice)->orderBy('id')->pluck('item_details_id')->map(fn ($id) => (int) $id)->all());
        foreach ([$here, $copy] as $sold) {
            $this->assertSame([1, $invoice], [(int) DB::table('tbl_item_barcode')->where('id', $sold)->value('available'), (int) DB::table('tbl_item_barcode')->where('id', $sold)->value('out_ref_id')]);
        }
        $this->assertSame(1, DB::table('tbl_transfer_metal')->where('item_details_id', $there)->count());
    }

    // ------------------------------------------------------------------ the edit (Filament)

    public function test_the_filament_edit_asks_then_transfers_an_added_line(): void
    {
        $here = $this->barcode('IPB-7709', $this->home);
        $there = $this->barcode('IPB-7701', $this->other);
        $invoice = $this->savedInvoice($here);

        $page = Livewire::test(EditInvoice::class, ['record' => $invoice]);
        $page->set('data.items.added', ['pid' => null])
            ->set('data.items.added.pid', 'T'.$there)
            ->assertNotified('IPB-7701 — in IPB Other Branch · transfer on save')
            ->set('data.items.added.subtotal', 100)
            ->call('save')
            ->assertHasNoErrors()
            ->assertActionMounted('transferOnSave');
        $this->assertSame(1, DB::table('tbl_invoice_details')->where('invoice_id', $invoice)->count());

        $page->callMountedAction()->assertHasNoErrors();

        $copy = (int) DB::table('tbl_item_barcode')->where('barcode', 'IPB-7701')->where('branch', $this->home)->value('id');
        $this->assertSame([$here, $copy], DB::table('tbl_invoice_details')->where('invoice_id', $invoice)->orderBy('id')->pluck('item_details_id')->map(fn ($id) => (int) $id)->all());
        $this->assertSame([1, $invoice], [(int) DB::table('tbl_item_barcode')->where('id', $copy)->value('available'), (int) DB::table('tbl_item_barcode')->where('id', $copy)->value('out_ref_id')]);
        // the line kept from before is still sold, not doubled
        $this->assertSame(1, (int) DB::table('tbl_item_barcode')->where('id', $here)->value('available'));
    }

    // ------------------------------------------------------------------ the Filament save

    public function test_the_filament_line_is_marked_and_the_save_asks_then_transfers(): void
    {
        $there = $this->barcode('IPB-7701', $this->other);
        $till = $this->row('tbl_account', ['name' => 'IPB Till', 'type' => 1, 'parentcategory' => 1, 'currency' => 1, 'branch' => $this->home]);
        $number = $this->invoiceNumber();

        $page = Livewire::withQueryParams(['branch' => $this->home])->test(CreateInvoice::class);
        $key = array_key_first($page->get('data.items'));

        // picked: filled like any barcode and marked, nothing written yet
        $page->set("data.items.{$key}.pid", 'T'.$there)
            ->assertNotified('IPB-7701 — in IPB Other Branch · transfer on save');
        $line = $page->get("data.items.{$key}");
        $this->assertSame(['T'.$there, $there, 'IPB ring', 1], [$line['pid'], (int) $line['item_details_id'], $line['description'], (int) $line['quantity']]);
        $this->assertSame(0, DB::table('tbl_transfer_metal')->where('item_details_id', $there)->count());

        $page->set('data.party', $this->party)
            ->set('data.salesman', $this->salesman)
            ->set("data.items.{$key}.subtotal", 3500);
        $total = array_sum(array_map(fn ($l) => (float) str_replace(',', '', (string) $l['total']), $page->get('data.items')));
        $page->set('data.payments', ['p1' => ['method' => 1, 'bank_account' => $till, 'amount' => $total]])
            ->call('create')
            ->assertHasNoErrors()
            ->assertActionMounted('transferOnSave');
        $this->assertSame(0, DB::table('tbl_invoice')->where('id', $number)->count());

        $page->callMountedAction()->assertHasNoErrors();

        $copy = (int) DB::table('tbl_item_barcode')->where('barcode', 'IPB-7701')->where('branch', $this->home)->value('id');
        $this->assertSame($copy, (int) DB::table('tbl_invoice_details')->where('invoice_id', $number)->value('item_details_id'));
        $this->assertSame([1, 2], [(int) DB::table('tbl_item_barcode')->where('id', $copy)->value('available'), (int) DB::table('tbl_item_barcode')->where('id', $copy)->value('out_type')]);
        $this->assertSame('IPB Other Branch', fetchbranchname(DB::table('tbl_transfer_metal')->where('item_details_id', $there)->value('from_branch')));
    }
}

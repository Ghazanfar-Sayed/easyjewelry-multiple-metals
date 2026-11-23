<?php

namespace Tests\Feature;

use App\Filament\Pages\Reports\EInvoicing;
use App\Filament\Resources\Invoices\Pages\ViewInvoice;
use App\Filament\Resources\Roles\Pages\EditRole;
use App\Models\Role;
use App\Models\User;
use App\Services\EInvoice\PostingService;
use App\Services\SiteConfig;
use App\Support\ClosingDate;
use App\Support\EInvoiceUi;
use App\Support\LegacyAccess;
use App\Support\Permissions;
use App\Support\PostedDocument;
use Filament\Facades\Filament;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Hash;
use Livewire\Livewire;
use Tests\Concerns\InsertsLegacyRows;
use Tests\TestCase;

/**
 * E-invoicing register B2: the register page (Classic /einvoicing, panel VAT Filing › E-Invoicing), its
 * tiles and filters, the Post confirmation (tick + POST + a reason when late, checked again on the server)
 * single and bulk in both UIs, the badge and Post button of the document view pages, and the permission in
 * the role editors.
 *
 *   APP_ENV=testing vendor/bin/phpunit --no-configuration tests/Feature/EInvoiceRegisterTest.php
 */
class EInvoiceRegisterTest extends TestCase
{
    use InsertsLegacyRows;

    private User $admin;

    private int $customer;

    private int $supplier;

    private int $item;

    private string $today;

    protected function setUp(): void
    {
        parent::setUp();

        DB::beginTransaction();
        $this->today = date('Y-m-d');
        DB::table('tbl_config')->where('id', 1)->update(['closing_date' => null, 'einvoice_start_date' => date('Y-m-d', strtotime('-60 days'))]);
        DB::table('tbl_branch')->update(['closing_date' => null]);
        DB::table('tbl_vat_return')->delete();
        $this->refreshCaches();

        $this->admin = User::where('role', 1)->firstOrFail();
        $this->actingAs($this->admin);

        $this->customer = $this->row('tbl_party', ['party_name' => 'EReg Customer', 'type' => 1, 'contact_number' => '0501', 'currency' => 1, 'branch' => 1, 'trn' => '100200300400500']);
        $this->supplier = $this->row('tbl_party', ['party_name' => 'EReg Supplier', 'type' => 2, 'contact_number' => '0601', 'currency' => 1, 'branch' => 1]);
        $this->item = $this->row('tbl_item', ['item_code' => 'EREG-GRAMS', 'description' => 'Loose gold', 'barcodeable' => 2, 'taxable' => 1, 'standard_purity' => 1, 'actual_purity' => 1]);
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

    private function panel(): void
    {
        Filament::setCurrentPanel(Filament::getPanel('admin'));
    }

    // ---------------------------------------------------------------- fixtures

    private function invoice(?string $date = null, ?string $code = 'SR'): int
    {
        $id = $this->row('tbl_invoice', ['invoicetype' => 2, 'invoicetax' => 1, 'date' => $date ?? $this->today, 'party' => $this->customer,
            'currency' => 1, 'exchangerate' => 1, 'totalquantity' => 1, 'totalgweight' => 10, 'totalpweight' => 10, 'subtotal' => 1000, 'vat' => 50, 'total' => 1050,
            'subtotalmaking' => 100, 'totalmaking' => 100, 'roundoff' => 0, 'branch' => 1, 'invoicerefnumber' => 'EREG', 'memo' => '']);
        $this->row('tbl_invoice_details', ['invoice_id' => $id, 'item_id' => $this->item, 'item_details_id' => 0, 'description' => 'Loose gold 10 g', 'quantity' => 1,
            'gweight' => 10, 'pweight' => 10, 'subtotal' => 1000, 'vat' => 50, 'total' => 1050, 'totalmaking' => 100, 'branch' => 1, 'vat_code' => $code, 'vat_rate' => $code === null ? null : 5]);

        return $id;
    }

    private function bill(?string $date = null): int
    {
        $id = $this->row('tbl_bill', ['billtype' => 1, 'billtax' => 1, 'date' => $date ?? $this->today, 'party' => $this->supplier, 'currency' => 1, 'exchangerate' => 1,
            'totalgweight' => 10, 'subtotal' => 400, 'vat' => 20, 'total' => 420, 'subtotalmaking' => 400, 'totalmaking' => 420, 'roundoff' => 0, 'branch' => 1, 'billrefnumber' => 'SUP-9']);
        $this->row('tbl_bill_details', ['bill_id' => $id, 'item_id' => $this->item, 'description' => 'Grams bought', 'quantity' => 1, 'gweight' => 10, 'pweight' => 10,
            'subtotal' => 400, 'vat' => 20, 'total' => 420, 'totalmaking' => 400, 'branch' => 1, 'vat_code' => 'SR', 'vat_rate' => 5]);

        return $id;
    }

    private function expense(?string $date = null): int
    {
        $id = $this->row('tbl_expense_main', ['taxtype' => 1, 'date' => $date ?? $this->today, 'party' => $this->supplier, 'currency' => 1, 'exchangerate' => 1,
            'memo' => 'Rent', 'subtotal' => 100, 'vat' => 5, 'total' => 105, 'branch' => 1, 'expense_account' => 1, 'closeschemedetailsidpaid' => 0]);
        $this->row('tbl_expense', ['expense_id' => $id, 'taxtype' => 1, 'date' => $date ?? $this->today, 'party' => $this->supplier, 'currency' => 1, 'exchangerate' => 1,
            'bank_account' => 1, 'memo' => 'Rent', 'subtotal' => 100, 'vat' => 5, 'total' => 105, 'vat_code' => 'SR', 'vat_rate' => 5, 'closeschemedetailsidpaid' => 0]);

        return $id;
    }

    private function postDoc(string $type, int $id, ?string $reason = null): void
    {
        app(PostingService::class)->post($type, $id, (int) $this->admin->userid, $reason);
    }

    private function number(string $type, int $id): string
    {
        return PostedDocument::number($type, PostedDocument::row($type, $id));
    }

    /** A user of a role with the VAT report and invoice view pages and, with $mayPost, einvoice_post. */
    private function clerk(bool $mayPost): User
    {
        $role = Role::create(['name' => 'EReg clerk '.(int) $mayPost, 'allowedurls' => 'vatreport.php,viewinvoices.php,viewinvoice.php']);
        DB::table('tbl_role_permission')->insert(['role_id' => $role->id, 'permission' => 'invoice.view']);
        if ($mayPost) {
            DB::table('tbl_role_permission')->insert(['role_id' => $role->id, 'permission' => Permissions::EINVOICE_POST]);
        }
        LegacyAccess::flush();

        return User::create([
            'username' => 'ereg.clerk'.(int) $mayPost, 'useremail' => 'ereg.clerk'.(int) $mayPost.'@example.com', 'password' => Hash::make('secret'),
            'role' => $role->id, 'branch' => 0, 'deleted' => 0, 'last_activity' => now(),
            'ipv4' => '', 'info' => '', 'notes' => '', 'color' => '', 'dppicid' => 0,
        ]);
    }

    private function confirmed(array $docs, array $extra = []): array
    {
        return ['docs' => $docs, 'understood' => '1', 'confirm_word' => 'POST'] + $extra;
    }

    // ---------------------------------------------------------------- the register page

    public function test_the_register_renders_in_both_uis_with_tiles_and_post_buttons_for_a_poster(): void
    {
        $draft = $this->invoice();
        $overdue = $this->invoice(date('Y-m-d', strtotime('-20 days')));
        $posted = $this->bill();
        $this->postDoc('bill', $posted);

        $this->get('/einvoicing')->assertOk()
            ->assertSee('E-Invoicing')
            ->assertSee($this->number('invoice', $draft))
            ->assertSee($this->number('invoice', $overdue))
            ->assertSee('7 days overdue')
            ->assertSee('OVERDUE')
            ->assertSee('Post selected')
            ->assertSee('ejei-post', false)
            ->assertSee('ejEinvoicePostModal', false)
            ->assertSee(EInvoiceUi::WARNING)
            ->assertSee('TRN 100200300400500')
            ->assertDontSee($this->number('bill', $posted)); // "Needs posting" by default

        $this->get('/einvoicing?status=all')->assertOk()->assertSee($this->number('bill', $posted))->assertSee('Ready to send');

        $tiles = EInvoiceUi::tiles(EInvoiceUi::filters([]));
        $this->assertGreaterThanOrEqual(1, $tiles['overdue']);
        $this->assertGreaterThanOrEqual(1, $tiles['posted_this_month']);

        $this->panel();
        $this->get('/admin/reports/e-invoicing')->assertOk()->assertSee('E-Invoicing')->assertSee('Posted this month');
        Livewire::test(EInvoicing::class)
            ->assertSee($this->number('invoice', $draft))
            ->assertTableActionVisible('post', 'invoice-'.$draft)
            ->assertTableActionVisible('edit', 'invoice-'.$draft)
            ->assertTableBulkActionVisible('postSelected')
            ->call('showStatus', 'posted_month')
            ->assertSee($this->number('bill', $posted))
            ->assertTableActionHidden('post', 'bill-'.$posted)
            ->assertTableActionHidden('edit', 'bill-'.$posted);
    }

    public function test_a_user_without_the_post_permission_sees_the_register_but_no_post_buttons(): void
    {
        $draft = $this->invoice();
        $this->actingAs($clerk = $this->clerk(false));

        $this->get('/einvoicing')->assertOk()->assertSee($this->number('invoice', $draft))
            ->assertDontSee('Post selected')->assertDontSee('ejei-post', false)->assertDontSee('ejEinvoicePostModal', false);
        $this->get('/viewinvoice?id='.$draft)->assertOk()->assertSee('ej-einvoice-badge', false)->assertDontSee('ej-einvoice-post', false);
        $this->post('/einvoicepost', $this->confirmed(['invoice:'.$draft]))->assertRedirect();
        $this->assertNull(DB::table('tbl_invoice')->where('id', $draft)->value('posted_at'));

        $this->panel();
        $this->get('/admin/reports/e-invoicing')->assertOk();
        Livewire::actingAs($clerk)->test(EInvoicing::class)
            ->assertTableActionHidden('post', 'invoice-'.$draft)
            ->assertTableBulkActionHidden('postSelected');
        Livewire::actingAs($clerk)->test(ViewInvoice::class, ['record' => $draft])->assertActionHidden('einvoicePost');

        // a poster posts from the document's view page
        $this->actingAs($poster = $this->clerk(true));
        $this->get('/viewinvoice?id='.$draft)->assertOk()->assertSee('ej-einvoice-post', false);
        $this->post('/einvoicepost', $this->confirmed(['invoice:'.$draft]))->assertRedirect();
        $this->assertNotNull(DB::table('tbl_invoice')->where('id', $draft)->value('posted_at'));
        $this->assertSame((int) $poster->userid, (int) DB::table('tbl_invoice')->where('id', $draft)->value('posted_by'));
    }

    public function test_the_off_notice_when_the_start_date_is_empty(): void
    {
        DB::table('tbl_config')->where('id', 1)->update(['einvoice_start_date' => null]);
        $this->refreshCaches();

        $this->get('/einvoicing')->assertOk()
            ->assertSee('E-invoicing is off — set the start date in', false)
            ->assertSee('General Settings › Tax')
            ->assertSee('/generalset#tax', false);

        $this->panel();
        $this->get('/admin/reports/e-invoicing')->assertOk()
            ->assertSee('E-invoicing is off')
            ->assertSee('general-settings?tab=tax', false);
    }

    public function test_the_filters_and_the_tax_code_stamp_of_the_range(): void
    {
        $invoice = $this->invoice();
        $old = $this->invoice(date('Y-m-d', strtotime('-5 days')));
        $bill = $this->bill();
        $expense = $this->expense();
        $unstamped = $this->invoice(null, null);

        $keys = fn (array $input) => EInvoiceUi::query(EInvoiceUi::filters($input))->pluck('reg_key')->all();

        $this->assertEqualsCanonicalizing(['bill-'.$bill], array_values(array_intersect($keys(['type' => 'bill']), ['bill-'.$bill, 'invoice-'.$invoice])));
        $this->assertContains('expense-'.$expense, $keys(['type' => 'expense']));
        $this->assertContains('invoice-'.$old, $keys(['status' => PostedDocument::DRAFT]));
        $this->assertNotContains('invoice-'.$old, $keys(['status' => PostedDocument::OVERDUE]));
        $this->assertContains('invoice-'.$invoice, $keys(['party' => $this->customer]));
        $this->assertNotContains('bill-'.$bill, $keys(['party' => $this->customer]));
        $this->assertSame(['invoice-'.$invoice], array_values(array_intersect($keys(['search' => $this->number('invoice', $invoice)]), ['invoice-'.$invoice, 'invoice-'.$old])));
        $this->assertNotContains('invoice-'.$old, $keys(['from' => $this->today]));

        $this->postDoc('invoice', $invoice);
        $this->assertNotContains('invoice-'.$invoice, $keys([]));
        $this->assertContains('invoice-'.$invoice, $keys(['status' => 'posted']));
        $this->assertContains('invoice-'.$invoice, $keys(['status' => 'posted_month']));
        $this->assertContains('invoice-'.$invoice, $keys(['status' => 'all']));

        // a line saved before the codes were stamped gets its code when the register is shown
        $this->assertNull(DB::table('tbl_invoice_details')->where('invoice_id', $unstamped)->value('vat_code'));
        $this->get('/einvoicing?type=invoice')->assertOk();
        $this->assertNotNull(DB::table('tbl_invoice_details')->where('invoice_id', $unstamped)->value('vat_code'));

        // Classic: the type / status filters in the page
        $this->get('/einvoicing?type=bill')->assertOk()->assertSee($this->number('bill', $bill))->assertDontSee($this->number('invoice', $old).'<', false);
        $this->get('/einvoicing?status=posted')->assertOk()->assertSee($this->number('invoice', $invoice));
    }

    // ---------------------------------------------------------------- Classic post

    public function test_the_classic_post_needs_the_tick_post_typed_and_a_reason_when_late(): void
    {
        $invoice = $this->invoice();
        $late = $this->invoice(date('Y-m-d', strtotime('-20 days')));
        $posted = fn (int $id) => DB::table('tbl_invoice')->where('id', $id)->value('posted_at') !== null;

        // no tick
        $this->post('/einvoicepost', ['docs' => ['invoice:'.$invoice], 'confirm_word' => 'POST'])->assertRedirect()->assertSessionHas('swal', fn ($s) => str_contains($s['text'], 'tick'));
        $this->assertFalse($posted($invoice));
        // POST in small letters / missing
        $this->post('/einvoicepost', ['docs' => ['invoice:'.$invoice], 'understood' => '1', 'confirm_word' => 'post'])->assertSessionHas('swal', fn ($s) => str_contains($s['text'], 'type POST'));
        $this->post('/einvoicepost', ['docs' => ['invoice:'.$invoice], 'understood' => '1'])->assertSessionHas('swal', fn ($s) => $s['title'] === 'Not posted');
        $this->assertFalse($posted($invoice));
        // both: posted
        $this->post('/einvoicepost', $this->confirmed(['invoice:'.$invoice]))->assertSessionHas('swal', fn ($s) => $s['title'] === 'Posted' && $s['icon'] === 'success');
        $this->assertTrue($posted($invoice));
        // again: refused (posted already)
        $this->post('/einvoicepost', $this->confirmed(['invoice:'.$invoice]))->assertSessionHas('swal', fn ($s) => $s['title'] === 'Not posted' && str_contains($s['text'], 'posted already'));

        // late without a reason: refused; with one: posted with it
        $this->post('/einvoicepost', $this->confirmed(['invoice:'.$late]))->assertSessionHas('swal', fn ($s) => str_contains($s['text'], 'reason'));
        $this->assertFalse($posted($late));
        $this->post('/einvoicepost', $this->confirmed(['invoice:'.$late], ['late_reason' => 'Customer TRN arrived late']))->assertSessionHas('swal', fn ($s) => $s['title'] === 'Posted');
        $this->assertTrue($posted($late));
        $this->assertSame('Customer TRN arrived late', DB::table('tbl_einvoice')->where(['doc_type' => 'invoice', 'doc_id' => $late])->value('late_reason'));
        $this->assertSame(7, (int) DB::table('tbl_einvoice')->where(['doc_type' => 'invoice', 'doc_id' => $late])->value('late_days'));

        // the register lists it as posted late, with the reason as the tooltip
        $this->get('/einvoicing?status=posted_late')->assertOk()->assertSee('Posted · late 7 d')->assertSee('Reason: Customer TRN arrived late');
    }

    public function test_the_classic_bulk_post_reports_what_was_posted_and_what_was_refused(): void
    {
        $a = $this->invoice();
        $b = $this->bill();
        $c = $this->expense();
        $done = $this->invoice();
        $this->postDoc('invoice', $done);

        $this->post('/einvoicepost', $this->confirmed(['invoice:'.$a, 'bill:'.$b, 'expense:'.$c, 'invoice:'.$done, 'nonsense:1']))
            ->assertRedirect()
            ->assertSessionHas('swal', fn ($s) => $s['title'] === '3 posted, 1 refused' && $s['icon'] === 'warning')
            ->assertSessionHas('einvoice_result', fn ($r) => count($r['posted']) === 3 && count($r['failed']) === 1 && str_contains(reset($r['failed']), 'posted already'));

        $this->assertNotNull(DB::table('tbl_bill')->where('id', $b)->value('posted_at'));
        $this->assertNotNull(DB::table('tbl_expense_main')->where('id', $c)->value('posted_at'));

        // the register shows the result after the redirect
        $this->withSession(['einvoice_result' => ['posted' => ['MSF-1'], 'failed' => ['x' => 'MSF-2 is posted already.']]])
            ->get('/einvoicing')->assertSee('1 posted, 1 refused.')->assertSee('MSF-2 is posted already.');
    }

    // ---------------------------------------------------------------- Filament post

    public function test_the_panel_post_action_posts_and_then_the_edit_action_is_gone(): void
    {
        $invoice = $this->invoice();
        $this->panel();

        Livewire::test(ViewInvoice::class, ['record' => $invoice])
            ->assertActionVisible('edit')
            ->assertActionVisible('einvoicePost')
            ->callAction('einvoicePost', data: ['understood' => true, 'confirm_word' => 'post'])
            ->assertHasActionErrors(['confirm_word']);
        $this->assertNull(DB::table('tbl_invoice')->where('id', $invoice)->value('posted_at'));

        Livewire::test(ViewInvoice::class, ['record' => $invoice])
            ->callAction('einvoicePost', data: ['understood' => false, 'confirm_word' => 'POST'])
            ->assertHasActionErrors(['understood']);
        $this->assertNull(DB::table('tbl_invoice')->where('id', $invoice)->value('posted_at'));

        Livewire::test(ViewInvoice::class, ['record' => $invoice])
            ->callAction('einvoicePost', data: ['understood' => true, 'confirm_word' => 'POST'])
            ->assertHasNoActionErrors()
            ->assertNotified('Posted');
        PostedDocument::forget();
        $this->assertNotNull(DB::table('tbl_invoice')->where('id', $invoice)->value('posted_at'));

        Livewire::test(ViewInvoice::class, ['record' => $invoice])
            ->assertActionHidden('edit')
            ->assertActionHidden('void')
            ->assertActionHidden('einvoicePost');
    }

    public function test_the_panel_register_posts_one_row_and_a_selection_with_one_late_reason(): void
    {
        $bill = $this->bill();
        $a = $this->invoice();
        $late = $this->invoice(date('Y-m-d', strtotime('-15 days')));
        $this->panel();

        Livewire::test(EInvoicing::class)
            ->callTableAction('post', 'bill-'.$bill, data: ['understood' => true, 'confirm_word' => 'POST'])
            ->assertHasNoTableActionErrors();
        $this->assertNotNull(DB::table('tbl_bill')->where('id', $bill)->value('posted_at'));

        // the late one needs the reason
        Livewire::test(EInvoicing::class)
            ->callTableBulkAction('postSelected', ['invoice-'.$a, 'invoice-'.$late], data: ['understood' => true, 'confirm_word' => 'POST'])
            ->assertHasTableBulkActionErrors(['late_reason']);
        $this->assertNull(DB::table('tbl_invoice')->where('id', $a)->value('posted_at'));

        Livewire::test(EInvoicing::class)
            ->callTableBulkAction('postSelected', ['invoice-'.$a, 'invoice-'.$late], data: ['understood' => true, 'confirm_word' => 'POST', 'late_reason' => 'Waited for the gold rate'])
            ->assertHasNoTableBulkActionErrors()
            ->assertNotified('2 posted, 0 refused');
        $this->assertNotNull(DB::table('tbl_invoice')->where('id', $a)->value('posted_at'));
        $this->assertSame('Waited for the gold rate', DB::table('tbl_einvoice')->where(['doc_type' => 'invoice', 'doc_id' => $late])->value('late_reason'));
        $this->assertNull(DB::table('tbl_einvoice')->where(['doc_type' => 'invoice', 'doc_id' => $a])->value('late_reason'));
    }

    // ---------------------------------------------------------------- view pages

    public function test_the_view_pages_show_the_badge_and_the_post_button(): void
    {
        $draft = $this->invoice();
        $overdue = $this->invoice(date('Y-m-d', strtotime('-16 days')));
        $soon = $this->invoice(date('Y-m-d', strtotime('-11 days')));
        $posted = $this->invoice();
        $this->postDoc('invoice', $posted);
        $expense = $this->expense();
        $outside = $this->invoice(null, 'EX');

        $this->get('/viewinvoice?id='.$draft)->assertOk()->assertSee('ej-einvoice-badge', false)->assertSee('Draft')->assertSee('ej-einvoice-post', false)
            ->assertSee(EInvoiceUi::WARNING);
        $this->get('/viewinvoice?id='.$overdue)->assertOk()->assertSee('OVERDUE 3 days');
        $this->get('/viewinvoice?id='.$soon)->assertOk()->assertSee('Due in 2 days');
        $this->get('/viewinvoice?id='.$posted)->assertOk()->assertSee('Posted '.date('d-m-Y').' by')->assertDontSee('ej-einvoice-post', false);
        $this->get('/viewexpense?id='.$expense)->assertOk()->assertSee('ej-einvoice-badge', false)->assertSee('ej-einvoice-post', false);
        $this->get('/viewinvoice?id='.$outside)->assertOk()->assertDontSee('ej-einvoice-badge', false);

        $this->panel();
        $this->get('/admin/invoices/'.$posted)->assertOk()->assertSee('Posted '.date('d-m-Y').' by');
        $this->get('/admin/invoices/'.$overdue)->assertOk()->assertSee('OVERDUE 3 days');
        $this->get('/admin/expenses/'.$expense)->assertOk()->assertSee('ej-einvoice-badge', false);
    }

    public function test_the_post_permission_is_in_both_role_editors(): void
    {
        $role = Role::create(['name' => 'EReg role', 'allowedurls' => 'vatreport.php']);

        $this->get('/editrole?id='.$role->id)->assertOk()->assertSee('value="'.Permissions::EINVOICE_POST.'"', false)->assertSee('Post tax documents');

        $this->panel();
        Livewire::test(EditRole::class, ['record' => $role->id])->assertSee('Post tax documents');
    }
}

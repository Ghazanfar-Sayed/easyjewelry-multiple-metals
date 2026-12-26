<?php

namespace Tests\Feature;

use App\Exceptions\ClosedPeriodException;
use App\Filament\Pages\Reports\VoidedDocuments;
use App\Filament\Resources\Invoices\Pages\ListInvoices;
use App\Models\Invoice;
use App\Models\User;
use App\Services\Deletion\LegacyDeleter;
use App\Services\SiteConfig;
use App\Services\VatReturnService;
use App\Support\ClosingDate;
use App\Support\VoidRegister;
use Filament\Facades\Filament;
use Filament\Support\Exceptions\Halt;
use Illuminate\Support\Facades\DB;
use Livewire\Livewire;
use Tests\Concerns\InsertsLegacyRows;
use Tests\TestCase;

/**
 * FTA plan F16: a filed VAT return locks its period (no closing-date password opens it), and deleting an
 * invoice / return / bill voids it with a reason in the register of voided documents (both UIs).
 * The first quarter of 2033 is filed; April 2033 is open.
 *
 *   APP_ENV=testing vendor/bin/phpunit --no-configuration tests/Feature/FtaPeriodLockTest.php
 */
class FtaPeriodLockTest extends TestCase
{
    use InsertsLegacyRows;

    private User $admin;

    private int $customer;

    private int $supplier;

    protected function setUp(): void
    {
        parent::setUp();

        DB::beginTransaction();

        $this->admin = User::where('role', 1)->firstOrFail();
        ClosingDate::instance()->saveSettings('', 'lock-secret');
        $this->row('tbl_vat_return', ['period_from' => '2033-01-01', 'period_to' => '2033-03-31', 'status' => 'filed', 'fta_reference' => 'FTA-REF-2033Q1',
            'filed_on' => '2033-04-20', 'manual_json' => '{}', 'boxes_json' => '{}', 'created_at' => now(), 'updated_at' => now()]);
        ClosingDate::instance()->refreshFiled();

        $this->customer = $this->row('tbl_party', ['party_name' => 'Lock Customer', 'type' => 1, 'contact_number' => '0511', 'currency' => 1, 'branch' => 1]);
        $this->supplier = $this->row('tbl_party', ['party_name' => 'Lock Supplier', 'type' => 2, 'contact_number' => '0611', 'currency' => 1, 'branch' => 1]);
    }

    protected function tearDown(): void
    {
        DB::rollBack();
        app(SiteConfig::class)->refresh();
        ClosingDate::instance()->refreshFiled();

        parent::tearDown();
    }

    private function invoice(string $date): int
    {
        return $this->row('tbl_invoice', ['invoicetype' => 2, 'invoicetax' => 1, 'date' => $date, 'party' => $this->customer, 'currency' => 1, 'exchangerate' => 1,
            'subtotal' => 1000, 'vat' => 50, 'total' => 1050, 'subtotalmaking' => 0, 'totalmaking' => 0, 'roundoff' => 0, 'branch' => 1]);
    }

    public function test_a_filed_period_cannot_be_changed_even_with_the_password(): void
    {
        $closing = ClosingDate::instance();
        $filed = $this->invoice('2033-02-10');
        $open = $this->invoice('2033-04-02');

        $blocking = $closing->blocking($closing->documentChecks('invoice', $filed));
        $this->assertSame('FTA-REF-2033Q1', $blocking['filed']->fta_reference);
        $this->assertStringContainsString('01/01/2033 – 31/03/2033 was filed with the FTA (reference FTA-REF-2033Q1)', $closing->message($blocking));
        $this->assertNull($closing->blocking($closing->documentChecks('invoice', $open)));
        $this->assertTrue(VatReturnService::isFiled('2033-03-31'));

        // the closing-date password does not open it, not even once the request is unlocked
        $this->assertTrue($closing->unlock('lock-secret'));
        try {
            $closing->guard($closing->documentChecks('invoice', $filed), 'lock-secret');
            $this->fail('A filed period was opened');
        } catch (ClosedPeriodException $e) {
            $this->assertStringContainsString('filed with the FTA', $e->getMessage());
        }
    }

    public function test_every_entry_point_refuses_a_filed_period(): void
    {
        $filed = $this->invoice('2033-02-10');

        // classic delete: 423 without a password prompt
        $this->actingAs($this->admin)->postJson('/ajax/ajaxdelete', ['id' => $filed, 'type' => 9, 'void_reason' => 'typo', 'closing_password' => 'lock-secret'])
            ->assertStatus(423)->assertJson(['closing' => true, 'passwordSet' => false]);

        // classic edit / create: the pre-check tells the page there is nothing to ask
        $this->actingAs($this->admin)->postJson('/ajax/ajaxclosingcheck', ['_path' => 'editinvoice', '_query' => 'id='.$filed, 'date' => '10/04/2033', 'saveeditinvoice' => '1', 'closing_password' => 'lock-secret'])
            ->assertJson(['locked' => true, 'ok' => false, 'passwordSet' => false]);
        $this->actingAs($this->admin)->postJson('/ajax/ajaxclosingcheck', ['_path' => 'createinvoice', '_query' => '', 'date' => '15/03/2033', 'createinvoicebranch' => 1, 'savecreateinvoice' => '1'])
            ->assertJson(['locked' => true, 'passwordSet' => false]);

        // the panel's delete (LegacyDeleter backstop)
        VoidRegister::setReason('typo');
        try {
            app(LegacyDeleter::class)->delete(LegacyDeleter::INVOICE, $filed, $this->admin->userid);
            $this->fail('A document of a filed period was deleted');
        } catch (Halt) {
        }
        VoidRegister::setReason(null);
        $this->assertTrue(DB::table('tbl_invoice')->where('id', $filed)->exists());
        $this->assertSame(0, DB::table('tbl_voided_document')->where('document_id', $filed)->count());
    }

    public function test_deleting_an_invoice_or_bill_voids_it_with_a_reason(): void
    {
        $invoice = $this->invoice('2033-04-02');
        $bill = $this->row('tbl_bill', ['billtype' => 1, 'billtax' => 1, 'date' => '2033-04-03', 'party' => $this->supplier, 'currency' => 1, 'exchangerate' => 1,
            'subtotal' => 400, 'vat' => 20, 'total' => 420, 'subtotalmaking' => 0, 'totalmaking' => 0, 'roundoff' => 0, 'branch' => 1]);

        // classic: no reason, no delete
        $this->actingAs($this->admin)->postJson('/ajax/ajaxdelete', ['id' => $invoice, 'type' => 9])->assertStatus(422);
        $this->assertTrue(DB::table('tbl_invoice')->where('id', $invoice)->exists());

        $this->actingAs($this->admin)->postJson('/ajax/ajaxdelete', ['id' => $invoice, 'type' => 9, 'void_reason' => 'Customer cancelled the order'])->assertOk();
        $this->assertFalse(DB::table('tbl_invoice')->where('id', $invoice)->exists());
        $void = DB::table('tbl_voided_document')->where('kind', 'invoice')->where('document_id', $invoice)->first();
        $this->assertSame(['MSF-'.$invoice, '2033-04-02', 'Lock Customer 0511', 'Customer cancelled the order', 1050.0, 50.0, (int) $this->admin->userid],
            [$void->number, $void->document_date, $void->party_name, $void->reason, (float) $void->total, (float) $void->vat, (int) $void->voided_by]);

        // the panel's backstop: no reason, no delete; with one, an Unfix bill is MPU-n
        try {
            app(LegacyDeleter::class)->delete(LegacyDeleter::BILL, $bill, $this->admin->userid);
            $this->fail('Deleted without a reason');
        } catch (Halt) {
        }
        VoidRegister::setReason('Entered twice');
        app(LegacyDeleter::class)->delete(LegacyDeleter::BILL, $bill, $this->admin->userid);
        VoidRegister::setReason(null);
        $this->assertSame('MPU-'.$bill, DB::table('tbl_voided_document')->where('kind', 'bill')->where('document_id', $bill)->value('number'));

        // every other transaction needs a reason too (DeleteReasonTest)
        $payment = $this->row('tbl_transaction_currency', ['type' => 1, 'party' => $this->customer, 'amount' => 10, 'currency' => 1, 'method' => 1, 'date' => '2033-04-04', 'branch' => 1]);
        $this->actingAs($this->admin)->postJson('/ajax/ajaxdelete', ['id' => $payment, 'type' => 10])->assertStatus(422);
        $this->actingAs($this->admin)->postJson('/ajax/ajaxdelete', ['id' => $payment, 'type' => 10, 'void_reason' => 'Entered twice'])->assertOk();

        // the register in both UIs
        $this->actingAs($this->admin)->get('/voideddocuments?fromdate='.date('Y-m-d').'&todate='.date('Y-m-d'))->assertOk()
            ->assertSee('MSF-'.$invoice)->assertSee('Customer cancelled the order')->assertSee('MPU-'.$bill);
        Filament::setCurrentPanel(Filament::getPanel('admin'));
        Livewire::actingAs($this->admin)->test(VoidedDocuments::class)->assertSee('MPU-'.$bill)->assertSee('Entered twice');
    }

    public function test_the_panel_delete_action_asks_for_the_reason(): void
    {
        $invoice = $this->invoice('2033-04-05');
        Filament::setCurrentPanel(Filament::getPanel('admin'));

        Livewire::actingAs($this->admin)->test(ListInvoices::class)
            ->callTableAction('delete', Invoice::find($invoice), data: ['void_reason' => ''])
            ->assertHasTableActionErrors(['void_reason' => 'required']);
        $this->assertTrue(DB::table('tbl_invoice')->where('id', $invoice)->exists());

        Livewire::actingAs($this->admin)->test(ListInvoices::class)
            ->callTableAction('delete', Invoice::find($invoice), data: ['void_reason' => 'Wrong customer'])
            ->assertHasNoTableActionErrors();
        $this->assertSame('Wrong customer', DB::table('tbl_voided_document')->where('kind', 'invoice')->where('document_id', $invoice)->value('reason'));
    }
}

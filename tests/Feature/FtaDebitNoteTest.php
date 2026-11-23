<?php

namespace Tests\Feature;

use App\Filament\Resources\Invoices\Pages\EditInvoice;
use App\Filament\Resources\Invoices\Pages\ViewInvoice;
use App\Models\User;
use App\Services\FafExportService;
use App\Services\SiteConfig;
use App\Services\VatReturnService;
use App\Support\ClosingDate;
use App\Support\ClosingDateRules;
use App\Support\DebitNote;
use App\Support\ReturnNote;
use Filament\Facades\Filament;
use Illuminate\Foundation\Http\Middleware\VerifyCsrfToken;
use Illuminate\Support\Facades\DB;
use Livewire\Livewire;
use RuntimeException;
use Tests\Concerns\InsertsLegacyRows;
use Tests\TestCase;

/**
 * FTA plan F8: tax debit notes (App\Support\DebitNote) — an extra charge on an invoice already issued,
 * its own MSDN- number, counted as a sale everywhere, printed as a Tax Debit Note, never edited.
 * A Fix invoice of 1,000 + 50 VAT on 05/04/2034 to a customer of a Dubai branch.
 *
 *   APP_ENV=testing vendor/bin/phpunit --no-configuration tests/Feature/FtaDebitNoteTest.php
 */
class FtaDebitNoteTest extends TestCase
{
    use InsertsLegacyRows;

    private User $admin;

    private int $branch;

    private int $invoice;

    protected function setUp(): void
    {
        parent::setUp();

        DB::beginTransaction();
        $this->withoutMiddleware(VerifyCsrfToken::class);
        $this->admin = User::where('role', 1)->firstOrFail();
        $this->actingAs($this->admin);
        DB::table('tbl_config')->where('id', 1)->update(['trn' => '100555666700003', 'company_name_ar' => 'شركة', 'vat_rate' => 5, 'emirate' => 'DXB', 'closing_date' => null]);
        DB::table('tbl_branch')->update(['closing_date' => null]);
        app(SiteConfig::class)->refresh();
        ClosingDate::instance()->refresh();

        $this->branch = (int) DB::table('tbl_branch')->orderBy('id')->value('id');
        DB::table('tbl_branch')->where('id', $this->branch)->update(['emirate' => 'DXB']);
        DB::table('tbl_invoice_number')->update(['branch_'.$this->branch => (int) DB::table('tbl_invoice')->max('id') + 1]);
        $customer = $this->row('tbl_party', ['party_name' => 'DN Customer', 'type' => 1, 'contact_number' => '0520', 'currency' => 1, 'branch' => $this->branch, 'country' => 'AE', 'trn' => '100111222300003', 'vat_registered' => 1]);
        $this->invoice = (int) DB::table('tbl_invoice_number')->value('branch_'.$this->branch);
        DB::table('tbl_invoice_number')->update(['branch_'.$this->branch => $this->invoice + 1]);
        $this->row('tbl_invoice', ['id' => $this->invoice, 'invoicetype' => 2, 'invoicetax' => 1, 'date' => '2034-04-05', 'party' => $customer, 'currency' => 1, 'exchangerate' => 1,
            'subtotal' => 1000, 'vat' => 50, 'total' => 1050, 'subtotalmaking' => 0, 'totalmaking' => 0, 'roundoff' => 0, 'branch' => $this->branch]);
        $this->row('tbl_invoice_details', ['invoice_id' => $this->invoice, 'description' => 'Ring', 'quantity' => 1, 'subtotal' => 1000, 'vat' => 50, 'total' => 1050, 'vat_code' => 'SR', 'vat_rate' => 5, 'branch' => $this->branch]);
        ClosingDate::instance()->refreshFiled();
    }

    protected function tearDown(): void
    {
        DB::rollBack();
        app(SiteConfig::class)->refresh();
        ClosingDate::instance()->refresh();
        ClosingDate::instance()->refreshFiled();

        parent::tearDown();
    }

    private function issue(array $data = []): int
    {
        return DebitNote::create($this->invoice, $data + ['date' => '2034-04-20', 'reason' => 'Price agreed after delivery', 'lines' => [
            ['description' => 'Price difference', 'amount' => 500, 'taxable' => true],
            ['description' => 'Courier (tax-free)', 'amount' => 100, 'taxable' => false],
        ]], (int) $this->admin->userid);
    }

    public function test_a_debit_note_is_an_invoice_of_its_own_linked_to_the_original(): void
    {
        $id = $this->issue();
        $note = DB::table('tbl_invoice')->find($id);
        $this->assertSame([$this->invoice, 600.0, 25.0, 625.0], [(int) $note->debit_note_of, (float) $note->subtotal, (float) $note->vat, (float) $note->total]);
        $this->assertSame('MSDN-'.$id, ReturnNote::invoiceNumber($note));
        $this->assertGreaterThan($this->invoice, $id, 'the next number of the branch');
        $lines = DB::table('tbl_invoice_details')->where('invoice_id', $id)->orderBy('id')->get();
        $this->assertSame([[0, 25.0, 'SR'], [0, 0.0, $lines[1]->vat_code]], [[(int) $lines[0]->item_id, (float) $lines[0]->vat, $lines[0]->vat_code], [(int) $lines[1]->item_id, (float) $lines[1]->vat, $lines[1]->vat_code]]);
        $this->assertNotNull($lines[1]->vat_code, 'every line is stamped');

        // it counts as a sale of its own date: the VAT return of April, and the FTA Audit File
        $return = app(VatReturnService::class)->compute('2034-04-01', '2034-04-30', []);
        $this->assertSame([1500.0, 75.0], [round($return['boxes']['1b']['amount'], 2), round($return['boxes']['1b']['vat'], 2)], 'Dubai: the invoice 1,000 + the note 500');
        $supplies = app(FafExportService::class)->build('2034-04-01', '2034-04-30')['supplies'];
        $this->assertContains('MSDN-'.$id, array_column($supplies, 'InvoiceNo'));

        // the correction block: original + this note = corrected
        $correction = DebitNote::correction($note);
        $this->assertSame([[1000.0, 50.0, 1050.0], [600.0, 25.0, 625.0], [1600.0, 75.0, 1675.0]], [$correction['original'], $correction['note'], $correction['corrected']]);
    }

    public function test_what_is_refused(): void
    {
        $invoice = DB::table('tbl_invoice')->find($this->invoice);
        $ok = ['date' => '2034-04-20', 'reason' => 'x', 'lines' => [['description' => 'Charge', 'amount' => 10]]];
        $this->assertStringContainsString('before its invoice', DebitNote::error($invoice, ['date' => '2034-04-01'] + $ok));
        $this->assertStringContainsString('reason', DebitNote::error($invoice, ['reason' => ' '] + $ok));
        $this->assertStringContainsString('at least one charge', DebitNote::error($invoice, ['lines' => [['description' => 'Free', 'amount' => 0]]] + $ok));

        $note = DB::table('tbl_invoice')->find($this->issue());
        $this->assertStringContainsString('issue the debit note on its original invoice', DebitNote::error($note, $ok));

        // a filed VAT period is closed to it
        $this->row('tbl_vat_return', ['period_from' => '2034-04-01', 'period_to' => '2034-06-30', 'status' => 'filed', 'fta_reference' => 'X', 'manual_json' => '{}', 'boxes_json' => '{}', 'created_at' => now(), 'updated_at' => now()]);
        ClosingDate::instance()->refreshFiled();
        $this->expectException(RuntimeException::class);
        $this->issue(['date' => '2034-05-01']);
    }

    public function test_the_classic_pages_and_the_print(): void
    {
        $this->get('/viewinvoice?id='.$this->invoice)->assertOk()->assertSee('/debitnote?invoice='.$this->invoice, false);
        $this->get('/debitnote?invoice='.$this->invoice)->assertOk()->assertSee('Debit note on invoice MSF-'.$this->invoice);

        $before = (int) DB::table('tbl_invoice')->max('id');
        $this->post('/debitnote?invoice='.$this->invoice, ['savedebitnote' => 1, 'date' => '20/04/2034', 'reason' => 'Late price', 'description' => ['Price difference', '', ''], 'amount' => ['200', '', ''], 'taxable' => ['1', '1', '1']])
            ->assertRedirect();
        $id = (int) DB::table('tbl_invoice')->max('id');
        $this->assertGreaterThan($before, $id);
        $this->assertSame([200.0, 10.0], [(float) DB::table('tbl_invoice')->where('id', $id)->value('subtotal'), (float) DB::table('tbl_invoice')->where('id', $id)->value('vat')]);

        $this->get('/debitnoteprint?id='.$id)->assertOk()->assertSee('Tax Debit Note')->assertSee('إشعار مدين ضريبي')->assertSee('MSDN-'.$id)
            ->assertSee('MSF-'.$this->invoice)->assertSee('Late price')->assertSee('Corrected value')->assertSee('1,260.00');
        $this->get('/debitnoteprint?id='.$this->invoice)->assertNotFound();

        // a debit note is never edited
        $this->post('/editinvoice?id='.$id, ['saveeditinvoice' => 1, 'party' => 1, 'date' => '20/04/2034', 'invoicetype' => 2, 'invoicetax' => 1, 'item_id' => [1]])
            ->assertSessionHas('swal', fn ($s) => str_contains($s['text'], 'A debit note cannot be edited'));
    }

    /**
     * A debit note dated on or before the closing date: the Classic /debitnote form is a guarded form of
     * ClosingDateRules ('debitnote'), so the layout's closing-date script (partials/closing-date) asks for
     * the closing-date password before it is sent and the closing.date middleware lets it through with it;
     * a filed VAT period is refused, password or not.
     */
    public function test_the_classic_form_asks_the_closing_date_password_and_refuses_a_filed_period(): void
    {
        $closingDay = ClosingDate::lastPassed('01-01');
        ClosingDate::instance()->saveSettings('01/01', 'dn-secret');
        ClosingDate::instance()->refresh();
        $invoice = $this->invoiceOn(date('Y-m-d', strtotime($closingDay.' -40 days')));
        $date = date('d/m/Y', strtotime($closingDay.' -10 days'));
        $form = ['savedebitnote' => 1, 'date' => $date, 'reason' => 'Late price', 'description' => ['Price difference', '', ''], 'amount' => ['200', '', ''], 'taxable' => ['1', '1', '1']];
        $notes = fn (int $of): int => DB::table('tbl_invoice')->where('debit_note_of', $of)->count();

        // the page carries the check: its path is a guarded form of the layout's closing-date script
        $this->get('/debitnote?invoice='.$invoice)->assertOk()->assertSee('ajaxclosingcheck', false)
            ->assertSee('action="'.url('/debitnote?invoice='.$invoice).'"', false)->assertSee('name="savedebitnote"', false);
        $this->assertContains('debitnote', ClosingDateRules::formPaths());

        // what the script asks before sending: closed, a password may open it; the wrong one does not
        $check = ['_path' => 'debitnote', '_query' => 'invoice='.$invoice] + $form;
        $this->post('/ajax/ajaxclosingcheck', $check)->assertOk()->assertJson(['locked' => true, 'ok' => false, 'passwordSet' => true]);
        $this->post('/ajax/ajaxclosingcheck', $check + ['closing_password' => 'wrong'])->assertJson(['locked' => true, 'ok' => false]);
        $this->post('/ajax/ajaxclosingcheck', $check + ['closing_password' => 'dn-secret'])->assertJson(['locked' => true, 'ok' => true]);

        // sent without it: refused, nothing issued
        $this->post('/debitnote?invoice='.$invoice, $form)->assertSessionHas('swal', fn ($swal) => $swal['title'] === 'Closed period !');
        $this->assertSame(0, $notes($invoice));

        // with it (the hidden closing_password the script adds): issued, and the print opens
        $response = $this->post('/debitnote?invoice='.$invoice, $form + ['closing_password' => 'dn-secret']);
        $note = DB::table('tbl_invoice')->where('debit_note_of', $invoice)->first();
        $this->assertNotNull($note, 'issued with the closing-date password');
        $response->assertRedirect('/debitnoteprint?id='.$note->id);
        $this->assertSame([200.0, 10.0, todbdate($date)], [(float) $note->subtotal, (float) $note->vat, substr((string) $note->date, 0, 10)]);

        // a filed VAT period: no password opens it
        ClosingDate::instance()->refresh(); // a new request: locked again
        $this->row('tbl_vat_return', ['period_from' => '2034-04-01', 'period_to' => '2034-06-30', 'status' => 'filed', 'fta_reference' => 'FTA-DN', 'manual_json' => '{}', 'boxes_json' => '{}', 'created_at' => now(), 'updated_at' => now()]);
        ClosingDate::instance()->refreshFiled();
        $filed = ['date' => '20/04/2034'] + $form;
        $this->post('/ajax/ajaxclosingcheck', ['_path' => 'debitnote', '_query' => 'invoice='.$this->invoice, 'closing_password' => 'dn-secret'] + $filed)
            ->assertJson(['locked' => true, 'ok' => false, 'passwordSet' => false]);
        $this->post('/debitnote?invoice='.$this->invoice, $filed + ['closing_password' => 'dn-secret'])
            ->assertSessionHas('swal', fn ($swal) => $swal['title'] === 'Closed period !' && str_contains($swal['text'], 'was filed with the FTA'));
        $this->assertSame(0, $notes($this->invoice));
    }

    /** One more invoice of the branch, numbered the way the branch numbers them. */
    private function invoiceOn(string $date): int
    {
        $id = (int) DB::table('tbl_invoice_number')->value('branch_'.$this->branch);
        DB::table('tbl_invoice_number')->update(['branch_'.$this->branch => $id + 1]);
        $party = (int) DB::table('tbl_invoice')->where('id', $this->invoice)->value('party');
        $this->row('tbl_invoice', ['id' => $id, 'invoicetype' => 2, 'invoicetax' => 1, 'date' => $date, 'party' => $party, 'currency' => 1, 'exchangerate' => 1,
            'subtotal' => 1000, 'vat' => 50, 'total' => 1050, 'subtotalmaking' => 0, 'totalmaking' => 0, 'roundoff' => 0, 'branch' => $this->branch]);
        $this->row('tbl_invoice_details', ['invoice_id' => $id, 'description' => 'Ring', 'quantity' => 1, 'subtotal' => 1000, 'vat' => 50, 'total' => 1050, 'vat_code' => 'SR', 'vat_rate' => 5, 'branch' => $this->branch]);

        return $id;
    }

    public function test_the_panel_issues_one_and_does_not_edit_it(): void
    {
        Filament::setCurrentPanel(Filament::getPanel('admin'));
        Livewire::test(ViewInvoice::class, ['record' => $this->invoice])
            ->callAction('debitNote', ['date' => '2034-04-21', 'reason' => 'Engraving added', 'lines' => [['description' => 'Engraving', 'amount' => 80, 'taxable' => true]]])
            ->assertHasNoActionErrors();
        $note = DB::table('tbl_invoice')->where('debit_note_of', $this->invoice)->first();
        $this->assertSame([80.0, 4.0, 'Engraving added'], [(float) $note->subtotal, (float) $note->vat, $note->debit_note_reason]);

        Livewire::test(ViewInvoice::class, ['record' => $note->id])->assertActionHidden('edit')->assertActionHidden('debitNote');
        Livewire::test(EditInvoice::class, ['record' => $note->id])->assertRedirect();
    }
}

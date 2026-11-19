<?php

namespace Tests\Feature;

use App\Filament\Pages\GeneralSettings;
use App\Models\User;
use App\Services\SiteConfig;
use App\Support\ReturnNote;
use App\Support\TaxCodeStamper;
use App\Support\TaxInvoice;
use Filament\Facades\Filament;
use Illuminate\Support\Facades\DB;
use Livewire\Livewire;
use Tests\Concerns\InsertsLegacyRows;
use Tests\TestCase;

/**
 * FTA plan F6 (tax invoice, VAT Executive Regulation Art. 59) and F7 (tax credit note, Art. 60):
 * every invoice sheet of both UIs prints the tax particulars (supplier and recipient with their TRNs,
 * date of supply, unit price, taxable amount, tax code, VAT rate and VAT per line, AED totals for
 * another currency) and the Cabinet Decision 127/2024 statement only on a reverse-charge invoice; a
 * tax credit note names its original invoice, credits no more than it sold, keeps its VAT treatment
 * and prints the correction.
 *
 * All of that prints only with Settings > General > Tax "Print invoices in the FTA tax-invoice layout"
 * on (TaxInvoice::ftaLayout(), tbl_config.print_fta_layout); setUp() turns it on. Off, the default, the
 * sheets print in the company's existing layout (the test_the_existing_layout_* cases); the VOID stamp,
 * the hedge vouchers and the stored data are the same either way.
 *
 * Runs against the development MySQL database inside a transaction that is always rolled back:
 *
 *   APP_ENV=testing vendor/bin/phpunit --no-configuration tests/Feature/FtaTaxInvoiceTest.php
 */
class FtaTaxInvoiceTest extends TestCase
{
    use InsertsLegacyRows;

    private const TRN = '100123456700003';

    private const DATE = '2031-06-15';

    private User $admin;

    private int $item;

    private int $branch;

    protected function setUp(): void
    {
        parent::setUp();

        DB::beginTransaction();

        $this->admin = User::where('role', 1)->firstOrFail();
        $this->branch = (int) DB::table('tbl_branch')->orderBy('id')->value('id');
        DB::table('tbl_config')->where('id', 1)->update([
            'trn' => '100555666700003', 'company_name' => 'Gold Souk Jewellers LLC', 'company_name_ar' => 'مجوهرات سوق الذهب',
            'company_address' => 'Shop 12, Gold Souk, Deira', 'emirate' => 'DXB', 'country' => 'AE', 'print_language' => 'en',
            'vat_rate' => 5, 'invoice_retail_template' => null, 'invoice_wholesale_template' => null,
            'print_fta_layout' => 1, // the FTA tax-invoice layout; the existing-layout cases turn it off
        ]);
        app(SiteConfig::class)->refresh();

        $sr = DB::table('tbl_vat_code')->where('code', 'SR')->value('id');
        $this->item = $this->row('tbl_item', ['item_code' => 'TI-22', 'description' => 'Ring 22K', 'karat' => '22', 'barcodeable' => 2, 'taxable' => 1, 'vat_code_id' => $sr]);
    }

    protected function tearDown(): void
    {
        DB::rollBack();
        app(SiteConfig::class)->refresh();

        parent::tearDown();
    }

    public function test_the_tax_particulars_of_an_invoice(): void
    {
        $party = $this->party(['party_name' => 'Retail Buyer', 'address' => 'Villa 3, Jumeirah', 'emirate' => 'DXB']);
        $id = $this->invoice($party, 1, [[2, 1000, 50]]);

        $tax = TaxInvoice::for('invoice', DB::table('tbl_invoice')->find($id));

        $this->assertTrue($tax->isTaxInvoice);
        $this->assertSame(['Tax Invoice', 'فاتورة ضريبية'], [$tax->title(), $tax->titleAr()]);
        $this->assertSame('Shop 12, Gold Souk, Deira, Dubai', $tax->supplier['address']);
        $this->assertSame('Villa 3, Jumeirah, Dubai', $tax->customer['address']);
        $this->assertSame([2.0, 500.0, 1000.0, 'SR', 5.0, 50.0, 1050.0],
            array_values(array_intersect_key($tax->lines[0], array_flip(['quantity', 'unit', 'taxable', 'code', 'rate', 'vat', 'total']))));
        $this->assertFalse($tax->foreignCurrency);
        $this->assertFalse($tax->reverseCharge);

        // without a company TRN it is a plain invoice
        DB::table('tbl_config')->where('id', 1)->update(['trn' => '']);
        app(SiteConfig::class)->refresh();
        $this->assertSame('Invoice', TaxInvoice::for('invoice', DB::table('tbl_invoice')->find($id))->title());
    }

    public function test_a_usd_invoice_prints_its_aed_totals_and_a_date_of_supply(): void
    {
        $usd = (int) (DB::table('tbl_currency')->where('currency_abbreviation', 'USD')->value('id')
            ?? $this->row('tbl_currency', ['currency_abbreviation' => 'USD', 'exchange_rate' => 3.6725, 'primary_currency' => 0]));
        $party = $this->party(['party_name' => 'Mumbai Buyer', 'country' => 'IN']);
        $id = $this->invoice($party, 2, [[1, 1000, 0]], ['currency' => $usd, 'exchangerate' => 3.6725, 'supply_date' => '2031-06-20']);

        $tax = TaxInvoice::for('invoice', DB::table('tbl_invoice')->find($id));
        $this->assertTrue($tax->foreignCurrency);
        $this->assertSame(3672.5, round($tax->aed($tax->taxable), 2));
        $this->assertSame('2031-06-20', $tax->supplyDate);
        $this->assertSame('ZR', $tax->lines[0]['code'], 'an export, computed for an unstamped line');
        $this->assertSame('India', $tax->customer['address']);

        $this->actingAs($this->admin)->get('/admin/print/invoice/'.$id)->assertOk()
            ->assertSee('Date of Supply')->assertSee('exchange rate')->assertSee('3,672.50')->assertSee('India');
    }

    public function test_every_sheet_prints_the_particulars_and_the_rc_statement_only_on_reverse_charge(): void
    {
        $dealer = $this->party(['party_name' => 'Dealer LLC', 'type' => 2, 'trn' => self::TRN, 'vat_registered' => 1, 'rc_declaration_date' => '2031-01-01', 'emirate' => 'SHJ']);
        $rc = $this->invoice($dealer, 2, [[1, 5000, 0]]);
        recordinvoiceaudit($rc, 'Added', $this->admin->userid); // stamps RC
        $retail = $this->invoice($this->party(['party_name' => 'Walk-in']), 1, [[1, 1000, 50]]);

        $sheets = [
            '/admin/print/invoice/%d', '/admin/print/invoice/%d?layout=1', '/admin/print/invoice/%d?layout=2', '/admin/print/invoice/%d?layout=wholesale',
            '/invoice?id=%d', '/invoice1?id=%d', '/invoice2?id=%d', '/invoice?id=%d&layout=wholesale',
        ];
        foreach ($sheets as $url) {
            $rcPage = $this->actingAs($this->admin)->get(sprintf($url, $rc))->assertOk();
            $rcPage->assertSee('Taxable Amount')->assertSee('Tax Invoice')->assertSee('Recipient')
                ->assertSee('TRN:', false)->assertSee(self::TRN)->assertSee('Cabinet Decision No. 127 of 2024')
                ->assertDontSee('No.(25) of 2018');

            $this->actingAs($this->admin)->get(sprintf($url, $retail))->assertOk()
                ->assertSee('Taxable Amount')->assertDontSee('Cabinet Decision No. 127 of 2024')->assertDontSee('No.(25) of 2018');
        }

        // the hedge vouchers (Classic + panel) carry the same statement under the same rule, never the
        // old "Cabinet Decesion No.(25) of 2018" text
        foreach (['/hedgevoucher?id=%d', '/admin/print/invoice/%d/hedge-voucher'] as $url) {
            $this->actingAs($this->admin)->get(sprintf($url, $rc))->assertOk()
                ->assertSee('Cabinet Decision No. 127 of 2024')->assertDontSee('Decesion')->assertDontSee('No.(25) of 2018');
            $this->actingAs($this->admin)->get(sprintf($url, $retail))->assertOk()
                ->assertDontSee('Cabinet Decision No. 127 of 2024')->assertDontSee('Decesion');
        }
        $this->assertTrue(TaxInvoice::hasReverseCharge('invoice', DB::table('tbl_invoice')->find($rc)));
        $this->assertFalse(TaxInvoice::hasReverseCharge('invoice', DB::table('tbl_invoice')->find($retail)));

        // the template designer's preview has the particulars too (sample data, no database rows)
        $this->actingAs($this->admin)->get('/admin/print/invoice-template?doc=wholesale')->assertOk()->assertSee('Taxable Amount');
    }

    public function test_a_tax_credit_note_names_its_invoice_and_credits_no_more_than_it_sold(): void
    {
        $party = $this->party(['party_name' => 'Return Buyer']);
        $invoice = $this->invoice($party, 1, [[2, 1000, 50]]);
        recordinvoiceaudit($invoice, 'Added', $this->admin->userid);

        $post = fn (array $extra) => $extra + ['salesreturntax' => 1, 'item_id' => [$this->item], 'productqty' => [1]];

        $this->assertStringContainsString('original tax invoice', (string) ReturnNote::salesReturnError($post([]), $party));
        $this->assertNull(ReturnNote::salesReturnError($post(['salesreturntax' => 2]), $party), 'a tax-free return needs none');
        $this->assertNull(ReturnNote::salesReturnError($post(['original_invoice_id' => $invoice]), $party));
        $this->assertStringContainsString('not one of this customer', (string) ReturnNote::salesReturnError($post(['original_invoice_id' => $invoice]), $this->party(['party_name' => 'Other'])));
        $this->assertStringContainsString('has only 2 of it left', (string) ReturnNote::salesReturnError($post(['original_invoice_id' => $invoice, 'productqty' => [3]]), $party));
        // the panel's details[]
        $this->assertNotNull(ReturnNote::salesReturnError(['salesreturntax' => 1, 'original_invoice_id' => $invoice, 'details' => [['item_id' => $this->item, 'quantity' => 5]]], $party));

        // a first credit note for 1, then only 1 is left
        $note = $this->salesReturn($party, $invoice, 1, 500, 25);
        $this->assertStringContainsString('has only 1 of it left', (string) ReturnNote::salesReturnError($post(['original_invoice_id' => $invoice, 'productqty' => [2]]), $party));
        $this->assertNull(ReturnNote::salesReturnError($post(['original_invoice_id' => $invoice, 'productqty' => [2]]), $party, $note), 'editing the note itself');

        // the classic page refuses it
        $this->actingAs($this->admin)->post('/entersalesreturn?branch='.$this->branch, $post(['party' => $party]))->assertRedirect();
        $this->assertSame(1, DB::table('tbl_sales_return')->where('party', $party)->count());

        // the note keeps the invoice line's code, and prints the correction
        DB::table('tbl_invoice_details')->where('invoice_id', $invoice)->update(['vat_code' => 'ZR']);
        TaxCodeStamper::stamp('salesreturn', $note);
        $this->assertSame('ZR', DB::table('tbl_sales_return_details')->where('salesreturn_id', $note)->value('vat_code'));

        $correction = ReturnNote::correction('salesreturn', DB::table('tbl_sales_return')->find($note));
        $this->assertSame([[1000.0, 50.0, 1050.0], [500.0, 25.0, 525.0], [500.0, 25.0, 525.0]], [$correction['original'], $correction['note'], $correction['corrected']]);

        $this->actingAs($this->admin)->get('/admin/print/credit-note/'.$note)->assertOk()
            ->assertSee('Original value')->assertSee('This credit note (difference)')->assertSee('Corrected value')->assertSee('1,050.00');
    }

    /** FTA plan F9: a bill under a valid self-billing agreement prints as a self-billed tax invoice. */
    public function test_a_bill_under_a_self_billing_agreement_prints_as_a_self_billed_tax_invoice(): void
    {
        $supplier = $this->party(['party_name' => 'Karat Refinery LLC', 'type' => 2, 'trn' => self::TRN, 'vat_registered' => 1,
            'self_billing_ref' => 'SBA-2031-07', 'self_billing_from' => '2031-01-01', 'self_billing_to' => '2031-12-31']);
        $bill = $this->bill($supplier, '2031-06-15');
        $outside = $this->bill($supplier, '2032-02-01');
        $unregistered = $this->bill($this->party(['party_name' => 'Small Workshop', 'self_billing_ref' => 'SBA-9', 'self_billing_from' => '2031-01-01']), '2031-06-15');

        $tax = TaxInvoice::for('bill', DB::table('tbl_bill')->find($bill));
        $this->assertTrue($tax->selfBilled);
        $this->assertSame('Self-Billed Tax Invoice', $tax->title());
        $this->assertSame(['Karat Refinery LLC', 'Gold Souk Jewellers LLC'], [$tax->supplier['name'], $tax->customer['name']]);
        $this->assertFalse(TaxInvoice::for('bill', DB::table('tbl_bill')->find($outside))->selfBilled, 'outside the agreement');
        $this->assertFalse(TaxInvoice::for('bill', DB::table('tbl_bill')->find($unregistered))->selfBilled, 'supplier not VAT registered');

        foreach (['/admin/print/bill/%d', '/admin/print/bill/%d?layout=wholesale', '/bill?id=%d'] as $url) {
            $this->actingAs($this->admin)->get(sprintf($url, $bill))->assertOk()
                ->assertSee('Self-Billed Tax Invoice')->assertSee('SBI-'.$bill)->assertSee('SBA-2031-07')->assertSee('Taxable Amount');
            $this->actingAs($this->admin)->get(sprintf($url, $outside))->assertOk()
                ->assertDontSee('Self-Billed Tax Invoice')->assertDontSee('Taxable Amount');
        }
    }

    // ------------------------------------------------------------------ the layout option

    /** Settings > General > Tax: the option is off unless an administrator turns it on, in both UIs. */
    public function test_the_layout_option_is_off_by_default_and_saved_from_both_settings_pages(): void
    {
        $column = DB::selectOne("SHOW COLUMNS FROM tbl_config LIKE 'print_fta_layout'");
        $this->assertSame('0', (string) $column->Default);
        $this->layout(false);
        $this->assertFalse(TaxInvoice::ftaLayout());

        // Classic /generalset: the Tax tab has the switch; a save without the field keeps the stored value
        $this->actingAs($this->admin)->get('/generalset')->assertOk()
            ->assertSee('Print invoices in the FTA tax-invoice layout')->assertSee('name="print_fta_layout"', false);
        $form = ['save' => 'save', 'company_name' => 'Gold Souk Jewellers LLC', 'trn' => '100555666700003', 'emirate' => 'DXB',
            'cookie_lifetime' => 24, 'exchange_rate_accuracy' => 4, 'weight_accuracy' => 3, 'amount_accuracy' => 2, 'print_language' => 'en', 'country' => 'AE'];
        DB::table('tbl_config')->where('id', 1)->update(['closing_date' => null, 'closing_password' => null]); // a local closing date must not refuse the saves
        app(SiteConfig::class)->refresh();
        $this->actingAs($this->admin)->post('/generalset', $form + ['print_fta_layout' => '1'])->assertRedirect('/generalset');
        $this->assertSame(1, (int) DB::table('tbl_config')->where('id', 1)->value('print_fta_layout'));
        app(SiteConfig::class)->refresh();
        $this->assertTrue(TaxInvoice::ftaLayout());
        $this->actingAs($this->admin)->post('/generalset', $form)->assertRedirect('/generalset');
        $this->assertSame(1, (int) DB::table('tbl_config')->where('id', 1)->value('print_fta_layout'), 'a form without the field keeps it');
        $this->actingAs($this->admin)->post('/generalset', $form + ['print_fta_layout' => '0'])->assertRedirect('/generalset');
        $this->assertSame(0, (int) DB::table('tbl_config')->where('id', 1)->value('print_fta_layout'));

        // Filament Settings > General, Tax tab
        Filament::setCurrentPanel(Filament::getPanel('admin'));
        app(SiteConfig::class)->refresh();
        Livewire::actingAs($this->admin)->test(GeneralSettings::class)
            ->assertSee('Print invoices in the FTA tax-invoice layout')
            ->assertFormSet(['print_fta_layout' => false])
            ->fillForm(['print_fta_layout' => true])->call('save')->assertHasNoFormErrors();
        $this->assertSame(1, (int) DB::table('tbl_config')->where('id', 1)->value('print_fta_layout'));
        app(SiteConfig::class)->refresh();
        Livewire::actingAs($this->admin)->test(GeneralSettings::class)
            ->assertFormSet(['print_fta_layout' => true])
            ->fillForm(['print_fta_layout' => false])->call('save')->assertHasNoFormErrors();
        $this->assertSame(0, (int) DB::table('tbl_config')->where('id', 1)->value('print_fta_layout'));
    }

    /**
     * Off (the default): every invoice sheet of both UIs prints as before the FTA tax-invoice work
     * (origin/awjb12-old-print 34d4ede): "Tax Invoice" heading, the party's TRN without a label, no tax
     * particulars, no date of supply, and on the wholesale sheet the old reverse-charge declaration.
     */
    public function test_the_existing_layout_prints_every_invoice_sheet_without_the_tax_particulars(): void
    {
        $this->layout(false);
        $dealer = $this->party(['party_name' => 'Dealer LLC', 'type' => 2, 'trn' => self::TRN, 'vat_registered' => 1, 'rc_declaration_date' => '2031-01-01', 'emirate' => 'SHJ']);
        $rc = $this->invoice($dealer, 2, [[1, 5000, 0]], ['supply_date' => '2031-06-20']);
        recordinvoiceaudit($rc, 'Added', $this->admin->userid); // stamps RC
        $retail = $this->invoice($this->party(['party_name' => 'Walk-in']), 1, [[1, 1000, 50]]);

        $wholesale = ['/admin/print/invoice/%d?layout=wholesale', '/invoice?id=%d&layout=wholesale'];
        foreach (['/admin/print/invoice/%d', '/admin/print/invoice/%d?layout=1', '/admin/print/invoice/%d?layout=2', '/invoice?id=%d', '/invoice1?id=%d', '/invoice2?id=%d', ...$wholesale] as $url) {
            $page = $this->actingAs($this->admin)->get(sprintf($url, $rc))->assertOk();
            $page->assertSee('Tax Invoice')->assertSee(self::TRN)->assertDontSee('TRN:</b>', false)
                ->assertDontSee('Taxable Amount')->assertDontSee('Date of Supply')->assertDontSee('Cabinet Decision No. 127 of 2024')
                ->assertDontSee('ej-void-stamp', false);
            in_array($url, $wholesale, true) ? $page->assertSee('No.(25) of 2018') : $page->assertDontSee('No.(25) of 2018');

            $this->actingAs($this->admin)->get(sprintf($url, $retail))->assertOk()->assertSee('Tax Invoice')->assertDontSee('Taxable Amount');
        }

        // the date of supply stays stored (and editable); it is simply not printed
        $this->assertSame('2031-06-20', substr((string) DB::table('tbl_invoice')->where('id', $rc)->value('supply_date'), 0, 10));

        // the same sheet in the FTA layout
        $this->layout(true);
        $this->actingAs($this->admin)->get('/admin/print/invoice/'.$rc)->assertOk()
            ->assertSee('Taxable Amount')->assertSee('Date of Supply')->assertSee('Cabinet Decision No. 127 of 2024');

        // the hedge vouchers are a separate document: the same statement in both layouts
        foreach ([false, true] as $on) {
            $this->layout($on);
            foreach (['/hedgevoucher?id=%d', '/admin/print/invoice/%d/hedge-voucher'] as $url) {
                $this->actingAs($this->admin)->get(sprintf($url, $rc))->assertOk()
                    ->assertSee('Cabinet Decision No. 127 of 2024')->assertDontSee('Decesion');
            }
        }

        // the template designer's preview: no particulars in the existing layout
        $this->layout(false);
        $this->actingAs($this->admin)->get('/admin/print/invoice-template?doc=wholesale')->assertOk()->assertDontSee('Taxable Amount');
    }

    /** A voided invoice prints VOID in both layouts (the stamp is not part of the layout option). */
    public function test_the_void_stamp_prints_in_both_layouts(): void
    {
        $id = $this->invoice($this->party(['party_name' => 'Voided Buyer']), 1, [[1, 0, 0]]);
        DB::table('tbl_invoice')->where('id', $id)->update(['voided_at' => now(), 'voided_by' => $this->admin->userid, 'void_reason' => 'Entered twice']);

        foreach ([false, true] as $on) {
            $this->layout($on);
            $this->actingAs($this->admin)->get('/admin/print/invoice/'.$id)->assertOk()->assertSee('ej-void-stamp', false)->assertSee('Entered twice');
        }
    }

    /** Off: the credit note prints without the correction block, a self-billed bill as a plain bill. */
    public function test_the_existing_layout_prints_credit_notes_and_bills_as_before(): void
    {
        $this->layout(false);
        $party = $this->party(['party_name' => 'Return Buyer']);
        $invoice = $this->invoice($party, 1, [[2, 1000, 50]]);
        $note = $this->salesReturn($party, $invoice, 1, 500, 25);
        $this->actingAs($this->admin)->get('/admin/print/credit-note/'.$note)->assertOk()
            ->assertDontSee('Original value')->assertDontSee('Corrected value');
        $this->assertNotNull(ReturnNote::correction('salesreturn', DB::table('tbl_sales_return')->find($note)), 'the figures are still worked out');

        $supplier = $this->party(['party_name' => 'Karat Refinery LLC', 'type' => 2, 'trn' => self::TRN, 'vat_registered' => 1,
            'self_billing_ref' => 'SBA-2031-07', 'self_billing_from' => '2031-01-01', 'self_billing_to' => '2031-12-31']);
        $bill = $this->bill($supplier, '2031-06-15');
        $this->assertTrue(TaxInvoice::for('bill', DB::table('tbl_bill')->find($bill))->selfBilled, 'the agreement still applies');
        foreach (['/admin/print/bill/%d', '/admin/print/bill/%d?layout=wholesale', '/bill?id=%d', '/bill?id=%d&layout=wholesale'] as $url) {
            $this->actingAs($this->admin)->get(sprintf($url, $bill))->assertOk()
                ->assertDontSee('Self-Billed Tax Invoice')->assertDontSee('SBI-'.$bill)->assertDontSee('Taxable Amount');
        }
    }

    private function layout(bool $on): void
    {
        DB::table('tbl_config')->where('id', 1)->update(['print_fta_layout' => $on ? 1 : 0]);
        app(SiteConfig::class)->refresh();
    }

    // ------------------------------------------------------------------ data

    /** A taxable Fix bill of one line (1000 + 50 VAT). */
    private function bill(int $party, string $date): int
    {
        $id = $this->row('tbl_bill', [
            'billtype' => 2, 'billtax' => 1, 'date' => $date, 'party' => $party, 'currency' => 1, 'exchangerate' => 1,
            'subtotal' => 1000, 'vat' => 50, 'total' => 1050, 'subtotalmaking' => 0, 'totalmaking' => 0, 'branch' => $this->branch,
            'creator' => $this->admin->userid,
        ]);
        $this->row('tbl_bill_details', [
            'bill_id' => $id, 'item_id' => $this->item, 'description' => 'Gold bar', 'quantity' => 1, 'gweight' => 10, 'pweight' => 9.99,
            'subtotal' => 1000, 'totalmaking' => 0, 'vat' => 50, 'total' => 1050, 'branch' => $this->branch,
        ]);

        return $id;
    }

    private function party(array $columns): int
    {
        return $this->row('tbl_party', $columns + ['party_name' => 'TI', 'contact_number' => '05'.random_int(10000000, 99999999), 'currency' => 1, 'branch' => $this->branch]);
    }

    /** $lines = [[quantity, subtotal, vat]]; a Fix invoice. */
    private function invoice(int $party, int $tax, array $lines, array $header = []): int
    {
        $subtotal = array_sum(array_column($lines, 1));
        $vat = array_sum(array_column($lines, 2));
        $id = $this->row('tbl_invoice', $header + [
            'invoicetype' => 2, 'invoicetax' => $tax, 'date' => self::DATE, 'party' => $party, 'currency' => 1, 'exchangerate' => 1,
            'subtotal' => $subtotal, 'vat' => $vat, 'total' => $subtotal + $vat, 'subtotalmaking' => 0, 'totalmaking' => 0, 'branch' => $this->branch,
            'creator' => $this->admin->userid,
        ]);
        foreach ($lines as [$quantity, $lineSubtotal, $lineVat]) {
            $this->row('tbl_invoice_details', [
                'invoice_id' => $id, 'item_id' => $this->item, 'description' => 'Ring 22K', 'quantity' => $quantity, 'gweight' => 5, 'pweight' => 4.58,
                'subtotal' => $lineSubtotal, 'totalmaking' => 0, 'vat' => $lineVat, 'total' => $lineSubtotal + $lineVat, 'branch' => $this->branch,
            ]);
        }

        return $id;
    }

    private function salesReturn(int $party, int $invoice, float $quantity, float $subtotal, float $vat): int
    {
        $id = $this->row('tbl_sales_return', [
            'salesreturntype' => 2, 'salesreturntax' => 1, 'original_invoice_id' => $invoice, 'reason' => ReturnNote::SALES_REASONS[0],
            'date' => self::DATE, 'party' => $party, 'currency' => 1, 'exchangerate' => 1,
            'subtotal' => $subtotal, 'vat' => $vat, 'total' => $subtotal + $vat, 'subtotalmaking' => 0, 'totalmaking' => 0, 'branch' => $this->branch,
        ]);
        $this->row('tbl_sales_return_details', [
            'salesreturn_id' => $id, 'item_id' => $this->item, 'description' => 'Ring 22K', 'quantity' => $quantity, 'gweight' => 5, 'pweight' => 4.58,
            'subtotal' => $subtotal, 'totalmaking' => 0, 'vat' => $vat, 'total' => $subtotal + $vat, 'branch' => $this->branch,
        ]);

        return $id;
    }
}

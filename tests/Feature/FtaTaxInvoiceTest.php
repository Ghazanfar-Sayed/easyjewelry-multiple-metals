<?php

namespace Tests\Feature;

use App\Filament\Pages\GeneralSettings;
use App\Filament\Resources\Bills\Pages\ViewBill;
use App\Filament\Resources\Invoices\Pages\ViewInvoice;
use App\Filament\Resources\PurchaseReturns\Pages\EditPurchaseReturn;
use App\Filament\Resources\PurchaseReturns\Pages\ViewPurchaseReturn;
use App\Filament\Resources\SalesReturns\Pages\EditSalesReturn;
use App\Filament\Resources\SalesReturns\Pages\ViewSalesReturn;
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
 * All of that prints only in the FTA tax-invoice print, which whoever prints asks for each time with
 * ?format=fta (TaxInvoice::ftaLayout(); the "(FTA format)" buttons next to Print in both UIs). The
 * everyday print, without it, is the company's existing layout (the test_the_everyday_print_* cases);
 * the VOID stamp, the hedge vouchers and the stored data are the same either way. There is no setting.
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

        $this->actingAs($this->admin)->get('/admin/print/invoice/'.$id.'?format=fta')->assertOk()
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
        foreach (array_map(fn (string $url) => TaxInvoice::ftaUrl($url), $sheets) as $url) {
            $rcPage = $this->actingAs($this->admin)->get(sprintf($url, $rc))->assertOk();
            $rcPage->assertSee('Taxable Amount')->assertSee('Tax Invoice')->assertSee('Recipient')
                ->assertSee('TRN:', false)->assertSee(self::TRN)->assertSee('Cabinet Decision No. 127 of 2024')
                ->assertDontSee('No.(25) of 2018');

            $this->actingAs($this->admin)->get(sprintf($url, $retail))->assertOk()
                ->assertSee('Taxable Amount')->assertDontSee('Cabinet Decision No. 127 of 2024')->assertDontSee('No.(25) of 2018');
        }

        // the hedge vouchers (Classic + panel) carry the same statement under the same rule, never the
        // old "Cabinet Decesion No.(25) of 2018" text (a hedged invoice's voucher: its fixing rows)
        $this->hedge($rc);
        $this->hedge($retail);
        foreach (['/hedgevoucher?id=%d', '/admin/print/invoice/%d/hedge-voucher'] as $url) {
            $this->actingAs($this->admin)->get(sprintf($url, $rc))->assertOk()
                ->assertSee('Cabinet Decision No. 127 of 2024')->assertDontSee('Decesion')->assertDontSee('No.(25) of 2018');
            $this->actingAs($this->admin)->get(sprintf($url, $retail))->assertOk()
                ->assertDontSee('Cabinet Decision No. 127 of 2024')->assertDontSee('Decesion');
        }
        $this->assertTrue(TaxInvoice::hasReverseCharge('invoice', DB::table('tbl_invoice')->find($rc)));
        $this->assertFalse(TaxInvoice::hasReverseCharge('invoice', DB::table('tbl_invoice')->find($retail)));

        // the template designer's preview has the particulars too (sample data, no database rows)
        $this->actingAs($this->admin)->get('/admin/print/invoice-template?doc=wholesale&format=fta')->assertOk()->assertSee('Taxable Amount');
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

        $this->actingAs($this->admin)->get('/admin/print/credit-note/'.$note.'?format=fta')->assertOk()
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

        foreach (['/admin/print/bill/%d?format=fta', '/admin/print/bill/%d?layout=wholesale&format=fta', '/bill?id=%d&format=fta', '/bill?id=%d&layout=wholesale&format=fta'] as $url) {
            $this->actingAs($this->admin)->get(sprintf($url, $bill))->assertOk()
                ->assertSee('Self-Billed Tax Invoice')->assertSee('SBI-'.$bill)->assertSee('SBA-2031-07')->assertSee('Taxable Amount');
            $this->actingAs($this->admin)->get(sprintf($url, $outside))->assertOk()
                ->assertDontSee('Self-Billed Tax Invoice')->assertDontSee('Taxable Amount');
        }
    }

    // ------------------------------------------------------------------ the two prints

    /** No setting: the FTA format is chosen when printing (?format=fta), the everyday print is the default. */
    public function test_there_is_no_layout_setting(): void
    {
        $this->assertNull(DB::selectOne("SHOW COLUMNS FROM tbl_config LIKE 'print_fta_layout'"), 'the column is gone');
        $this->assertFalse(TaxInvoice::ftaLayout());

        $this->actingAs($this->admin)->get('/generalset')->assertOk()
            ->assertDontSee('print_fta_layout', false)->assertDontSee('FTA tax-invoice layout')->assertDontSee('Tax invoice print');

        Filament::setCurrentPanel(Filament::getPanel('admin'));
        Livewire::actingAs($this->admin)->test(GeneralSettings::class)
            ->assertDontSee('FTA tax-invoice layout')->assertDontSee('Tax invoice print');
    }

    /**
     * The everyday print (no ?format): every invoice sheet of both UIs prints as before the FTA tax-invoice
     * work (origin/awjb12-old-print 34d4ede): "Tax Invoice" heading, the party's TRN without a label, no tax
     * particulars, no date of supply, and on the wholesale sheet the old reverse-charge declaration.
     */
    public function test_the_everyday_print_shows_every_invoice_sheet_without_the_tax_particulars(): void
    {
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

        // the same sheet in the FTA format
        $this->actingAs($this->admin)->get('/admin/print/invoice/'.$rc.'?format=fta')->assertOk()
            ->assertSee('Taxable Amount')->assertSee('Date of Supply')->assertSee('Cabinet Decision No. 127 of 2024');

        // the hedge vouchers are a separate document: the same statement in both prints
        $this->hedge($rc);
        foreach ([false, true] as $fta) {
            foreach (['/hedgevoucher?id=%d', '/admin/print/invoice/%d/hedge-voucher'] as $url) {
                $url = sprintf($url, $rc);
                $this->actingAs($this->admin)->get($fta ? TaxInvoice::ftaUrl($url) : $url)->assertOk()
                    ->assertSee('Cabinet Decision No. 127 of 2024')->assertDontSee('Decesion');
            }
        }

        // the template designer's preview: no particulars in the everyday print
        $this->actingAs($this->admin)->get('/admin/print/invoice-template?doc=wholesale')->assertOk()->assertDontSee('Taxable Amount');
    }

    /** Each sheet links to its other print, and its Retail / Wholesale / Built-in links keep the choice. */
    public function test_a_sheet_switches_between_the_two_prints_and_keeps_the_choice_across_layouts(): void
    {
        $id = $this->invoice($this->party(['party_name' => 'Switch Buyer']), 1, [[1, 1000, 50]]);

        $this->actingAs($this->admin)->get('/admin/print/invoice/'.$id)->assertOk()
            ->assertSee('Print Tax Invoice (FTA format)')->assertSee('/admin/print/invoice/'.$id.'?layout=wholesale"', false);
        $this->actingAs($this->admin)->get('/admin/print/invoice/'.$id.'?format=fta')->assertOk()
            ->assertSee('Usual print')->assertSee('/admin/print/invoice/'.$id.'?layout=wholesale&amp;format=fta', false);
        $this->actingAs($this->admin)->get('/admin/print/invoice/'.$id.'?layout=wholesale&format=fta')->assertOk()
            ->assertSee('Taxable Amount')->assertSee('/admin/print/invoice/'.$id.'?format=fta', false);
        $this->actingAs($this->admin)->get('/invoice?id='.$id)->assertOk()->assertSee('Print Tax Invoice (FTA format)');
        $this->actingAs($this->admin)->get('/invoice?id='.$id.'&format=fta')->assertOk()
            ->assertSee('Usual print')->assertSee('/invoice?id='.$id.'&amp;layout=wholesale&amp;format=fta', false);

        // a sales return reached through /invoice?type=2 keeps the choice to its credit note
        $note = $this->salesReturn($this->party(['party_name' => 'Return Buyer']), $id, 1, 500, 25);
        $this->actingAs($this->admin)->get('/invoice?id='.$note.'&type=2&format=fta')
            ->assertRedirect(route('admin.print.credit-note', ['id' => $note, 'format' => 'fta']));
        $this->actingAs($this->admin)->get('/admin/print/invoice/'.$note.'?type=2')
            ->assertRedirect(route('admin.print.credit-note', ['id' => $note]));
    }

    /** The two buttons on the view pages of both UIs, each opening its own print. */
    public function test_the_view_pages_offer_both_prints(): void
    {
        $party = $this->party(['party_name' => 'Button Buyer']);
        $invoice = $this->invoice($party, 1, [[1, 1000, 50]]);
        $note = $this->salesReturn($party, $invoice, 1, 500, 25);

        // Classic viewinvoice / viewinvoice1: Print + Print Tax Invoice (FTA format)
        foreach (['/viewinvoice?id=', '/viewinvoice1?id='] as $page) {
            $this->actingAs($this->admin)->get($page.$invoice)->assertOk()
                ->assertSee('href="'.url('/invoice?id='.$invoice).'"', false)
                ->assertSee('href="'.url('/invoice?id='.$invoice).'&amp;format=fta"', false)
                ->assertSee('Print Tax Invoice (FTA format)')->assertSee(TaxInvoice::FTA_PRINT_TOOLTIP);
        }
        $this->actingAs($this->admin)->get('/invoice?id='.$invoice)->assertOk()->assertDontSee('Taxable Amount');
        $this->actingAs($this->admin)->get('/invoice?id='.$invoice.'&format=fta')->assertOk()->assertSee('Taxable Amount');

        // Classic viewsalesreturn: Print Credit Note + Print Tax Credit Note (FTA format)
        $this->actingAs($this->admin)->get('/viewsalesreturn?id='.$note)->assertOk()
            ->assertSee('Print Credit Note')->assertSee('Print Tax Credit Note (FTA format)')
            ->assertSee(url('/admin/print/credit-note/'.$note).'?format=fta', false);
        $this->actingAs($this->admin)->get('/admin/print/credit-note/'.$note)->assertOk()->assertDontSee('Corrected value');
        $this->actingAs($this->admin)->get('/admin/print/credit-note/'.$note.'?format=fta')->assertOk()->assertSee('Corrected value');

        // the panel's view pages and list rows
        Filament::setCurrentPanel(Filament::getPanel('admin'));
        $this->actingAs($this->admin);
        Livewire::test(ViewInvoice::class, ['record' => $invoice])
            ->assertActionVisible('print')->assertActionHasUrl('print', url('/admin/print/invoice/'.$invoice))
            ->assertActionVisible('printFta')->assertActionHasLabel('printFta', 'Print Tax Invoice (FTA format)')
            ->assertActionHasUrl('printFta', url('/admin/print/invoice/'.$invoice).'?format=fta');
        Livewire::test(ViewSalesReturn::class, ['record' => $note])
            ->assertActionHasLabel('printFta', 'Print Tax Credit Note (FTA format)')
            ->assertActionHasUrl('printFta', url('/admin/print/credit-note/'.$note).'?format=fta');
        Livewire::test(EditSalesReturn::class, ['record' => $note])
            ->assertActionHasUrl('print', url('/admin/print/credit-note/'.$note))
            ->assertActionHasUrl('printFta', url('/admin/print/credit-note/'.$note).'?format=fta');

        // a tax-free invoice prints neither
        $taxFree = $this->invoice($party, 2, [[1, 1000, 0]]);
        Livewire::test(ViewInvoice::class, ['record' => $taxFree])->assertActionDisabled('print')->assertActionDisabled('printFta');
    }

    /** The self-billed choice only for a bill under a self-billing agreement; the debit-note choice on a purchase return. */
    public function test_the_self_billed_and_debit_note_prints_are_offered_only_where_they_apply(): void
    {
        $supplier = $this->party(['party_name' => 'Karat Refinery LLC', 'type' => 2, 'trn' => self::TRN, 'vat_registered' => 1,
            'self_billing_ref' => 'SBA-2031-07', 'self_billing_from' => '2031-01-01', 'self_billing_to' => '2031-12-31']);
        $bill = $this->bill($supplier, '2031-06-15');
        $plain = $this->bill($supplier, '2032-02-01'); // outside the agreement

        foreach (['/viewbill?id=', '/viewbillwholesale?id='] as $page) {
            $this->actingAs($this->admin)->get($page.$bill)->assertOk()->assertSee('Print Self-Billed Tax Invoice')->assertSee('format=fta', false);
            $this->actingAs($this->admin)->get($page.$plain)->assertOk()->assertSee('fa-print', false)->assertDontSee('Print Self-Billed Tax Invoice');
        }
        $this->actingAs($this->admin)->get('/bill?id='.$bill)->assertOk()->assertDontSee('SBI-'.$bill)->assertSee('Print Self-Billed Tax Invoice');
        $this->actingAs($this->admin)->get('/bill?id='.$plain)->assertOk()->assertDontSee('Print Self-Billed Tax Invoice');

        Filament::setCurrentPanel(Filament::getPanel('admin'));
        $this->actingAs($this->admin);
        Livewire::test(ViewBill::class, ['record' => $bill])->assertActionVisible('print')
            ->assertActionVisible('printFta')->assertActionHasLabel('printFta', 'Print Self-Billed Tax Invoice')
            ->assertActionHasUrl('printFta', url('/admin/print/bill/'.$bill).'?format=fta');
        Livewire::test(ViewBill::class, ['record' => $plain])->assertActionVisible('print')->assertActionHidden('printFta');

        $return = $this->row('tbl_purchase_return', [
            'purchasereturntype' => 2, 'purchasereturntax' => 1, 'original_bill_id' => $bill, 'reason' => ReturnNote::PURCHASE_REASONS[0],
            'date' => self::DATE, 'party' => $supplier, 'currency' => 1, 'exchangerate' => 1,
            'subtotal' => 500, 'vat' => 25, 'total' => 525, 'subtotalmaking' => 0, 'totalmaking' => 0, 'branch' => $this->branch,
        ]);
        $this->row('tbl_purchase_return_details', [
            'purchasereturn_id' => $return, 'item_id' => $this->item, 'description' => 'Gold bar', 'quantity' => 1, 'gweight' => 10, 'pweight' => 9.99,
            'subtotal' => 500, 'totalmaking' => 0, 'vat' => 25, 'total' => 525, 'branch' => $this->branch,
        ]);
        $this->actingAs($this->admin)->get('/viewpurchasereturn?id='.$return)->assertOk()
            ->assertSee('Print Debit Note')->assertSee('Print Tax Debit Note (FTA format)');
        Livewire::test(ViewPurchaseReturn::class, ['record' => $return])
            ->assertActionHasLabel('printFta', 'Print Tax Debit Note (FTA format)')
            ->assertActionHasUrl('printFta', url('/admin/print/debit-note/'.$return).'?format=fta');
        Livewire::test(EditPurchaseReturn::class, ['record' => $return])
            ->assertActionHasUrl('printFta', url('/admin/print/debit-note/'.$return).'?format=fta');
        $this->actingAs($this->admin)->get('/admin/print/debit-note/'.$return)->assertOk()->assertDontSee('Corrected value');
        $this->actingAs($this->admin)->get('/admin/print/debit-note/'.$return.'?format=fta')->assertOk()->assertSee('Corrected value');
        $this->actingAs($this->admin)->get('/bill?id='.$return.'&type=2&format=fta')
            ->assertRedirect(route('admin.print.debit-note', ['id' => $return, 'format' => 'fta']));
    }

    /** A voided document prints VOID in both prints, panel and Classic alike. */
    public function test_the_void_stamp_prints_in_both_prints(): void
    {
        $id = $this->invoice($this->party(['party_name' => 'Voided Buyer']), 1, [[1, 0, 0]]);
        DB::table('tbl_invoice')->where('id', $id)->update(['voided_at' => now(), 'voided_by' => $this->admin->userid, 'void_reason' => 'Entered twice']);

        foreach (['', 'format=fta'] as $format) {
            $this->actingAs($this->admin)->get('/admin/print/invoice/'.$id.($format ? '?'.$format : ''))->assertOk()
                ->assertSee('ej-void-stamp', false)->assertSee('Entered twice');
        }
    }

    /** The Classic print pages (/invoice, /invoice1, /invoice2, wholesale, /bill) say VOID too, in both prints. */
    public function test_a_voided_document_prints_void_on_the_classic_print_pages(): void
    {
        $id = $this->invoice($this->party(['party_name' => 'Voided Buyer']), 1, [[1, 0, 0]]);
        $live = $this->invoice($this->party(['party_name' => 'Live Buyer']), 1, [[1, 1000, 50]]);
        DB::table('tbl_invoice')->where('id', $id)->update(['voided_at' => now(), 'voided_by' => $this->admin->userid, 'void_reason' => 'Entered twice']);
        $bill = $this->bill($this->party(['party_name' => 'Voided Supplier', 'type' => 2]), self::DATE);
        DB::table('tbl_bill')->where('id', $bill)->update(['voided_at' => now(), 'voided_by' => $this->admin->userid, 'void_reason' => 'Supplier cancelled']);

        foreach (['', '&format=fta'] as $format) {
            foreach (['/invoice?id=%d', '/invoice1?id=%d', '/invoice2?id=%d', '/invoice?id=%d&layout=wholesale'] as $url) {
                $this->actingAs($this->admin)->get(sprintf($url, $id).$format)->assertOk()
                    ->assertSee('ej-void-stamp', false)->assertSee('Entered twice');
                $this->actingAs($this->admin)->get(sprintf($url, $live).$format)->assertOk()->assertDontSee('ej-void-stamp', false);
            }
            foreach (['/bill?id=%d', '/bill?id=%d&layout=wholesale'] as $url) {
                $this->actingAs($this->admin)->get(sprintf($url, $bill).$format)->assertOk()
                    ->assertSee('ej-void-stamp', false)->assertSee('Supplier cancelled');
            }
        }
    }

    /** The everyday print: the credit note without the correction block, a self-billed bill as a plain bill. */
    public function test_the_everyday_print_shows_credit_notes_and_bills_as_before(): void
    {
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
            // the sheet offers its other print ("Print Self-Billed Tax Invoice"), but is itself a plain bill
            $page = $this->actingAs($this->admin)->get(sprintf($url, $bill))->assertOk()
                ->assertDontSee('SBI-'.$bill)->assertDontSee('SBA-2031-07')->assertDontSee('Taxable Amount')->assertSee('Print Self-Billed Tax Invoice');
            $this->assertSame(1, substr_count($page->getContent(), 'Self-Billed Tax Invoice'), 'only the switch names it');
        }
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
    /** Hedge an invoice: the hedge vouchers print its fixing rows (App\Support\DocumentHedgeVoucher, since 2026-11-29). */
    private function hedge(int $invoice): void
    {
        $row = DB::table('tbl_invoice')->where('id', $invoice)->first();
        DB::table('tbl_invoice')->where('id', $invoice)->update(['invoicehedgetype' => 1]);
        $this->row('tbl_fix_metal', ['type' => 0, 'party' => $row->party, 'pweight' => 4.58, 'amount' => (float) $row->subtotal, 'metalozrate' => 2000,
            'metalgrate' => 236.15, 'metalexchangerate' => 3.6725, 'date' => $row->date, 'currency' => 1, 'exchangerate' => 1, 'memo' => 'Invoice #'.$invoice,
            'fixingrefnumber' => 'Invoice #'.$invoice, 'branch' => $row->branch, 'invoice_id' => $invoice]);
    }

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

<?php

namespace Tests\Feature;

use App\Models\Role;
use App\Models\User;
use App\Services\SiteConfig;
use Illuminate\Foundation\Http\Middleware\VerifyCsrfToken;
use Illuminate\Support\Facades\DB;
use Tests\Concerns\InsertsLegacyRows;
use Tests\TestCase;

/**
 * FTA plan F19: the classic invoice pages check the post and work the lines and totals out again on the
 * server (App\Support\ClassicInvoiceInput) — a VAT the browser left out or changed is not stored.
 * Unfix lines (Rate (Ounce) 0): the subtotal is the making, VAT 5 % on taxable items.
 *
 *   APP_ENV=testing vendor/bin/phpunit --no-configuration tests/Feature/FtaClassicInvoiceInputTest.php
 */
class FtaClassicInvoiceInputTest extends TestCase
{
    use InsertsLegacyRows;

    private int $home;

    private int $item;

    private int $party;

    private int $salesman;

    protected function setUp(): void
    {
        parent::setUp();

        DB::beginTransaction();
        $this->withoutMiddleware(VerifyCsrfToken::class);
        $this->actingAs(User::where('role', Role::ADMIN)->firstOrFail());

        DB::table('tbl_config')->where('id', 1)->update(['vat_rate' => 5, 'amount_accuracy' => 2, 'weight_accuracy' => 3]);
        app(SiteConfig::class)->refresh();

        $this->home = (int) DB::table('tbl_branch')->orderBy('id')->value('id');
        DB::table('tbl_invoice_number')->update(['branch_'.$this->home => (int) DB::table('tbl_invoice')->max('id') + 1]);
        $this->item = $this->row('tbl_item', ['karat' => '', 'item_code' => 'CIV-CHAIN', 'description' => 'CIV chain', 'standard_purity' => 0.916, 'actual_purity' => 0.916, 'barcodeable' => 2, 'taxable' => 1]);
        $this->party = (int) DB::table('tbl_party')->where('branch', $this->home)->where('currency', 1)->orderBy('id')->value('id');
        $this->salesman = $this->row('tbl_salesman', ['name' => 'CIV Salesman', 'branch' => $this->home, 'active' => 1]);
    }

    protected function tearDown(): void
    {
        DB::rollBack();
        app(SiteConfig::class)->refresh();

        parent::tearDown();
    }

    /** One non-barcode line of 10 g; $line overrides the posted line figures, $extra the header. */
    private function form(array $line = [], array $extra = []): array
    {
        $line += ['subtotal' => 1000, 'vat' => 50, 'total' => 1050, 'totalmaking' => 1000, 'unitmaking' => 100];

        return $extra + [
            'savecreateinvoice' => '', 'createinvoicebranch' => $this->home, 'date' => date('d/m/Y'), 'party' => $this->party, 'currency' => 1,
            'exchangeratecreateinvoice' => 1, 'metalozrate' => 0, 'metalgrate' => 0, 'metalexchangerate' => 0,
            'invoicetype' => 1, 'invoicehedgetype' => 2, 'invoicetax' => 1, 'invoiceterm' => 1, 'invoicesalesman' => $this->salesman,
            'item_id' => [$this->item], 'productdetailsid' => [0], 'productbarcodeable' => [2], 'productdesc' => ['CIV chain'],
            'productpurity' => [0.916], 'productqty' => [1], 'productgweight' => [10], 'productpweight' => [9.16],
            'productunitmaking' => [$line['unitmaking']], 'producttotalmaking' => [$line['totalmaking']], 'productsubtotal' => [$line['subtotal']],
            'productvat' => [$line['vat']], 'producttotal' => [$line['total']],
            'subtotalamountshow' => $line['subtotal'], 'vatamountshow' => $line['vat'], 'totalamountshow' => $line['total'], 'roundingamount' => 0,
            'totalquantityshow' => 1, 'totalgweightshow' => 10, 'totalpweightshow' => 9.16,
        ];
    }

    private function newest(): ?object
    {
        return DB::table('tbl_invoice')->where('party', $this->party)->orderByDesc('id')->first();
    }

    public function test_the_vat_is_worked_out_on_the_server(): void
    {
        $before = (int) DB::table('tbl_invoice')->max('id');

        // the browser sent no VAT on a taxable line of a taxable invoice
        $this->post('/createinvoice?branch='.$this->home, $this->form(['vat' => 0, 'total' => 1000]))->assertRedirect();
        $invoice = $this->newest();
        $this->assertGreaterThan($before, (int) $invoice->id);
        $this->assertSame([1000.0, 50.0, 1050.0], [(float) $invoice->subtotal, (float) $invoice->vat, (float) $invoice->total]);
        $line = DB::table('tbl_invoice_details')->where('invoice_id', $invoice->id)->first();
        $this->assertSame([1000.0, 50.0, 1050.0, 1000.0], [(float) $line->subtotal, (float) $line->vat, (float) $line->total, (float) $line->totalmaking]);

        // honest figures are stored as they were posted
        $this->post('/createinvoice?branch='.$this->home, $this->form())->assertRedirect();
        $this->assertSame([1000.0, 50.0, 1050.0], [(float) $this->newest()->subtotal, (float) $this->newest()->vat, (float) $this->newest()->total]);

        // a tax-free invoice carries no VAT, whatever the browser says
        $this->post('/createinvoice?branch='.$this->home, $this->form([], ['invoicetax' => 2]))->assertRedirect();
        $this->assertSame([0.0, 1000.0], [(float) $this->newest()->vat, (float) $this->newest()->total]);
    }

    public function test_a_bad_post_saves_nothing_and_says_why(): void
    {
        $before = (int) DB::table('tbl_invoice')->max('id');
        $cases = [
            'Choose the party' => ['party' => 0],
            'Enter the date' => ['date' => '31/31/2026'],
            'Add at least one line' => ['item_id' => []],
            'is not a number' => ['productqty' => ['abc']],
            // the field's label, never its internal name ("the gweight")
            'Line 1: the gross weight cannot be negative.' => ['productgweight' => [-5]],
            '"abc" is not a number (pure weight)' => ['productpweight' => ['abc']],
            '"x" is not a number (rate per ounce)' => ['metalozrate' => 'x'],
            'exchange rate must be above 0' => ['exchangeratecreateinvoice' => 0],
            'invoice type' => ['invoicetax' => 7],
        ];
        foreach ($cases as $message => $extra) {
            $this->post('/createinvoice?branch='.$this->home, array_merge($this->form(), $extra))
                ->assertRedirect()->assertSessionHas('swal', fn ($swal) => str_contains($swal['text'], $message));
        }
        $this->assertSame($before, (int) DB::table('tbl_invoice')->max('id'), 'nothing was saved');
    }

    public function test_editing_and_the_wholesale_page_are_worked_out_too(): void
    {
        $this->post('/createinvoice?branch='.$this->home, $this->form())->assertRedirect();
        $invoice = $this->newest();

        // the edit page: a VAT changed by hand in the browser is put right
        $edit = $this->form(['vat' => 10, 'total' => 1010]);
        $edit = ['saveeditinvoice' => '', 'editinvoicebranch' => $this->home, 'exchangerateeditinvoice' => 1, 'credit' => 0] + array_diff_key($edit, array_flip(['savecreateinvoice', 'createinvoicebranch', 'exchangeratecreateinvoice']));
        $this->post('/editinvoice?id='.$invoice->id, $edit)->assertRedirect();
        $this->assertSame([50.0, 1050.0], [(float) DB::table('tbl_invoice')->where('id', $invoice->id)->value('vat'), (float) DB::table('tbl_invoice')->where('id', $invoice->id)->value('total')]);

        // wholesale: VAT on the making only (making 100, metal not valued), never the posted 0
        $wholesale = $this->form(['subtotal' => 100, 'vat' => 0, 'total' => 100, 'totalmaking' => 100, 'unitmaking' => 10]);
        $wholesale['invoicenumber'] = (int) DB::table('tbl_invoice_number')->value('branch_'.$this->home);
        $this->post('/createinvoicewholesale', $wholesale)->assertRedirect();
        $this->assertSame([100.0, 5.0, 105.0], [(float) $this->newest()->subtotal, (float) $this->newest()->vat, (float) $this->newest()->total]);
    }
}

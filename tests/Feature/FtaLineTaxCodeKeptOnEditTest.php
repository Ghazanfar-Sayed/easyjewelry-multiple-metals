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
 * FTA plan R1.1 follow-up: Edit Invoice 1 / Edit Invoice 2 (Classic) have no "Line tax codes" control,
 * but their save re-creates the invoice lines. A line's tax code override (code, rate, flag, reason) is
 * kept (App\Support\TaxCodeOverride::keepExisting()); one no line takes any more is dropped and the audit
 * log says so.
 *
 *   APP_ENV=testing vendor/bin/phpunit --no-configuration tests/Feature/FtaLineTaxCodeKeptOnEditTest.php
 */
class FtaLineTaxCodeKeptOnEditTest extends TestCase
{
    use InsertsLegacyRows;

    private const DATE = '15/03/2032';

    private int $home;

    private int $item;

    private int $other;

    private int $party;

    private int $salesman;

    protected function setUp(): void
    {
        parent::setUp();

        DB::beginTransaction();
        $this->withoutMiddleware(VerifyCsrfToken::class);
        $this->actingAs(User::where('role', Role::ADMIN)->firstOrFail());

        DB::table('tbl_config')->where('id', 1)->update(['vat_rate' => 5, 'amount_accuracy' => 2, 'weight_accuracy' => 3, 'closing_date' => null]);
        DB::table('tbl_branch')->update(['closing_date' => null]);
        app(SiteConfig::class)->refresh();

        $this->home = (int) DB::table('tbl_branch')->orderBy('id')->value('id');
        DB::table('tbl_invoice_number')->update(['branch_'.$this->home => (int) DB::table('tbl_invoice')->max('id') + 1]);
        $this->item = $this->row('tbl_item', ['karat' => '', 'item_code' => 'LTK-CHAIN', 'description' => 'LTK chain', 'standard_purity' => 0.916, 'actual_purity' => 0.916, 'barcodeable' => 2, 'taxable' => 1]);
        $this->other = $this->row('tbl_item', ['karat' => '', 'item_code' => 'LTK-RING', 'description' => 'LTK ring', 'standard_purity' => 0.916, 'actual_purity' => 0.916, 'barcodeable' => 2, 'taxable' => 1]);
        $this->party = $this->row('tbl_party', ['party_name' => 'LTK Customer', 'type' => 1, 'contact_number' => 'LTK-'.uniqid(), 'currency' => 1, 'branch' => $this->home, 'country' => 'AE']);
        $this->salesman = $this->row('tbl_salesman', ['name' => 'LTK Salesman', 'branch' => $this->home, 'active' => 1]);
    }

    protected function tearDown(): void
    {
        DB::rollBack();
        app(SiteConfig::class)->refresh();

        parent::tearDown();
    }

    /** Two unfix lines of 1000 making each (the browser says 5 % VAT on both). */
    private function lines(array $items = []): array
    {
        $items = $items ?: [$this->item, $this->item];

        return [
            'date' => self::DATE, 'party' => $this->party, 'currency' => 1,
            'metalozrate' => 0, 'metalgrate' => 0, 'metalexchangerate' => 0,
            'invoicetype' => 1, 'invoicehedgetype' => 2, 'invoicetax' => 1, 'invoiceterm' => 1, 'invoicesalesman' => $this->salesman,
            'item_id' => $items, 'productdetailsid' => [0, 0], 'productbarcodeable' => [2, 2], 'productdesc' => ['LTK one', 'LTK two'],
            'productpurity' => [0.916, 0.916], 'productqty' => [1, 1], 'productgweight' => [10, 10], 'productpweight' => [9.16, 9.16],
            'productunitmaking' => [100, 100], 'producttotalmaking' => [1000, 1000], 'productsubtotal' => [1000, 1000],
            'productvat' => [50, 50], 'producttotal' => [1050, 1050],
            'subtotalamountshow' => 2000, 'vatamountshow' => 100, 'totalamountshow' => 2100, 'roundingamount' => 0,
            'totalquantityshow' => 2, 'totalgweightshow' => 20, 'totalpweightshow' => 18.32,
        ];
    }

    /** An invoice whose second line was given ZR with a reason (Classic Create Invoice). */
    private function invoiceWithOverride(array $items = []): int
    {
        $this->post('/createinvoice?branch='.$this->home, [
            'savecreateinvoice' => '', 'createinvoicebranch' => $this->home, 'exchangeratecreateinvoice' => 1,
            'line_tax_code' => ['', 'ZR'], 'line_tax_reason' => ['', 'Exported under customs'],
        ] + $this->lines($items))->assertRedirect();

        $id = (int) DB::table('tbl_invoice')->where('party', $this->party)->max('id');
        $this->assertSame([['SR', 0], ['ZR', 1]], $this->codes($id));

        return $id;
    }

    /** [vat_code, vat_code_override] of every line. */
    private function codes(int $id): array
    {
        return DB::table('tbl_invoice_details')->where('invoice_id', $id)->orderBy('id')->get()
            ->map(fn ($l) => [$l->vat_code, (int) $l->vat_code_override])->all();
    }

    private function edit(string $page, int $id, array $extra = []): void
    {
        $this->get('/'.$page.'?id='.$id)->assertOk();
        $this->post('/'.$page.'?id='.$id, $extra + ['saveeditinvoice' => '', 'editinvoicebranch' => $this->home, 'exchangerateeditinvoice' => 1, 'credit' => 0] + $this->lines())
            ->assertRedirect('/invoice?id='.$id);
    }

    public function test_edit_invoice_1_and_2_keep_a_line_override(): void
    {
        $id = $this->invoiceWithOverride();

        foreach (['editinvoice1', 'editinvoice2'] as $page) {
            // the page has no tax code control: whatever the browser posts for it is ignored
            $this->edit($page, $id, ['line_tax_code' => ['SR', ''], 'line_tax_reason' => ['Posted by hand', '']]);

            $lines = DB::table('tbl_invoice_details')->where('invoice_id', $id)->orderBy('id')->get();
            $this->assertCount(2, $lines, $page);
            [$first, $second] = $lines->all();
            $this->assertSame(['SR', 0, null, 50.0], [$first->vat_code, (int) $first->vat_code_override, $first->vat_code_reason, (float) $first->vat], $page);
            $this->assertSame(['ZR', 1, 'Exported under customs', 0.0, 0.0, 1000.0], [$second->vat_code, (int) $second->vat_code_override, $second->vat_code_reason, (float) $second->vat_rate, (float) $second->vat, (float) $second->total], $page);

            // the VAT follows the kept code, not the 50 the browser posted
            $invoice = DB::table('tbl_invoice')->where('id', $id)->first();
            $this->assertSame([2000.0, 50.0, 2050.0], [(float) $invoice->subtotal, (float) $invoice->vat, (float) $invoice->total], $page);
            $this->assertEqualsWithDelta(2050.0, (float) $invoice->totalmaking, 0.001, $page);
        }
    }

    public function test_an_override_no_line_takes_is_dropped_and_audited(): void
    {
        $id = $this->invoiceWithOverride([$this->item, $this->other]);

        // the ring line is now a second chain line: the override cannot follow it
        $this->edit('editinvoice1', $id, $this->lines([$this->item, $this->item]));

        $this->assertSame([['SR', 0], ['SR', 0]], $this->codes($id));
        $this->assertEqualsWithDelta(100.0, (float) DB::table('tbl_invoice')->where('id', $id)->value('vat'), 0.001);

        $audit = DB::table('tbl_invoice_audit')->where('invoice_id', $id)->where('action', 'Edited')->orderByDesc('id')->first();
        $this->assertNotNull($audit);
        $this->assertStringContainsString('tax code override dropped, the rules decide the line now: LTK-RING ZR (Exported under customs)', $audit->summary);
    }

    public function test_an_sr_override_is_dropped_when_the_invoice_turns_tax_free(): void
    {
        $this->post('/createinvoice?branch='.$this->home, [
            'savecreateinvoice' => '', 'createinvoicebranch' => $this->home, 'exchangeratecreateinvoice' => 1,
            'line_tax_code' => ['SR', ''], 'line_tax_reason' => ['Standard by ruling', ''],
        ] + $this->lines())->assertRedirect();
        $id = (int) DB::table('tbl_invoice')->where('party', $this->party)->max('id');
        $this->assertSame(1, (int) DB::table('tbl_invoice_details')->where('invoice_id', $id)->orderBy('id')->value('vat_code_override'));

        $this->edit('editinvoice2', $id, ['invoicetax' => 2]);

        $this->assertSame(0, (int) DB::table('tbl_invoice_details')->where('invoice_id', $id)->where('vat_code_override', 1)->count());
        $this->assertEqualsWithDelta(0.0, (float) DB::table('tbl_invoice')->where('id', $id)->value('vat'), 0.001);
        $audit = DB::table('tbl_invoice_audit')->where('invoice_id', $id)->where('action', 'Edited')->orderByDesc('id')->first();
        $this->assertStringContainsString('tax code override dropped', $audit->summary);
    }
}

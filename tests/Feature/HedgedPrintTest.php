<?php

namespace Tests\Feature;

use App\Models\User;
use App\Services\SiteConfig;
use App\Support\ClosingDate;
use App\Support\HedgePrint;
use App\Support\InvoiceTemplate;
use Illuminate\Support\Facades\DB;
use Tests\Concerns\InsertsLegacyRows;
use Tests\TestCase;

/**
 * The print of a hedged Unfix bill / invoice matches the party ledger: the hedge (tbl_fix_metal raised
 * with the document) turns the document's grams into money, so the party is credited / debited
 * making + fixing amount and 0 g, the type says "— Hedged" and one line says at which rate.
 * Un-hedged Unfix and Fix documents print as before. Classic and Filament, the invoice template too.
 */
class HedgedPrintTest extends TestCase
{
    use InsertsLegacyRows;

    private const OZ = 4232.9206;

    private const FX = 3.674;

    private int $supplier;

    private int $customer;

    private int $item;

    protected function setUp(): void
    {
        parent::setUp();

        DB::beginTransaction();
        DB::table('tbl_config')->where('id', 1)->update(['usd_aed_rate' => self::FX, 'amount_accuracy' => 2, 'weight_accuracy' => 3]);
        app(SiteConfig::class)->refresh();
        InvoiceTemplate::flush();
        ClosingDate::instance()->refresh();

        $this->actingAs(User::where('role', 1)->firstOrFail());
        $this->supplier = $this->row('tbl_party', ['party_name' => 'Hedge Supplier', 'type' => 2, 'contact_number' => '0614', 'currency' => 1, 'branch' => 1]);
        $this->customer = $this->row('tbl_party', ['party_name' => 'Hedge Customer', 'type' => 1, 'contact_number' => '0514', 'currency' => 1, 'branch' => 1]);
        $this->item = $this->row('tbl_item', ['item_code' => 'HEDGE-MIX', 'description' => 'Mix', 'barcodeable' => 2, 'taxable' => 1, 'standard_purity' => 0.92, 'actual_purity' => 0.92]);
    }

    protected function tearDown(): void
    {
        DB::rollBack();
        app(SiteConfig::class)->refresh();
        InvoiceTemplate::flush();
        ClosingDate::instance()->refresh();

        parent::tearDown();
    }

    /** Demo Bill #1: Unfix, 1,000 g pure at 500 AED/g = 500,000 metal + 20,000 making, VAT 0. */
    private function bill(int $hedge): array
    {
        $id = $this->row('tbl_bill', ['billtype' => 1, 'billhedgetype' => $hedge, 'billtax' => 2, 'date' => '2026-11-28', 'party' => $this->supplier, 'currency' => 1, 'exchangerate' => 1,
            'metalozrate' => self::OZ, 'metalgrate' => 500, 'metalexchangerate' => self::FX,
            'totalquantity' => 1, 'totalgweight' => 1086.956, 'totalpweight' => 1000, 'subtotal' => 520000, 'vat' => 0, 'total' => 520000,
            'subtotalmaking' => 20000, 'totalmaking' => 20000, 'roundoff' => 0, 'branch' => 1, 'billrefnumber' => 'HEDGE-1']);
        $this->row('tbl_bill_details', ['bill_id' => $id, 'item_id' => $this->item, 'description' => 'Mix 22K', 'quantity' => 1, 'gweight' => 1086.956, 'purity' => 0.92,
            'pweight' => 1000, 'unitmaking' => 18.4, 'subtotal' => 520000, 'vat' => 0, 'total' => 520000, 'totalmaking' => 20000, 'branch' => 1, 'vat_code' => 'ZR', 'vat_rate' => 0]);
        $fixing = $hedge === 1 ? $this->fixing(0, ['bill_id' => $id, 'party' => $this->supplier]) : null;

        return [$id, $fixing];
    }

    private function invoice(int $hedge): array
    {
        $id = $this->row('tbl_invoice', ['invoicetype' => 1, 'invoicehedgetype' => $hedge, 'invoicetax' => 2, 'date' => '2026-11-28', 'party' => $this->customer, 'currency' => 1, 'exchangerate' => 1,
            'metalozrate' => self::OZ, 'metalgrate' => 500, 'metalexchangerate' => self::FX,
            'totalquantity' => 1, 'totalgweight' => 1086.956, 'totalpweight' => 1000, 'subtotal' => 520000, 'vat' => 0, 'total' => 520000,
            'subtotalmaking' => 20000, 'totalmaking' => 20000, 'roundoff' => 0, 'branch' => 1, 'invoicerefnumber' => 'HEDGE-INV']);
        $this->row('tbl_invoice_details', ['invoice_id' => $id, 'item_id' => $this->item, 'item_details_id' => 0, 'description' => 'Mix 22K', 'quantity' => 1,
            'gweight' => 1086.956, 'purity' => 0.92, 'pweight' => 1000, 'unitmaking' => 18.4, 'subtotal' => 520000, 'vat' => 0, 'total' => 520000, 'totalmaking' => 20000,
            'branch' => 1, 'vat_code' => 'ZR', 'vat_rate' => 0]);
        $fixing = $hedge === 1 ? $this->fixing(1, ['invoice_id' => $id, 'party' => $this->customer]) : null;

        return [$id, $fixing];
    }

    private function fixing(int $type, array $link): int
    {
        return $this->row('tbl_fix_metal', $link + ['type' => $type, 'fixingrefnumber' => 'Hedge', 'metalozrate' => self::OZ, 'metalgrate' => 500, 'metalexchangerate' => self::FX,
            'date' => '2026-11-28', 'currency' => 1, 'exchangerate' => 1, 'memo' => 'Hedge', 'pweight' => 1000, 'amount' => 500000, 'branch' => 1]);
    }

    private function html(string $url): string
    {
        return $this->get($url)->assertOk()->getContent();
    }

    private function assertHedged(string $html, string $url, string $side, string $metal, int $fixing, string $type): void
    {
        $this->assertStringContainsString($type.' — Hedged', $html, $url);
        $this->assertMatchesRegularExpression('~'.$side.' AED\s*</strong></td>\s*<td[^>]*>520,000.00</td>\s*<td[^>]*>Five Hundred Twenty Thousand</td>~', $html, $url);
        $this->assertMatchesRegularExpression('~'.preg_quote($metal, '~').'</strong></td>\s*<td[^>]*>0.000</td>~', $html, $url);
        $this->assertMatchesRegularExpression('~Hedged at \$ 4,232.92/Oz, AED 500.00/g \((<a [^>]*>)?Fixing #'.$fixing.'(</a>)?\)~', $html, $url);
    }

    public function test_the_helper_works_out_the_ledger_figures(): void
    {
        [$id] = $this->bill(1);
        $hedge = HedgePrint::for('bill', DB::table('tbl_bill')->find($id));
        $this->assertSame(520000.0, $hedge->money);
        $this->assertSame(0.0, $hedge->grams);
        // the same figures as the supplier's ledger balance (owed 520,000 and no grams)
        \App\Support\BalanceCache::flush();
        $ledger = fetchpartbal($this->supplier);
        $this->assertEqualsWithDelta(0.0, (float) $ledger[1], 0.0005);
        $this->assertEqualsWithDelta(-520000.0, (float) $ledger[2], 0.005);

        [$plain] = $this->bill(2);
        $this->assertNull(HedgePrint::for('bill', DB::table('tbl_bill')->find($plain)));

        // a fixing saved the wrong way round (ej:hedge-audit) counts against, as in the ledger
        [$wrong, $fixing] = $this->bill(1);
        DB::table('tbl_fix_metal')->where('id', $fixing)->update(['type' => 1]);
        $hedge = HedgePrint::for('bill', DB::table('tbl_bill')->find($wrong));
        $this->assertSame(-480000.0, $hedge->money);
        $this->assertSame(2000.0, $hedge->grams);
    }

    public function test_a_hedged_unfix_bill_prints_the_ledger_figures_in_both_uis(): void
    {
        [$id, $fixing] = $this->bill(1);

        foreach (['/bill?id='.$id, '/bill?id='.$id.'&layout=wholesale', '/admin/print/bill/'.$id, '/admin/print/bill/'.$id.'?layout=wholesale'] as $url) {
            $html = $this->html($url);
            $this->assertHedged($html, $url, 'Credited', 'Credited Metal (g)', $fixing, 'Purchase Voucher Unfix');
            $this->assertStringNotContainsString('Twenty Thousand</td>', str_replace('Five Hundred Twenty Thousand</td>', '', $html), $url);
        }
        // the fixing number links to the fixing in each UI
        $this->assertStringContainsString('viewfixing?id='.$fixing, $this->html('/bill?id='.$id));
        $this->assertStringContainsString('/admin/fix-metals/'.$fixing, $this->html('/admin/print/bill/'.$id));
    }

    public function test_an_unhedged_unfix_bill_prints_as_before(): void
    {
        [$id] = $this->bill(2);

        foreach (['/bill?id='.$id, '/bill?id='.$id.'&layout=wholesale', '/admin/print/bill/'.$id, '/admin/print/bill/'.$id.'?layout=wholesale'] as $url) {
            $html = $this->html($url);
            $this->assertStringNotContainsString('Hedged', $html, $url);
            $this->assertMatchesRegularExpression('~Credited AED\s*</strong></td>\s*<td[^>]*>20,000.00</td>\s*<td[^>]*>Twenty Thousand</td>~', $html, $url);
            $this->assertMatchesRegularExpression('~Credited Metal \(g\)</strong></td>\s*<td[^>]*>1,000.000</td>\s*<td[^>]*>One Thousand</td>~', $html, $url);
        }
    }

    public function test_a_hedged_unfix_invoice_is_debited_the_ledger_figures_in_both_uis(): void
    {
        [$id, $fixing] = $this->invoice(1);

        foreach (['/invoice?id='.$id.'&layout=wholesale', '/admin/print/invoice/'.$id.'?layout=wholesale'] as $url) {
            $this->assertHedged($this->html($url), $url, 'Debited', 'Debited GOLD(g)', $fixing, 'Sales Voucher Unfix');
        }

        [$plain] = $this->invoice(2);
        foreach (['/invoice?id='.$plain.'&layout=wholesale', '/admin/print/invoice/'.$plain.'?layout=wholesale'] as $url) {
            $html = $this->html($url);
            $this->assertStringNotContainsString('Hedged', $html, $url);
            $this->assertMatchesRegularExpression('~Debited AED\s*</strong></td>\s*<td[^>]*>20,000.00</td>~', $html, $url);
            $this->assertMatchesRegularExpression('~Debited GOLD\(g\)</strong></td>\s*<td[^>]*>1,000.000</td>~', $html, $url);
        }
    }

    public function test_the_wholesale_invoice_template_debits_the_ledger_figures_in_both_uis(): void
    {
        DB::table('tbl_config')->where('id', 1)->update([InvoiceTemplate::COLUMN_OF['wholesale'] => json_encode(['enabled' => true])]);
        app(SiteConfig::class)->refresh();
        InvoiceTemplate::flush();
        [$id, $fixing] = $this->invoice(1);
        [$plain] = $this->invoice(2);

        foreach (['/invoice?id=', '/admin/print/invoice/'] as $base) {
            $url = $base === '/invoice?id=' ? $base.$id.'&layout=wholesale' : $base.$id.'?layout=wholesale';
            $html = $this->get($url)->assertOk()->assertSee('tpl-page', false)->getContent();
            $this->assertStringContainsString('Sales Voucher Unfix — Hedged', $html, $url);
            $this->assertMatchesRegularExpression('~Debited AED</td>\s*<td[^>]*>520,000.00</td>\s*<td[^>]*>Five Hundred Twenty Thousand</td>~', $html, $url);
            $this->assertMatchesRegularExpression('~Debited GOLD\(g\)</td>\s*<td[^>]*>0.000</td>~', $html, $url);
            $this->assertStringContainsString('Hedged at $ 4,232.92/Oz, AED 500.00/g (Fixing #'.$fixing.')', $html, $url);

            $url = $base === '/invoice?id=' ? $base.$plain.'&layout=wholesale' : $base.$plain.'?layout=wholesale';
            $html = $this->html($url);
            $this->assertStringNotContainsString('Hedged', $html, $url);
            $this->assertMatchesRegularExpression('~Debited AED</td>\s*<td[^>]*>20,000.00</td>~', $html, $url);
        }
    }
}

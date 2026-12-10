<?php

namespace Tests\Feature;

use App\Models\User;
use App\Services\SiteConfig;
use App\Support\ClosingDate;
use App\Support\InvoiceTemplate;
use App\Support\PrintGoldRate;
use Illuminate\Support\Facades\DB;
use Tests\Concerns\InsertsLegacyRows;
use Tests\TestCase;

/**
 * The "Gold Rate @ $ x/Oz  AED y/g" line of every print shows AED per pure gram from the document's
 * own rates: Rate (Ounce) 4,232.92 at $/AED 3.674 is 4,232.92 / 31.1035 × 3.674 = AED 500.00/g.
 * The prints used to divide the stored AED gram rate by usd_aed_rate again and print 136.09
 * (US$ per gram) under "AED". Classic and Filament prints, the wholesale invoice template too.
 */
class PrintGoldRateTest extends TestCase
{
    use InsertsLegacyRows;

    private const OZ = 4232.92;

    private const FX = 3.674;

    private int $supplier;

    private int $customer;

    private int $item;

    protected function setUp(): void
    {
        parent::setUp();

        DB::beginTransaction();
        DB::table('tbl_config')->where('id', 1)->update(['usd_aed_rate' => self::FX, 'grams_per_ounce_rate' => 31.1035, 'amount_accuracy' => 2]);
        app(SiteConfig::class)->refresh();
        InvoiceTemplate::flush();
        ClosingDate::instance()->refresh();

        $this->actingAs(User::where('role', 1)->firstOrFail());
        $this->supplier = $this->row('tbl_party', ['party_name' => 'Rate Supplier', 'type' => 2, 'contact_number' => '0613', 'currency' => 1, 'branch' => 1]);
        $this->customer = $this->row('tbl_party', ['party_name' => 'Rate Customer', 'type' => 1, 'contact_number' => '0513', 'currency' => 1, 'branch' => 1]);
        $this->item = $this->row('tbl_item', ['item_code' => 'RATE-MIX', 'description' => 'Mix', 'barcodeable' => 2, 'taxable' => 1, 'standard_purity' => 0.92, 'actual_purity' => 0.92]);
    }

    protected function tearDown(): void
    {
        DB::rollBack();
        app(SiteConfig::class)->refresh();
        InvoiceTemplate::flush();
        ClosingDate::instance()->refresh();

        parent::tearDown();
    }

    /** AED per pure gram of the user's screenshot, rounded the way the prints round it. */
    private function gram(): float
    {
        return round(self::OZ / 31.1035 * self::FX, 2);
    }

    /** The purchase bill of the screenshot: Unfix, 1,086.956 g of 22K = 1,000 g pure, metal 500,000. */
    private function bill(float $metalgrate = 500.0): int
    {
        $id = $this->row('tbl_bill', ['billtype' => 1, 'billtax' => 2, 'date' => '2026-11-28', 'party' => $this->supplier, 'currency' => 1, 'exchangerate' => 1,
            'metalozrate' => self::OZ, 'metalgrate' => $metalgrate, 'metalexchangerate' => self::FX,
            'totalquantity' => 1, 'totalgweight' => 1086.956, 'totalpweight' => 1000, 'subtotal' => 520000, 'vat' => 0, 'total' => 520000,
            'subtotalmaking' => 20000, 'totalmaking' => 20000, 'roundoff' => 0, 'branch' => 1, 'billrefnumber' => 'RATE-1']);
        $this->row('tbl_bill_details', ['bill_id' => $id, 'item_id' => $this->item, 'description' => 'Mix 22K', 'quantity' => 1, 'gweight' => 1086.956, 'purity' => 0.92,
            'pweight' => 1000, 'unitmaking' => 18.4, 'subtotal' => 520000, 'vat' => 0, 'total' => 520000, 'totalmaking' => 20000, 'branch' => 1, 'vat_code' => 'ZR', 'vat_rate' => 0]);

        return $id;
    }

    private function invoice(): int
    {
        $id = $this->row('tbl_invoice', ['invoicetype' => 2, 'invoicetax' => 2, 'date' => '2026-11-28', 'party' => $this->customer, 'currency' => 1, 'exchangerate' => 1,
            'metalozrate' => self::OZ, 'metalgrate' => 500, 'metalexchangerate' => self::FX,
            'totalquantity' => 1, 'totalgweight' => 1086.956, 'totalpweight' => 1000, 'subtotal' => 520000, 'vat' => 0, 'total' => 520000,
            'subtotalmaking' => 20000, 'totalmaking' => 20000, 'roundoff' => 0, 'branch' => 1, 'invoicerefnumber' => 'RATE-INV']);
        $this->row('tbl_invoice_details', ['invoice_id' => $id, 'item_id' => $this->item, 'item_details_id' => 0, 'description' => 'Mix 22K', 'quantity' => 1,
            'gweight' => 1086.956, 'purity' => 0.92, 'pweight' => 1000, 'unitmaking' => 18.4, 'subtotal' => 520000, 'vat' => 0, 'total' => 520000, 'totalmaking' => 20000,
            'branch' => 1, 'vat_code' => 'ZR', 'vat_rate' => 0]);

        return $id;
    }

    /** Hedge the document: its fixing row at the document's rates (what DocumentFixing raises). */
    private function hedge(string $kind, int $id): void
    {
        $table = $kind === 'bill' ? 'tbl_bill' : 'tbl_invoice';
        $row = DB::table($table)->where('id', $id)->first();
        DB::table($table)->where('id', $id)->update([$kind.'hedgetype' => 1]);
        $this->row('tbl_fix_metal', ['type' => $kind === 'bill' ? 0 : 1, 'party' => $row->party, 'pweight' => 1000, 'amount' => 500000, 'metalozrate' => $row->metalozrate,
            'metalgrate' => $row->metalgrate, 'metalexchangerate' => $row->metalexchangerate, 'date' => $row->date, 'currency' => 1, 'exchangerate' => 1,
            'memo' => ucfirst($kind).' #'.$id, 'fixingrefnumber' => ucfirst($kind).' #'.$id, 'branch' => 1, $kind.'_id' => $id]);
    }

    private function metalVoucher(): int
    {
        $id = $this->row('tbl_transaction_metal_main', ['type' => 1, 'date' => '2026-11-28', 'party' => $this->supplier, 'branch' => 1,
            'metalozrate' => self::OZ, 'metalgrate' => 500, 'metalexchangerate' => self::FX]);
        $this->row('tbl_transaction_metal', ['transaction_metal_id' => $id, 'party' => $this->supplier, 'branch' => 1, 'type' => 1, 'item_id' => $this->item,
            'quantity' => 1, 'gweight' => 1086.956, 'purity' => 0.92, 'pweight' => 1000, 'date' => '2026-11-28']);

        return $id;
    }

    private function assertAedGram(string $url): void
    {
        $this->get($url)->assertOk()
            ->assertSee('AED '.number_format($this->gram(), 2).'/g', false)
            ->assertDontSee('136.09', false);
    }

    public function test_the_helper_reads_the_stored_aed_gram_rate_else_derives_it_from_the_document(): void
    {
        $this->assertSame(500.0, $this->gram());
        $this->assertSame(500.0, PrintGoldRate::gram(['metalgrate' => '500.00000', 'metalozrate' => self::OZ, 'metalexchangerate' => self::FX]));
        // no stored gram rate: Rate (Ounce) / 31.1035 × the document's $/AED rate, not today's rate
        DB::table('tbl_config')->where('id', 1)->update(['usd_aed_rate' => 1]);
        app(SiteConfig::class)->refresh();
        $this->assertSame('500.00', number_format(PrintGoldRate::gram((object) ['metalgrate' => 0, 'metalozrate' => self::OZ, 'metalexchangerate' => self::FX]), 2));
        $this->assertSame(0.0, PrintGoldRate::gram(null));
    }

    public function test_the_wholesale_bill_print_shows_aed_per_gram_in_both_uis(): void
    {
        $id = $this->bill();

        $this->assertAedGram('/bill?id='.$id.'&layout=wholesale');
        $this->assertAedGram('/admin/print/bill/'.$id.'?layout=wholesale');
    }

    public function test_a_bill_without_a_stored_gram_rate_derives_it_from_its_ounce_and_exchange_rate(): void
    {
        $id = $this->bill(0);

        $this->assertAedGram('/bill?id='.$id.'&layout=wholesale');
        $this->assertAedGram('/admin/print/bill/'.$id.'?layout=wholesale');
    }

    public function test_the_bill_removed_part_and_hedge_voucher_prints_format_the_aed_gram_rate(): void
    {
        $id = $this->bill();

        $this->assertAedGram('/billremovedpart?id='.$id);
        $this->assertAedGram('/admin/print/bill/'.$id.'/removed-part');
        // the hedge voucher prints the fixing rows of a hedged bill (App\Support\DocumentHedgeVoucher)
        $this->hedge('bill', $id);
        $this->assertAedGram('/billhedgevoucher?id='.$id);
        $this->assertAedGram('/admin/print/bill/'.$id.'/hedge-voucher');
    }

    public function test_the_wholesale_invoice_print_and_hedge_voucher_show_aed_per_gram_in_both_uis(): void
    {
        $id = $this->invoice();

        $this->assertAedGram('/invoice?id='.$id.'&layout=wholesale');
        $this->assertAedGram('/admin/print/invoice/'.$id.'?layout=wholesale');
        $this->hedge('invoice', $id);
        $this->assertAedGram('/hedgevoucher?id='.$id);
        $this->assertAedGram('/admin/print/invoice/'.$id.'/hedge-voucher');
    }

    /** The ounce rate line: "Gold Rate @ $ 4,232.92/Oz  AED 500.00/g". */
    private function assertOunceRate(string $url): void
    {
        $html = $this->get($url)->assertOk()->getContent();
        $this->assertStringContainsString('$ '.number_format(self::OZ, 2).'/Oz', $html, $url);
        $this->assertMatchesRegularExpression('~AED\s+500\.00/g~', $html, $url);
    }

    /** User request 2026-12-10: the gold rate in ounce is printed on every transaction, retail too. */
    public function test_the_retail_prints_show_the_gold_rate_in_ounce_in_both_uis(): void
    {
        $bill = $this->bill();
        $invoice = $this->invoice();

        foreach (['/bill?id='.$bill, '/admin/print/bill/'.$bill,
            '/invoice?id='.$invoice, '/admin/print/invoice/'.$invoice,
            '/invoice?id='.$invoice.'&layout=1', '/admin/print/invoice/'.$invoice.'?layout=1',
            '/invoice?id='.$invoice.'&layout=2', '/admin/print/invoice/'.$invoice.'?layout=2'] as $url) {
            $this->assertOunceRate($url);
        }

        // the user's own retail invoice template prints it too (section "Gold rate line", on by default)
        DB::table('tbl_config')->where('id', 1)->update([InvoiceTemplate::COLUMN_OF['retail'] => json_encode(['enabled' => true])]);
        app(SiteConfig::class)->refresh();
        InvoiceTemplate::flush();
        $this->assertTrue(InvoiceTemplate::enabled('retail'));
        $this->assertOunceRate('/admin/print/invoice/'.$invoice);
    }

    public function test_the_credit_and_debit_note_prints_show_the_gold_rate_in_ounce(): void
    {
        $rates = ['metalozrate' => self::OZ, 'metalgrate' => 500, 'metalexchangerate' => self::FX];
        $credit = $this->row('tbl_sales_return', $rates + ['salesreturntype' => 2, 'salesreturntax' => 2, 'date' => '2026-11-28', 'party' => $this->customer, 'currency' => 1,
            'exchangerate' => 1, 'totalgweight' => 4, 'subtotal' => 2000, 'vat' => 0, 'total' => 2000, 'subtotalmaking' => 0, 'totalmaking' => 0, 'roundoff' => 0, 'branch' => 1]);
        $this->row('tbl_sales_return_details', ['salesreturn_id' => $credit, 'item_id' => $this->item, 'description' => 'Back', 'quantity' => 1, 'gweight' => 4, 'pweight' => 4,
            'subtotal' => 2000, 'vat' => 0, 'total' => 2000, 'branch' => 1, 'vat_code' => 'ZR', 'vat_rate' => 0]);
        $debit = $this->row('tbl_purchase_return', $rates + ['purchasereturntype' => 2, 'purchasereturntax' => 2, 'date' => '2026-11-28', 'party' => $this->supplier, 'currency' => 1,
            'exchangerate' => 1, 'totalgweight' => 4, 'subtotal' => 2000, 'vat' => 0, 'total' => 2000, 'subtotalmaking' => 0, 'totalmaking' => 0, 'roundoff' => 0, 'branch' => 1]);
        $this->row('tbl_purchase_return_details', ['purchasereturn_id' => $debit, 'item_id' => $this->item, 'description' => 'Back', 'quantity' => 1, 'gweight' => 4, 'pweight' => 4,
            'subtotal' => 2000, 'vat' => 0, 'total' => 2000, 'branch' => 1, 'vat_code' => 'ZR', 'vat_rate' => 0]);

        $this->assertOunceRate('/admin/print/credit-note/'.$credit);
        $this->assertOunceRate('/admin/print/debit-note/'.$debit);
    }

    public function test_the_wholesale_invoice_template_shows_aed_per_gram_in_both_uis(): void
    {
        DB::table('tbl_config')->where('id', 1)->update([InvoiceTemplate::COLUMN_OF['wholesale'] => json_encode(['enabled' => true])]);
        app(SiteConfig::class)->refresh();
        InvoiceTemplate::flush();
        $this->assertTrue(InvoiceTemplate::enabled('wholesale'));
        $id = $this->invoice();

        foreach (['/invoice?id='.$id.'&layout=wholesale', '/admin/print/invoice/'.$id.'?layout=wholesale'] as $url) {
            $html = $this->get($url)->assertOk()->assertSee('tpl-page', false)->getContent();
            $this->assertMatchesRegularExpression('~AED\s+500\.00/g~', $html, $url);
            $this->assertStringNotContainsString('136.09', $html, $url);
        }
    }

    /**
     * User decision (awjb12's print is the model): a hedged Unfix bill prints its OWN figures — Credited
     * AED = its total making, Credited Metal = its pure grams, type "Purchase Voucher Unfix", no hedge
     * line. The hedge fixing is a separate document with its own print and statement row.
     */
    public function test_a_hedged_unfix_bill_prints_its_own_credit_not_the_hedge(): void
    {
        $id = $this->bill();
        DB::table('tbl_bill')->where('id', $id)->update(['billhedgetype' => 1]);
        $this->row('tbl_fix_metal', ['type' => 0, 'fixingrefnumber' => 'Bill #'.$id, 'metalozrate' => self::OZ, 'metalgrate' => 500, 'metalexchangerate' => self::FX,
            'date' => '2026-11-28', 'party' => $this->supplier, 'currency' => 1, 'exchangerate' => 1, 'memo' => 'Bill #'.$id, 'pweight' => 1000, 'amount' => 500000,
            'branch' => 1, 'bill_id' => $id]);

        foreach (['/bill?id='.$id, '/bill?id='.$id.'&layout=wholesale', '/admin/print/bill/'.$id, '/admin/print/bill/'.$id.'?layout=wholesale'] as $url) {
            $html = $this->get($url)->assertOk()->getContent();
            $this->assertStringContainsString('Purchase Voucher Unfix', $html, $url);
            $this->assertStringNotContainsString('Hedged', $html, $url);
            $this->assertMatchesRegularExpression('~Credited AED\s*</strong></td>\s*<td[^>]*>20,000.00</td>\s*<td[^>]*>Twenty Thousand</td>~', $html, $url);
            $this->assertMatchesRegularExpression('~Credited Metal \(g\)</strong></td>\s*<td[^>]*>1,000.0+</td>\s*<td[^>]*>One Thousand</td>~', $html, $url);
        }
    }

    public function test_the_metal_voucher_print_shows_aed_per_gram_in_both_uis(): void
    {
        $id = $this->metalVoucher();

        $this->assertAedGram('/voucherm?id='.$id);
        $this->assertAedGram('/admin/print/voucher-metal/'.$id);
    }
}

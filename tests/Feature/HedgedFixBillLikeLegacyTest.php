<?php

namespace Tests\Feature;

use App\Filament\Pages\Reports\PartyStatement;
use App\Filament\Resources\Bills\Pages\EditBill;
use App\Filament\Resources\Invoices\Pages\EditInvoice;
use App\Filament\Support\InvoiceMath;
use App\Models\User;
use App\Services\SiteConfig;
use App\Services\VatReturnService;
use App\Support\BalanceCache;
use App\Support\DocumentHedgeVoucher;
use App\Support\HedgeFixing;
use App\Support\SupplierCredit;
use Filament\Facades\Filament;
use Illuminate\Foundation\Http\Middleware\VerifyCsrfToken;
use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\DB;
use Livewire\Livewire;
use Tests\Concerns\InsertsLegacyRows;
use Tests\TestCase;

/**
 * A hedged FIX bill (and the mirrored hedged Fix invoice) works and prints like the legacy Tax Bill
 * (Al Othmaniy, bill MPF-1443, 2026-11-28):
 *
 *   page 1 "Tax Bill"   22K, gross 1,086.958, purity 0.920, pure 1,000.001, Metal Amount 500,000.56,
 *                       Making 20,000.00, Making Amount VAT (5%) 1,000.00, Total Making 21,000.00,
 *                       Total Party Amount 21,000.00, Total Bill Amount / Credited AED = the bill total
 *   page 2 "Hedge Voucher"  Sale Hedge Voucher SHV-1443: Pure Gold 1,000.001 g, 500,000.56;
 *                       Credited GOLD(g) 1,000.001 "One Thousand Point Zero Zero One",
 *                       Debited AED 500,000.56 "Five Hundred Thousand Point Five Six"
 *
 * Decision 2026-11-30: page 2's footer is no longer the fixing's own debit (Debited AED 500,000.56) but the
 * net effect of the whole document with its hedge on the party (App\Support\DocumentHedgeVoucher::net()):
 * "Credited GOLD(g) 1,000.001" and "Credited AED 21,000.00 Twenty-one Thousand" (the total making); the
 * table above it (Pure Gold 1,000.001, Metal Amount of the fixing) is unchanged.
 *
 * The VAT of any hedged document is on its making only (App\Support\HedgeFixing::vatOnMaking()). The image's
 * Total Bill Amount 521,000.00 is 500,000.56 + 20,000 + 1,000 less a Rounding of 0.56 typed on the bill (the
 * legacy total = Σ line totals − roundoff): with that rounding the bill matches the image, without it the
 * total is 521,000.56. Either way the supplier is credited 21,000.00 (decision 2026-11-30: the rounding of a
 * hedged document is absorbed by its fixing, App\Support\HedgeFixing::amount(), so the fixing and its
 * voucher read 500,000.00 with the rounding, 500,000.56 without).
 *
 *   APP_ENV=testing vendor/bin/phpunit --no-configuration --bootstrap vendor/autoload.php tests/Feature/HedgedFixBillLikeLegacyTest.php
 */
class HedgedFixBillLikeLegacyTest extends TestCase
{
    use InsertsLegacyRows;

    private User $admin;

    private int $home;

    private int $item;

    private int $salesman;

    private string $today;

    /** @var array<int, list<int>> fresh parties by type (1 customer, 2 supplier) */
    private array $parties = [];

    protected function setUp(): void
    {
        parent::setUp();

        DB::beginTransaction();
        BalanceCache::flush();
        DocumentHedgeVoucher::flush();
        $this->withoutMiddleware(VerifyCsrfToken::class);
        $this->admin = User::where('role', 1)->firstOrFail();
        $this->actingAs($this->admin);
        Filament::setCurrentPanel(Filament::getPanel('admin'));
        $this->today = date('Y-m-d');

        DB::table('tbl_config')->where('id', 1)->update(['vat_rate' => 5, 'amount_accuracy' => 2, 'weight_accuracy' => 3, 'closing_date' => null]);
        DB::table('tbl_branch')->update(['closing_date' => null]);
        app(SiteConfig::class)->refresh();

        $this->home = (int) DB::table('tbl_branch')->orderBy('id')->value('id');
        DB::table('tbl_invoice_number')->update(['branch_'.$this->home => (int) DB::table('tbl_invoice')->max('id') + 1]);
        $code = DB::table('tbl_vat_code')->where('code', 'SR')->value('id');
        $this->item = $this->row('tbl_item', ['karat' => '', 'item_code' => 'HFL'.uniqid(), 'description' => '22K JEWELLERYS', 'standard_purity' => 0.92,
            'actual_purity' => 0.92, 'barcodeable' => 2, 'taxable' => 1] + ($code ? ['vat_code_id' => $code] : []));
        $this->salesman = $this->row('tbl_salesman', ['name' => 'HFL Salesman', 'branch' => $this->home, 'active' => 1]);
        foreach ([1, 2] as $type) {
            for ($i = 0; $i < 10; $i++) {
                $this->parties[$type][] = $this->row('tbl_party', ['party_name' => 'HFL Party '.uniqid(), 'type' => $type, 'contact_number' => 'HFL-'.uniqid(),
                    'currency' => 1, 'branch' => $this->home, 'country' => 'AE']);
            }
        }
    }

    protected function tearDown(): void
    {
        DB::rollBack();
        app(SiteConfig::class)->refresh();
        BalanceCache::flush();
        DocumentHedgeVoucher::flush();

        parent::tearDown();
    }

    // ------------------------------------------------------------------ the legacy MPF-1443 case

    public function test_the_legacy_tax_bill_figures_and_its_hedge_voucher(): void
    {
        foreach ([0.0, 0.56] as $rounding) {
            $supplier = $this->party(2);
            $this->post('/enterbill?branch='.$this->home, $this->billForm($supplier, 1086.958, 0.92, 520000.56, 20000, $rounding))->assertRedirect();
            $bill = DB::table('tbl_bill')->where('party', $supplier)->first();
            $this->assertNotNull($bill, 'the bill is saved');
            $label = 'rounding '.$rounding;

            $line = DB::table('tbl_bill_details')->where('bill_id', $bill->id)->first();
            $this->assertEqualsWithDelta(1000.001, (float) $line->pweight, 0.0005, $label.': pure 1,000.001');
            $this->assertEqualsWithDelta(1000.00, (float) $line->vat, 0.005, $label.': line VAT = 5% of the making');
            $this->assertEqualsWithDelta(1000.00, (float) $bill->vat, 0.005, $label.': bill VAT 1,000');
            $this->assertEqualsWithDelta(21000.00, (float) $bill->totalmaking, 0.005, $label.': total making 21,000');
            $this->assertEqualsWithDelta(521000.56 - $rounding, (float) $bill->total, 0.005, $label.': total = V + making + VAT − rounding');

            $fixing = DB::table('tbl_fix_metal')->where('bill_id', $bill->id)->get();
            $this->assertCount(1, $fixing);
            $this->assertSame(HedgeFixing::SELL, (int) $fixing[0]->type, 'a Sell fixing');
            $this->assertEqualsWithDelta(500000.56 - $rounding, (float) $fixing[0]->amount, 0.005, $label.': the fixing = total − total making (the metal amount less the rounding), no VAT');
            $this->assertEqualsWithDelta(1000.001, (float) $fixing[0]->pweight, 0.0005);

            // the supplier's statement: credited the grams and making + VAT exactly (the rounding is in the fixing)
            [$grams, $money] = $this->balance($supplier);
            $this->assertEqualsWithDelta(-1000.001, $grams, 0.0005, $label.': supplier credited 1,000.001 g');
            $this->assertEqualsWithDelta(-21000.00, $money, 0.005, $label.': supplier credited 21,000.00');
            $statement = PartyStatement::build($supplier, date('d/m/Y'), date('d/m/Y'));
            $last = collect($statement['rows'])->last();
            $this->assertEqualsWithDelta(-21000.00, (float) $last['currency_balance'], 0.005);
            $this->assertEqualsWithDelta(-1000.001, (float) $last['metal_balance'], 0.0005);
            // supplier credit may settle what the bill still owes in money: total − the fixing = making + VAT
            $this->assertEqualsWithDelta(21000.00, SupplierCredit::billAmount($bill), 0.005, $label.': supplier credit cap = making + VAT');
            $voucher = $rounding > 0 ? '500,000.00' : '500,000.56';

            // page 1 (the Tax Bill / wholesale sheets) and page 2 (the hedge voucher), both UIs
            $total = number_format(521000.56 - $rounding, 2);
            foreach (['/billremovedpart?id='.$bill->id, '/admin/print/bill/'.$bill->id.'/removed-part',
                '/bill?id='.$bill->id.'&layout=wholesale', '/admin/print/bill/'.$bill->id.'?layout=wholesale'] as $url) {
                $html = $this->get($url)->assertOk()->getContent();
                $pages = explode('data-hedge-voucher=', $html);
                $this->assertCount(2, $pages, $url.': one hedge voucher page');
                [$page1, $page2] = $pages;
                foreach (['500,000.56', '20,000.00', '1,000.00', '21,000.00', $total] as $figure) {
                    $this->assertStringContainsString($figure, $page1, $url.' page 1: '.$figure);
                }
                $this->assertStringNotContainsString('26,000', $page1, $url.': no VAT on the metal value');
                $this->assertHedgeVoucher($page2, 'SHV-'.$bill->id, 'Sale Hedge Voucher', $url, $voucher, self::FIX_BILL_FOOTER);
            }
            // the Tax Bill: Making Amount VAT and Total Making of the line from the stored VAT
            $this->assertMatchesRegularExpression('~<td >1,000\.00</td>\s*<td >21,000\.00</td>~', $this->get('/billremovedpart?id='.$bill->id)->getContent());

            // the stand-alone hedge voucher pages: the same voucher
            foreach (['/billhedgevoucher?id='.$bill->id, '/admin/print/bill/'.$bill->id.'/hedge-voucher'] as $url) {
                $html = $this->get($url)->assertOk()->getContent();
                $this->assertHedgeVoucher($html, 'SHV-'.$bill->id, 'Sale Hedge Voucher', $url, $voucher, self::FIX_BILL_FOOTER);
            }
        }
    }

    /** The demo's bill 6: Fix + Hedge, 75 g pure, metal 37,500.26, making 2,500 → VAT 125, total making 2,625. */
    public function test_the_demo_bill_6_figures_in_both_uis(): void
    {
        // classic: saved as the demo stored it (VAT on the whole subtotal), then re-saved on the edit page
        $supplier = $this->party(2);
        $this->post('/enterbill?branch='.$this->home, $this->billForm($supplier, 81.522, 0.92, 40000.26, 2500, 0))->assertRedirect();
        $bill = DB::table('tbl_bill')->where('party', $supplier)->first();
        $this->old($bill->id, 40000.26);
        $this->assertSame(0, Artisan::call('ej:hedge-audit'));
        $this->assertStringContainsString('Fix + Hedge with the VAT on the metal value', Artisan::output(), 'the audit lists the old hedged Fix bill');

        $this->post('/editbill?id='.$bill->id, $this->billForm($supplier, 81.522, 0.92, 40000.26, 2500, 0, edit: true))->assertRedirect();
        $this->assertDemoBill6($bill->id, $supplier, 'classic re-save');

        // panel: the same old bill re-saved on the panel's edit page
        $supplier = $this->party(2);
        $this->post('/enterbill?branch='.$this->home, $this->billForm($supplier, 81.522, 0.92, 40000.26, 2500, 0))->assertRedirect();
        $bill = DB::table('tbl_bill')->where('party', $supplier)->first();
        $this->old($bill->id, 40000.26);
        Livewire::test(EditBill::class, ['record' => $bill->id])->set('data.karatrates', false)->call('save')->assertHasNoErrors();
        $this->assertDemoBill6($bill->id, $supplier, 'panel re-save');

        // the VAT return: 125 on 2,500 (box 9, purchases)
        $return = app(VatReturnService::class)->compute($this->today, $this->today);
        $rows = collect($return['lines']['9'] ?? [])->where('kind', 'bill')->where('id', (int) $bill->id);
        $this->assertEqualsWithDelta(2500.00, $rows->sum('amount'), 0.01, 'VAT return: the making');
        $this->assertEqualsWithDelta(125.00, $rows->sum('vat'), 0.01, 'VAT return: 125');
    }

    /** The mirror: a hedged Fix invoice (a Buy fixing) prints a Purchase Hedge Voucher; Unfix + Hedge bill too. */
    public function test_the_invoice_mirror_and_the_other_directions(): void
    {
        $customer = $this->party(1);
        $this->post('/createinvoice?branch='.$this->home, $this->invoiceForm($customer, HedgeFixing::FIX, 1086.958, 0.92, 520000.56, 20000))->assertRedirect();
        $invoice = DB::table('tbl_invoice')->where('party', $customer)->first();
        $this->assertNotNull($invoice);
        $this->assertEqualsWithDelta(1000.00, (float) $invoice->vat, 0.005, 'invoice VAT on the making');
        $this->assertEqualsWithDelta(21000.00, (float) $invoice->totalmaking, 0.005);
        $this->assertEqualsWithDelta(521000.56, (float) $invoice->total, 0.005);
        $this->assertSame([HedgeFixing::BUY], DB::table('tbl_fix_metal')->where('invoice_id', $invoice->id)->pluck('type')->map(fn ($t) => (int) $t)->all());
        [$grams, $money] = $this->balance($customer);
        $this->assertEqualsWithDelta(1000.001, $grams, 0.0005, 'the customer owes the grams');
        $this->assertEqualsWithDelta(21000.00, $money, 0.005, 'and making + VAT');

        // the customer is debited the grams and the making + VAT (the fixing's 500,000.56 is in the table only)
        $this->assertVoucherPages('invoice', $invoice->id, 'PHV-'.$invoice->id, 'Purchase Hedge Voucher', '500,000.56',
            ['Debited GOLD(g) 1,000.001 One Thousand Point Zero Zero One', 'Debited AED 21,000.00 Twenty-one Thousand']);

        // re-saved on the panel: unchanged
        Livewire::test(EditInvoice::class, ['record' => $invoice->id])->call('save')->assertHasNoErrors();
        $this->assertEqualsWithDelta(1000.00, (float) DB::table('tbl_invoice')->where('id', $invoice->id)->value('vat'), 0.005, 'panel re-save keeps VAT on the making');

        // an Unfix + Hedge bill: a Buy fixing, a Purchase Hedge Voucher (unchanged VAT on the making); the grams
        // net to zero and the supplier is credited the fixing + making + VAT
        $supplier = $this->party(2);
        $this->post('/enterbill?branch='.$this->home, $this->billForm($supplier, 1086.958, 0.92, 520000.56, 20000, 0, type: HedgeFixing::UNFIX))->assertRedirect();
        $bill = DB::table('tbl_bill')->where('party', $supplier)->first();
        $this->assertEqualsWithDelta(1000.00, (float) $bill->vat, 0.005);
        $this->assertEqualsWithDelta(500000.56, (float) DB::table('tbl_fix_metal')->where('bill_id', $bill->id)->value('amount'), 0.005, 'Unfix bill: fixing = total - total making');
        [$grams, $money] = $this->balance($supplier);
        $this->assertEqualsWithDelta(0.0, $grams, 0.0005, 'Unfix + Hedge bill: the grams net to zero');
        $this->assertEqualsWithDelta(-521000.56, $money, 0.005, 'and the supplier is credited 521,000.56');
        $this->assertVoucherPages('bill', $bill->id, 'PHV-'.$bill->id, 'Purchase Hedge Voucher', '500,000.56',
            ['Credited GOLD(g) 0.000 Zero', 'Credited AED 521,000.56 Five Hundred Twenty-one Thousand Point Five Six']);

        // an Unfix + Hedge invoice: a Sell fixing, a Sale Hedge Voucher; the customer is debited fixing + making + VAT
        $customer = $this->party(1);
        $this->post('/createinvoice?branch='.$this->home, $this->invoiceForm($customer, HedgeFixing::UNFIX, 1086.958, 0.92, 520000.56, 20000))->assertRedirect();
        $invoice = DB::table('tbl_invoice')->where('party', $customer)->first();
        [$grams, $money] = $this->balance($customer);
        $this->assertEqualsWithDelta(0.0, $grams, 0.0005, 'Unfix + Hedge invoice: the grams net to zero');
        $this->assertEqualsWithDelta(521000.56, $money, 0.005, 'and the customer is debited 521,000.56');
        $this->assertVoucherPages('invoice', $invoice->id, 'SHV-'.$invoice->id, 'Sale Hedge Voucher', '500,000.56',
            ['Debited GOLD(g) 0.000 Zero', 'Debited AED 521,000.56 Five Hundred Twenty-one Thousand Point Five Six']);

        // a Fix bill W/O Hedge: VAT on the whole subtotal (unchanged), no hedge voucher anywhere
        $supplier = $this->party(2);
        $this->post('/enterbill?branch='.$this->home, $this->billForm($supplier, 1086.958, 0.92, 520000.56, 20000, 0, hedge: HedgeFixing::WITHOUT))->assertRedirect();
        $bill = DB::table('tbl_bill')->where('party', $supplier)->first();
        $this->assertEqualsWithDelta(26000.03, (float) $bill->vat, 0.005, 'Fix W/O Hedge: VAT on the subtotal');
        foreach (['/bill?id='.$bill->id, '/bill?id='.$bill->id.'&layout=wholesale', '/billremovedpart?id='.$bill->id, '/admin/print/bill/'.$bill->id,
            '/admin/print/bill/'.$bill->id.'?layout=wholesale', '/admin/print/bill/'.$bill->id.'/removed-part'] as $url) {
            $this->assertStringNotContainsString('data-hedge-voucher=', $this->get($url)->assertOk()->getContent(), $url.': no hedge voucher W/O Hedge');
        }
        $this->assertStringContainsString('is not hedged', $this->get('/billhedgevoucher?id='.$bill->id)->assertOk()->getContent());
    }

    // ------------------------------------------------------------------ helpers

    /** A hedged Fix bill (MPF-1443): the supplier is credited the grams and the total making 21,000.00. */
    private const FIX_BILL_FOOTER = ['Credited GOLD(g) 1,000.001 One Thousand Point Zero Zero One', 'Credited AED 21,000.00 Twenty-one Thousand'];

    /**
     * Page 2: the voucher's head, its table (the fixing: Pure Gold 1,000.001 g at $amount, unchanged) and its
     * footer (the document's net effect on the party: exactly the $footer lines).
     *
     * @param  list<string>  $footer
     */
    private function assertHedgeVoucher(string $html, string $number, string $type, string $where, string $amount, array $footer): void
    {
        $text = $this->text($html);
        foreach (['Hedge Voucher', 'Type : '.$type, 'Hedge Voucher # : '.$number, 'Hedge Voucher Date', 'Due Date', 'Gold Rate @',
            'S/N Desc Pure Weight Metal Amount 1 Pure Gold 1,000.001 '.$amount, 'Total 1,000.001 '.$amount,
            'Customer Signature', 'Authorized Signatory'] as $expected) {
            $this->assertStringContainsString($expected, $text, $where.': '.$expected);
        }
        $this->assertSame(implode(' ', $footer), $this->footer($html), $where.': the footer = the net effect on the party');
    }

    /**
     * Every print carrying the document's hedge voucher, Classic and panel: one voucher page each, as assertHedgeVoucher().
     *
     * @param  list<string>  $footer
     */
    private function assertVoucherPages(string $kind, int $id, string $number, string $type, string $amount, array $footer): void
    {
        $urls = $kind === 'bill'
            ? ['/bill?id='.$id, '/bill?id='.$id.'&layout=wholesale', '/billremovedpart?id='.$id, '/billhedgevoucher?id='.$id,
                '/admin/print/bill/'.$id, '/admin/print/bill/'.$id.'?layout=wholesale', '/admin/print/bill/'.$id.'/removed-part', '/admin/print/bill/'.$id.'/hedge-voucher']
            : ['/invoice?id='.$id, '/invoice?id='.$id.'&layout=wholesale', '/hedgevoucher?id='.$id,
                '/admin/print/invoice/'.$id, '/admin/print/invoice/'.$id.'?layout=wholesale', '/admin/print/invoice/'.$id.'/hedge-voucher'];
        foreach ($urls as $url) {
            $html = $this->get($url)->assertOk()->getContent();
            $this->assertSame(1, substr_count($html, 'data-hedge-voucher='), $url.': one hedge voucher');
            $this->assertHedgeVoucher(substr($html, strpos($html, 'data-hedge-voucher=')), $number, $type, $url, $amount, $footer);
        }
    }

    /** The footer text of the (first) hedge voucher in $html. */
    private function footer(string $html): string
    {
        $start = strpos($html, 'data-hedge-voucher-net>');
        $this->assertNotFalse($start, 'the voucher has its net footer');
        $start += strlen('data-hedge-voucher-net>');

        return $this->text(substr($html, $start, strpos($html, '</table>', $start) - $start));
    }

    private function text(string $html): string
    {
        return trim(preg_replace('/\s+/', ' ', html_entity_decode(strip_tags($html))));
    }

    private function assertDemoBill6(int $id, int $supplier, string $label): void
    {
        $bill = DB::table('tbl_bill')->where('id', $id)->first();
        $this->assertEqualsWithDelta(125.00, (float) DB::table('tbl_bill_details')->where('bill_id', $id)->sum('vat'), 0.005, $label.': line VAT 125');
        $this->assertEqualsWithDelta(125.00, (float) $bill->vat, 0.005, $label.': VAT 125');
        $this->assertEqualsWithDelta(2625.00, (float) $bill->totalmaking, 0.005, $label.': total making 2,625');
        $this->assertEqualsWithDelta(40125.26, (float) $bill->total, 0.005, $label.': total 40,125.26');
        $fixing = DB::table('tbl_fix_metal')->where('bill_id', $id)->get();
        $this->assertCount(1, $fixing);
        $this->assertSame(HedgeFixing::SELL, (int) $fixing[0]->type);
        $this->assertEqualsWithDelta(37500.26, (float) $fixing[0]->amount, 0.005, $label.': the Sell fixing unchanged');
        [$grams, $money] = $this->balance($supplier);
        $this->assertEqualsWithDelta(-75.0, $grams, 0.0005, $label.': supplier −75 g');
        $this->assertEqualsWithDelta(-2625.00, $money, 0.005, $label.': supplier −2,625.00');
        $html = $this->get('/bill?id='.$id.'&layout=wholesale')->assertOk()->getContent();
        $this->assertStringContainsString('SHV-'.$id, $html, $label.': page 2');
        $this->assertStringNotContainsString('2,000.01', $html, $label.': no VAT on the whole subtotal printed');
    }

    /** What the demo stored before 2026-11-29: Fix VAT on the whole subtotal. */
    private function old(int $id, float $subtotal): void
    {
        $vat = round($subtotal * 0.05, 2);
        DB::table('tbl_bill_details')->where('bill_id', $id)->update(['vat' => $vat, 'total' => $subtotal + $vat]);
        DB::table('tbl_bill')->where('id', $id)->update(['vat' => $vat, 'total' => $subtotal + $vat]);
    }

    /** The Rate (Ounce) that values $pure g at $metal by the pages' formula (pure g / grams_per_ounce_rate × oz), so a re-save keeps the figures. */
    private function ounceRate(float $metal, float $pure): float
    {
        return $metal * InvoiceMath::gramsPerOunceRate() / $pure;
    }

    private function party(int $type): int
    {
        return array_shift($this->parties[$type]);
    }

    /** @return array{0: float, 1: float} */
    private function balance(int $party): array
    {
        BalanceCache::flush();
        $row = fetchpartbal($party);

        return [(float) $row[1], (float) $row[2]];
    }

    /** A classic bill post: one line of $gross g at $purity, subtotal (metal + making), the page's figures with VAT on the making. */
    private function billForm(int $party, float $gross, float $purity, float $subtotal, float $making, float $rounding, bool $edit = false,
        int $type = HedgeFixing::FIX, int $hedge = HedgeFixing::HEDGE): array
    {
        $pure = round($gross * $purity, 3);
        $vat = round(($hedge === HedgeFixing::HEDGE ? $making : $subtotal) * 0.05, 2);
        $rate = $this->ounceRate($subtotal - $making, $pure);
        $form = [
            'billnumber' => (int) DB::table('tbl_bill')->max('id') + 1,
            'billtype' => $type, 'billhedgetype' => $hedge, 'billtax' => 1, 'billrefnumber' => 'HFL-'.uniqid(),
            'metalozrate' => $rate, 'metalgrate' => 500, 'metalexchangerate' => 3.6725,
            'date' => date('d/m/Y'), 'party' => $party, 'currency' => 1, 'billpurchaser' => (int) $this->admin->userid, 'roundingamount' => $rounding,
            'totalquantityshow' => 1, 'totalgweightshow' => $gross, 'totalpweightshow' => $pure,
            'subtotalamountshow' => $subtotal, 'vatamountshow' => $vat, 'totalamountshow' => $subtotal + $vat - $rounding,
            'item_id' => [$this->item], 'productdesc' => ['22K JEWELLERYS'], 'productpurity' => [$purity], 'productqty' => [1],
            'productgweight' => [$gross], 'productpweight' => [$pure], 'productunitmaking' => [round($making / $gross, 2)],
            'producttotalmaking' => [$making], 'productsubtotal' => [$subtotal], 'productvat' => [$vat], 'producttotal' => [$subtotal + $vat],
            'productbarcodeable' => [2],
        ];

        return $edit
            ? $form + ['saveeditbill' => 1, 'editbillbranch' => $this->home, 'exchangerateeditbill' => 1]
            : $form + ['saveenterbill' => 1, 'enterbillbranch' => $this->home, 'exchangerateenterbill' => 1];
    }

    private function invoiceForm(int $party, int $type, float $gross, float $purity, float $subtotal, float $making): array
    {
        $pure = round($gross * $purity, 3);
        $vat = round($making * 0.05, 2);
        $rate = $this->ounceRate($subtotal - $making, $pure);

        return [
            'savecreateinvoice' => '', 'createinvoicebranch' => $this->home, 'date' => date('d/m/Y'), 'party' => $party, 'currency' => 1,
            'exchangeratecreateinvoice' => 1, 'metalozrate' => $rate, 'metalgrate' => 500, 'metalexchangerate' => 3.6725,
            'invoicetype' => $type, 'invoicehedgetype' => HedgeFixing::HEDGE, 'invoicetax' => 1, 'invoiceterm' => 1,
            'invoicesalesman' => $this->salesman, 'item_id' => [$this->item], 'productdetailsid' => [0], 'productbarcodeable' => [2],
            'productdesc' => ['22K JEWELLERYS'], 'productpurity' => [$purity], 'productqty' => [1], 'productgweight' => [$gross], 'productpweight' => [$pure],
            'productunitmaking' => [round($making / $gross, 2)], 'producttotalmaking' => [$making], 'productsubtotal' => [$subtotal],
            'productvat' => [$vat], 'producttotal' => [$subtotal + $vat], 'subtotalamountshow' => $subtotal, 'vatamountshow' => $vat, 'totalamountshow' => $subtotal + $vat,
            'roundingamount' => 0, 'totalquantityshow' => 1, 'totalgweightshow' => $gross, 'totalpweightshow' => $pure,
        ];
    }
}

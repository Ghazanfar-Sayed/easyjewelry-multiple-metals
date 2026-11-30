<?php

namespace Tests\Feature;

use App\Filament\Pages\Reports\PartyStatement;
use App\Filament\Resources\Bills\Pages\EditBill;
use App\Filament\Resources\Invoices\Pages\EditInvoice;
use App\Filament\Support\InvoiceMath;
use App\Models\User;
use App\Services\SiteConfig;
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
 * The Rounding of a HEDGED bill / invoice is absorbed by its fixing (decision 2026-11-30,
 * App\Support\HedgeFixing::amount()): the fixing amount = document total − total making, so the party's
 * money for the document is the making + VAT exactly (the print's "Total Party Amount").
 *
 * Demo Bill #1: Fix + Hedge + Tax, subtotal 550,000.52, making 50,000, VAT 2,500, rounding 0.52, total
 * 552,500.00 → Sell fixing 1,000 g / 500,000.00 (it was 500,000.52), supplier −1,000 g and −52,500.00 (it was
 * −52,499.48). Documents W/O Hedge keep their rounding; without rounding the fixing is subtotal − making.
 * Its page 2 (SHV-1) keeps the fixing in its table (Pure Gold 1,000.000, 500,000.00) and its footer shows the
 * bill's net effect on the supplier (decision 2026-11-30): "Credited GOLD(g) 1,000.000 One Thousand",
 * "Credited AED 52,500.00 Fifty-two Thousand Five Hundred".
 *
 *   APP_ENV=testing vendor/bin/phpunit --no-configuration --bootstrap vendor/autoload.php tests/Feature/HedgeRoundingInFixingTest.php
 */
class HedgeRoundingInFixingTest extends TestCase
{
    use InsertsLegacyRows;

    private User $admin;

    private int $home;

    private int $item;

    private int $salesman;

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

        DB::table('tbl_config')->where('id', 1)->update(['vat_rate' => 5, 'amount_accuracy' => 2, 'weight_accuracy' => 3, 'closing_date' => null]);
        DB::table('tbl_branch')->update(['closing_date' => null]);
        app(SiteConfig::class)->refresh();

        $this->home = (int) DB::table('tbl_branch')->orderBy('id')->value('id');
        DB::table('tbl_invoice_number')->update(['branch_'.$this->home => (int) DB::table('tbl_invoice')->max('id') + 1]);
        $code = DB::table('tbl_vat_code')->where('code', 'SR')->value('id');
        $this->item = $this->row('tbl_item', ['karat' => '', 'item_code' => 'HRF'.uniqid(), 'description' => '22K JEWELLERYS', 'standard_purity' => 0.92,
            'actual_purity' => 0.92, 'barcodeable' => 2, 'taxable' => 1] + ($code ? ['vat_code_id' => $code] : []));
        $this->salesman = $this->row('tbl_salesman', ['name' => 'HRF Salesman', 'branch' => $this->home, 'active' => 1]);
        foreach ([1, 2] as $type) {
            for ($i = 0; $i < 10; $i++) {
                $this->parties[$type][] = $this->row('tbl_party', ['party_name' => 'HRF Party '.uniqid(), 'type' => $type, 'contact_number' => 'HRF-'.uniqid(),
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

    public function test_the_helper_takes_the_total_less_the_total_making(): void
    {
        $this->assertSame(500000.00, HedgeFixing::amount(552500.00, 52500.00));
        $this->assertSame(500000.52, HedgeFixing::amount('552,500.52', 52500));
        $this->assertSame(500001.00, HedgeFixing::amount(521001.00, 21000.0000001));
    }

    /** Demo Bill #1 on the classic page, re-saved the old way's data on both edit pages. */
    public function test_demo_bill_1_fixing_absorbs_the_rounding_in_both_uis(): void
    {
        foreach (['classic', 'panel'] as $ui) {
            $supplier = $this->party(2);
            $this->post('/enterbill?branch='.$this->home, $this->billForm($supplier, 1086.957, 0.92, 550000.52, 50000, 0.52))->assertRedirect();
            $bill = DB::table('tbl_bill')->where('party', $supplier)->first();
            $this->assertNotNull($bill, $ui.': the bill is saved');
            $this->assertEqualsWithDelta(1000.000, (float) $bill->totalpweight, 0.0005);
            $this->assertEqualsWithDelta(2500.00, (float) $bill->vat, 0.005, 'VAT on the making only, rounding untouched');
            $this->assertEqualsWithDelta(52500.00, (float) $bill->totalmaking, 0.005);
            $this->assertEqualsWithDelta(0.52, (float) $bill->roundoff, 0.005);
            $this->assertEqualsWithDelta(552500.00, (float) $bill->total, 0.005);
            $this->assertDemoBill1($bill->id, $supplier, $ui.' entered');

            // the data as the demo stored it before 2026-11-30 (fixing = subtotal − making): the audit lists it
            DB::table('tbl_fix_metal')->where('bill_id', $bill->id)->update(['amount' => 500000.52]);
            [, $money] = $this->balance($supplier);
            $this->assertEqualsWithDelta(-52499.48, $money, 0.005, 'the old fixing left 52,499.48');
            $this->assertSame(0, Artisan::call('ej:hedge-audit'));
            $out = Artisan::output();
            $this->assertStringContainsString('Bill #'.$bill->id, $out);
            $this->assertStringContainsString('Fix + Hedge with the rounding outside its fixing (amount 500,000.52, should be total − total making 500,000.00)', $out);
            $this->assertSame(500000.52, (float) DB::table('tbl_fix_metal')->where('bill_id', $bill->id)->value('amount'), 'the audit writes nothing');

            // saved again: the fixing absorbs the rounding
            if ($ui === 'classic') {
                $this->post('/editbill?id='.$bill->id, $this->billForm($supplier, 1086.957, 0.92, 550000.52, 50000, 0.52, edit: true))->assertRedirect();
            } else {
                Livewire::test(EditBill::class, ['record' => $bill->id])->set('data.karatrates', false)->call('save')->assertHasNoErrors();
            }
            $this->assertDemoBill1($bill->id, $supplier, $ui.' re-saved');
            Artisan::call('ej:hedge-audit');
            $this->assertStringNotContainsString('Bill #'.$bill->id.' ', Artisan::output(), $ui.': no longer listed');
        }
    }

    /** An Unfix + Hedge bill with a rounding: its Buy fixing absorbs it, the supplier is owed the total exactly. */
    public function test_unfix_hedged_bill_with_rounding(): void
    {
        $supplier = $this->party(2);
        $this->post('/enterbill?branch='.$this->home, $this->billForm($supplier, 1086.958, 0.92, 520000.56, 20000, 0.56, type: HedgeFixing::UNFIX))->assertRedirect();
        $bill = DB::table('tbl_bill')->where('party', $supplier)->first();
        $this->assertEqualsWithDelta(21000.00, (float) $bill->totalmaking, 0.005);
        $this->assertEqualsWithDelta(521000.00, (float) $bill->total, 0.005);
        $fixing = DB::table('tbl_fix_metal')->where('bill_id', $bill->id)->get();
        $this->assertCount(1, $fixing);
        $this->assertSame(HedgeFixing::BUY, (int) $fixing[0]->type);
        $this->assertEqualsWithDelta(500000.00, (float) $fixing[0]->amount, 0.005, 'Buy fixing = total − total making');
        [$grams, $money] = $this->balance($supplier);
        $this->assertEqualsWithDelta(0.0, $grams, 0.0005, 'no grams left');
        $this->assertEqualsWithDelta(-521000.00, $money, 0.005, 'the supplier is owed the bill total exactly');
        $this->assertEqualsWithDelta(521000.00, SupplierCredit::billAmount($bill), 0.005);

        // the panel re-save keeps it
        Livewire::test(EditBill::class, ['record' => $bill->id])->set('data.karatrates', false)->call('save')->assertHasNoErrors();
        $this->assertEqualsWithDelta(500000.00, (float) DB::table('tbl_fix_metal')->where('bill_id', $bill->id)->value('amount'), 0.005, 'panel re-save');
        $this->assertEqualsWithDelta(-521000.00, $this->balance($supplier)[1], 0.005);
    }

    /** A hedged Fix invoice entered on the wholesale page, whose rounding is ADDED to the total. */
    public function test_hedged_wholesale_invoice_with_an_added_rounding(): void
    {
        $customer = $this->party(1);
        // 1,250 g at 0.92 = 1,150 g pure, unit making 16.00 (the wholesale page works the making out of it)
        $form = $this->invoiceForm($customer, HedgeFixing::FIX, 1250, 0.92, 520000.56, 20000, 0.44);
        $form['invoicenumber'] = (int) DB::table('tbl_invoice_number')->value('branch_'.$this->home);
        $this->post('/createinvoicewholesale', $form)->assertRedirect();
        $invoice = DB::table('tbl_invoice')->where('party', $customer)->first();
        $this->assertNotNull($invoice, 'the wholesale invoice is saved');
        $this->assertEqualsWithDelta(21000.00, (float) $invoice->totalmaking, 0.005);
        $this->assertEqualsWithDelta(1000.00, (float) $invoice->vat, 0.005);
        $total = (float) $invoice->total;
        $this->assertEqualsWithDelta((float) $invoice->subtotal + 1000.00 + 0.44, $total, 0.005, 'wholesale adds the rounding');

        $fixing = DB::table('tbl_fix_metal')->where('invoice_id', $invoice->id)->get();
        $this->assertCount(1, $fixing);
        $this->assertSame(HedgeFixing::BUY, (int) $fixing[0]->type);
        $this->assertEqualsWithDelta($total - 21000.00, (float) $fixing[0]->amount, 0.005, 'fixing = total − total making');
        [$grams, $money] = $this->balance($customer);
        $this->assertEqualsWithDelta(1150.0, $grams, 0.0005, 'the customer owes the grams');
        $this->assertEqualsWithDelta(21000.00, $money, 0.005, 'and making + VAT exactly');

    }

    /** A hedged Fix invoice on the retail page (rounding taken off the total), re-saved on the panel. */
    public function test_hedged_retail_invoice_with_rounding_in_both_uis(): void
    {
        $customer = $this->party(1);
        $this->post('/createinvoice?branch='.$this->home, $this->invoiceForm($customer, HedgeFixing::FIX, 1086.958, 0.92, 520000.56, 20000, 0.56, retail: true))->assertRedirect();
        $invoice = DB::table('tbl_invoice')->where('party', $customer)->first();
        $this->assertEqualsWithDelta(521000.00, (float) $invoice->total, 0.005, 'retail takes the rounding off');
        $this->assertEqualsWithDelta(21000.00, (float) $invoice->totalmaking, 0.005);
        $this->assertEqualsWithDelta(500000.00, (float) DB::table('tbl_fix_metal')->where('invoice_id', $invoice->id)->value('amount'), 0.005);
        [$grams, $money] = $this->balance($customer);
        $this->assertEqualsWithDelta(1000.001, $grams, 0.0005);
        $this->assertEqualsWithDelta(21000.00, $money, 0.005, 'classic: making + VAT exactly');

        DB::table('tbl_fix_metal')->where('invoice_id', $invoice->id)->update(['amount' => 500000.56]);
        Artisan::call('ej:hedge-audit');
        $this->assertStringContainsString('Fix + Hedge with the rounding outside its fixing (amount 500,000.56, should be total − total making 500,000.00)', Artisan::output());

        Livewire::test(EditInvoice::class, ['record' => $invoice->id])->call('save')->assertHasNoErrors();
        $this->assertEqualsWithDelta(500000.00, (float) DB::table('tbl_fix_metal')->where('invoice_id', $invoice->id)->value('amount'), 0.005, 'panel re-save');
        [$grams, $money] = $this->balance($customer);
        $this->assertEqualsWithDelta(1000.001, $grams, 0.0005);
        $this->assertEqualsWithDelta(21000.00, $money, 0.005, 'panel: making + VAT exactly');
        foreach (['/hedgevoucher?id='.$invoice->id, '/admin/print/invoice/'.$invoice->id.'/hedge-voucher'] as $url) {
            $html = $this->get($url)->assertOk()->getContent();
            $this->assertStringContainsString('Total 1,000.001 500,000.00', $this->text($html), $url.': PHV table: the fixing amount');
            $this->assertSame('Debited GOLD(g) 1,000.001 One Thousand Point Zero Zero One Debited AED 21,000.00 Twenty-one Thousand', $this->footer($html),
                $url.': PHV footer: the customer owes the grams and making + VAT');
        }
    }

    /** Without rounding the fixing is subtotal − making as before; W/O Hedge keeps its rounding in the total. */
    public function test_no_rounding_and_not_hedged_are_unchanged(): void
    {
        $supplier = $this->party(2);
        $this->post('/enterbill?branch='.$this->home, $this->billForm($supplier, 1086.957, 0.92, 550000.52, 50000, 0))->assertRedirect();
        $bill = DB::table('tbl_bill')->where('party', $supplier)->first();
        $this->assertEqualsWithDelta(500000.52, (float) DB::table('tbl_fix_metal')->where('bill_id', $bill->id)->value('amount'), 0.005, 'no rounding: subtotal − making');
        $this->assertEqualsWithDelta(-52500.00, $this->balance($supplier)[1], 0.005);

        $customer = $this->party(1);
        $this->post('/createinvoice?branch='.$this->home, $this->invoiceForm($customer, HedgeFixing::UNFIX, 1086.957, 0.92, 550000.52, 50000, 0))->assertRedirect();
        $invoice = DB::table('tbl_invoice')->where('party', $customer)->first();
        $this->assertEqualsWithDelta(500000.52, (float) DB::table('tbl_fix_metal')->where('invoice_id', $invoice->id)->value('amount'), 0.005);
        $this->assertEqualsWithDelta(552500.52, $this->balance($customer)[1], 0.005, 'Unfix + Hedge invoice: the customer owes the total');

        // a Fix bill W/O Hedge with a rounding: no fixing, the supplier is owed the rounded total
        $supplier = $this->party(2);
        $this->post('/enterbill?branch='.$this->home, $this->billForm($supplier, 1086.957, 0.92, 550000.52, 50000, 0.52, hedge: HedgeFixing::WITHOUT))->assertRedirect();
        $bill = DB::table('tbl_bill')->where('party', $supplier)->first();
        $this->assertSame(0, DB::table('tbl_fix_metal')->where('bill_id', $bill->id)->count());
        $this->assertEqualsWithDelta((float) $bill->subtotal + (float) $bill->vat - 0.52, (float) $bill->total, 0.005);
        [$grams, $money] = $this->balance($supplier);
        $this->assertEqualsWithDelta(0.0, $grams, 0.0005);
        $this->assertEqualsWithDelta(-(float) $bill->total, $money, 0.005, 'W/O Hedge: the rounding stays in the total');
        $this->assertEqualsWithDelta((float) $bill->total, SupplierCredit::billAmount($bill), 0.005);
    }

    /** A hedged document with lines of two metals: one fixing per metal, the amounts add up to total − total making. */
    public function test_two_metal_hedged_document_with_rounding(): void
    {
        if (! class_exists(\App\Support\DocumentFixing::class) || ! DB::getSchemaBuilder()->hasColumn('tbl_fix_metal', 'metal_type_id')) {
            $this->markTestSkipped('No metal types on this branch: a fixing is always one row.');
        }
        $silver = (int) DB::table('tbl_metal_type')->where('id', '!=', 1)->orderBy('id')->value('id');
        if ($silver <= 0) {
            $this->markTestSkipped('No second metal type in this database.');
        }
        $silverItem = $this->row('tbl_item', ['karat' => '', 'item_code' => 'HRS'.uniqid(), 'description' => 'Silver bar', 'standard_purity' => 1,
            'actual_purity' => 1, 'barcodeable' => 2, 'taxable' => 1, 'metal_type_id' => $silver]);

        $ids = \App\Support\DocumentFixing::raise('bill', [
            'fixingrefnumber' => 'Bill #T', 'metalozrate' => 2500, 'metalgrate' => 500, 'metalexchangerate' => 3.6725, 'date' => date('Y-m-d'),
            'party' => $this->party(2), 'currency' => 1, 'exchangerate' => 1, 'memo' => 'Bill #T', 'pweight' => 1100,
            // subtotal 551,500.82 + VAT 2,550 − rounding 0.82 = total 554,050.00; total making 53,550 (Gold 52,500 + Silver 1,050)
            'amount' => HedgeFixing::amount(554050.00, 53550.00), 'branch' => $this->home, 'creator' => 1, 'bill_id' => 999999,
        ], [
            ['item_id' => $this->item, 'pweight' => 1000, 'subtotal' => 550000.52, 'totalmaking' => 50000],
            ['item_id' => $silverItem, 'pweight' => 100, 'subtotal' => 1500.30, 'totalmaking' => 1000],
        ], HedgeFixing::FIX);
        $rows = DB::table('tbl_fix_metal')->whereIn('id', $ids)->get()->keyBy('metal_type_id');
        $this->assertCount(2, $rows);
        $this->assertEqualsWithDelta(500500.00, (float) $rows->sum('amount'), 0.005, 'the metals add up to total − total making');
        $this->assertEqualsWithDelta(1100.0, (float) $rows->sum('pweight'), 0.0005);
        // pro rata of the lines' metal values (500,000.52 and 500.30), the cent on the largest
        $this->assertEqualsWithDelta(500.30 * 500500.00 / 500500.82, (float) $rows[$silver]->amount, 0.006);
        $this->assertEqualsWithDelta(500500.00 - round(500.30 * 500500.00 / 500500.82, 2), (float) $rows[1]->amount, 0.005);

        // the voucher footer of such a (Fix + Hedge) bill: each metal's grams and the total making credited
        $net = DocumentHedgeVoucher::net('bill', (object) ['id' => 999999, 'billtype' => HedgeFixing::FIX, 'total' => 554050.00,
            'party' => (int) $rows[1]->party, 'currency' => 1]);
        $this->assertSame([
            ['label' => 'GOLD(g)', 'credited' => true, 'pweight' => 1000.0],
            ['label' => strtoupper(DocumentHedgeVoucher::metalName($silver)).'(g)', 'credited' => true, 'pweight' => 100.0],
        ], $net['metals'], 'footer: one credited row per metal');
        $this->assertSame(['credited' => true, 'amount' => 53550.0], $net['money'], 'footer: credited the total making 53,550.00');
    }

    // ------------------------------------------------------------------ helpers

    private function assertDemoBill1(int $id, int $supplier, string $label): void
    {
        $fixing = DB::table('tbl_fix_metal')->where('bill_id', $id)->get();
        $this->assertCount(1, $fixing, $label);
        $this->assertSame(HedgeFixing::SELL, (int) $fixing[0]->type, $label.': a Sell fixing');
        $this->assertEqualsWithDelta(1000.000, (float) $fixing[0]->pweight, 0.0005, $label.': 1,000 g');
        $this->assertEqualsWithDelta(500000.00, (float) $fixing[0]->amount, 0.005, $label.': fixing 552,500 − 52,500 = 500,000.00');

        [$grams, $money] = $this->balance($supplier);
        $this->assertEqualsWithDelta(-1000.000, $grams, 0.0005, $label.': supplier credited 1,000 g');
        $this->assertEqualsWithDelta(-52500.00, $money, 0.005, $label.': supplier credited 52,500.00');
        $statement = PartyStatement::build($supplier, date('d/m/Y'), date('d/m/Y'));
        $last = collect($statement['rows'])->last();
        $this->assertEqualsWithDelta(-52500.00, (float) $last['currency_balance'], 0.005, $label.': statement 52,500.00');
        $this->assertEqualsWithDelta(-1000.000, (float) $last['metal_balance'], 0.0005, $label.': statement 1,000 g');
        $this->assertEqualsWithDelta(52500.00, SupplierCredit::billAmount(DB::table('tbl_bill')->where('id', $id)->first()), 0.005, $label.': credit cap = total making');

        // page 2 (hedge voucher) of both UIs' prints: the fixing's 500,000.00 in its table, the bill's net effect
        // on the supplier in its footer (credited 1,000 g and the total making 52,500.00)
        foreach (['/bill?id='.$id.'&layout=wholesale', '/admin/print/bill/'.$id.'?layout=wholesale', '/billhedgevoucher?id='.$id, '/admin/print/bill/'.$id.'/hedge-voucher'] as $url) {
            $html = $this->get($url)->assertOk()->getContent();
            $voucher = substr($html, (int) strpos($html, 'data-hedge-voucher='));
            $text = $this->text($voucher);
            $this->assertStringContainsString('S/N Desc Pure Weight Metal Amount 1 Pure Gold 1,000.000 500,000.00', $text, $label.' '.$url.': voucher table');
            $this->assertStringContainsString('Total 1,000.000 500,000.00', $text, $label.' '.$url.': voucher total');
            $this->assertSame('Credited GOLD(g) 1,000.000 One Thousand Credited AED 52,500.00 Fifty-two Thousand Five Hundred', $this->footer($voucher),
                $label.' '.$url.': footer = what the supplier is credited');
            $this->assertStringNotContainsString('500,000.52', $text, $label.' '.$url.': not the unrounded metal value');
            $this->assertStringNotContainsString('Debited AED', $text, $label.' '.$url.': the supplier is not debited');
        }
    }

    /** The footer text of the (first) hedge voucher in $html: the document's net effect on the party. */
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

    /** The Rate (Ounce) that values $pure g at $metal by the pages' formula, so a re-save keeps the figures. */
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

    /** A classic bill post: one line, the page's figures with VAT on the making of a hedged bill; total = Σ − rounding. */
    private function billForm(int $party, float $gross, float $purity, float $subtotal, float $making, float $rounding, bool $edit = false,
        int $type = HedgeFixing::FIX, int $hedge = HedgeFixing::HEDGE): array
    {
        $pure = round($gross * $purity, 3);
        $vat = round(($hedge === HedgeFixing::HEDGE || $type === HedgeFixing::UNFIX ? $making : $subtotal) * 0.05, 2);
        $rate = $this->ounceRate($subtotal - $making, $pure);
        $form = [
            'billnumber' => (int) DB::table('tbl_bill')->max('id') + 1,
            'billtype' => $type, 'billhedgetype' => $hedge, 'billtax' => 1, 'billrefnumber' => 'HRF-'.uniqid(),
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

    /** A classic invoice post (retail: total = Σ − rounding; the wholesale page adds it). */
    private function invoiceForm(int $party, int $type, float $gross, float $purity, float $subtotal, float $making, float $rounding, bool $retail = false): array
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
            'productvat' => [$vat], 'producttotal' => [$subtotal + $vat], 'subtotalamountshow' => $subtotal, 'vatamountshow' => $vat,
            'totalamountshow' => $subtotal + $vat + ($retail ? -$rounding : $rounding), 'roundingamount' => $rounding, 'totalquantityshow' => 1, 'totalgweightshow' => $gross,
            'totalpweightshow' => $pure,
        ];
    }
}

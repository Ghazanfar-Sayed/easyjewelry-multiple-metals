<?php

namespace Tests\Feature;

use App\Filament\Pages\Reports\PartyStatement;
use App\Filament\Resources\Bills\Pages\CreateBill;
use App\Filament\Resources\Bills\Pages\EditBill;
use App\Filament\Resources\Invoices\Pages\CreateInvoice;
use App\Filament\Resources\Invoices\Pages\EditInvoice;
use App\Filament\Resources\Invoices\Schemas\InvoiceForm;
use App\Filament\Support\InvoiceMath;
use App\Filament\Support\ItemPicker;
use App\Models\User;
use App\Services\SiteConfig;
use App\Services\TrialBalanceService;
use App\Support\BalanceCache;
use App\Support\HedgeFixing;
use App\Support\SupplierCredit;
use Illuminate\Foundation\Http\Middleware\VerifyCsrfToken;
use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\DB;
use Livewire\Livewire;
use Tests\Concerns\InsertsLegacyRows;
use Tests\TestCase;

/**
 * "Hedge" on a purchase bill / sales invoice turns the document to the other side at its rate
 * (App\Support\HedgeFixing): an Unfix document's grams become money owed, a Fix document's metal value
 * becomes grams owed (the legacy Fix + Hedge, restored 2026-11-29).
 *
 * Sign convention of the party balance (App\Services\PartyBalanceService): grams > 0 = the party owes
 * us grams, money > 0 = the party owes us money. One case = a fresh party, 100 g pure, making 500,
 * Rate (Ounce) 2,000 (metal value V = 100 / grams_per_ounce_rate × 2,000), tax-free.
 *
 *   purchase bill   Unfix              → supplier −100 g, −500
 *                   Fix                → supplier    0 g, −(V + 500)
 *                   Unfix + Hedge      → supplier    0 g, −(V + 500)   (Buy fixing, type 0, amount V)
 *                   Fix + Hedge        → supplier −100 g, −500         (Sell fixing, type 1, amount V)
 *                   Unfix + Hedge, rate 0 → refused
 *   sales invoice   Unfix              → customer +100 g, +500
 *                   Fix                → customer    0 g, +(V + 500)
 *                   Unfix + Hedge      → customer    0 g, +(V + 500)   (Sell fixing, type 1, amount V)
 *                   Fix + Hedge        → customer +100 g, +500         (Buy fixing, type 0, amount V)
 *                   Unfix + Hedge, rate 0 → refused
 *
 * Both UIs (classic POST and the Filament panel). Rolled back:
 *
 *   APP_ENV=testing vendor/bin/phpunit --no-configuration --bootstrap vendor/autoload.php tests/Feature/HedgeDirectionTest.php
 */
class HedgeDirectionTest extends TestCase
{
    use InsertsLegacyRows;

    private const RATE = 2000;

    private const MAKING = 500;

    private const GRAMS = 100;

    private User $admin;

    private int $home;

    private int $item;

    private int $salesman;

    private float $value;

    /** @var array<int, list<int>> fresh parties by type, made before any panel page caches its party options */
    private array $parties = [];

    protected function setUp(): void
    {
        parent::setUp();

        DB::beginTransaction();
        BalanceCache::flush();
        $this->withoutMiddleware(VerifyCsrfToken::class);
        $this->admin = User::where('role', 1)->firstOrFail();
        $this->actingAs($this->admin);

        DB::table('tbl_config')->where('id', 1)->update(['vat_rate' => 5, 'amount_accuracy' => 2, 'weight_accuracy' => 3]);
        app(SiteConfig::class)->refresh();

        $this->home = (int) DB::table('tbl_branch')->orderBy('id')->value('id');
        DB::table('tbl_invoice_number')->update(['branch_'.$this->home => (int) DB::table('tbl_invoice')->max('id') + 1]);
        $this->item = $this->row('tbl_item', ['karat' => '', 'item_code' => 'HDG'.uniqid(), 'description' => 'HDG bar', 'standard_purity' => 1,
            'actual_purity' => 1, 'barcodeable' => 2, 'taxable' => 1]);
        $this->salesman = $this->row('tbl_salesman', ['name' => 'HDG Salesman', 'branch' => $this->home, 'active' => 1]);
        $this->value = InvoiceMath::amount(InvoiceMath::retailMetalValue(self::GRAMS, self::RATE, 1));
        foreach ([1, 2] as $type) {
            for ($i = 0; $i < 12; $i++) {
                $this->parties[$type][] = $this->row('tbl_party', ['party_name' => 'HDG Party '.uniqid(), 'type' => $type, 'contact_number' => 'HDG-'.uniqid(), 'currency' => 1, 'branch' => $this->home]);
            }
        }
    }

    protected function tearDown(): void
    {
        DB::rollBack();
        app(SiteConfig::class)->refresh();
        BalanceCache::flush();

        parent::tearDown();
    }

    // ------------------------------------------------------------------ the probe table

    public function test_the_posting_of_every_case_in_both_uis(): void
    {
        $v = $this->value;
        $m = self::MAKING;
        $g = self::GRAMS;

        // [document, ui, type, hedge, rate] => [grams, money, fixing type or null] (null row = refused)
        $expected = [
            'bill classic Unfix' => [-$g, -$m, null],
            'bill classic Fix' => [0.0, -($v + $m), null],
            'bill classic Unfix+Hedge' => [0.0, -($v + $m), HedgeFixing::BUY],
            'bill classic Unfix+Hedge rate 0' => null,
            'bill classic Fix+Hedge' => [-$g, -$m, HedgeFixing::SELL],
            'bill panel Unfix' => [-$g, -$m, null],
            'bill panel Fix' => [0.0, -($v + $m), null],
            'bill panel Unfix+Hedge' => [0.0, -($v + $m), HedgeFixing::BUY],
            'bill panel Unfix+Hedge rate 0' => null,
            'bill panel Fix+Hedge' => [-$g, -$m, HedgeFixing::SELL],
            'invoice classic Unfix' => [(float) $g, (float) $m, null],
            'invoice classic Fix' => [0.0, $v + $m, null],
            'invoice classic Unfix+Hedge' => [0.0, $v + $m, HedgeFixing::SELL],
            'invoice classic Unfix+Hedge rate 0' => null,
            'invoice classic Fix+Hedge' => [(float) $g, (float) $m, HedgeFixing::BUY],
            'invoice panel Unfix' => [(float) $g, (float) $m, null],
            'invoice panel Fix' => [0.0, $v + $m, null],
            'invoice panel Unfix+Hedge' => [0.0, $v + $m, HedgeFixing::SELL],
            'invoice panel Unfix+Hedge rate 0' => null,
            'invoice panel Fix+Hedge' => [(float) $g, (float) $m, HedgeFixing::BUY],
        ];

        $actual = [];
        foreach (array_keys($expected) as $case) {
            $actual[$case] = $this->runCase($case);
        }

        $table = $this->table($actual);
        foreach ($expected as $case => $want) {
            if ($want === null) {
                $this->assertNull($actual[$case], $case.' is refused'.$table);

                continue;
            }
            $this->assertNotNull($actual[$case], $case.' is saved'.$table);
            $this->assertEqualsWithDelta($want[0], $actual[$case][0], 0.001, $case.': grams'.$table);
            $this->assertEqualsWithDelta($want[1], $actual[$case][1], 0.05, $case.': money'.$table);
            $this->assertSame($want[2], $actual[$case][2], $case.': fixing type'.$table);
            if ($want[2] !== null) {
                $this->assertEqualsWithDelta($v, $actual[$case][3], 0.05, $case.': fixing amount = metal value'.$table);
                $this->assertEqualsWithDelta(self::RATE, $actual[$case][4], 0.001, $case.': fixing rate = the document rate'.$table);
            }
        }

        $this->assertTrialBalanceBalanced();
    }

    public function test_the_refusals_say_why(): void
    {
        $bill = $this->classicBill($this->party(2), 1, 1, 0);
        $bill->assertSessionHas('swal', fn ($swal) => str_contains($swal['text'], 'Rate (Ounce) above 0'));

        $invoice = $this->classicInvoice($this->party(1), 1, 1, 0);
        $invoice->assertSessionHas('swal', fn ($swal) => str_contains($swal['text'], 'Rate (Ounce) above 0'));

        $this->panelBill($this->party(2), 1, 1, 0)->call('create')->assertHasErrors(['data.metalozrate']);
        $this->panelInvoice($this->party(1), 1, 1, 0)->call('create')->assertHasErrors(['data.metalozrate']);
    }

    public function test_the_panel_keeps_hedge_on_a_fix_document(): void
    {
        $page = Livewire::test(CreateBill::class, ['branch' => $this->home])->set('data.billtype', 1)->set('data.billhedgetype', 1);
        $page->set('data.billtype', 2)->assertSet('data.billhedgetype', 1);

        $page = Livewire::test(CreateInvoice::class)->set('data.branch', $this->home)->set('data.invoicetype', 1)->set('data.invoicehedgetype', 1);
        $page->set('data.invoicetype', 2)->assertSet('data.invoicehedgetype', 1);

        // the wholesale invoice opens as the legacy page did: branch 1 Fix + Hedge, branch 2 Unfix + W/O Hedge
        $this->assertSame(1, InvoiceForm::wholesaleHedge(1));
        $this->assertSame(2, InvoiceForm::wholesaleHedge(2));
    }

    public function test_the_direction_table(): void
    {
        $this->assertSame(HedgeFixing::BUY, HedgeFixing::type('bill', HedgeFixing::UNFIX));
        $this->assertSame(HedgeFixing::SELL, HedgeFixing::type('bill', HedgeFixing::FIX));
        $this->assertSame(HedgeFixing::SELL, HedgeFixing::type('invoice', HedgeFixing::UNFIX));
        $this->assertSame(HedgeFixing::BUY, HedgeFixing::type('invoice', HedgeFixing::FIX));
        $this->assertTrue(HedgeFixing::raises(HedgeFixing::FIX, HedgeFixing::HEDGE));
        $this->assertTrue(HedgeFixing::raises(HedgeFixing::UNFIX, HedgeFixing::HEDGE));
        $this->assertFalse(HedgeFixing::raises(HedgeFixing::FIX, HedgeFixing::WITHOUT));
        // VAT on the making only: any hedged document, Unfix or Fix (2026-11-29); only Fix W/O Hedge on the subtotal
        $this->assertTrue(HedgeFixing::vatOnMaking(HedgeFixing::UNFIX, HedgeFixing::HEDGE));
        $this->assertTrue(HedgeFixing::vatOnMaking(HedgeFixing::FIX, HedgeFixing::HEDGE));
        $this->assertFalse(HedgeFixing::vatOnMaking(HedgeFixing::FIX, HedgeFixing::WITHOUT));
        $this->assertTrue(HedgeFixing::taxedOnSubtotal(HedgeFixing::FIX, HedgeFixing::WITHOUT));
        $this->assertFalse(HedgeFixing::taxedOnSubtotal(HedgeFixing::FIX, HedgeFixing::HEDGE));
        $this->assertFalse(HedgeFixing::taxedOnSubtotal(HedgeFixing::UNFIX, HedgeFixing::WITHOUT));
        $this->assertTrue(HedgeFixing::taxedOnSubtotal(HedgeFixing::FIX, null), 'a return (no hedge column) keeps its Fix rule');
        $this->assertNull(HedgeFixing::problem(HedgeFixing::FIX, HedgeFixing::HEDGE, self::RATE, 'bill'));
    }

    /**
     * The client's sample (Fix purchase + "Sales Fixing Hedge Voucher"): a big taxed Fix bill hedged. Since
     * 2026-11-29 the bill is taxed on its making only, like the legacy Tax Bill (MPF-1443: "Making Amount VAT
     * (5%)"), the Sell fixing carries the metal value V without VAT, the supplier ends owed the grams and
     * making + VAT in money. The mirror for a taxed Fix invoice.
     */
    public function test_a_hedged_taxed_fix_document_is_taxed_on_its_making_in_both_uis(): void
    {
        $grams = 540000.0;
        $making = 5400.0;
        $v = InvoiceMath::amount(InvoiceMath::retailMetalValue($grams, self::RATE, 1));
        $subtotal = $v + $making;
        $vat = InvoiceMath::amount($making * 0.05);

        foreach (['classic', 'panel'] as $ui) {
            $supplier = $this->party(2);
            $ui === 'classic'
                ? $this->classicBill($supplier, 2, 1, self::RATE, tax: 1, grams: $grams, making: $making)->assertRedirect()
                : $this->panelBill($supplier, 2, 1, self::RATE, tax: 1, grams: $grams, making: $making)->call('create')->assertHasNoErrors();
            $bill = DB::table('tbl_bill')->where('party', $supplier)->first();
            $this->assertNotNull($bill, $ui.' bill saved');
            $this->assertEqualsWithDelta($vat, (float) $bill->vat, 0.005, $ui.': the VAT is on the making only');
            $this->assertEqualsWithDelta($making + $vat, (float) $bill->totalmaking, 0.005, $ui.': total making = making + VAT');
            $this->assertEqualsWithDelta($subtotal + $vat, (float) $bill->total, 0.05, $ui.': total');
            $fixings = DB::table('tbl_fix_metal')->where('bill_id', $bill->id)->get();
            $this->assertCount(1, $fixings, $ui.': one fixing');
            $this->assertSame(HedgeFixing::SELL, (int) $fixings[0]->type, $ui.': a Sell fixing');
            $this->assertEqualsWithDelta($v, (float) $fixings[0]->amount, 0.05, $ui.': amount V, no VAT');
            $this->assertEqualsWithDelta($grams, (float) $fixings[0]->pweight, 0.001, $ui.': the pure weight');
            $this->assertSame('Bill #'.$bill->id, $fixings[0]->fixingrefnumber);
            [$g, $m] = $this->balance($supplier);
            $this->assertEqualsWithDelta(-$grams, $g, 0.001, $ui.': the supplier is owed the grams');
            $this->assertEqualsWithDelta(-($making + $vat), $m, 0.05, $ui.': and the making + VAT in money');
            // supplier credit can settle what the bill still owes in money: total − V
            $this->assertEqualsWithDelta($making + $vat, SupplierCredit::billAmount($bill), 0.05, $ui.': supplier credit cap');

            // the supplier's statement: the bill credits the money total, its fixing debits V and credits the grams
            $statement = PartyStatement::build($supplier, date('Y-m-d'), date('Y-m-d'));
            $purchase = collect($statement['rows'])->firstWhere('type', 'Metal Purchase');
            $fixing = collect($statement['rows'])->firstWhere('type', 'Metal Fixing');
            $this->assertEqualsWithDelta($subtotal + $vat, (float) $purchase['currency_credit'], 0.05, $ui.': statement bill row');
            $this->assertEqualsWithDelta(0, (float) $purchase['metal_credit'], 0.001);
            $this->assertEqualsWithDelta($v, (float) $fixing['currency_debit'], 0.05, $ui.': statement fixing debits V');
            $this->assertEqualsWithDelta($grams, (float) $fixing['metal_credit'], 0.001, $ui.': and credits the grams');
            $this->assertEqualsWithDelta(-($making + $vat), (float) collect($statement['rows'])->last()['currency_balance'], 0.05);
            $this->assertEqualsWithDelta(-$grams, (float) collect($statement['rows'])->last()['metal_balance'], 0.001);

            $customer = $this->party(1);
            $ui === 'classic'
                ? $this->classicInvoice($customer, 2, 1, self::RATE, tax: 1, grams: $grams, making: $making)->assertRedirect()
                : $this->panelInvoice($customer, 2, 1, self::RATE, tax: 1, grams: $grams, making: $making)->call('create')->assertHasNoErrors();
            $invoice = DB::table('tbl_invoice')->where('party', $customer)->first();
            $this->assertNotNull($invoice, $ui.' invoice saved');
            $this->assertEqualsWithDelta($vat, (float) $invoice->vat, 0.005, $ui.': invoice VAT on the making only');
            $this->assertEqualsWithDelta($making + $vat, (float) $invoice->totalmaking, 0.005, $ui.': invoice total making = making + VAT');
            $fixings = DB::table('tbl_fix_metal')->where('invoice_id', $invoice->id)->get();
            $this->assertCount(1, $fixings);
            $this->assertSame(HedgeFixing::BUY, (int) $fixings[0]->type, $ui.': a Buy fixing');
            $this->assertEqualsWithDelta($v, (float) $fixings[0]->amount, 0.05);
            [$g, $m] = $this->balance($customer);
            $this->assertEqualsWithDelta($grams, $g, 0.001, $ui.': the customer owes the grams');
            $this->assertEqualsWithDelta($making + $vat, $m, 0.05, $ui.': and the making + VAT in money');
        }

        $this->assertTrialBalanceBalanced();
    }

    public function test_editing_switches_the_fixing_with_the_type_and_the_hedge(): void
    {
        $supplier = $this->party(2);
        $this->classicBill($supplier, 2, 1, self::RATE)->assertRedirect();
        $bill = DB::table('tbl_bill')->where('party', $supplier)->first();
        $types = fn () => DB::table('tbl_fix_metal')->where('bill_id', $bill->id)->pluck('type')->map(fn ($t) => (int) $t)->all();
        $this->assertSame([HedgeFixing::SELL], $types());

        $this->post('/editbill?id='.$bill->id, $this->billForm($supplier, 1, 1, self::RATE, edit: true))->assertRedirect();
        $this->assertSame([HedgeFixing::BUY], $types(), 'Fix → Unfix (hedged): a Buy');
        $this->post('/editbill?id='.$bill->id, $this->billForm($supplier, 2, 1, self::RATE, edit: true))->assertRedirect();
        $this->assertSame([HedgeFixing::SELL], $types(), 'Unfix → Fix (hedged): a Sell');
        $this->post('/editbill?id='.$bill->id, $this->billForm($supplier, 2, 2, self::RATE, edit: true))->assertRedirect();
        $this->assertSame([], $types(), 'W/O Hedge: no fixing');

        // the panel: a Fix bill hedged on edit, then made Unfix
        Livewire::test(EditBill::class, ['record' => $bill->id])->set('data.karatrates', false)->set('data.billhedgetype', 1)->call('save')->assertHasNoErrors();
        $this->assertSame([HedgeFixing::SELL], $types());
        Livewire::test(EditBill::class, ['record' => $bill->id])->set('data.karatrates', false)->set('data.billtype', 1)->call('save')->assertHasNoErrors();
        $this->assertSame([HedgeFixing::BUY], $types());

        $customer = $this->party(1);
        $this->classicInvoice($customer, 2, 1, self::RATE)->assertRedirect();
        $invoice = DB::table('tbl_invoice')->where('party', $customer)->first();
        $invoiceTypes = fn () => DB::table('tbl_fix_metal')->where('invoice_id', $invoice->id)->pluck('type')->map(fn ($t) => (int) $t)->all();
        $this->assertSame([HedgeFixing::BUY], $invoiceTypes());
        Livewire::test(EditInvoice::class, ['record' => $invoice->id])->set('data.invoicetype', 1)->call('save')->assertHasNoErrors();
        $this->assertSame([HedgeFixing::SELL], $invoiceTypes(), 'Fix → Unfix (hedged): a Sell');
        Livewire::test(EditInvoice::class, ['record' => $invoice->id])->set('data.invoicehedgetype', 2)->call('save')->assertHasNoErrors();
        $this->assertSame([], $invoiceTypes(), 'W/O Hedge: no fixing');
    }

    public function test_re_saving_an_old_hedged_bill_raises_its_fixing_the_new_way(): void
    {
        // a bill saved by the old code: Unfix + Hedge with a Sell fixing (type 1) against the supplier
        $supplier = $this->party(2);
        $this->classicBill($supplier, 1, 2, self::RATE)->assertRedirect();
        $bill = DB::table('tbl_bill')->where('party', $supplier)->first();
        DB::table('tbl_bill')->where('id', $bill->id)->update(['billhedgetype' => 1]);
        $this->row('tbl_fix_metal', ['type' => 1, 'party' => $supplier, 'pweight' => self::GRAMS, 'amount' => $this->value, 'metalozrate' => self::RATE,
            'date' => date('Y-m-d'), 'currency' => 1, 'exchangerate' => 1, 'memo' => 'Bill #'.$bill->id, 'fixingrefnumber' => 'Bill #'.$bill->id,
            'branch' => $this->home, 'bill_id' => $bill->id]);
        $this->assertEqualsWithDelta(-2 * self::GRAMS, $this->balance($supplier)[0], 0.001, 'the old posting doubled the grams');

        // the classic edit page saves it again: the fixing is raised again, as a Buy
        $this->post('/editbill?id='.$bill->id, $this->billForm($supplier, 1, 1, self::RATE, edit: true))->assertRedirect();
        $fixings = DB::table('tbl_fix_metal')->where('bill_id', $bill->id)->get();
        $this->assertCount(1, $fixings);
        $this->assertSame(HedgeFixing::BUY, (int) $fixings[0]->type);
        [$grams, $money] = $this->balance($supplier);
        $this->assertEqualsWithDelta(0, $grams, 0.001);
        $this->assertEqualsWithDelta(-($this->value + self::MAKING), $money, 0.05);

        // the panel edit page too, from an old Sell fixing again
        DB::table('tbl_fix_metal')->where('bill_id', $bill->id)->update(['type' => 1]);
        Livewire::test(EditBill::class, ['record' => $bill->id])->set('data.karatrates', false)->call('save')->assertHasNoErrors();
        $this->assertSame([HedgeFixing::BUY], DB::table('tbl_fix_metal')->where('bill_id', $bill->id)->pluck('type')->map(fn ($t) => (int) $t)->all());
        $this->assertEqualsWithDelta(0, $this->balance($supplier)[0], 0.001);
    }

    public function test_the_audit_lists_wrong_hedge_fixings_and_writes_nothing(): void
    {
        // an old Unfix + Hedge bill with a Sell fixing, and a Fix + Hedge invoice with a Sell fixing (should be Buy)
        $supplier = $this->party(2);
        $customer = $this->party(1);
        $this->classicBill($supplier, 1, 2, self::RATE)->assertRedirect();
        $bill = DB::table('tbl_bill')->where('party', $supplier)->first();
        DB::table('tbl_bill')->where('id', $bill->id)->update(['billhedgetype' => 1]);
        $billFixing = $this->row('tbl_fix_metal', ['type' => 1, 'party' => $supplier, 'pweight' => self::GRAMS, 'amount' => $this->value,
            'metalozrate' => self::RATE, 'date' => date('Y-m-d'), 'currency' => 1, 'exchangerate' => 1, 'memo' => 'Bill #'.$bill->id,
            'fixingrefnumber' => 'Bill #'.$bill->id, 'branch' => $this->home, 'bill_id' => $bill->id]);

        $this->classicInvoice($customer, 2, 2, self::RATE)->assertRedirect();
        $invoice = DB::table('tbl_invoice')->where('party', $customer)->first();
        DB::table('tbl_invoice')->where('id', $invoice->id)->update(['invoicehedgetype' => 1]);
        $invoiceFixing = $this->row('tbl_fix_metal', ['type' => 1, 'party' => $customer, 'pweight' => self::GRAMS, 'amount' => $this->value,
            'metalozrate' => self::RATE, 'date' => date('Y-m-d'), 'currency' => 1, 'exchangerate' => 1, 'memo' => 'Invoice #'.$invoice->id,
            'fixingrefnumber' => 'Invoice #'.$invoice->id, 'branch' => $this->home, 'invoice_id' => $invoice->id]);

        // a Fix + Hedge bill saved by the pages (a Sell fixing, the legacy direction) is right
        $fixSupplier = $this->party(2);
        $this->classicBill($fixSupplier, 2, 1, self::RATE)->assertRedirect();
        $fixBill = DB::table('tbl_bill')->where('party', $fixSupplier)->first();

        $checksum = fn () => [
            DB::selectOne('checksum table tbl_fix_metal')->Checksum,
            DB::selectOne('checksum table tbl_bill')->Checksum,
            DB::selectOne('checksum table tbl_invoice')->Checksum,
        ];
        $before = $checksum();

        $this->assertSame(0, Artisan::call('ej:hedge-audit'));
        $output = Artisan::output();

        $this->assertSame($before, $checksum(), 'the audit writes nothing');
        $this->assertStringContainsString('Bill #'.$bill->id, $output);
        $this->assertStringContainsString('Invoice #'.$invoice->id, $output);
        $this->assertStringContainsString('#'.$billFixing, $output);
        $this->assertStringContainsString('#'.$invoiceFixing, $output);
        $this->assertStringContainsString('Unfix + Hedge, Sell fixing (should be Buy)', $output);
        $this->assertStringContainsString('Fix + Hedge, Sell fixing (should be Buy)', $output);
        $this->assertStringNotContainsString('Bill #'.$fixBill->id.' ', $output);
        // the bill's supplier: −200 g / −500 now, 0 g / −(V + 500) the new way
        $this->assertStringContainsString(number_format(-2 * self::GRAMS, 3), $output);
        $this->assertStringContainsString(number_format(-($this->value + self::MAKING), 2), $output);
    }

    // ------------------------------------------------------------------ the cases

    /** @return array{0: float, 1: float, 2: ?int, 3: float, 4: float}|null [grams, money, fixing type, fixing amount, fixing rate]; null = refused */
    private function runCase(string $case): ?array
    {
        $bill = str_starts_with($case, 'bill');
        $panel = str_contains($case, 'panel');
        $type = str_contains($case, 'Unfix') ? 1 : 2;
        $hedge = str_contains($case, 'Hedge') ? 1 : 2;
        $rate = str_contains($case, 'rate 0') || ($type === 1 && $hedge === 2) ? 0 : self::RATE;
        $party = $this->party($bill ? 2 : 1);
        $table = $bill ? 'tbl_bill' : 'tbl_invoice';

        if ($panel) {
            $bill ? $this->panelBill($party, $type, $hedge, $rate)->call('create') : $this->panelInvoice($party, $type, $hedge, $rate)->call('create');
        } else {
            $bill ? $this->classicBill($party, $type, $hedge, $rate) : $this->classicInvoice($party, $type, $hedge, $rate);
        }

        $document = DB::table($table)->where('party', $party)->first();
        if ($document === null) {
            return null;
        }
        $fixing = DB::table('tbl_fix_metal')->where($bill ? 'bill_id' : 'invoice_id', $document->id)->first();
        [$grams, $money] = $this->balance($party);

        return [$grams, $money, $fixing ? (int) $fixing->type : null, (float) ($fixing->amount ?? 0), (float) ($fixing->metalozrate ?? 0)];
    }

    private function table(array $actual): string
    {
        $lines = ["\n".str_pad('case', 36).str_pad('grams', 12).str_pad('money', 14).'fixing'];
        foreach ($actual as $case => $row) {
            $lines[] = str_pad($case, 36).($row === null ? 'refused' : str_pad(number_format($row[0], 3), 12).str_pad(number_format($row[1], 2), 14)
                .($row[2] === null ? '-' : 'type '.$row[2].' amount '.number_format($row[3], 2).' rate '.$row[4]));
        }

        return implode("\n", $lines);
    }

    /** A party no case has used yet (1 = customer, 2 = supplier). */
    private function party(int $type): int
    {
        return array_shift($this->parties[$type]);
    }

    /** @return array{0: float, 1: float} [grams, money] of the party, signed like PartyBalanceService */
    private function balance(int $party): array
    {
        BalanceCache::flush();
        $row = fetchpartbal($party);

        return [(float) $row[1], (float) $row[2]];
    }

    private function subtotal(int $rate, ?float $grams = null, ?float $making = null): float
    {
        $making ??= (float) self::MAKING;
        $value = $grams === null ? $this->value : InvoiceMath::amount(InvoiceMath::retailMetalValue($grams, $rate, 1));

        return $rate > 0 ? $value + $making : $making;
    }

    private function billForm(int $party, int $type, int $hedge, int $rate, bool $edit = false, int $tax = 2, ?float $grams = null, ?float $making = null): array
    {
        $subtotal = $this->subtotal($rate, $grams, $making);
        $grams ??= (float) self::GRAMS;
        $making ??= (float) self::MAKING;
        $vat = $tax === 1 ? InvoiceMath::amount($subtotal * 0.05) : 0;
        $form = [
            'billnumber' => (int) DB::table('tbl_bill')->max('id') + 1,
            'billtype' => $type, 'billhedgetype' => $hedge, 'billtax' => $tax, 'billrefnumber' => 'HDG-'.uniqid(),
            'metalozrate' => $rate, 'metalgrate' => $rate > 0 ? InvoiceMath::ounceRateToGramRate($rate, 3.6725) : 0, 'metalexchangerate' => 3.6725,
            'date' => date('d/m/Y'), 'party' => $party, 'currency' => 1, 'billpurchaser' => (int) $this->admin->userid, 'roundingamount' => 0,
            'totalquantityshow' => 1, 'totalgweightshow' => $grams, 'totalpweightshow' => $grams,
            'subtotalamountshow' => $subtotal, 'vatamountshow' => $vat, 'totalamountshow' => $subtotal + $vat,
            'item_id' => [$this->item], 'productdesc' => ['HDG bar'], 'productpurity' => [1], 'productqty' => [1],
            'productgweight' => [$grams], 'productpweight' => [$grams], 'productunitmaking' => [$making / $grams],
            'producttotalmaking' => [$making], 'productsubtotal' => [$subtotal], 'productvat' => [$vat], 'producttotal' => [$subtotal + $vat],
            'productbarcodeable' => [2],
        ];

        return $edit
            ? $form + ['saveeditbill' => 1, 'editbillbranch' => $this->home, 'exchangerateeditbill' => 1]
            : $form + ['saveenterbill' => 1, 'enterbillbranch' => $this->home, 'exchangerateenterbill' => 1];
    }

    private function classicBill(int $party, int $type, int $hedge, int $rate, int $tax = 2, ?float $grams = null, ?float $making = null)
    {
        return $this->post('/enterbill?branch='.$this->home, $this->billForm($party, $type, $hedge, $rate, tax: $tax, grams: $grams, making: $making));
    }

    private function classicInvoice(int $party, int $type, int $hedge, int $rate, int $tax = 2, ?float $grams = null, ?float $making = null)
    {
        $subtotal = $this->subtotal($rate, $grams, $making);
        $grams ??= (float) self::GRAMS;
        $making ??= (float) self::MAKING;
        $vat = $tax === 1 ? InvoiceMath::amount($subtotal * 0.05) : 0;

        return $this->post('/createinvoice?branch='.$this->home, [
            'savecreateinvoice' => '', 'createinvoicebranch' => $this->home, 'date' => date('d/m/Y'), 'party' => $party, 'currency' => 1,
            'exchangeratecreateinvoice' => 1, 'metalozrate' => $rate, 'metalgrate' => $rate > 0 ? InvoiceMath::ounceRateToGramRate($rate, 3.6725) : 0,
            'metalexchangerate' => 3.6725, 'invoicetype' => $type, 'invoicehedgetype' => $hedge, 'invoicetax' => $tax, 'invoiceterm' => 1,
            'invoicesalesman' => $this->salesman, 'item_id' => [$this->item], 'productdetailsid' => [0], 'productbarcodeable' => [2],
            'productdesc' => ['HDG bar'], 'productpurity' => [1], 'productqty' => [1], 'productgweight' => [$grams], 'productpweight' => [$grams],
            'productunitmaking' => [$making / $grams], 'producttotalmaking' => [$making], 'productsubtotal' => [$subtotal],
            'productvat' => [$vat], 'producttotal' => [$subtotal + $vat], 'subtotalamountshow' => $subtotal, 'vatamountshow' => $vat, 'totalamountshow' => $subtotal + $vat,
            'roundingamount' => 0, 'totalquantityshow' => 1, 'totalgweightshow' => $grams, 'totalpweightshow' => $grams,
        ]);
    }

    private function panelBill(int $party, int $type, int $hedge, int $rate, int $tax = 2, ?float $grams = null, ?float $making = null)
    {
        $subtotal = $this->subtotal($rate, $grams, $making);
        $grams ??= (float) self::GRAMS;
        $making ??= (float) self::MAKING;

        return Livewire::test(CreateBill::class, ['branch' => $this->home])
            ->set('data.party', $party)
            ->set('data.billtype', $type)
            ->set('data.billhedgetype', $hedge)
            ->set('data.billtax', $tax)
            ->set('data.billrefnumber', 'HDG-P-'.uniqid())
            ->set('data.karatrates', false)
            ->set('data.metalozrate', $rate)
            ->set('data.details', ['l1' => [
                'item_id' => $this->item, 'description' => 'HDG bar', 'purity' => 1, 'quantity' => 1, 'gweight' => $grams, 'taxable' => 1,
                'karat' => '', 'subtotal' => $subtotal, 'totalmaking' => $making, 'barcodeable' => 2, 'indetailsid' => null, 'tid' => 0, 'pieces' => [],
            ]])
            ->set('data.payments', []);
    }

    private function panelInvoice(int $party, int $type, int $hedge, int $rate, int $tax = 2, ?float $grams = null, ?float $making = null)
    {
        $subtotal = $this->subtotal($rate, $grams, $making);
        $grams ??= (float) self::GRAMS;
        $making ??= (float) self::MAKING;
        $vat = $tax === 1 ? InvoiceMath::amount($subtotal * 0.05) : 0;

        return Livewire::test(CreateInvoice::class)
            ->set('data.branch', $this->home)
            ->set('data.party', $party)
            ->set('data.salesman', $this->salesman)
            ->set('data.invoicetype', $type)
            ->set('data.invoicehedgetype', $hedge)
            ->set('data.invoicetax', $tax)
            ->set('data.metalozrate', $rate)
            ->set('data.items', ['a' => [
                'pid' => ItemPicker::encode(ItemPicker::NONBARCODE, $this->item), 'item_id' => $this->item, 'item_details_id' => $this->item, 'barcodeable' => 2, 'taxable' => 1, 'karat' => '',
                'description' => 'HDG bar', 'purity' => '1', 'quantity' => 1, 'gweight' => (string) $grams, 'pweight' => (string) $grams,
                'unitmaking' => number_format($making / $grams, 2, '.', ''), 'totalmaking' => (string) $making, 'subtotal' => (string) $subtotal, 'vat' => (string) $vat, 'total' => (string) ($subtotal + $vat),
            ]])
            ->set('data.payments', []);
    }

    private function assertTrialBalanceBalanced(): void
    {
        BalanceCache::flush();
        $tb = app(TrialBalanceService::class)->build(null, date('Y-m-d'), $this->home, true);

        $this->assertEqualsWithDelta($tb['debit'], $tb['credit'], 0.01, 'the Trial Balance of the branch is balanced');
    }
}

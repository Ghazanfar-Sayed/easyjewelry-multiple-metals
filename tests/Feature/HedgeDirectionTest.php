<?php

namespace Tests\Feature;

use App\Filament\Resources\Bills\Pages\CreateBill;
use App\Filament\Resources\Bills\Pages\EditBill;
use App\Filament\Resources\Invoices\Pages\CreateInvoice;
use App\Filament\Support\InvoiceMath;
use App\Filament\Support\ItemPicker;
use App\Models\User;
use App\Services\SiteConfig;
use App\Services\TrialBalanceService;
use App\Support\BalanceCache;
use App\Support\HedgeFixing;
use Illuminate\Foundation\Http\Middleware\VerifyCsrfToken;
use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\DB;
use Livewire\Livewire;
use Tests\Concerns\InsertsLegacyRows;
use Tests\TestCase;

/**
 * "Hedge" on a purchase bill / sales invoice fixes the price of Unfix gold (App\Support\HedgeFixing):
 * the grams the document leaves owed are turned into money at the document's rate.
 *
 * Sign convention of the party balance (App\Services\PartyBalanceService): grams > 0 = the party owes
 * us grams, money > 0 = the party owes us money. One case = a fresh party, 100 g pure, making 500,
 * Rate (Ounce) 2,000 (metal value V = 100 / grams_per_ounce_rate × 2,000), tax-free.
 *
 *   purchase bill   Unfix              → supplier −100 g, −500
 *                   Fix                → supplier    0 g, −(V + 500)
 *                   Unfix + Hedge      → supplier    0 g, −(V + 500)   (Buy fixing, type 0, amount V)
 *                   Unfix + Hedge, rate 0 / Fix + Hedge → refused
 *   sales invoice   Unfix              → customer +100 g, +500
 *                   Fix                → customer    0 g, +(V + 500)
 *                   Unfix + Hedge      → customer    0 g, +(V + 500)   (Sell fixing, type 1, amount V)
 *                   Unfix + Hedge, rate 0 / Fix + Hedge → refused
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
            'bill classic Fix+Hedge' => null,
            'bill panel Unfix' => [-$g, -$m, null],
            'bill panel Fix' => [0.0, -($v + $m), null],
            'bill panel Unfix+Hedge' => [0.0, -($v + $m), HedgeFixing::BUY],
            'bill panel Unfix+Hedge rate 0' => null,
            'bill panel Fix+Hedge' => null,
            'invoice classic Unfix' => [(float) $g, (float) $m, null],
            'invoice classic Fix' => [0.0, $v + $m, null],
            'invoice classic Unfix+Hedge' => [0.0, $v + $m, HedgeFixing::SELL],
            'invoice classic Unfix+Hedge rate 0' => null,
            'invoice classic Fix+Hedge' => null,
            'invoice panel Unfix' => [(float) $g, (float) $m, null],
            'invoice panel Fix' => [0.0, $v + $m, null],
            'invoice panel Unfix+Hedge' => [0.0, $v + $m, HedgeFixing::SELL],
            'invoice panel Unfix+Hedge rate 0' => null,
            'invoice panel Fix+Hedge' => null,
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
        $bill = $this->classicBill($this->party(2), 2, 1, self::RATE);
        $bill->assertSessionHas('swal', fn ($swal) => str_contains($swal['text'], 'Hedge fixes the price of Unfix gold'));

        $bill = $this->classicBill($this->party(2), 1, 1, 0);
        $bill->assertSessionHas('swal', fn ($swal) => str_contains($swal['text'], 'Rate (Ounce) above 0'));

        $invoice = $this->classicInvoice($this->party(1), 2, 1, self::RATE);
        $invoice->assertSessionHas('swal', fn ($swal) => str_contains($swal['text'], 'Hedge fixes the price of Unfix gold'));

        $this->panelBill($this->party(2), 2, 1, self::RATE)->call('create')->assertHasErrors(['data.billhedgetype']);
        $this->panelBill($this->party(2), 1, 1, 0)->call('create')->assertHasErrors(['data.metalozrate']);
        $this->panelInvoice($this->party(1), 2, 1, self::RATE)->call('create')->assertHasErrors(['data.invoicehedgetype']);
        $this->panelInvoice($this->party(1), 1, 1, 0)->call('create')->assertHasErrors(['data.metalozrate']);
    }

    public function test_the_panel_offers_no_hedge_on_a_fix_document(): void
    {
        $page = Livewire::test(CreateBill::class, ['branch' => $this->home])->set('data.billtype', 1)->set('data.billhedgetype', 1);
        $page->set('data.billtype', 2)->assertSet('data.billhedgetype', 2);

        $page = Livewire::test(CreateInvoice::class)->set('data.branch', $this->home)->set('data.invoicetype', 1)->set('data.invoicehedgetype', 1);
        $page->set('data.invoicetype', 2)->assertSet('data.invoicehedgetype', 2);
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
        // an old Unfix + Hedge bill with a Sell fixing, and an old Fix + Hedge invoice with a Buy fixing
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
        $invoiceFixing = $this->row('tbl_fix_metal', ['type' => 0, 'party' => $customer, 'pweight' => self::GRAMS, 'amount' => $this->value,
            'metalozrate' => self::RATE, 'date' => date('Y-m-d'), 'currency' => 1, 'exchangerate' => 1, 'memo' => 'Invoice #'.$invoice->id,
            'fixingrefnumber' => 'Invoice #'.$invoice->id, 'branch' => $this->home, 'invoice_id' => $invoice->id]);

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
        $this->assertStringContainsString('Fix + Hedge', $output);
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

    private function subtotal(int $rate): float
    {
        return $rate > 0 ? $this->value + self::MAKING : (float) self::MAKING;
    }

    private function billForm(int $party, int $type, int $hedge, int $rate, bool $edit = false): array
    {
        $subtotal = $this->subtotal($rate);
        $form = [
            'billnumber' => (int) DB::table('tbl_bill')->max('id') + 1,
            'billtype' => $type, 'billhedgetype' => $hedge, 'billtax' => 2, 'billrefnumber' => 'HDG-'.uniqid(),
            'metalozrate' => $rate, 'metalgrate' => $rate > 0 ? InvoiceMath::ounceRateToGramRate($rate, 3.6725) : 0, 'metalexchangerate' => 3.6725,
            'date' => date('d/m/Y'), 'party' => $party, 'currency' => 1, 'billpurchaser' => (int) $this->admin->userid, 'roundingamount' => 0,
            'totalquantityshow' => 1, 'totalgweightshow' => self::GRAMS, 'totalpweightshow' => self::GRAMS,
            'subtotalamountshow' => $subtotal, 'vatamountshow' => 0, 'totalamountshow' => $subtotal,
            'item_id' => [$this->item], 'productdesc' => ['HDG bar'], 'productpurity' => [1], 'productqty' => [1],
            'productgweight' => [self::GRAMS], 'productpweight' => [self::GRAMS], 'productunitmaking' => [self::MAKING / self::GRAMS],
            'producttotalmaking' => [self::MAKING], 'productsubtotal' => [$subtotal], 'productvat' => [0], 'producttotal' => [$subtotal],
            'productbarcodeable' => [2],
        ];

        return $edit
            ? $form + ['saveeditbill' => 1, 'editbillbranch' => $this->home, 'exchangerateeditbill' => 1]
            : $form + ['saveenterbill' => 1, 'enterbillbranch' => $this->home, 'exchangerateenterbill' => 1];
    }

    private function classicBill(int $party, int $type, int $hedge, int $rate)
    {
        return $this->post('/enterbill?branch='.$this->home, $this->billForm($party, $type, $hedge, $rate));
    }

    private function classicInvoice(int $party, int $type, int $hedge, int $rate)
    {
        $subtotal = $this->subtotal($rate);

        return $this->post('/createinvoice?branch='.$this->home, [
            'savecreateinvoice' => '', 'createinvoicebranch' => $this->home, 'date' => date('d/m/Y'), 'party' => $party, 'currency' => 1,
            'exchangeratecreateinvoice' => 1, 'metalozrate' => $rate, 'metalgrate' => $rate > 0 ? InvoiceMath::ounceRateToGramRate($rate, 3.6725) : 0,
            'metalexchangerate' => 3.6725, 'invoicetype' => $type, 'invoicehedgetype' => $hedge, 'invoicetax' => 2, 'invoiceterm' => 1,
            'invoicesalesman' => $this->salesman, 'item_id' => [$this->item], 'productdetailsid' => [0], 'productbarcodeable' => [2],
            'productdesc' => ['HDG bar'], 'productpurity' => [1], 'productqty' => [1], 'productgweight' => [self::GRAMS], 'productpweight' => [self::GRAMS],
            'productunitmaking' => [self::MAKING / self::GRAMS], 'producttotalmaking' => [self::MAKING], 'productsubtotal' => [$subtotal],
            'productvat' => [0], 'producttotal' => [$subtotal], 'subtotalamountshow' => $subtotal, 'vatamountshow' => 0, 'totalamountshow' => $subtotal,
            'roundingamount' => 0, 'totalquantityshow' => 1, 'totalgweightshow' => self::GRAMS, 'totalpweightshow' => self::GRAMS,
        ]);
    }

    private function panelBill(int $party, int $type, int $hedge, int $rate)
    {
        return Livewire::test(CreateBill::class, ['branch' => $this->home])
            ->set('data.party', $party)
            ->set('data.billtype', $type)
            ->set('data.billhedgetype', $hedge)
            ->set('data.billtax', 2)
            ->set('data.billrefnumber', 'HDG-P-'.uniqid())
            ->set('data.karatrates', false)
            ->set('data.metalozrate', $rate)
            ->set('data.details', ['l1' => [
                'item_id' => $this->item, 'description' => 'HDG bar', 'purity' => 1, 'quantity' => 1, 'gweight' => self::GRAMS, 'taxable' => 1,
                'karat' => '', 'subtotal' => $this->subtotal($rate), 'totalmaking' => self::MAKING, 'barcodeable' => 2, 'indetailsid' => null, 'tid' => 0, 'pieces' => [],
            ]])
            ->set('data.payments', []);
    }

    private function panelInvoice(int $party, int $type, int $hedge, int $rate)
    {
        $subtotal = (string) $this->subtotal($rate);

        return Livewire::test(CreateInvoice::class)
            ->set('data.branch', $this->home)
            ->set('data.party', $party)
            ->set('data.salesman', $this->salesman)
            ->set('data.invoicetype', $type)
            ->set('data.invoicehedgetype', $hedge)
            ->set('data.invoicetax', 2)
            ->set('data.metalozrate', $rate)
            ->set('data.items', ['a' => [
                'pid' => ItemPicker::encode(ItemPicker::NONBARCODE, $this->item), 'item_id' => $this->item, 'item_details_id' => $this->item, 'barcodeable' => 2, 'taxable' => 1, 'karat' => '',
                'description' => 'HDG bar', 'purity' => '1', 'quantity' => 1, 'gweight' => (string) self::GRAMS, 'pweight' => (string) self::GRAMS,
                'unitmaking' => '5.00', 'totalmaking' => (string) self::MAKING, 'subtotal' => $subtotal, 'vat' => '0', 'total' => $subtotal,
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

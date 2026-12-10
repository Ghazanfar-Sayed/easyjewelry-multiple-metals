<?php

namespace Tests\Feature;

use App\Filament\Resources\Bills\Pages\CreateBill;
use App\Filament\Resources\Bills\Pages\CreateBillWholesale;
use App\Filament\Resources\Bills\Pages\EditBill;
use App\Filament\Resources\Bills\Pages\ViewBill;
use App\Filament\Resources\Bills\Schemas\BillForm;
use App\Filament\Resources\Bills\Support\BillWriter;
use App\Filament\Resources\PurchaseReturns\Pages\CreatePurchaseReturn;
use App\Filament\Resources\SalesReturns\Pages\CreateSalesReturn;
use App\Filament\Support\BillMath;
use App\Filament\Support\TransactionMath;
use App\Models\User;
use App\Services\PurchaseAnalysisService;
use App\Services\SiteConfig;
use App\Support\BalanceCache;
use App\Support\BillMetalRate;
use App\Support\HedgeFixing;
use App\Support\Metal;
use App\Support\NoGoldValue;
use Filament\Facades\Filament;
use Illuminate\Foundation\Http\Middleware\VerifyCsrfToken;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;
use Livewire\Livewire;
use Tests\Concerns\InsertsLegacyRows;
use Tests\TestCase;

/**
 * One metal per purchase bill: the page layout of a bill of a metal other than Gold
 * (App\Support\BillMetalRate, tbl_bill.metal_rate). Such a bill has no ounce rate: Rate (Ounce), Rate (g) and the
 * Karat Rates switch are hidden (still posted), "<Metal> rate (AED / pure g)" takes their place, pre-filled from
 * Metal Types and editable per bill; its lines, its hedge fixing and its prints use it. Gold bills are unchanged.
 *
 * Runs against the development MySQL database (.env) inside a transaction that is always rolled back:
 *
 *   APP_ENV=testing vendor/bin/phpunit --no-configuration --bootstrap vendor/autoload.php tests/Feature/BillMetalLayoutTest.php
 */
class BillMetalLayoutTest extends TestCase
{
    use InsertsLegacyRows;

    private User $admin;

    private int $silver;

    /** Trades Gold and Silver. */
    private int $branch;

    /** @var array<string, int> gold, silver (non-barcode items) */
    private array $item = [];

    protected function setUp(): void
    {
        parent::setUp();

        DB::beginTransaction();
        BalanceCache::flush();
        $this->withoutMiddleware(VerifyCsrfToken::class);
        $this->admin = User::where('role', 1)->firstOrFail();
        $this->actingAs($this->admin);
        Filament::setCurrentPanel(Filament::getPanel('admin'));

        DB::table('tbl_config')->where('id', 1)->update(['vat_rate' => 5, 'amount_accuracy' => 2, 'weight_accuracy' => 3, 'exchange_rate_accuracy' => 4, 'closing_date' => null]);
        DB::table('tbl_branch')->update(['closing_date' => null]);
        app(SiteConfig::class)->refresh();

        $this->silver = $this->row('tbl_metal_type', ['name' => 'BML Silver '.uniqid(), 'rate' => 3.5]);
        $this->branch = $this->row('tbl_branch', ['name' => 'BML Branch']);
        DB::table('tbl_branch_metal_type')->insert([
            ['branch_id' => $this->branch, 'metal_type_id' => Metal::GOLD],
            ['branch_id' => $this->branch, 'metal_type_id' => $this->silver],
        ]);

        $line = ['standard_purity' => 0.92, 'actual_purity' => 0.92, 'barcodeable' => 2, 'taxable' => 1, 'karat' => ''];
        foreach (['gold' => Metal::GOLD, 'silver' => $this->silver] as $key => $metal) {
            $this->item[$key] = $this->row('tbl_item', ['item_code' => 'BML-'.strtoupper($key).'-'.uniqid(), 'description' => 'BML '.$key, 'metal_type_id' => $metal] + $line);
        }

        Metal::flush();
    }

    protected function tearDown(): void
    {
        DB::rollBack();
        Metal::flush();
        BalanceCache::flush();
        app(SiteConfig::class)->refresh();

        parent::tearDown();
    }

    // ------------------------------------------------------------------ Classic layout

    public function test_a_classic_silver_bill_shows_its_metal_rate_instead_of_the_ounce_rate(): void
    {
        $label = Metal::label($this->silver).' rate ('.BillMetalRate::currency().' / pure g)';

        foreach (['enterbill', 'enterbill1', 'enterbillwholesale'] as $page) {
            $this->get('/'.$page.'?branch='.$this->branch.'&metal='.$this->silver)->assertOk()
                ->assertViewHas('billmetalrate', 3.5)
                ->assertSee($label)
                ->assertSee('name="metal_rate" id="billmetalrate"', false)
                ->assertSee('value="3.5"', false)
                ->assertSee('data-metal="'.Metal::label($this->silver).'"', false)
                // Rate (Ounce), its Karat Rates button and Rate (g) are still on the form (posted), hidden and not required
                ->assertSeeInOrder(['id="billmetalrate"', 'style="display:none"', 'Rate (Ounce)', 'name="metalozrate"'], false);
            $html = $this->get('/'.$page.'?branch='.$this->branch.'&metal='.$this->silver)->getContent();
            $this->assertDoesNotMatchRegularExpression('/id="metalozrate"[^>]*required/', $html, $page);
            $this->assertDoesNotMatchRegularExpression('/id="metalgrate"[^>]*required/', $html, $page);
        }

        // a Gold bill is unchanged: no metal rate, Rate (Ounce) shown and required
        foreach (['enterbill', 'enterbill1', 'enterbillwholesale'] as $page) {
            $response = $this->get('/'.$page.'?branch='.$this->branch.'&metal='.Metal::GOLD)->assertOk()
                ->assertViewHas('billmetalrate', null)
                ->assertDontSee('id="billmetalrate"', false)
                ->assertSee('Rate (Ounce)');
            $this->assertMatchesRegularExpression('/id="metalozrate"[^>]*required/', $response->getContent(), $page);
            $this->assertMatchesRegularExpression('/id="metalgrate"[^>]*required/', $response->getContent(), $page);
            $this->assertDoesNotMatchRegularExpression('/<div\s+style="display:none"\s*>\s*<label>Rate \(Ounce\)/', $response->getContent(), $page);
        }
    }

    public function test_classic_saves_the_posted_metal_rate_and_refuses_a_fix_bill_without_one(): void
    {
        $supplier = $this->supplier();

        // a Fix silver bill needs its rate
        $this->post('/enterbill?branch='.$this->branch, $this->classicForm($supplier, $this->item['silver'], $this->silver, ['metal_rate' => '0']))
            ->assertSessionHas('swal', fn ($swal) => str_contains($swal['text'], 'Enter the '.Metal::label($this->silver).' rate'));

        // the posted rate is stored (a Fix bill whose hidden gold Rate (Ounce) is 0: the metal rate prices it)
        $this->post('/enterbill?branch='.$this->branch, $this->classicForm($supplier, $this->item['silver'], $this->silver, ['metal_rate' => '4.25', 'metalozrate' => 0]))
            ->assertSessionMissing('swal')->assertRedirect();
        $id = (int) DB::table('tbl_bill')->max('id');
        $bill = DB::table('tbl_bill')->where('id', $id)->first();
        $this->assertSame(4.25, (float) $bill->metal_rate);
        $this->assertSame(2, (int) $bill->billtype);
        $this->assertSame(63.2, (float) DB::table('tbl_bill_details')->where('bill_id', $id)->value('totalmaking'));

        // a Gold bill stores none, whatever is posted
        $this->post('/enterbillwholesale?branch='.$this->branch, $this->classicForm($supplier, $this->item['gold'], Metal::GOLD, ['metal_rate' => '9']))
            ->assertSessionMissing('swal')->assertRedirect();
        $this->assertNull(DB::table('tbl_bill')->where('id', (int) DB::table('tbl_bill')->max('id'))->value('metal_rate'));

        // the edit page shows the stored rate, an edit saves the new one
        $this->get('/editbill?id='.$id)->assertOk()->assertViewHas('billmetalrate', 4.25)->assertSee('value="4.25"', false);
        $this->get('/editbillwholesale?id='.$id)->assertOk()->assertViewHas('billmetalrate', 4.25);
        $this->get('/viewbill?id='.$id)->assertOk()->assertViewHas('billmetalrate', 4.25)->assertSee('id="billmetalrate"', false);
        $this->post('/editbill?id='.$id, $this->classicForm($supplier, $this->item['silver'], null, ['metal_rate' => '5'], edit: true))
            ->assertSessionMissing('swal')->assertRedirect();
        $this->assertSame(5.0, (float) DB::table('tbl_bill')->where('id', $id)->value('metal_rate'));

        // a bill saved before the column: its metal's Metal Types rate
        DB::table('tbl_bill')->where('id', $id)->update(['metal_rate' => null]);
        $this->get('/editbill?id='.$id)->assertOk()->assertViewHas('billmetalrate', 3.5);
    }

    public function test_a_classic_hedged_silver_bill_fixes_at_its_metal_rate(): void
    {
        $supplier = $this->supplier();

        // Unfix + Hedge, the hidden gold Rate (Ounce) at 0: the hedge is priced by the silver rate, not refused
        $this->post('/enterbill?branch='.$this->branch, $this->classicForm($supplier, $this->item['silver'], $this->silver,
            ['metal_rate' => '4', 'metalozrate' => 0, 'metalgrate' => 0, 'billtype' => HedgeFixing::UNFIX, 'billhedgetype' => HedgeFixing::HEDGE]))
            ->assertSessionMissing('swal')->assertRedirect();
        $id = (int) DB::table('tbl_bill')->max('id');

        $fixing = DB::table('tbl_fix_metal')->where('bill_id', $id)->first();
        $this->assertNotNull($fixing);
        $this->assertSame($this->silver, (int) $fixing->metal_type_id);
        $this->assertSame(4.0, (float) $fixing->metalgrate);
        $this->assertEqualsWithDelta(TransactionMath::gToOz(4, 3.6725), (float) $fixing->metalozrate, 0.0001);

        // its print and hedge voucher print the silver rate, not a gold ounce rate
        $this->get('/bill?id='.$id.'&layout=wholesale')->assertOk()
            ->assertSee(Metal::label($this->silver).' Rate @')->assertSee('/pure g')->assertDontSee('Gold Rate @');
        $this->get('/admin/print/bill/'.$id.'/hedge-voucher')->assertOk()
            ->assertSee(Metal::label($this->silver).' Rate @')->assertDontSee('Gold Rate @');

        // a hedged silver bill without a rate is refused with the metal's name
        $this->post('/enterbill?branch='.$this->branch, $this->classicForm($supplier, $this->item['silver'], $this->silver,
            ['metal_rate' => '0', 'billtype' => HedgeFixing::UNFIX, 'billhedgetype' => HedgeFixing::HEDGE]))
            ->assertSessionHas('swal', fn ($swal) => str_contains($swal['text'], 'hedged bill'));
    }

    // ------------------------------------------------------------------ Filament layout

    public function test_the_filament_silver_form_hides_the_gold_rates_and_prices_lines_at_its_metal_rate(): void
    {
        foreach ([CreateBill::class, CreateBillWholesale::class] as $page) {
            Livewire::withQueryParams(['branch' => $this->branch, 'metal' => $this->silver])->test($page)
                ->assertFormFieldVisible(BillMetalRate::INPUT)
                ->assertFormFieldHidden('metalozrate')
                ->assertFormFieldHidden('metalgrate')
                ->assertFormFieldHidden('karatrates')
                ->assertSet('data.metal_rate', 3.5)
                ->assertSee(Metal::label($this->silver).' rate ('.BillMetalRate::currency().' / pure g)');
        }

        // the lines follow the bill's rate: 10 g at 0.92 = 9.2 pure g × 4 = 36.8 of metal in a subtotal of 100
        $component = Livewire::withQueryParams(['branch' => $this->branch, 'metal' => $this->silver])->test(CreateBill::class);
        $key = array_key_first($component->get('data.details'));
        $component->set('data.details.'.$key.'.item_id', $this->item['silver'])
            ->set('data.details.'.$key.'.purity', 0.92)
            ->set('data.details.'.$key.'.gweight', 10)
            ->set('data.details.'.$key.'.subtotal', 100)
            ->set('data.metal_rate', 4)
            ->assertSet('data.details.'.$key.'.totalmaking', 63.2)
            ->set('data.metal_rate', 5)
            ->assertSet('data.details.'.$key.'.totalmaking', 54.0)
            // editing the line itself keeps its metal rate (it used to fall back to the hidden gold Rate (Ounce))
            ->set('data.details.'.$key.'.subtotal', 120)
            ->assertSet('data.details.'.$key.'.totalmaking', 74.0)
            ->set('data.details.'.$key.'.gweight', 20)
            ->assertSet('data.details.'.$key.'.totalmaking', 28.0);

        // wholesale: the typed making + 1,000 pure g × 1.00 (the user's case: subtotal 2,000, not the gold price);
        // "Don't use gold value" (on by default for the new bill's Unfix W/O Hedge) switched off
        $wholesale = Livewire::withQueryParams(['branch' => $this->branch, 'metal' => $this->silver])->test(CreateBillWholesale::class);
        $key = array_key_first($wholesale->get('data.details'));
        $wholesale->set('data.'.NoGoldValue::FIELD, false)
            ->set('data.metal_rate', 1)
            ->set('data.details.'.$key.'.item_id', $this->item['silver'])
            ->set('data.details.'.$key.'.purity', 1)
            ->set('data.details.'.$key.'.gweight', 1000)
            ->set('data.details.'.$key.'.totalmaking', 1000)
            ->assertSet('data.details.'.$key.'.subtotal', 2000.0)
            ->set('data.details.'.$key.'.unitmaking', 2)
            ->assertSet('data.details.'.$key.'.subtotal', 3000.0);

        // a Gold bill is unchanged
        Livewire::withQueryParams(['branch' => $this->branch, 'metal' => Metal::GOLD])->test(CreateBill::class)
            ->assertFormFieldHidden(BillMetalRate::INPUT)
            ->assertFormFieldVisible('metalozrate')
            ->assertFormFieldVisible('metalgrate')
            ->assertFormFieldVisible('karatrates')
            ->assertSet('data.metal_rate', null);

        // the Hedge note names the metal
        $this->assertStringContainsString('at the '.Metal::label($this->silver).' rate', BillForm::hedgeHint(false, $this->silver));
        $this->assertSame('Hedge fixes the gold at the Rate (Ounce): the supplier is owed its price instead of grams', BillForm::hedgeHint(false, null));
    }

    public function test_the_filament_writer_prices_saves_and_hedges_at_the_metal_rate(): void
    {
        $supplier = $this->supplier();

        // BillMath: a silver line at the bill's rate; the same line on a Gold bill keeps the gold formula
        $silver = $this->panelBill($supplier, $this->item['silver'], $this->silver, ['metal_rate' => 4]);
        $this->assertSame(63.2, (float) reset($silver['details'])['totalmaking']);
        $this->assertSame(4.0, $silver['metal_rate']);
        $gold = $this->panelBill($supplier, $this->item['gold'], Metal::GOLD, ['metal_rate' => 4, 'metalozrate' => 0]);
        $this->assertSame(100.0, (float) reset($gold['details'])['totalmaking']);
        $this->assertNull($gold['metal_rate']);

        $id = BillWriter::create($silver, (int) $this->admin->userid)['id'];
        $this->assertSame(4.0, (float) DB::table('tbl_bill')->where('id', $id)->value('metal_rate'));
        $goldId = BillWriter::create($gold, (int) $this->admin->userid)['id'];
        $this->assertNull(DB::table('tbl_bill')->where('id', $goldId)->value('metal_rate'));

        // a Fix silver bill without a rate is refused on the field
        try {
            BillWriter::create($this->panelBill($supplier, $this->item['silver'], $this->silver, ['metal_rate' => 0]), (int) $this->admin->userid);
            $this->fail('a Fix silver bill needs its rate');
        } catch (ValidationException $e) {
            $this->assertArrayHasKey('data.metal_rate', $e->errors());
        }

        // hedged (Unfix + Hedge, gold Rate (Ounce) 0): the fixing at the bill's silver rate
        $hedged = BillWriter::create($this->panelBill($supplier, $this->item['silver'], $this->silver,
            ['metal_rate' => 4.5, 'metalozrate' => 0, 'billtype' => HedgeFixing::UNFIX, 'billhedgetype' => HedgeFixing::HEDGE]), (int) $this->admin->userid)['id'];
        $fixing = DB::table('tbl_fix_metal')->where('bill_id', $hedged)->first();
        $this->assertSame($this->silver, (int) $fixing->metal_type_id);
        $this->assertSame(4.5, (float) $fixing->metalgrate);

        // the edit page fills the stored rate (NULL: Metal Types), the view page shows it instead of the gold rates
        Livewire::test(EditBill::class, ['record' => $id])->assertSet('data.metal_rate', 4.0)
            ->assertFormFieldVisible(BillMetalRate::INPUT)->assertFormFieldHidden('metalozrate');
        DB::table('tbl_bill')->where('id', $id)->update(['metal_rate' => null]);
        Livewire::test(EditBill::class, ['record' => $id])->assertSet('data.metal_rate', 3.5);
        Livewire::test(EditBill::class, ['record' => $goldId])->assertFormFieldHidden(BillMetalRate::INPUT)->assertFormFieldVisible('metalozrate');
        Livewire::test(ViewBill::class, ['record' => $hedged])->assertSee(Metal::label($this->silver).' rate')->assertDontSee('Rate (Ounce)');
        Livewire::test(ViewBill::class, ['record' => $goldId])->assertSee('Rate (Ounce)');

        // an edit saves the new rate and re-prices the fixing
        $data = $this->panelBill($supplier, $this->item['silver'], $this->silver, ['metal_rate' => 6, 'metalozrate' => 0, 'billtype' => HedgeFixing::UNFIX, 'billhedgetype' => HedgeFixing::HEDGE]);
        BillWriter::update($hedged, ['id' => $hedged] + $data, (int) $this->admin->userid);
        $this->assertSame(6.0, (float) DB::table('tbl_bill')->where('id', $hedged)->value('metal_rate'));
        $this->assertSame(6.0, (float) DB::table('tbl_fix_metal')->where('bill_id', $hedged)->value('metalgrate'));
    }

    // ------------------------------------------------------------------ Fix detection

    public function test_a_silver_return_line_keeps_the_silver_rate_when_its_fields_change(): void
    {
        // a purchase return: 100 pure g of silver at the Metal Types rate 3.50 + 50 making, never the gold Rate (Ounce)
        $purchase = Livewire::withQueryParams(['branch' => $this->branch])->test(CreatePurchaseReturn::class);
        $key = array_key_first($purchase->get('data.details'));
        $purchase->set('data.metalozrate', 4000)
            ->set('data.details.'.$key.'.item_id', $this->item['silver'])
            ->set('data.details.'.$key.'.purity', 1)
            ->set('data.details.'.$key.'.gweight', 100)
            ->set('data.details.'.$key.'.totalmaking', 50)
            ->assertSet('data.details.'.$key.'.subtotal', 400.0);

        // a sales return: subtotal 500 = 350 of silver + 150 making
        $sales = Livewire::withQueryParams(['branch' => $this->branch])->test(CreateSalesReturn::class);
        $key = array_key_first($sales->get('data.details'));
        $sales->set('data.metalozrate', 4000)
            ->set('data.details.'.$key.'.item_id', $this->item['silver'])
            ->set('data.details.'.$key.'.purity', 1)
            ->set('data.details.'.$key.'.gweight', 100)
            ->set('data.details.'.$key.'.subtotal', 500)
            ->assertSet('data.details.'.$key.'.totalmaking', 150.0);
    }

    public function test_a_silver_fix_bill_is_still_a_fix_bill_in_the_purchase_reports(): void
    {
        $supplier = $this->supplier();
        $this->post('/enterbill?branch='.$this->branch, $this->classicForm($supplier, $this->item['silver'], $this->silver, ['metal_rate' => '4', 'metalozrate' => 0]))
            ->assertSessionMissing('swal');
        $fix = (int) DB::table('tbl_bill')->max('id');
        $unfix = BillWriter::create($this->panelBill($supplier, $this->item['silver'], $this->silver, ['metal_rate' => 0, 'billtype' => HedgeFixing::UNFIX]), (int) $this->admin->userid)['id'];

        $service = app(PurchaseAnalysisService::class);
        $ids = fn (int $type) => array_column($service->byDocument(date('Y-m-d'), date('Y-m-d'), 0, $type, null, $this->silver)['rows'], 'id');
        $this->assertContains($fix, $ids(2));
        $this->assertNotContains($fix, $ids(1));
        $this->assertContains($unfix, $ids(1));
        $this->assertNotContains($unfix, $ids(2));

        $this->get('/purchasereportfixbills?fromdate='.date('d/m/Y').'&todate='.date('d/m/Y'))->assertOk()->assertSee('Bill #'.$fix);
        $this->get('/purchasereportunfixbills?fromdate='.date('d/m/Y').'&todate='.date('d/m/Y'))->assertOk()->assertSee('Bill #'.$unfix);
    }

    // ------------------------------------------------------------------ helpers

    private function supplier(): int
    {
        return $this->row('tbl_party', ['party_name' => 'BML Supplier '.uniqid(), 'type' => 2, 'contact_number' => 'BML-'.uniqid(),
            'currency' => 1, 'branch' => $this->branch, 'country' => 'AE']);
    }

    /**
     * A classic Fix bill post, W/O Hedge, tax-free, one line of 10 g at 0.92 (9.2 pure g) with a subtotal of 100: on a
     * silver bill at 4 / pure g its making is 100 − 36.8 = 63.2 (the page posts what its JavaScript worked out).
     */
    private function classicForm(int $party, int $item, ?int $metal, array $extra = [], bool $edit = false): array
    {
        $form = [
            'billnumber' => (int) DB::table('tbl_bill')->max('id') + 1,
            'billtype' => HedgeFixing::FIX, 'billhedgetype' => HedgeFixing::WITHOUT, 'billtax' => 2, 'billrefnumber' => 'BML-'.uniqid(),
            'metalozrate' => 2500, 'metalgrate' => 295.2, 'metalexchangerate' => 3.6725,
            'date' => date('d/m/Y'), 'party' => $party, 'currency' => 1, 'billpurchaser' => (int) $this->admin->userid, 'roundingamount' => 0,
            'totalquantityshow' => 1, 'totalgweightshow' => 10, 'totalpweightshow' => 9.2,
            'subtotalamountshow' => 100, 'vatamountshow' => 0, 'totalamountshow' => 100,
            'item_id' => [$item], 'productdesc' => ['BML line'], 'productpurity' => [0.92], 'productqty' => [1],
            'productgweight' => [10], 'productpweight' => [9.2], 'productunitmaking' => [6.32],
            'producttotalmaking' => [63.2], 'productsubtotal' => [100], 'productvat' => [0],
            'producttotal' => [100], 'productbarcodeable' => [2],
        ] + ($metal !== null ? ['billmetal' => $metal] : []);

        $form = array_replace($form, $extra);

        return $edit
            ? $form + ['saveeditbill' => 1, 'editbillbranch' => $this->branch, 'exchangerateeditbill' => 1]
            : $form + ['saveenterbill' => 1, 'enterbillbranch' => $this->branch, 'exchangerateenterbill' => 1];
    }

    /** Filament form state of a retail Fix bill (tax-free), one line of 10 g at 0.92 with a subtotal of 100, normalized as CreateBill does. */
    private function panelBill(int $party, int $item, int $metal, array $extra = []): array
    {
        return BillWriter::normalize(array_replace([
            'branch' => $this->branch, 'metal_type_id' => $metal, 'billtype' => HedgeFixing::FIX, 'billhedgetype' => HedgeFixing::WITHOUT, 'billtax' => 2,
            'billrefnumber' => 'BMLF-'.uniqid(), 'metalozrate' => 2500, 'metalgrate' => 295.2, 'metalexchangerate' => 3.6725, 'date' => date('d/m/Y'),
            'party' => $party, 'currency' => 1, 'exchangerate' => 1, 'purchaser' => 0, 'roundoff' => 0, 'payments' => [], 'karatrates' => false,
            'details' => [[
                'item_id' => $item, 'description' => 'BMLF line', 'purity' => 0.92, 'quantity' => 1, 'gweight' => 10,
                'taxable' => 1, 'subtotal' => 100, 'totalmaking' => 100, 'barcodeable' => 2, 'pieces' => [],
            ]],
        ], $extra), BillMath::RETAIL, 'create');
    }
}

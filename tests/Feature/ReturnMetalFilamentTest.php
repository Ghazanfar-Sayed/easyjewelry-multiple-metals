<?php

namespace Tests\Feature;

use App\Filament\Resources\PurchaseReturns\Pages\CreatePurchaseReturn;
use App\Filament\Resources\PurchaseReturns\Pages\EditPurchaseReturn;
use App\Filament\Resources\PurchaseReturns\Pages\ListPurchaseReturns;
use App\Filament\Resources\PurchaseReturns\Pages\ViewPurchaseReturn;
use App\Filament\Resources\PurchaseReturns\PurchaseReturnWriter;
use App\Filament\Resources\PurchaseReturns\Tables\PurchaseReturnsTable;
use App\Filament\Resources\SalesReturns\Pages\CreateSalesReturn;
use App\Filament\Resources\SalesReturns\Pages\EditSalesReturn;
use App\Filament\Resources\SalesReturns\Pages\ListSalesReturns;
use App\Filament\Resources\SalesReturns\Pages\ViewSalesReturn;
use App\Filament\Resources\SalesReturns\SalesReturnWriter;
use App\Filament\Resources\SalesReturns\Tables\SalesReturnsTable;
use App\Filament\Support\BranchChooser;
use App\Filament\Support\ReturnItemPicker;
use App\Filament\Support\ReturnMath;
use App\Models\PurchaseReturn;
use App\Models\SalesReturn;
use App\Models\User;
use App\Services\SiteConfig;
use App\Support\BalanceCache;
use App\Support\ClosingDate;
use App\Support\DocumentMetal;
use App\Support\LegacyAccess;
use App\Support\Metal;
use App\Support\PostedDocument;
use App\Support\SalesReturnMetalRate;
use Filament\Actions\Testing\TestAction;
use Filament\Facades\Filament;
use Filament\Forms\Components\CheckboxList;
use Filament\Forms\Components\Select;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\DB;
use Livewire\Livewire;
use Tests\Concerns\InsertsLegacyRows;
use Tests\TestCase;

/**
 * One metal per sales return / purchase return in the panel (phase B): Create Sales Return / Create Purchase Return
 * open on the "1 Branch · 2 Metal type" wizard (App\Filament\Support\ChoosesBranchFirst::choosesMetal()), the form
 * shows the metal (Change) and offers only its items (and, on a sales return, only its invoiced pieces), a non-gold
 * return hides Rate (Ounce) and is priced at its own metal rate (App\Support\SalesReturnMetalRate /
 * PurchaseReturnMetalRate), Edit keeps the metal, View shows it with its rate, the lists get a Metal column and filter,
 * and the credit / debit note prints name the metal's rate. Mirrors InvoiceMetalFilamentTest and BillMetalFilamentTest.
 *
 * Runs against the development MySQL database (.env) inside a transaction that is always rolled back:
 *
 *   APP_ENV=testing vendor/bin/phpunit --no-configuration --bootstrap vendor/autoload.php tests/Feature/ReturnMetalFilamentTest.php
 */
class ReturnMetalFilamentTest extends TestCase
{
    use InsertsLegacyRows;

    private const OUNCE = 2000;

    private const PAGES = [CreateSalesReturn::class, CreatePurchaseReturn::class];

    private User $admin;

    private int $silver;

    /** Trades Gold and Silver. */
    private int $mixedBranch;

    /** Trades Silver only. */
    private int $silverBranch;

    /** @var array<string, int> gold, silver (non-barcode items), goldbc, silverbc (barcodeable items) */
    private array $item = [];

    /** @var array<string, int> gold, silver: a barcode in stock in the mixed branch */
    private array $barcode = [];

    private int $party;

    protected function setUp(): void
    {
        parent::setUp();

        DB::beginTransaction();
        BalanceCache::flush();
        $this->admin = User::query()->where('role', 1)->where('branch', 0)->where('deleted', 0)->firstOrFail();
        $this->actingAs($this->admin);
        Filament::setCurrentPanel(Filament::getPanel('admin'));

        DB::table('tbl_config')->where('id', 1)->update(['vat_rate' => 5, 'amount_accuracy' => 2, 'weight_accuracy' => 3, 'closing_date' => null, 'trn' => '']);
        DB::table('tbl_branch')->update(['closing_date' => null]);
        DB::table('tbl_vat_return')->delete();
        $this->refreshCaches();

        $branches = DB::table('tbl_branch')->orderBy('id')->limit(2)->pluck('id')->map(fn ($id) => (int) $id)->all();
        $this->assertCount(2, $branches, 'two branches');
        [$this->mixedBranch, $this->silverBranch] = $branches;

        $this->silver = $this->row('tbl_metal_type', ['name' => 'RMF Silver '.uniqid(), 'rate' => 3.5]);
        DB::table('tbl_branch_metal_type')->whereIn('branch_id', $branches)->delete();
        DB::table('tbl_branch_metal_type')->insert([
            ['branch_id' => $this->mixedBranch, 'metal_type_id' => Metal::GOLD],
            ['branch_id' => $this->mixedBranch, 'metal_type_id' => $this->silver],
            ['branch_id' => $this->silverBranch, 'metal_type_id' => $this->silver],
        ]);

        // purity 1: 100 g of a line is 100 pure g
        $line = ['standard_purity' => 1, 'actual_purity' => 1, 'taxable' => 1];
        $this->item = [
            'gold' => $this->row('tbl_item', ['karat' => '', 'item_code' => 'RMF-GOLD-'.uniqid(), 'description' => 'RMF gold', 'metal_type_id' => Metal::GOLD, 'barcodeable' => 2] + $line),
            'silver' => $this->row('tbl_item', ['karat' => '', 'item_code' => 'RMF-SILVER-'.uniqid(), 'description' => 'RMF silver', 'metal_type_id' => $this->silver, 'barcodeable' => 2] + $line),
            'goldbc' => $this->row('tbl_item', ['karat' => '', 'item_code' => 'RMF-GOLDBC-'.uniqid(), 'description' => 'RMF gold piece', 'metal_type_id' => Metal::GOLD, 'barcodeable' => 1] + $line),
            'silverbc' => $this->row('tbl_item', ['karat' => '', 'item_code' => 'RMF-SILVERBC-'.uniqid(), 'description' => 'RMF silver piece', 'metal_type_id' => $this->silver, 'barcodeable' => 1] + $line),
        ];
        foreach (['gold' => 'goldbc', 'silver' => 'silverbc'] as $metal => $item) {
            $this->barcode[$metal] = $this->row('tbl_item_barcode', ['item_id' => $this->item[$item], 'barcode' => 'RMFB-'.strtoupper($metal).'-'.uniqid(),
                'description' => 'RMF '.$metal.' piece', 'purity' => 1, 'gweight' => 100, 'pweight' => 100, 'branch' => $this->mixedBranch,
                'available' => 0, 'layaway' => 0, 'soldtoshopify' => 0]);
        }

        $this->party = $this->row('tbl_party', ['party_name' => 'RMF Party '.uniqid(), 'type' => 1, 'contact_number' => 'RMF-'.uniqid(), 'currency' => 1, 'branch' => $this->mixedBranch, 'country' => 'AE']);

        Metal::flush();
    }

    protected function tearDown(): void
    {
        DB::rollBack();
        Metal::flush();
        BalanceCache::flush();
        $this->refreshCaches();

        parent::tearDown();
    }

    private function refreshCaches(): void
    {
        app(SiteConfig::class)->refresh();
        ClosingDate::instance()->refresh();
        ClosingDate::instance()->refreshFiled();
        PostedDocument::forget();
        LegacyAccess::flush();
    }

    // ------------------------------------------------------------------ the wizard

    public function test_without_a_branch_the_page_opens_on_the_branch_cards_of_the_wizard(): void
    {
        foreach (self::PAGES as $page) {
            Livewire::test($page)
                ->assertSet('defaultAction', BranchChooser::ACTION)
                ->assertSet('metalChoiceBranch', null)
                ->mountAction(BranchChooser::ACTION)
                ->assertMountedActionModalSee('Metal type');
        }
    }

    public function test_a_branch_of_several_metals_goes_on_to_the_metal_cards_and_keeps_the_query(): void
    {
        foreach (self::PAGES as $page) {
            $component = Livewire::withQueryParams(['party' => $this->party, 'making' => 1, 'metal' => 999999])->test($page)
                ->mountAction(BranchChooser::ACTION)
                ->call('chooseBranch', $this->mixedBranch)
                ->assertNoRedirect()
                ->assertSet('metalChoiceBranch', $this->mixedBranch)
                ->assertSet('metalChoiceCanGoBack', true)
                ->assertMountedActionModalSee('Choose Metal Type')
                ->assertMountedActionModalSee(Metal::label($this->silver));

            $component->call('backToBranchChoice')->assertSet('metalChoiceBranch', null)
                ->call('chooseBranch', $this->mixedBranch)
                ->call('chooseMetal', $this->silver);

            // ?party= (entersalesreturn1) and ?making= (entersalesreturn2) survive
            $this->assertStringEndsWith('?party='.$this->party.'&making=1&branch='.$this->mixedBranch.'&metal='.$this->silver, $component->effects['redirect'], $page);
        }

        Livewire::test(CreateSalesReturn::class)->call('chooseBranch', $this->mixedBranch)->call('chooseMetal', 999999)->assertForbidden();
    }

    public function test_a_branch_of_one_metal_is_picked_straight_away(): void
    {
        foreach (self::PAGES as $page) {
            $component = Livewire::test($page)->call('chooseBranch', $this->silverBranch);
            $this->assertStringEndsWith('?branch='.$this->silverBranch.'&metal='.$this->silver, $component->effects['redirect'], $page);

            $loaded = Livewire::withQueryParams(['branch' => $this->silverBranch])->test($page)->assertSet('defaultAction', null);
            $this->assertSame($this->silver, $loaded->get($page === CreateSalesReturn::class ? 'salesReturnMetal' : 'purchaseReturnMetal'));
        }
    }

    public function test_a_page_with_a_branch_but_no_metal_opens_on_the_metal_cards(): void
    {
        foreach (self::PAGES as $page) {
            Livewire::withQueryParams(['branch' => $this->mixedBranch])->test($page)
                ->assertSet('defaultAction', BranchChooser::ACTION)
                ->assertSet('metalChoiceBranch', $this->mixedBranch)
                ->assertSet('metalChoiceCanGoBack', false)
                ->call('backToBranchChoice')
                ->assertForbidden();

            Livewire::withQueryParams(['branch' => $this->mixedBranch, 'metal' => $this->silver])->test($page)->assertSet('defaultAction', null);
        }

        // a branch user of several metals also picks the metal
        Auth::user()->branch = $this->mixedBranch;
        $component = Livewire::withQueryParams([])->test(CreateSalesReturn::class)
            ->assertSet('defaultAction', BranchChooser::ACTION)
            ->assertSet('metalChoiceBranch', $this->mixedBranch)
            ->call('chooseMetal', $this->silver);
        $this->assertStringEndsWith('?branch='.$this->mixedBranch.'&metal='.$this->silver, $component->effects['redirect']);
    }

    // ------------------------------------------------------------------ the form

    public function test_the_form_shows_the_metal_locks_the_branch_and_offers_only_its_items(): void
    {
        $sales = $this->salesPage($this->silver)
            ->assertSee(Metal::label($this->silver))
            ->assertFormFieldExists('branch', fn (Select $field) => $field->isDisabled())
            ->assertSet('data.metal_type_id', $this->silver);
        $key = array_key_first($sales->get('data.details'));
        $sales->assertFormFieldExists('details.'.$key.'.item_id', function (Select $field) {
            $options = $field->getOptions();
            $this->assertArrayHasKey($this->item['silver'], $options);
            $this->assertArrayNotHasKey($this->item['gold'], $options);

            return true;
        });

        $purchase = $this->purchasePage($this->silver)
            ->assertSee(Metal::label($this->silver))
            ->assertFormFieldExists('branch', fn (Select $field) => $field->isDisabled());
        $this->assertPurchaseSearch($purchase, [ReturnItemPicker::encodeNonBarcode($this->item['silver']), ReturnItemPicker::encodeBarcode($this->barcode['silver'])],
            [ReturnItemPicker::encodeNonBarcode($this->item['gold']), ReturnItemPicker::encodeBarcode($this->barcode['gold'])]);

        // a Gold return offers gold only
        $this->assertPurchaseSearch($this->purchasePage(Metal::GOLD), [ReturnItemPicker::encodeBarcode($this->barcode['gold'])], [ReturnItemPicker::encodeBarcode($this->barcode['silver'])]);
    }

    public function test_add_from_invoiced_items_lists_only_the_returns_metal(): void
    {
        $invoice = $this->row('tbl_invoice', ['party' => $this->party, 'branch' => $this->mixedBranch, 'date' => date('Y-m-d')]);
        $goldLine = $this->row('tbl_invoice_details', ['invoice_id' => $invoice, 'item_id' => $this->item['goldbc'], 'item_details_id' => $this->barcode['gold'], 'gweight' => 100, 'pweight' => 100, 'branch' => $this->mixedBranch]);
        $silverLine = $this->row('tbl_invoice_details', ['invoice_id' => $invoice, 'item_id' => $this->item['silverbc'], 'item_details_id' => $this->barcode['silver'], 'gweight' => 100, 'pweight' => 100, 'branch' => $this->mixedBranch]);

        $page = $this->salesPage($this->silver, ['party' => $this->party])->assertSet('data.party', $this->party)
            ->set('data.salesreturntax', 2)->set('data.metal_rate', 4)
            ->mountAction(TestAction::make('addInvoicedItems')->schemaComponent('invoiced-items-actions', 'form'))
            ->assertMountedActionModalSee(Metal::label($this->silver).' only')
            ->assertFormFieldExists('lines', 'mountedActionSchema0', function (CheckboxList $field) use ($goldLine, $silverLine) {
                $this->assertSame([$silverLine], array_keys($field->getOptions()));
                $this->assertNotContains($goldLine, array_keys($field->getOptions()));

                return true;
            })
            ->setActionData(['lines' => [$silverLine]])
            ->callMountedAction()
            ->assertHasNoActionErrors();

        // the picked piece is priced from its making (none) at the return's silver rate: 100 pure g × 4
        $line = array_values($page->get('data.details'))[0];
        $this->assertSame($this->item['silverbc'], (int) $line['item_id']);
        $this->assertEqualsWithDelta(400.0, ReturnMath::n($line['subtotal']), 0.005);
    }

    public function test_change_reopens_the_metal_cards_and_asks_first_when_a_line_has_an_item(): void
    {
        foreach ([[CreateSalesReturn::class, 'changeSalesReturnMetal', 'form.sales_return_metal'], [CreatePurchaseReturn::class, 'changePurchaseReturnMetal', 'form.purchase_return_metal']] as [$page, $action, $context]) {
            $mount = [['name' => $action, 'context' => ['schemaComponent' => $context]]];
            $component = Livewire::withQueryParams(['branch' => $this->mixedBranch, 'metal' => $this->silver])->test($page)
                ->assertSeeHtml($action)
                ->mountAction($mount)
                ->assertActionMounted(BranchChooser::ACTION)
                ->assertSet('metalChoiceBranch', $this->mixedBranch)
                ->assertSet('metalChoiceReopened', true);
            $component->call('chooseMetal', $this->silver)->assertNoRedirect()->assertSet('metalChoiceReopened', false);
            $component->call('openMetalChoice')->call('chooseMetal', Metal::GOLD);
            $this->assertStringEndsWith('?branch='.$this->mixedBranch.'&metal='.Metal::GOLD, $component->effects['redirect'], $page);

            $component = Livewire::withQueryParams(['branch' => $this->mixedBranch, 'metal' => $this->silver])->test($page);
            $key = array_key_first($component->get('data.details'));
            $component->set('data.details.'.$key.'.item_id', $this->item['silver'])
                ->mountAction($mount)
                ->assertMountedActionModalSee('Change the metal?')
                ->callMountedAction()
                ->assertActionMounted(BranchChooser::ACTION)
                ->assertSet('metalChoiceReopened', true);
        }

        // a branch user of a branch of one metal has nothing to change
        Auth::user()->branch = $this->silverBranch;
        Livewire::withQueryParams(['branch' => $this->silverBranch])->test(CreateSalesReturn::class)
            ->assertSet('defaultAction', null)
            ->assertSee(Metal::label($this->silver))
            ->assertDontSeeHtml('changeSalesReturnMetal');
    }

    // ------------------------------------------------------------------ layout and pricing

    public function test_a_silver_form_hides_the_gold_rate_and_shows_its_metal_rate(): void
    {
        foreach ([$this->salesPage($this->silver), $this->purchasePage($this->silver)] as $page) {
            $page->assertFormFieldVisible(SalesReturnMetalRate::INPUT)
                ->assertFormFieldHidden('metalozrate')
                ->assertSet('data.metal_rate', 3.5)
                ->assertSee(Metal::label($this->silver).' rate ('.SalesReturnMetalRate::currency().' / pure g)');
        }

        foreach ([$this->salesPage(Metal::GOLD), $this->purchasePage(Metal::GOLD)] as $page) {
            $page->assertFormFieldHidden(SalesReturnMetalRate::INPUT)
                ->assertFormFieldVisible('metalozrate')
                ->assertSet('data.metal_rate', null);
        }
    }

    public function test_a_silver_sales_return_is_priced_and_saved_at_its_metal_rate(): void
    {
        $page = $this->salesPage($this->silver)
            ->set('data.party', $this->party)->set('data.salesreturntype', 2)->set('data.salesreturntax', 2)->set('data.making_entry', true)
            ->set('data.metal_rate', 4);
        $path = 'data.details.'.array_key_first($page->get('data.details'));

        // changing a line field keeps the silver rate: subtotal = making + 100 pure g × 4
        $page->set($path.'.item_id', $this->item['silver'])
            ->set($path.'.quantity', 1)
            ->set($path.'.gweight', 100)
            ->set($path.'.totalmaking', 50)
            ->assertSet($path.'.subtotal', ReturnMath::fmt(50 + 100 * 4, 2));
        // the rate re-prices every line
        $page->set('data.metal_rate', 5)->assertSet($path.'.subtotal', ReturnMath::fmt(50 + 100 * 5, 2));

        // a Fix silver return needs its rate
        $page->set('data.metal_rate', 0)->call('create')->assertHasErrors(['data.metal_rate']);

        $page->set('data.metal_rate', 4)->call('create')->assertHasNoErrors();
        $row = DB::table('tbl_sales_return')->where('party', $this->party)->orderByDesc('id')->first();
        $this->assertSame($this->silver, (int) $row->metal_type_id);
        $this->assertEqualsWithDelta(4.0, (float) $row->metal_rate, 0.000001);
        $this->assertSame($this->mixedBranch, (int) $row->branch);
        $this->assertEqualsWithDelta(450.0, (float) DB::table('tbl_sales_return_details')->where('salesreturn_id', $row->id)->sum('subtotal'), 0.005);
    }

    public function test_a_silver_purchase_return_is_priced_and_saved_at_its_metal_rate(): void
    {
        $page = $this->purchasePage($this->silver)
            ->set('data.party', $this->party)->set('data.purchasereturntype', 2)->set('data.purchasereturntax', 2)
            ->set('data.metal_rate', 4);
        $path = 'data.details.'.array_key_first($page->get('data.details'));

        $page->set($path.'.item_details', ReturnItemPicker::encodeNonBarcode($this->item['silver']))
            ->assertSet($path.'.item_id', $this->item['silver'])
            ->set($path.'.quantity', 1)
            ->set($path.'.gweight', 100)
            ->set($path.'.totalmaking', 50)
            ->assertSet($path.'.subtotal', ReturnMath::fmt(50 + 100 * 4, 2));
        $page->set('data.metal_rate', 5)->assertSet($path.'.subtotal', ReturnMath::fmt(50 + 100 * 5, 2));

        $page->set('data.metal_rate', 4)->call('create')->assertHasNoErrors();
        $row = DB::table('tbl_purchase_return')->where('party', $this->party)->orderByDesc('id')->first();
        $this->assertSame($this->silver, (int) $row->metal_type_id);
        $this->assertEqualsWithDelta(4.0, (float) $row->metal_rate, 0.000001);
        $this->assertEqualsWithDelta(450.0, (float) DB::table('tbl_purchase_return_details')->where('purchasereturn_id', $row->id)->sum('subtotal'), 0.005);
    }

    public function test_a_line_of_another_metal_is_refused(): void
    {
        $page = $this->salesPage($this->silver)
            ->set('data.party', $this->party)->set('data.salesreturntype', 2)->set('data.salesreturntax', 2)->set('data.metal_rate', 4);
        $path = 'data.details.'.array_key_first($page->get('data.details'));
        $page->set($path.'.item_id', $this->item['gold'])->set($path.'.quantity', 1)->set($path.'.gweight', 100)->set($path.'.subtotal', 1000)
            ->call('create')->assertHasErrors(['data.details']);
        $this->assertNull(DB::table('tbl_sales_return')->where('party', $this->party)->value('id'));

        $page = $this->purchasePage($this->silver)
            ->set('data.party', $this->party)->set('data.purchasereturntype', 2)->set('data.purchasereturntax', 2)->set('data.metal_rate', 4);
        $path = 'data.details.'.array_key_first($page->get('data.details'));
        $page->set($path.'.item_details', ReturnItemPicker::encodeBarcode($this->barcode['gold']))->set($path.'.totalmaking', 50)
            ->call('create')->assertHasErrors(['data.details']);
        $this->assertNull(DB::table('tbl_purchase_return')->where('party', $this->party)->value('id'));
    }

    // ------------------------------------------------------------------ edit and view

    public function test_edit_keeps_the_metal_and_view_shows_it_with_its_rate(): void
    {
        [$sales] = SalesReturnWriter::create($this->salesData([['silver', 1000]], ['metal_type_id' => $this->silver, 'metal_rate' => '4']));
        [$gold] = SalesReturnWriter::create($this->salesData([['gold', 5000]], ['metal_type_id' => Metal::GOLD]));

        $edit = Livewire::test(EditSalesReturn::class, ['record' => $sales->id])
            ->assertSee(Metal::label($this->silver))
            ->assertSet('data.metal_type_id', $this->silver)
            ->assertSet('data.metal_rate', 4.0)
            ->assertFormFieldVisible(SalesReturnMetalRate::INPUT)
            ->assertFormFieldHidden('metalozrate')
            ->assertFormFieldExists('branch', fn (Select $field) => $field->isDisabled())
            ->assertActionDoesNotExist([['name' => 'changeSalesReturnMetal', 'context' => ['schemaComponent' => 'form.sales_return_metal']]]);
        $key = array_key_first($edit->get('data.details'));
        $edit->assertFormFieldExists('details.'.$key.'.item_id', function (Select $field) {
            $this->assertArrayNotHasKey($this->item['gold'], $field->getOptions());

            return true;
        });
        // the edit re-prices at the rate typed and keeps the metal: 1,000 for 100 pure g at 5
        $edit->set('data.metal_rate', 5)->assertSet('data.details.'.$key.'.totalmaking', ReturnMath::fmt(1000 - 100 * 5, 2))
            ->call('save')->assertHasNoErrors();
        $this->assertSame($this->silver, (int) DB::table('tbl_sales_return')->where('id', $sales->id)->value('metal_type_id'));
        $this->assertEqualsWithDelta(5.0, (float) DB::table('tbl_sales_return')->where('id', $sales->id)->value('metal_rate'), 0.000001);

        Livewire::test(EditSalesReturn::class, ['record' => $gold->id])
            ->assertFormFieldHidden(SalesReturnMetalRate::INPUT)->assertFormFieldVisible('metalozrate');

        Livewire::test(ViewSalesReturn::class, ['record' => $sales->id])
            ->assertSee(Metal::label($this->silver).' rate')->assertSee('5.00')->assertDontSee('Rate (Ounce)');
        Livewire::test(ViewSalesReturn::class, ['record' => $gold->id])->assertSee('Rate (Ounce)')->assertSee(Metal::label(Metal::GOLD));

        // an old return of several metals: "Mixed", the gold rates
        DB::table('tbl_sales_return')->where('id', $gold->id)->update(['metal_type_id' => null]);
        Livewire::test(EditSalesReturn::class, ['record' => $gold->id])->assertSee(DocumentMetal::MIXED)->assertFormFieldVisible('metalozrate');
        Livewire::test(ViewSalesReturn::class, ['record' => $gold->id])->assertSee(DocumentMetal::MIXED)->assertSee('Rate (Ounce)');

        // the purchase return the same way
        $purchase = PurchaseReturnWriter::create($this->purchaseData([['silver', 100]], ['metal_type_id' => $this->silver, 'metal_rate' => '4']));
        $editPurchase = Livewire::test(EditPurchaseReturn::class, ['record' => $purchase->id])
            ->assertSee(Metal::label($this->silver))
            ->assertSet('data.metal_rate', 4.0)
            ->assertFormFieldHidden('metalozrate')
            ->assertActionDoesNotExist([['name' => 'changePurchaseReturnMetal', 'context' => ['schemaComponent' => 'form.purchase_return_metal']]]);
        $key = array_key_first($editPurchase->get('data.details'));
        $editPurchase->set('data.metal_rate', 5)->assertSet('data.details.'.$key.'.subtotal', ReturnMath::fmt(100 + 100 * 5, 2))
            ->call('save')->assertHasNoErrors();
        $this->assertSame($this->silver, (int) DB::table('tbl_purchase_return')->where('id', $purchase->id)->value('metal_type_id'));
        $this->assertEqualsWithDelta(5.0, (float) DB::table('tbl_purchase_return')->where('id', $purchase->id)->value('metal_rate'), 0.000001);
        Livewire::test(ViewPurchaseReturn::class, ['record' => $purchase->id])
            ->assertSee(Metal::label($this->silver).' rate')->assertSee('5.00')->assertDontSee('Rate (Ounce)');
    }

    // ------------------------------------------------------------------ the lists and the prints

    public function test_the_lists_have_a_metal_column_and_filter(): void
    {
        [$silver] = SalesReturnWriter::create($this->salesData([['silver', 1000]], ['metal_type_id' => $this->silver, 'metal_rate' => '4']));
        [$gold] = SalesReturnWriter::create($this->salesData([['gold', 5000]], ['metal_type_id' => Metal::GOLD]));
        [$mixed] = SalesReturnWriter::create($this->salesData([['gold', 5000]], ['metal_type_id' => Metal::GOLD]));
        DB::table('tbl_sales_return')->where('id', $mixed->id)->update(['metal_type_id' => null]);
        [$silver, $gold, $mixed] = array_map(fn ($r) => SalesReturn::query()->findOrFail($r->id), [$silver, $gold, $mixed]);

        Livewire::test(ListSalesReturns::class)
            ->assertTableColumnVisible('metal_type_id')
            ->assertTableFilterVisible('metal_type_id')
            ->filterTable('metal_type_id', $this->silver)
            ->assertCanSeeTableRecords([$silver])
            ->assertCanNotSeeTableRecords([$gold, $mixed])
            ->assertTableColumnStateSet('metal_type_id', Metal::label($this->silver), $silver)
            ->filterTable('metal_type_id', SalesReturnsTable::MIXED_FILTER)
            ->assertCanSeeTableRecords([$mixed])
            ->assertCanNotSeeTableRecords([$silver, $gold])
            ->assertTableColumnStateSet('metal_type_id', DocumentMetal::MIXED, $mixed);

        $silverP = PurchaseReturn::query()->findOrFail(PurchaseReturnWriter::create($this->purchaseData([['silver', 100]], ['metal_type_id' => $this->silver]))->id);
        $goldP = PurchaseReturn::query()->findOrFail(PurchaseReturnWriter::create($this->purchaseData([['gold', 100]], ['metal_type_id' => Metal::GOLD]))->id);
        Livewire::test(ListPurchaseReturns::class)
            ->assertTableColumnVisible('metal_type_id')
            ->filterTable('metal_type_id', $this->silver)
            ->assertCanSeeTableRecords([$silverP])
            ->assertCanNotSeeTableRecords([$goldP])
            ->assertTableColumnStateSet('metal_type_id', Metal::label($this->silver), $silverP)
            ->filterTable('metal_type_id', PurchaseReturnsTable::MIXED_FILTER)
            ->assertCanNotSeeTableRecords([$silverP, $goldP]);

        // a branch user of one metal: neither column nor filter
        Auth::user()->branch = $this->silverBranch;
        foreach ([ListSalesReturns::class, ListPurchaseReturns::class] as $list) {
            Livewire::test($list)->assertTableColumnHidden('metal_type_id')->assertTableFilterHidden('metal_type_id');
        }
    }

    public function test_the_credit_and_debit_note_prints_name_the_metal_rate(): void
    {
        [$silver] = SalesReturnWriter::create($this->salesData([['silver', 1000]], ['metal_type_id' => $this->silver, 'metal_rate' => '4.25']));
        [$gold] = SalesReturnWriter::create($this->salesData([['gold', 5000]], ['metal_type_id' => Metal::GOLD]));
        $this->get('/admin/print/credit-note/'.$silver->id)->assertOk()
            ->assertSee(Metal::label($this->silver).' Rate @', false)
            ->assertSee('4.25/pure g', false);
        $this->get('/admin/print/credit-note/'.$gold->id)->assertOk()->assertDontSee('/pure g', false);

        $purchase = PurchaseReturnWriter::create($this->purchaseData([['silver', 100]], ['metal_type_id' => $this->silver, 'metal_rate' => '4.75']));
        $goldPurchase = PurchaseReturnWriter::create($this->purchaseData([['gold', 100]], ['metal_type_id' => Metal::GOLD]));
        $this->get('/admin/print/debit-note/'.$purchase->id)->assertOk()
            ->assertSee(Metal::label($this->silver).' Rate @', false)
            ->assertSee('4.75/pure g', false);
        $this->get('/admin/print/debit-note/'.$goldPurchase->id)->assertOk()->assertDontSee('/pure g', false);
    }

    // ------------------------------------------------------------------ helpers

    private function salesPage(int $metal, array $query = [])
    {
        return Livewire::withQueryParams($query + ['branch' => $this->mixedBranch, 'metal' => $metal])->test(CreateSalesReturn::class);
    }

    private function purchasePage(int $metal)
    {
        return Livewire::withQueryParams(['branch' => $this->mixedBranch, 'metal' => $metal])->test(CreatePurchaseReturn::class);
    }

    /**
     * The first purchase line's item search ("RMF"): $offered are listed, $notOffered are not.
     *
     * @param  list<string>  $offered
     * @param  list<string>  $notOffered
     */
    private function assertPurchaseSearch($component, array $offered, array $notOffered): void
    {
        $key = array_key_first($component->get('data.details'));

        $component->assertFormFieldExists('details.'.$key.'.item_details', function (Select $field) use ($offered, $notOffered) {
            $options = $field->getSearchResults('RMF');
            foreach ($offered as $value) {
                $this->assertArrayHasKey($value, $options);
            }
            foreach ($notOffered as $value) {
                $this->assertArrayNotHasKey($value, $options);
            }

            return true;
        });
    }

    /** The panel's sales return form state after SalesReturnWriter::recompute() (Fix, tax-free); lines of [item key, subtotal], 100 g at purity 1. */
    private function salesData(array $lines, array $extra = []): array
    {
        $details = [];
        foreach (array_values($lines) as $i => [$item, $subtotal]) {
            $details[$i === 0 ? 'a' : 'l'.$i] = [
                'item_id' => $this->item[$item], 'description' => 'RMF '.$item, 'purity' => 1, 'quantity' => 1, 'gweight' => 100,
                'unitmaking' => null, 'totalmaking' => 0, 'subtotal' => $subtotal, 'taxable' => 1, 'karat' => '', 'barcodeable' => 2, 'pieces' => [],
            ];
        }

        return SalesReturnWriter::recompute($extra + [
            'branch' => $this->mixedBranch, 'party' => $this->party, 'date' => date('Y-m-d'), 'currency' => 1, 'exchangerate' => 1,
            'salesreturntype' => 2, 'salesreturntax' => 2, 'reason' => 'Other', 'metalozrate' => self::OUNCE, 'metalgrate' => 0, 'metalexchangerate' => 3.674,
            'roundoff' => 0, 'details' => $details,
        ]);
    }

    /** The panel's purchase return form state after PurchaseReturnWriter::recompute() (Fix, tax-free); lines of [item key, making]. */
    private function purchaseData(array $lines, array $extra = []): array
    {
        $details = [];
        foreach (array_values($lines) as $i => [$item, $making]) {
            $details[$i === 0 ? 'a' : 'l'.$i] = [
                'item_details' => ReturnItemPicker::encodeNonBarcode($this->item[$item]),
                'item_id' => $this->item[$item], 'description' => 'RMF '.$item, 'purity' => 1, 'quantity' => 1, 'gweight' => 100,
                'totalmaking' => $making, 'taxable' => 1, 'karat' => '', 'barcodeable' => 2,
            ];
        }

        return PurchaseReturnWriter::recompute($extra + [
            'branch' => $this->mixedBranch, 'party' => $this->party, 'date' => date('Y-m-d'), 'currency' => 1, 'exchangerate' => 1,
            'purchasereturntype' => 2, 'purchasereturntax' => 2, 'reason' => 'Other', 'metalozrate' => self::OUNCE, 'metalgrate' => 0, 'metalexchangerate' => 3.674,
            'roundoff' => 0, 'details' => $details,
        ], false);
    }
}

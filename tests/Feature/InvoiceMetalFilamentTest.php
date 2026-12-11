<?php

namespace Tests\Feature;

use App\Filament\Resources\Expenses\Pages\CreateExpense;
use App\Filament\Resources\Invoices\Pages\CreateInvoice;
use App\Filament\Resources\Invoices\Pages\CreateInvoiceWholesale;
use App\Filament\Resources\Invoices\Pages\EditInvoice;
use App\Filament\Resources\Invoices\Pages\ListInvoices;
use App\Filament\Resources\Invoices\Pages\ViewInvoice;
use App\Filament\Resources\Invoices\Schemas\InvoiceForm;
use App\Filament\Resources\Invoices\Support\InvoiceSaver;
use App\Filament\Resources\Invoices\Tables\InvoicesTable;
use App\Filament\Support\BranchChooser;
use App\Filament\Support\InvoiceMath;
use App\Filament\Support\ItemPicker;
use App\Models\Invoice;
use App\Models\User;
use App\Services\SiteConfig;
use App\Support\BalanceCache;
use App\Support\ClosingDate;
use App\Support\DocumentMetal;
use App\Support\HedgeFixing;
use App\Support\InvoiceMetalRate;
use App\Support\LegacyAccess;
use App\Support\Metal;
use App\Support\PostedDocument;
use Filament\Facades\Filament;
use Filament\Forms\Components\Select;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\DB;
use Livewire\Livewire;
use Tests\Concerns\InsertsLegacyRows;
use Tests\TestCase;

/**
 * One metal per sales invoice in the panel (phase B): Create Invoice / Create Invoice Wholesale open on the
 * "1 Branch · 2 Metal type" wizard (App\Filament\Support\ChoosesBranchFirst::choosesMetal()), the form shows the
 * metal (Change) and offers only its items and barcodes, a non-gold invoice hides the gold rates and is priced at
 * its own metal rate (App\Support\InvoiceMetalRate), Edit / View show the stored metal ("Mixed" for an old
 * invoice), the list gets a Metal column and filter, and the admin wholesale print names the metal's rate.
 * Mirrors BillMetalFilamentTest and the Filament parts of BillMetalLayoutTest.
 *
 * Runs against the development MySQL database (.env) inside a transaction that is always rolled back:
 *
 *   APP_ENV=testing vendor/bin/phpunit --no-configuration --bootstrap vendor/autoload.php tests/Feature/InvoiceMetalFilamentTest.php
 */
class InvoiceMetalFilamentTest extends TestCase
{
    use InsertsLegacyRows;

    private const OUNCE = 2000;

    private User $admin;

    private int $silver;

    /** Trades Gold and Silver. */
    private int $mixedBranch;

    /** Trades Silver only. */
    private int $silverBranch;

    /** @var array<string, int> gold, silver (non-barcode items), goldbc, silverbc (barcodeable items) */
    private array $item = [];

    /** @var array<string, int> gold, silver: a barcode in stock in the mixed branch; goldaway, silveraway: in the silver branch */
    private array $barcode = [];

    private int $party;

    private int $salesman;

    protected function setUp(): void
    {
        parent::setUp();

        DB::beginTransaction();
        BalanceCache::flush();
        $this->admin = User::query()->where('role', 1)->where('branch', 0)->where('deleted', 0)->firstOrFail();
        $this->actingAs($this->admin);
        Filament::setCurrentPanel(Filament::getPanel('admin'));

        DB::table('tbl_config')->where('id', 1)->update(['vat_rate' => 5, 'amount_accuracy' => 2, 'weight_accuracy' => 3, 'closing_date' => null]);
        DB::table('tbl_branch')->update(['closing_date' => null]);
        DB::table('tbl_vat_return')->delete();
        $this->refreshCaches();

        $branches = DB::table('tbl_branch')->where('id', '<=', 4)->orderBy('id')->limit(2)->pluck('id')->map(fn ($id) => (int) $id)->all();
        $this->assertCount(2, $branches, 'two branches with an invoice counter');
        [$this->mixedBranch, $this->silverBranch] = $branches;

        $this->silver = $this->row('tbl_metal_type', ['name' => 'IMF Silver '.uniqid(), 'rate' => 3.5]);
        DB::table('tbl_branch_metal_type')->whereIn('branch_id', $branches)->delete();
        DB::table('tbl_branch_metal_type')->insert([
            ['branch_id' => $this->mixedBranch, 'metal_type_id' => Metal::GOLD],
            ['branch_id' => $this->mixedBranch, 'metal_type_id' => $this->silver],
            ['branch_id' => $this->silverBranch, 'metal_type_id' => $this->silver],
        ]);
        $next = (int) DB::table('tbl_invoice')->max('id') + 1;
        DB::table('tbl_invoice_number')->update(['branch_'.$this->mixedBranch => $next, 'branch_'.$this->silverBranch => $next]);

        $code = DB::table('tbl_vat_code')->where('code', 'SR')->value('id');
        $line = ['standard_purity' => 0.92, 'actual_purity' => 0.92, 'taxable' => 1] + ($code ? ['vat_code_id' => $code] : []);
        $this->item = [
            'gold' => $this->row('tbl_item', ['karat' => '', 'item_code' => 'IMF-GOLD-'.uniqid(), 'description' => 'IMF gold', 'metal_type_id' => Metal::GOLD, 'barcodeable' => 2] + $line),
            'silver' => $this->row('tbl_item', ['karat' => '', 'item_code' => 'IMF-SILVER-'.uniqid(), 'description' => 'IMF silver', 'metal_type_id' => $this->silver, 'barcodeable' => 2] + $line),
            'goldbc' => $this->row('tbl_item', ['karat' => '', 'item_code' => 'IMF-GOLDBC-'.uniqid(), 'description' => 'IMF gold piece', 'metal_type_id' => Metal::GOLD, 'barcodeable' => 1] + $line),
            'silverbc' => $this->row('tbl_item', ['karat' => '', 'item_code' => 'IMF-SILVERBC-'.uniqid(), 'description' => 'IMF silver piece', 'metal_type_id' => $this->silver, 'barcodeable' => 1] + $line),
        ];
        foreach (['gold' => [$this->mixedBranch, 'goldbc'], 'silver' => [$this->mixedBranch, 'silverbc'], 'goldaway' => [$this->silverBranch, 'goldbc'], 'silveraway' => [$this->silverBranch, 'silverbc']] as $key => [$branch, $item]) {
            $this->barcode[$key] = $this->row('tbl_item_barcode', ['item_id' => $this->item[$item], 'barcode' => 'IMFB-'.strtoupper($key).'-'.uniqid(),
                'description' => 'IMF '.$key.' piece', 'purity' => 0.92, 'gweight' => 100, 'pweight' => 92, 'branch' => $branch,
                'available' => 0, 'layaway' => 0, 'soldtoshopify' => 0]);
        }

        $this->party = $this->row('tbl_party', ['party_name' => 'IMF Customer '.uniqid(), 'type' => 1, 'contact_number' => 'IMF-'.uniqid(), 'currency' => 1, 'branch' => $this->mixedBranch, 'country' => 'AE']);
        $this->salesman = $this->row('tbl_salesman', ['name' => 'IMF Salesman', 'branch' => $this->mixedBranch, 'active' => 1]);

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
        foreach ([CreateInvoice::class, CreateInvoiceWholesale::class] as $page) {
            Livewire::test($page)
                ->assertSet('defaultAction', BranchChooser::ACTION)
                ->assertSet('metalChoiceBranch', null)
                ->mountAction(BranchChooser::ACTION)
                ->assertMountedActionModalSee('Metal type');
        }
    }

    public function test_a_branch_of_several_metals_goes_on_to_the_metal_cards(): void
    {
        foreach ([CreateInvoice::class, CreateInvoiceWholesale::class] as $page) {
            $component = Livewire::withQueryParams(['party' => 7, 'metal' => 999999])->test($page)
                ->mountAction(BranchChooser::ACTION)
                ->call('chooseBranch', $this->mixedBranch)
                ->assertNoRedirect()
                ->assertSet('metalChoiceBranch', $this->mixedBranch)
                ->assertSet('metalChoiceCanGoBack', true)
                ->assertActionMounted(BranchChooser::ACTION)
                ->assertMountedActionModalSee('Choose Metal Type')
                ->assertMountedActionModalSee(Metal::label($this->silver))
                ->assertMountedActionModalSee('Back');

            $component->call('backToBranchChoice')->assertSet('metalChoiceBranch', null)
                ->call('chooseBranch', $this->mixedBranch)
                ->call('chooseMetal', $this->silver);

            $this->assertStringEndsWith('?party=7&branch='.$this->mixedBranch.'&metal='.$this->silver, $component->effects['redirect'], $page);
        }

        // a metal the branch does not trade is refused
        Livewire::test(CreateInvoice::class)->call('chooseBranch', $this->mixedBranch)->call('chooseMetal', 999999)->assertForbidden();
    }

    public function test_a_branch_of_one_metal_reloads_straight_away_with_it(): void
    {
        $component = Livewire::test(CreateInvoice::class)->call('chooseBranch', $this->silverBranch);
        $this->assertStringEndsWith('?branch='.$this->silverBranch.'&metal='.$this->silver, $component->effects['redirect']);

        // a page with a branch of one metal never asks, and is of that metal
        Livewire::withQueryParams(['branch' => $this->silverBranch])->test(CreateInvoice::class)
            ->assertSet('defaultAction', null)->assertSet('invoiceMetal', $this->silver);
    }

    public function test_a_page_with_a_branch_but_no_metal_opens_on_the_metal_cards_without_back(): void
    {
        Livewire::withQueryParams(['branch' => $this->mixedBranch])->test(CreateInvoice::class)
            ->assertSet('defaultAction', BranchChooser::ACTION)
            ->assertSet('metalChoiceBranch', $this->mixedBranch)
            ->assertSet('metalChoiceCanGoBack', false)
            ->mountAction(BranchChooser::ACTION)
            ->assertMountedActionModalSee(Metal::label($this->silver))
            ->call('backToBranchChoice')
            ->assertForbidden();

        Livewire::withQueryParams(['branch' => $this->mixedBranch, 'metal' => $this->silver])->test(CreateInvoice::class)
            ->assertSet('defaultAction', null)->assertSet('invoiceMetal', $this->silver);
    }

    public function test_a_branch_user_opens_on_the_metal_cards(): void
    {
        Auth::user()->branch = $this->mixedBranch;

        $component = Livewire::test(CreateInvoice::class)
            ->assertSet('defaultAction', BranchChooser::ACTION)
            ->assertSet('metalChoiceBranch', $this->mixedBranch)
            ->assertSet('metalChoiceCanGoBack', false)
            ->call('chooseMetal', $this->silver);

        $this->assertStringEndsWith('?branch='.$this->mixedBranch.'&metal='.$this->silver, $component->effects['redirect']);

        Auth::user()->branch = $this->silverBranch;
        Livewire::test(CreateInvoice::class)->assertSet('defaultAction', null)->assertSet('invoiceMetal', $this->silver);
    }

    public function test_a_page_that_does_not_choose_a_metal_reloads_after_the_branch_as_before(): void
    {
        $component = Livewire::withQueryParams(['party' => 7])->test(CreateExpense::class)
            ->assertSet('defaultAction', BranchChooser::ACTION)
            ->mountAction(BranchChooser::ACTION)
            ->assertMountedActionModalDontSee('Metal type')
            ->call('chooseBranch', $this->mixedBranch)
            ->assertSet('metalChoiceBranch', null);

        $this->assertStringEndsWith('?party=7&branch='.$this->mixedBranch, $component->effects['redirect']);
        Livewire::test(CreateExpense::class)->call('chooseMetal', Metal::GOLD)->assertForbidden();
    }

    // ------------------------------------------------------------------ the form

    public function test_the_form_shows_the_metal_locks_the_branch_and_offers_only_its_items_and_barcodes(): void
    {
        foreach ([CreateInvoice::class, CreateInvoiceWholesale::class] as $page) {
            $silver = Livewire::withQueryParams(['branch' => $this->mixedBranch, 'metal' => $this->silver])->test($page)
                ->assertSee(Metal::label($this->silver))
                ->assertFormFieldExists('branch', fn (Select $field) => $field->isDisabled())
                ->assertSet('data.metal_type_id', $this->silver);
            $this->assertSearch($silver, [$this->item['silver']], [$this->item['gold']], [$this->barcode['silver']], [$this->barcode['gold']]);
        }

        $gold = Livewire::withQueryParams(['branch' => $this->mixedBranch, 'metal' => Metal::GOLD])->test(CreateInvoice::class);
        $this->assertSearch($gold, [$this->item['gold']], [$this->item['silver']], [$this->barcode['gold']], [$this->barcode['silver']]);

        // a barcode of another branch (pulled on save): only of the invoice's metal
        $away = fn (string $key) => ItemPicker::OTHER_BRANCH.$this->barcode[$key];
        $this->assertOptions($gold, $this->code('goldaway'), [$away('goldaway')], []);
        $silver = Livewire::withQueryParams(['branch' => $this->mixedBranch, 'metal' => $this->silver])->test(CreateInvoice::class);
        $this->assertOptions($silver, $this->code('goldaway'), [], [$away('goldaway')]);
        $this->assertOptions($silver, $this->code('silveraway'), [$away('silveraway')], []);

        // ?barcode= of another metal is not preset on the first line
        $preset = Livewire::withQueryParams(['branch' => $this->mixedBranch, 'metal' => $this->silver, 'barcode' => $this->barcode['gold']])->test(CreateInvoice::class);
        $this->assertNull(collect($preset->get('data.items'))->first()['item_id'] ?? null);
        $preset = Livewire::withQueryParams(['branch' => $this->mixedBranch, 'metal' => $this->silver, 'barcode' => $this->barcode['silver']])->test(CreateInvoice::class);
        $this->assertSame($this->item['silverbc'], (int) collect($preset->get('data.items'))->first()['item_id']);
    }

    public function test_change_reopens_the_metal_cards_and_asks_first_when_a_line_has_an_item(): void
    {
        $component = Livewire::withQueryParams(['branch' => $this->mixedBranch, 'metal' => $this->silver])->test(CreateInvoice::class)
            ->mountAction([['name' => 'changeInvoiceMetal', 'context' => ['schemaComponent' => 'form.invoice_metal']]])
            ->assertActionMounted(BranchChooser::ACTION)
            ->assertSet('metalChoiceBranch', $this->mixedBranch)
            ->assertSet('metalChoiceReopened', true)
            ->assertSet('metalChoiceCanGoBack', true);

        // the same metal again: nothing reloads; another one reloads the page for it
        $component->call('chooseMetal', $this->silver)->assertNoRedirect()->assertSet('metalChoiceReopened', false);
        $component->call('openMetalChoice')->call('chooseMetal', Metal::GOLD);
        $this->assertStringEndsWith('?branch='.$this->mixedBranch.'&metal='.Metal::GOLD, $component->effects['redirect']);

        $component = Livewire::withQueryParams(['branch' => $this->mixedBranch, 'metal' => $this->silver])->test(CreateInvoice::class);
        $key = array_key_first($component->get('data.items'));
        $component->set('data.items.'.$key.'.item_id', $this->item['silver'])
            ->mountAction([['name' => 'changeInvoiceMetal', 'context' => ['schemaComponent' => 'form.invoice_metal']]])
            ->assertMountedActionModalSee('Change the metal?')
            ->assertSet('metalChoiceReopened', false)
            ->callMountedAction()
            ->assertActionMounted(BranchChooser::ACTION)
            ->assertSet('metalChoiceReopened', true);

        // the hint is on the page; a branch user of a branch of one metal has nothing to change
        Livewire::withQueryParams(['branch' => $this->mixedBranch, 'metal' => $this->silver])->test(CreateInvoice::class)->assertSeeHtml('changeInvoiceMetal');
        Auth::user()->branch = $this->silverBranch;
        Livewire::withQueryParams(['branch' => $this->silverBranch])->test(CreateInvoice::class)
            ->assertSet('defaultAction', null)
            ->assertSee(Metal::label($this->silver))
            ->assertDontSeeHtml('changeInvoiceMetal');
    }

    // ------------------------------------------------------------------ layout and pricing

    public function test_a_silver_form_hides_the_gold_rates_and_prices_lines_at_its_metal_rate(): void
    {
        foreach ([CreateInvoice::class, CreateInvoiceWholesale::class] as $page) {
            Livewire::withQueryParams(['branch' => $this->mixedBranch, 'metal' => $this->silver])->test($page)
                ->assertFormFieldVisible(InvoiceMetalRate::INPUT)
                ->assertFormFieldHidden('metalozrate')
                ->assertFormFieldHidden('karatrates')
                ->assertSet('data.metal_rate', 3.5)
                ->assertSee(Metal::label($this->silver).' rate ('.InvoiceMetalRate::currency().' / pure g)');
        }

        // a Gold invoice is unchanged
        Livewire::withQueryParams(['branch' => $this->mixedBranch, 'metal' => Metal::GOLD])->test(CreateInvoice::class)
            ->assertFormFieldHidden(InvoiceMetalRate::INPUT)
            ->assertFormFieldVisible('metalozrate')
            ->assertFormFieldVisible('karatrates')
            ->assertSet('data.metal_rate', null);

        // the Hedge note names the metal
        $this->assertStringContainsString('at the '.Metal::label($this->silver).' rate', InvoiceForm::hedgeHint(false, $this->silver));
        $this->assertStringContainsString('back at the '.Metal::label($this->silver).' rate', InvoiceForm::hedgeHint(true, $this->silver));
        $this->assertSame('Hedge fixes the gold at the Rate (Ounce): the customer owes its price instead of grams', InvoiceForm::hedgeHint(false, null));
    }

    public function test_a_silver_invoice_is_priced_and_saved_at_its_metal_rate_through_the_form(): void
    {
        // 100 g at 0.92 = 92 pure g sold for 1,000: the making is what is left after the metal at the invoice's rate
        $component = Livewire::withQueryParams(['branch' => $this->mixedBranch, 'metal' => $this->silver])->test(CreateInvoice::class)
            ->set('data.party', $this->party)->set('data.salesman', $this->salesman)
            ->set('data.invoicetype', HedgeFixing::FIX)->set('data.invoicehedgetype', HedgeFixing::WITHOUT)->set('data.invoicetax', 2)
            ->set('data.items', ['a' => $this->panelLine('silver', 1000)])->set('data.payments', [])
            ->set('data.metal_rate', 4)
            ->assertSet('data.items.a.totalmaking', InvoiceMath::fmtAmount(1000 - 92 * 4))
            ->set('data.metal_rate', 5)
            ->assertSet('data.items.a.totalmaking', InvoiceMath::fmtAmount(1000 - 92 * 5));

        // a Fix silver invoice without a rate is refused on the field
        $component->set('data.metal_rate', 0)->call('create')->assertHasErrors(['data.metal_rate']);

        $component->set('data.metal_rate', 4)->call('create')->assertHasNoErrors();
        $invoice = DB::table('tbl_invoice')->where('party', $this->party)->orderByDesc('id')->first();
        $this->assertSame($this->silver, (int) $invoice->metal_type_id);
        $this->assertEqualsWithDelta(4.0, (float) $invoice->metal_rate, 0.000001);
        $this->assertSame((int) $this->mixedBranch, (int) $invoice->branch);
        $this->assertEqualsWithDelta(1000 - 92 * 4, (float) DB::table('tbl_invoice_details')->where('invoice_id', $invoice->id)->sum('totalmaking'), 0.005);
    }

    public function test_edit_and_view_show_the_stored_metal_its_rate_and_its_items(): void
    {
        $silverId = InvoiceSaver::create($this->panelData([['silver', 1000]], ['metal_type_id' => $this->silver, 'metal_rate' => '4']), InvoiceMath::RETAIL);
        $goldId = InvoiceSaver::create($this->panelData([['gold', 5000]], ['metal_type_id' => Metal::GOLD]), InvoiceMath::RETAIL);

        $edit = Livewire::test(EditInvoice::class, ['record' => $silverId])
            ->assertSet('invoiceMetal', $this->silver)
            ->assertSee(Metal::label($this->silver))
            ->assertSet('data.metal_rate', 4.0)
            ->assertSet('data.metal_type_id', $this->silver)
            ->assertFormFieldVisible(InvoiceMetalRate::INPUT)
            ->assertFormFieldHidden('metalozrate')
            ->assertActionDoesNotExist([['name' => 'changeInvoiceMetal', 'context' => ['schemaComponent' => 'form.invoice_metal']]]);
        $this->assertSearch($edit, [$this->item['silver']], [$this->item['gold']], [$this->barcode['silver']], [$this->barcode['gold']]);

        // the edit re-prices at the rate typed and keeps it
        $key = array_key_first($edit->get('data.items'));
        $edit->set('data.metal_rate', 5)->assertSet('data.items.'.$key.'.totalmaking', InvoiceMath::fmtAmount(1000 - 92 * 5))
            ->call('save')->assertHasNoErrors();
        $this->assertEqualsWithDelta(5.0, (float) DB::table('tbl_invoice')->where('id', $silverId)->value('metal_rate'), 0.000001);
        $this->assertSame($this->silver, (int) DB::table('tbl_invoice')->where('id', $silverId)->value('metal_type_id'));

        Livewire::test(EditInvoice::class, ['record' => $goldId])
            ->assertFormFieldHidden(InvoiceMetalRate::INPUT)->assertFormFieldVisible('metalozrate');

        Livewire::test(ViewInvoice::class, ['record' => $silverId])
            ->assertSee(Metal::label($this->silver).' rate')->assertSee('5.00')->assertDontSee('Rate (Ounce)');
        Livewire::test(ViewInvoice::class, ['record' => $goldId])->assertSee('Rate (Ounce)')->assertSee(Metal::label(Metal::GOLD));

        // an old invoice of several metals: "Mixed", every item of the branch, the gold rates
        DB::table('tbl_invoice')->where('id', $goldId)->update(['metal_type_id' => null]);
        $mixed = Livewire::test(EditInvoice::class, ['record' => $goldId])
            ->assertSet('invoiceMetal', null)
            ->assertSee(DocumentMetal::MIXED)
            ->assertFormFieldHidden(InvoiceMetalRate::INPUT)->assertFormFieldVisible('metalozrate');
        $this->assertSearch($mixed, [$this->item['gold'], $this->item['silver']], [], [$this->barcode['gold'], $this->barcode['silver']], []);
        Livewire::test(ViewInvoice::class, ['record' => $goldId])->assertSee(DocumentMetal::MIXED)->assertSee('Rate (Ounce)');
    }

    // ------------------------------------------------------------------ the list and the print

    public function test_the_invoices_list_hides_its_optional_columns_until_they_are_turned_on(): void
    {
        $optional = ['invoicerefnumber', 'items', 'totalquantity', 'totalgweight', 'salesman', 'creator', 'branch', 'attachments'];
        $invoice = Invoice::query()->findOrFail(InvoiceSaver::create($this->panelData([['gold', 5000]], ['metal_type_id' => Metal::GOLD]), InvoiceMath::RETAIL));
        $ref = 'REF-'.uniqid();
        DB::table('tbl_invoice')->where('id', $invoice->getKey())->update(['invoicerefnumber' => $ref]);
        $shown = fn ($list) => array_values(array_intersect($optional, array_keys($list->instance()->getTable()->getVisibleColumns())));

        // off by default; an invoice is still found by its hidden Invoice Ref
        $list = Livewire::test(ListInvoices::class)->searchTable($ref)->assertCanSeeTableRecords([$invoice]);
        $this->assertSame([], $shown($list));

        // the Columns menu turns each of them on
        $list->call('applyTableColumnManager', array_map(fn (array $column) => ['isToggled' => true] + $column, $list->instance()->tableColumns));
        $this->assertSame($optional, $shown($list));
    }

    public function test_the_invoices_list_has_a_metal_column_and_filter(): void
    {
        $silver = Invoice::query()->findOrFail(InvoiceSaver::create($this->panelData([['silver', 1000]], ['metal_type_id' => $this->silver, 'metal_rate' => '4']), InvoiceMath::RETAIL));
        $gold = Invoice::query()->findOrFail(InvoiceSaver::create($this->panelData([['gold', 5000]], ['metal_type_id' => Metal::GOLD]), InvoiceMath::RETAIL));
        $mixed = Invoice::query()->findOrFail(InvoiceSaver::create($this->panelData([['gold', 5000]], ['metal_type_id' => Metal::GOLD]), InvoiceMath::RETAIL));
        DB::table('tbl_invoice')->where('id', $mixed->getKey())->update(['metal_type_id' => null]);

        Livewire::test(ListInvoices::class)
            ->assertTableColumnVisible('metal_type_id')
            ->assertTableFilterVisible('metal_type_id')
            ->filterTable('metal_type_id', $this->silver)
            ->assertCanSeeTableRecords([$silver])
            ->assertCanNotSeeTableRecords([$gold, $mixed])
            ->assertTableColumnStateSet('metal_type_id', Metal::label($this->silver), $silver)
            ->filterTable('metal_type_id', InvoicesTable::MIXED_FILTER)
            ->assertCanSeeTableRecords([$mixed])
            ->assertCanNotSeeTableRecords([$silver, $gold])
            ->assertTableColumnStateSet('metal_type_id', DocumentMetal::MIXED, $mixed);

        // a branch user of one metal: neither column nor filter
        Auth::user()->branch = $this->silverBranch;
        Livewire::test(ListInvoices::class)
            ->assertTableColumnHidden('metal_type_id')
            ->assertTableFilterHidden('metal_type_id');
    }

    public function test_the_admin_wholesale_print_names_the_metal_rate(): void
    {
        $silver = InvoiceSaver::create($this->panelData([['silver', 1000]], ['metal_type_id' => $this->silver, 'metal_rate' => '4.25']), InvoiceMath::RETAIL);
        $gold = InvoiceSaver::create($this->panelData([['gold', 5000]], ['metal_type_id' => Metal::GOLD]), InvoiceMath::RETAIL);

        $this->get('/admin/print/invoice/'.$silver.'?layout=wholesale&template=off')->assertOk()
            ->assertSee(Metal::label($this->silver).' Rate @', false)
            ->assertSee('4.25/pure g', false)
            ->assertDontSee('/Oz', false);
        $this->get('/admin/print/invoice/'.$gold.'?layout=wholesale&template=off')->assertOk()
            ->assertSee('Gold Rate @', false)->assertSee('/Oz', false);

        // a hedged silver invoice's hedge voucher: the fixing at the invoice's silver rate, per pure gram
        $hedged = InvoiceSaver::create($this->panelData([['silver', 1000]], ['metal_type_id' => $this->silver, 'metal_rate' => '4.75',
            'invoicetype' => HedgeFixing::UNFIX, 'invoicehedgetype' => HedgeFixing::HEDGE, 'metalozrate' => 0]), InvoiceMath::RETAIL);
        $this->get('/admin/print/invoice/'.$hedged.'/hedge-voucher')->assertOk()
            ->assertSee(Metal::label($this->silver).' Rate @', false)
            ->assertSee('4.75/pure g', false);

        // the designer's sheet and the retail print still render
        $this->get('/admin/print/invoice/'.$silver.'?layout=wholesale')->assertOk();
        $this->get('/admin/print/invoice/'.$silver)->assertOk();
    }

    // ------------------------------------------------------------------ helpers

    /**
     * The first line's item search (ItemPicker): items by "IMF-", barcodes by "IMFB-".
     *
     * @param  list<int>  $items  item ids offered
     * @param  list<int>  $noItems
     * @param  list<int>  $barcodes  barcode ids offered
     * @param  list<int>  $noBarcodes
     */
    private function assertSearch($component, array $items, array $noItems, array $barcodes, array $noBarcodes): void
    {
        $item = fn (int $id) => ItemPicker::encode(ItemPicker::NONBARCODE, $id);
        $barcode = fn (int $id) => ItemPicker::encode(ItemPicker::BARCODE, $id);
        $this->assertOptions($component, 'IMF-', array_map($item, $items), array_map($item, $noItems));
        $this->assertOptions($component, 'IMFB-', array_map($barcode, $barcodes), array_map($barcode, $noBarcodes));
    }

    /**
     * @param  list<string>  $offered
     * @param  list<string>  $notOffered
     */
    private function assertOptions($component, string $search, array $offered, array $notOffered): void
    {
        $key = array_key_first($component->get('data.items'));

        $component->assertFormFieldExists('items.'.$key.'.pid', function (Select $field) use ($search, $offered, $notOffered) {
            $options = $field->getSearchResults($search);
            foreach ($offered as $value) {
                $this->assertArrayHasKey($value, $options, $search);
            }
            foreach ($notOffered as $value) {
                $this->assertArrayNotHasKey($value, $options, $search);
            }

            return true;
        });
    }

    private function code(string $key): string
    {
        return (string) DB::table('tbl_item_barcode')->where('id', $this->barcode[$key])->value('barcode');
    }

    private function panelLine(string $item, float $subtotal): array
    {
        return [
            'pid' => ItemPicker::encode(ItemPicker::NONBARCODE, $this->item[$item]),
            'item_id' => $this->item[$item], 'item_details_id' => $this->item[$item], 'barcodeable' => 2,
            'taxable' => 1, 'karat' => '', 'description' => 'IMF '.$item, 'purity' => '0.920', 'quantity' => 1, 'gweight' => '100.000', 'pweight' => '92.000',
            'unitmaking' => '0.00', 'totalmaking' => '0.00', 'subtotal' => number_format($subtotal, 2, '.', ''), 'vat' => '0.00', 'total' => number_format($subtotal, 2, '.', ''),
        ];
    }

    /** The panel's form state for InvoiceSaver after InvoiceMath::recompute() (Fix, W/O Hedge, tax-free unless $extra says), in the mixed branch. */
    private function panelData(array $lines, array $extra = []): array
    {
        $items = [];
        foreach (array_values($lines) as $i => $line) {
            $items[$i === 0 ? 'a' : 'l'.$i] = $this->panelLine($line[0], (float) $line[1]);
        }

        return InvoiceMath::recompute($extra + [
            'branch' => $this->mixedBranch, 'party' => $this->party, 'date' => date('Y-m-d'), 'salesman' => $this->salesman, 'currency' => 1, 'exchangerate' => 1,
            'invoicetype' => 2, 'invoicehedgetype' => 2, 'invoicetax' => 2, 'invoiceterm' => 1, 'invoicerefnumber' => 'IMF-P-'.uniqid(),
            'metalozrate' => self::OUNCE, 'metalexchangerate' => 3.674, 'karatrates' => true, 'roundingamount' => 0, 'credit' => 0,
            'payments' => [], 'items' => $items,
        ], InvoiceMath::RETAIL);
    }
}

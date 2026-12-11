<?php

namespace Tests\Feature;

use App\Filament\Resources\Bills\Pages\CreateBill;
use App\Filament\Resources\Bills\Pages\CreateBillWholesale;
use App\Filament\Resources\Bills\Pages\EditBill;
use App\Filament\Resources\Bills\Pages\EditBillWholesale;
use App\Filament\Resources\Bills\Pages\ListBills;
use App\Filament\Resources\Bills\Pages\ViewBill;
use App\Filament\Resources\Bills\Support\BillWriter;
use App\Filament\Resources\Bills\Tables\BillsTable;
use App\Filament\Resources\Expenses\Pages\CreateExpense;
use App\Filament\Support\BillItemPicker;
use App\Filament\Support\BillMath;
use App\Filament\Support\BranchChooser;
use App\Models\Bill;
use App\Models\User;
use App\Services\SiteConfig;
use App\Support\BalanceCache;
use App\Support\DocumentMetal;
use App\Support\HedgeFixing;
use App\Support\Metal;
use Filament\Facades\Filament;
use Filament\Forms\Components\Select;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\DB;
use Livewire\Livewire;
use Tests\Concerns\InsertsLegacyRows;
use Tests\TestCase;

/**
 * One metal per purchase bill in the panel (phase 2b): the "Choose Branch" modal of Enter Bill turns into a
 * two-step wizard (1 Branch · 2 Metal type, App\Filament\Support\ChoosesBranchFirst::choosesMetal()), the form
 * shows the metal and offers only its items, the edit page shows the stored metal ("Mixed" for an old bill),
 * and the bills list gets a Metal column and filter. A page that does not opt in keeps today's one-step modal.
 *
 * Runs against the development MySQL database (.env) inside a transaction that is always rolled back:
 *
 *   APP_ENV=testing vendor/bin/phpunit --no-configuration --bootstrap vendor/autoload.php tests/Feature/BillMetalFilamentTest.php
 */
class BillMetalFilamentTest extends TestCase
{
    use InsertsLegacyRows;

    private User $admin;

    private int $silver;

    /** Trades Gold only. */
    private int $goldBranch;

    /** Trades Gold and Silver. */
    private int $mixedBranch;

    /** @var array<string, int> gold, silver (non-barcode items) */
    private array $item = [];

    protected function setUp(): void
    {
        parent::setUp();

        DB::beginTransaction();
        BalanceCache::flush();
        $this->admin = User::query()->where('role', 1)->where('branch', 0)->where('deleted', 0)->firstOrFail();
        $this->actingAs($this->admin);
        Filament::setCurrentPanel(Filament::getPanel('admin'));

        DB::table('tbl_config')->where('id', 1)->update(['closing_date' => null]);
        DB::table('tbl_branch')->update(['closing_date' => null]);
        app(SiteConfig::class)->refresh();

        $this->silver = $this->row('tbl_metal_type', ['name' => 'BMF Silver '.uniqid(), 'rate' => 3.5]);
        $this->goldBranch = $this->row('tbl_branch', ['name' => 'BMF Gold Branch']);
        $this->mixedBranch = $this->row('tbl_branch', ['name' => 'BMF Mixed Branch']);
        DB::table('tbl_branch_metal_type')->insert([
            ['branch_id' => $this->goldBranch, 'metal_type_id' => Metal::GOLD],
            ['branch_id' => $this->mixedBranch, 'metal_type_id' => Metal::GOLD],
            ['branch_id' => $this->mixedBranch, 'metal_type_id' => $this->silver],
        ]);

        $line = ['standard_purity' => 0.92, 'actual_purity' => 0.92, 'barcodeable' => 2, 'taxable' => 1];
        $this->item = [
            'gold' => $this->row('tbl_item', ['karat' => '', 'item_code' => 'BMF-GOLD-'.uniqid(), 'description' => 'BMF gold', 'metal_type_id' => Metal::GOLD] + $line),
            'silver' => $this->row('tbl_item', ['karat' => '', 'item_code' => 'BMF-SILVER-'.uniqid(), 'description' => 'BMF silver', 'metal_type_id' => $this->silver] + $line),
        ];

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

    // ------------------------------------------------------------------ the wizard

    public function test_without_a_branch_the_page_opens_on_the_branch_cards_of_the_wizard(): void
    {
        foreach ([CreateBill::class, CreateBillWholesale::class] as $page) {
            Livewire::test($page)
                ->assertSet('defaultAction', BranchChooser::ACTION)
                ->assertSet('metalChoiceBranch', null)
                ->mountAction(BranchChooser::ACTION)
                ->assertMountedActionModalSee('BMF Mixed Branch')
                ->assertMountedActionModalSee('Metal type');
        }
    }

    public function test_a_branch_of_several_metals_goes_on_to_the_metal_cards(): void
    {
        $component = Livewire::withQueryParams(['party' => 7, 'metal' => 999999])->test(CreateBill::class)
            ->mountAction(BranchChooser::ACTION)
            ->call('chooseBranch', $this->mixedBranch)
            ->assertNoRedirect()
            ->assertSet('metalChoiceBranch', $this->mixedBranch)
            ->assertSet('metalChoiceCanGoBack', true)
            ->assertActionMounted(BranchChooser::ACTION)
            ->assertMountedActionModalSee('Choose Metal Type')
            ->assertMountedActionModalSee(Metal::label($this->silver))
            ->assertMountedActionModalSee('Back');

        // Back to the branch cards, then the metal: the page reloads with the branch, the metal and the rest of the query
        $component->call('backToBranchChoice')->assertSet('metalChoiceBranch', null)
            ->call('chooseBranch', $this->mixedBranch)
            ->call('chooseMetal', $this->silver);

        $this->assertStringEndsWith('?party=7&branch='.$this->mixedBranch.'&metal='.$this->silver, $component->effects['redirect']);
    }

    public function test_a_metal_the_branch_does_not_trade_is_refused(): void
    {
        Livewire::test(CreateBill::class)
            ->call('chooseBranch', $this->mixedBranch)
            ->call('chooseMetal', 999999)
            ->assertForbidden();

        // no metal step yet
        Livewire::test(CreateBill::class)->call('chooseMetal', Metal::GOLD)->assertForbidden();
    }

    public function test_a_branch_of_one_metal_reloads_straight_away_with_it(): void
    {
        $component = Livewire::test(CreateBill::class)->call('chooseBranch', $this->goldBranch);

        $this->assertStringEndsWith('?branch='.$this->goldBranch.'&metal='.Metal::GOLD, $component->effects['redirect']);
    }

    public function test_a_page_with_a_branch_but_no_metal_opens_on_the_metal_cards_without_back(): void
    {
        Livewire::withQueryParams(['branch' => $this->mixedBranch])->test(CreateBill::class)
            ->assertSet('defaultAction', BranchChooser::ACTION)
            ->assertSet('metalChoiceBranch', $this->mixedBranch)
            ->assertSet('metalChoiceCanGoBack', false)
            ->mountAction(BranchChooser::ACTION)
            ->assertMountedActionModalSee(Metal::label($this->silver))
            ->assertMountedActionModalDontSee('BMF Gold Branch')
            ->call('backToBranchChoice')
            ->assertForbidden();

        // with its metal: straight to the form; a branch of one metal never asks
        Livewire::withQueryParams(['branch' => $this->mixedBranch, 'metal' => $this->silver])->test(CreateBill::class)
            ->assertSet('defaultAction', null)->assertSet('billMetal', $this->silver);
        Livewire::withQueryParams(['branch' => $this->goldBranch])->test(CreateBill::class)
            ->assertSet('defaultAction', null)->assertSet('billMetal', Metal::GOLD);
    }

    public function test_a_branch_user_opens_on_the_metal_cards(): void
    {
        Auth::user()->branch = $this->mixedBranch;

        $component = Livewire::test(CreateBill::class)
            ->assertSet('defaultAction', BranchChooser::ACTION)
            ->assertSet('metalChoiceBranch', $this->mixedBranch)
            ->assertSet('metalChoiceCanGoBack', false)
            ->call('chooseMetal', $this->silver);

        $this->assertStringEndsWith('?branch='.$this->mixedBranch.'&metal='.$this->silver, $component->effects['redirect']);

        Auth::user()->branch = $this->goldBranch;
        Livewire::test(CreateBill::class)->assertSet('defaultAction', null)->assertSet('billMetal', Metal::GOLD);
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

        // a page with a branch never opens the metal step
        Livewire::withQueryParams(['branch' => $this->mixedBranch])->test(CreateExpense::class)->assertSet('defaultAction', null);
        Livewire::test(CreateExpense::class)->call('chooseMetal', Metal::GOLD)->assertForbidden();
    }

    // ------------------------------------------------------------------ the form

    public function test_the_form_shows_the_metal_locks_the_branch_and_offers_only_its_items(): void
    {
        $component = Livewire::withQueryParams(['branch' => $this->mixedBranch, 'metal' => $this->silver])->test(CreateBill::class)
            ->assertSee('Metal: '.Metal::label($this->silver))
            ->assertFormFieldExists('branch', fn (Select $field) => $field->isDisabled());

        $this->assertItemOptions($component, [$this->item['silver']], [$this->item['gold']]);

        $gold = Livewire::withQueryParams(['branch' => $this->mixedBranch, 'metal' => Metal::GOLD])->test(CreateBill::class);
        $this->assertItemOptions($gold, [$this->item['gold']], [$this->item['silver']]);

        // the picker itself: the branch-traded list, narrowed to the metal; the line's own item always stays
        $this->assertSame([$this->item['silver']], array_keys(array_intersect_key(BillItemPicker::itemOptions($this->mixedBranch, null, $this->silver), array_flip($this->item))));
        $this->assertArrayHasKey($this->item['gold'], BillItemPicker::itemOptions($this->mixedBranch, $this->item['gold'], $this->silver));
        $this->assertArrayHasKey($this->item['silver'], BillItemPicker::itemOptions($this->mixedBranch, null, null));
        $this->assertArrayHasKey($this->item['gold'], BillItemPicker::itemOptions($this->mixedBranch, null, null));
    }

    public function test_change_reopens_the_metal_cards_and_cancel_keeps_the_form(): void
    {
        $component = Livewire::withQueryParams(['branch' => $this->mixedBranch, 'metal' => $this->silver])->test(CreateBill::class)
            ->call('openMetalChoice')
            ->assertActionMounted(BranchChooser::ACTION)
            ->assertSet('metalChoiceBranch', $this->mixedBranch)
            ->assertSet('metalChoiceReopened', true)
            ->assertSet('metalChoiceCanGoBack', true) // an admin may change the branch too
            ->assertMountedActionModalSee('Cancel');

        // the same metal again: the modal closes, nothing reloads
        $component->call('chooseMetal', $this->silver)->assertNoRedirect()->assertSet('metalChoiceReopened', false);

        // another metal reloads the page for it
        $component->call('openMetalChoice')->call('chooseMetal', Metal::GOLD);
        $this->assertStringEndsWith('?branch='.$this->mixedBranch.'&metal='.Metal::GOLD, $component->effects['redirect']);
    }

    public function test_the_change_action_asks_first_when_a_line_has_an_item(): void
    {
        $component = Livewire::withQueryParams(['branch' => $this->mixedBranch, 'metal' => $this->silver])->test(CreateBill::class);
        $key = array_key_first($component->get('data.details'));

        // no item yet: straight to the metal cards
        $component->mountAction([['name' => 'changeBillMetal', 'context' => ['schemaComponent' => 'form.bill_metal']]])
            ->assertActionMounted(BranchChooser::ACTION)
            ->assertSet('metalChoiceReopened', true);

        $component = Livewire::withQueryParams(['branch' => $this->mixedBranch, 'metal' => $this->silver])->test(CreateBill::class);
        $key = array_key_first($component->get('data.details'));
        $component->set('data.details.'.$key.'.item_id', $this->item['silver'])
            ->mountAction([['name' => 'changeBillMetal', 'context' => ['schemaComponent' => 'form.bill_metal']]])
            ->assertMountedActionModalSee('Change the metal?')
            ->assertSet('metalChoiceReopened', false)
            ->callMountedAction()
            ->assertActionMounted(BranchChooser::ACTION)
            ->assertSet('metalChoiceReopened', true);
    }

    public function test_the_edit_page_shows_the_stored_metal_and_its_items(): void
    {
        $supplier = $this->supplier($this->mixedBranch);
        $silverBill = BillWriter::create(['metal_type_id' => $this->silver] + $this->panelBill($supplier, $this->mixedBranch, [$this->item['silver']]), (int) $this->admin->userid)['id'];

        foreach ([EditBill::class, EditBillWholesale::class] as $page) {
            $edit = Livewire::test($page, ['record' => $silverBill])
                ->assertSet('billMetal', $this->silver)
                ->assertSee('Metal: '.Metal::label($this->silver))
                ->assertActionDoesNotExist([['name' => 'changeBillMetal', 'context' => ['schemaComponent' => 'form.bill_metal']]]);
            $this->assertItemOptions($edit, [$this->item['silver']], [$this->item['gold']]);
        }

        Livewire::test(ViewBill::class, ['record' => $silverBill])->assertSee(Metal::label($this->silver));

        // an old bill of several metals: "Mixed", and every item the branch trades
        $mixed = BillWriter::create(['metal_type_id' => Metal::GOLD] + $this->panelBill($supplier, $this->mixedBranch, [$this->item['gold']]), (int) $this->admin->userid)['id'];
        DB::table('tbl_bill')->where('id', $mixed)->update(['metal_type_id' => null]);

        $edit = Livewire::test(EditBill::class, ['record' => $mixed])
            ->assertSet('billMetal', null)
            ->assertSee('Metal: '.DocumentMetal::MIXED);
        $this->assertItemOptions($edit, [$this->item['gold'], $this->item['silver']], []);
        Livewire::test(ViewBill::class, ['record' => $mixed])->assertSee(DocumentMetal::MIXED);
    }

    // ------------------------------------------------------------------ the list

    public function test_the_bills_list_hides_its_optional_columns_until_they_are_turned_on(): void
    {
        $optional = ['billrefnumber', 'totalquantity', 'totalgweight', 'totalmaking', 'total', 'purchaser', 'creator', 'attachments'];
        $bill = Bill::query()->findOrFail(BillWriter::create(['metal_type_id' => Metal::GOLD] + $this->panelBill($this->supplier($this->mixedBranch), $this->mixedBranch, [$this->item['gold']]), (int) $this->admin->userid)['id']);
        $ref = 'REF-'.uniqid();
        DB::table('tbl_bill')->where('id', $bill->getKey())->update(['billrefnumber' => $ref]);
        $shown = fn ($list) => array_values(array_intersect($optional, array_keys($list->instance()->getTable()->getVisibleColumns())));

        // off by default; a bill is still found by its hidden Bill Ref
        $list = Livewire::test(ListBills::class)->searchTable($ref)->assertCanSeeTableRecords([$bill]);
        $this->assertSame([], $shown($list));

        // the Columns menu turns each of them on
        $list->call('applyTableColumnManager', array_map(fn (array $column) => ['isToggled' => true] + $column, $list->instance()->tableColumns));
        $this->assertSame($optional, $shown($list));
    }

    public function test_the_bills_list_has_a_metal_column_and_filter(): void
    {
        $supplier = $this->supplier($this->mixedBranch);
        $silverBill = Bill::query()->findOrFail(BillWriter::create(['metal_type_id' => $this->silver] + $this->panelBill($supplier, $this->mixedBranch, [$this->item['silver']]), (int) $this->admin->userid)['id']);
        $goldBill = Bill::query()->findOrFail(BillWriter::create(['metal_type_id' => Metal::GOLD] + $this->panelBill($supplier, $this->mixedBranch, [$this->item['gold']]), (int) $this->admin->userid)['id']);
        $mixedBill = Bill::query()->findOrFail(BillWriter::create(['metal_type_id' => Metal::GOLD] + $this->panelBill($supplier, $this->mixedBranch, [$this->item['gold']]), (int) $this->admin->userid)['id']);
        DB::table('tbl_bill')->where('id', $mixedBill->getKey())->update(['metal_type_id' => null]);

        Livewire::test(ListBills::class)
            ->assertTableColumnVisible('metal_type_id')
            ->assertTableColumnStateSet('metal_type_id', Metal::label($this->silver), $silverBill)
            ->assertTableColumnStateSet('metal_type_id', DocumentMetal::MIXED, $mixedBill)
            ->assertTableFilterVisible('metal_type_id')
            ->filterTable('metal_type_id', $this->silver)
            ->assertCanSeeTableRecords([$silverBill])
            ->assertCanNotSeeTableRecords([$goldBill, $mixedBill])
            ->filterTable('metal_type_id', BillsTable::MIXED_FILTER)
            ->assertCanSeeTableRecords([$mixedBill])
            ->assertCanNotSeeTableRecords([$silverBill, $goldBill]);

        // a branch user of one metal: neither column nor filter
        Auth::user()->branch = $this->goldBranch;
        Livewire::test(ListBills::class)
            ->assertTableColumnHidden('metal_type_id')
            ->assertTableFilterHidden('metal_type_id');
    }

    // ------------------------------------------------------------------ helpers

    /**
     * The item options of the first line of the page's form.
     *
     * @param  list<int>  $offered
     * @param  list<int>  $notOffered
     */
    private function assertItemOptions($component, array $offered, array $notOffered): void
    {
        $key = array_key_first($component->get('data.details'));

        $component->assertFormFieldExists('details.'.$key.'.item_id', function (Select $field) use ($offered, $notOffered) {
            $options = $field->getOptions();
            foreach ($offered as $id) {
                $this->assertArrayHasKey($id, $options);
            }
            foreach ($notOffered as $id) {
                $this->assertArrayNotHasKey($id, $options);
            }

            return true;
        });
    }

    private function supplier(int $branch): int
    {
        return $this->row('tbl_party', ['party_name' => 'BMF Supplier '.uniqid(), 'type' => 2, 'contact_number' => 'BMF-'.uniqid(),
            'currency' => 1, 'branch' => $branch, 'country' => 'AE']);
    }

    /** Filament form state of an Unfix bill, one non-barcode line per item. */
    private function panelBill(int $party, int $branch, array $items): array
    {
        return BillWriter::normalize([
            'branch' => $branch, 'billtype' => HedgeFixing::UNFIX, 'billhedgetype' => HedgeFixing::WITHOUT, 'billtax' => 2, 'billrefnumber' => 'BMF-'.uniqid(),
            'metalozrate' => 0, 'metalgrate' => 0, 'metalexchangerate' => 3.6725, 'date' => date('d/m/Y'),
            'party' => $party, 'currency' => 1, 'exchangerate' => 1, 'purchaser' => 0, 'roundoff' => 0, 'payments' => [],
            'details' => array_map(fn (int $item) => [
                'item_id' => $item, 'description' => 'BMF line', 'purity' => 0.92, 'quantity' => 1, 'gweight' => 10,
                'taxable' => 1, 'subtotal' => 100, 'totalmaking' => 100, 'barcodeable' => 2, 'pieces' => [],
            ], $items),
        ], BillMath::RETAIL, 'create');
    }
}

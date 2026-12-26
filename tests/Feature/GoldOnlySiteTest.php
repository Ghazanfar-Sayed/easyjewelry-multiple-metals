<?php

namespace Tests\Feature;

use App\Filament\Resources\Branches\Pages\CreateBranch;
use App\Filament\Resources\Branches\Pages\ListBranches;
use App\Filament\Resources\FixMetals\Pages\ListFixMetals;
use App\Filament\Resources\Items\Pages\CreateItem;
use App\Filament\Resources\Items\Pages\EditItem;
use App\Filament\Resources\Items\Pages\ListItems;
use App\Filament\Resources\MetalTypes\MetalTypeResource;
use App\Filament\Resources\Parties\Pages\ListParties;
use App\Models\MetalType;
use App\Models\Party;
use App\Models\User;
use App\Support\LegacyAccess;
use App\Support\Metal;
use Filament\Facades\Filament;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;
use Livewire\Livewire;
use Tests\Concerns\InsertsLegacyRows;
use Tests\TestCase;

/**
 * A site licensed for gold only (GOLD_ONLY=true, App\Support\Metal::goldOnly()): nobody, admins
 * included, can open Metal Types or add another metal, and the panel's forms save Gold without asking.
 * The default (several metals) is MetalTypesTest.
 *
 * Runs against the development MySQL database inside a transaction that is always rolled back:
 *
 *   APP_ENV=testing vendor/bin/phpunit --no-configuration tests/Feature/GoldOnlySiteTest.php
 */
class GoldOnlySiteTest extends TestCase
{
    use InsertsLegacyRows;

    private User $admin;

    private int $branch;

    protected function setUp(): void
    {
        parent::setUp();

        DB::beginTransaction();
        config(['legacy.gold_only' => true, 'legacy.branch_limit' => 100]);
        // the Classic pages answer too, whatever Settings > General says in this database
        DB::table('tbl_config')->where('id', 1)->update(['classic_ui' => 1]);

        $this->admin = User::where('role', 1)->firstOrFail();
        $this->branch = $this->row('tbl_branch', ['name' => 'GO Branch']);
        DB::table('tbl_branch_metal_type')->insert(['branch_id' => $this->branch, 'metal_type_id' => Metal::GOLD]);
        Metal::flush();

        Filament::setCurrentPanel(Filament::getPanel('admin'));
    }

    protected function tearDown(): void
    {
        DB::rollBack();
        Metal::flush();

        parent::tearDown();
    }

    public function test_an_admin_cannot_open_the_metal_types_page_in_either_ui(): void
    {
        $this->actingAs($this->admin)->get('/admin/metal-types')->assertForbidden();
        $this->actingAs($this->admin)->get('/admin/metal-types/create')->assertForbidden();
        $this->actingAs($this->admin)->get('/viewmetaltypes')->assertRedirect('/');

        $this->assertFalse(MetalTypeResource::canAccess());
        $this->assertFalse(LegacyAccess::can(['metal_type.create', 'metal_type.edit']));
        // the neighbouring Settings pages stay open
        $this->assertTrue(LegacyAccess::allows(['viewmetaltypes', 'viewbranches']));
        $this->assertTrue(LegacyAccess::can(['metal_type.create', 'branch.create']));
        // a check without a page or permission still answers yes for an admin
        $this->assertTrue(LegacyAccess::allows([]));
        $this->assertTrue(LegacyAccess::can([]));
    }

    public function test_another_metal_cannot_be_added(): void
    {
        $this->actingAs($this->admin)->post('/modals/modaladdmetaltype', [
            'saveaddmetaltype' => 1, 'nameaddmetaltype' => 'GO Silver', 'rateaddmetaltype' => 3.5,
        ])->assertSessionHas('swal');

        try {
            MetalType::query()->create(['name' => 'GO Silver', 'rate' => 3.5]);
            $this->fail('A metal type was added on a gold only site.');
        } catch (ValidationException $e) {
            $this->assertSame('This site is licensed for gold only.', $e->getMessage());
        }

        $this->assertFalse(DB::table('tbl_metal_type')->where('name', 'GO Silver')->exists());
    }

    public function test_an_item_is_gold_without_asking_for_the_metal(): void
    {
        Livewire::actingAs($this->admin)->test(CreateItem::class)
            ->assertFormFieldHidden('metal_type_id')
            ->fillForm([
                'karat' => '18', 'item_code' => 'GO-18', 'description' => 'gold only item', 'standard_purity' => 0.75,
                'actual_purity' => 0.75, 'taxable' => 1, 'barcodeable' => 2,
            ])
            ->call('create')
            ->assertHasNoFormErrors();

        $item = DB::table('tbl_item')->where('item_code', 'GO-18')->first();
        $this->assertSame(Metal::GOLD, (int) $item->metal_type_id);
        $this->assertSame('18', $item->karat);

        Livewire::actingAs($this->admin)->test(ListItems::class)->assertTableColumnHidden('metalType.name');
    }

    public function test_an_item_of_another_metal_already_in_the_data_keeps_it(): void
    {
        $silver = $this->row('tbl_metal_type', ['name' => 'GO Old Silver', 'rate' => 3.5]);
        $item = $this->row('tbl_item', ['karat' => '925', 'item_code' => 'GO-925', 'description' => 'before', 'metal_type_id' => $silver,
            'standard_purity' => 0.925, 'actual_purity' => 0.925, 'barcodeable' => 2, 'taxable' => 1]);
        Metal::flush();

        Livewire::actingAs($this->admin)->test(EditItem::class, ['record' => $item])
            ->fillForm(['description' => 'after'])
            ->call('save')
            ->assertHasNoFormErrors();

        $row = DB::table('tbl_item')->where('id', $item)->first();
        $this->assertSame('after', $row->description);
        $this->assertSame($silver, (int) $row->metal_type_id);
    }

    public function test_a_new_branch_trades_gold_without_asking(): void
    {
        Livewire::actingAs($this->admin)->test(CreateBranch::class)
            ->assertFormFieldHidden('metalTypes')
            ->fillForm(['name' => 'GO New Branch'])
            ->call('create')
            ->assertHasNoFormErrors();

        $branch = (int) DB::table('tbl_branch')->where('name', 'GO New Branch')->value('id');
        $this->assertSame([Metal::GOLD], DB::table('tbl_branch_metal_type')->where('branch_id', $branch)->pluck('metal_type_id')->map(fn ($id) => (int) $id)->all());

        Livewire::actingAs($this->admin)->test(ListBranches::class)->assertTableColumnHidden('metalTypes.name');
    }

    public function test_a_fixing_and_a_party_opening_are_gold_without_asking(): void
    {
        $party = $this->row('tbl_party', ['party_name' => 'GO Customer', 'type' => 2, 'branch' => $this->branch, 'currency' => 1, 'contact_number' => '+971500000771']);
        Party::ensureShareholders();

        Livewire::actingAs($this->admin)->test(ListFixMetals::class)
            ->callAction('create', [
                'type' => 0, 'metalozrate' => 4000, 'date' => '2026-04-10', 'party' => $party, 'currency' => 1,
                'exchangerate' => 1, 'pweight' => 9, 'amount' => 90,
            ], ['branch' => $this->branch])
            ->assertHasNoFormErrors();
        $this->assertSame(Metal::GOLD, (int) DB::table('tbl_fix_metal')->where('party', $party)->value('metal_type_id'));

        Livewire::actingAs($this->admin)->test(ListParties::class)
            ->callTableAction('opening', Party::query()->findOrFail($party), data: [
                'metal_opening_balance' => 12, 'metal_opening_creditdebit' => 1, 'currency_opening_balance' => 0,
                'currency_opening_creditdebit' => 1, 'currency' => 1, 'opening_from_party' => Party::defaultShareholder($this->branch),
            ])
            ->assertHasNoTableActionErrors();
        $opening = DB::table('tbl_party')->where('id', $party)->first();
        $this->assertEqualsWithDelta(12.0, (float) $opening->metal_opening_balance, 1e-9);
        $this->assertSame(Metal::GOLD, (int) $opening->metal_opening_metal_type_id);
    }
}

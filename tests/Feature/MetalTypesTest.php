<?php

namespace Tests\Feature;

use App\Filament\Resources\Branches\Pages\EditBranch;
use App\Filament\Resources\Items\Pages\CreateItem;
use App\Filament\Resources\MetalTypes\Pages\CreateMetalType;
use App\Filament\Resources\MetalTypes\Pages\EditMetalType;
use App\Filament\Resources\MetalTypes\Pages\ListMetalTypes;
use App\Filament\Support\BillItemPicker;
use App\Filament\Support\ItemPicker;
use App\Filament\Support\KaratPricing;
use App\Models\MetalType;
use App\Models\User;
use App\Services\MetalRates;
use App\Support\Metal;
use Filament\Facades\Filament;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;
use Livewire\Livewire;
use Tests\Concerns\InsertsLegacyRows;
use Tests\TestCase;

/**
 * Metal types (App\Support\Metal, App\Models\MetalType): the administrator's list in both UIs, the
 * metal every item and branch must have, the item pickers of a branch limited to the metals it
 * trades (and the check on save), and the pricing rule — only a Gold line takes a karat rate; any
 * other metal is pure weight × its own rate, never a gold rate.
 *
 * Runs against the development MySQL database inside a transaction that is always rolled back:
 *
 *   APP_ENV=testing vendor/bin/phpunit --no-configuration tests/Feature/MetalTypesTest.php
 */
class MetalTypesTest extends TestCase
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

        $this->admin = User::where('role', 1)->firstOrFail();
        $this->silver = $this->row('tbl_metal_type', ['name' => 'MT Silver', 'rate' => 3.5]);

        $this->goldBranch = $this->row('tbl_branch', ['name' => 'MT Gold Branch']);
        $this->mixedBranch = $this->row('tbl_branch', ['name' => 'MT Mixed Branch']);
        DB::table('tbl_branch_metal_type')->insert([
            ['branch_id' => $this->goldBranch, 'metal_type_id' => Metal::GOLD],
            ['branch_id' => $this->mixedBranch, 'metal_type_id' => Metal::GOLD],
            ['branch_id' => $this->mixedBranch, 'metal_type_id' => $this->silver],
        ]);

        $line = ['standard_purity' => 0.925, 'actual_purity' => 0.925, 'barcodeable' => 2, 'taxable' => 1];
        $this->item = [
            'gold' => $this->row('tbl_item', ['karat' => '18', 'item_code' => 'MT-GOLD-18', 'description' => 'MT gold', 'metal_type_id' => Metal::GOLD] + $line),
            // the karat a silver ring was given: a gold karat, which must not price it
            'silver' => $this->row('tbl_item', ['karat' => '18', 'item_code' => 'MT-SILVER-RING', 'description' => 'MT silver', 'metal_type_id' => $this->silver] + $line),
        ];

        Metal::flush();
    }

    protected function tearDown(): void
    {
        DB::rollBack();
        Metal::flush();

        parent::tearDown();
    }

    // ------------------------------------------------------------------ the list

    public function test_gold_always_exists_first_and_is_priced_by_the_karat_rates(): void
    {
        $this->assertTrue(DB::table('tbl_metal_type')->where('id', Metal::GOLD)->exists());
        $this->assertSame(Metal::GOLD, array_key_first(Metal::options()));
        $this->assertTrue(Metal::isGold(Metal::GOLD));
        $this->assertFalse(Metal::isGold($this->silver));
        $this->assertSame(3.5, Metal::rate($this->silver));
        $this->assertTrue(MetalType::inUse(Metal::GOLD), 'Gold is never deleted');
    }

    public function test_the_classic_modals_add_edit_and_delete_a_metal_type(): void
    {
        $this->actingAs($this->admin)->post('/modals/modaladdmetaltype', [
            'saveaddmetaltype' => 1, 'nameaddmetaltype' => '  MT Platinum ', 'rateaddmetaltype' => '120.5',
        ])->assertRedirect();
        $platinum = DB::table('tbl_metal_type')->where('name', 'MT Platinum')->first();
        $this->assertNotNull($platinum);
        $this->assertEqualsWithDelta(120.5, (float) $platinum->rate, 1e-9);

        // a duplicate name is refused
        $this->actingAs($this->admin)->post('/modals/modaladdmetaltype', [
            'saveaddmetaltype' => 1, 'nameaddmetaltype' => 'MT Platinum',
        ])->assertSessionHas('swal');
        $this->assertSame(1, DB::table('tbl_metal_type')->where('name', 'MT Platinum')->count());

        $this->actingAs($this->admin)->post('/modals/modaleditmetaltype', [
            'saveeditmetaltype' => 1, 'editmetaltypeid' => $platinum->id, 'nameeditmetaltype' => 'MT Platinum 950', 'rateeditmetaltype' => 125,
        ])->assertRedirect();
        $this->assertSame('MT Platinum 950', DB::table('tbl_metal_type')->where('id', $platinum->id)->value('name'));
        $this->assertEqualsWithDelta(125.0, (float) DB::table('tbl_metal_type')->where('id', $platinum->id)->value('rate'), 1e-9);

        // Gold can be renamed but takes no rate of its own
        $goldName = DB::table('tbl_metal_type')->where('id', Metal::GOLD)->value('name');
        $this->actingAs($this->admin)->post('/modals/modaleditmetaltype', [
            'saveeditmetaltype' => 1, 'editmetaltypeid' => Metal::GOLD, 'nameeditmetaltype' => $goldName, 'rateeditmetaltype' => 99,
        ])->assertRedirect();
        $this->assertEqualsWithDelta(0.0, (float) DB::table('tbl_metal_type')->where('id', Metal::GOLD)->value('rate'), 1e-9);

        // the edit modal reads its row through ajaxedit type 43
        $this->actingAs($this->admin)->get('/ajax/ajaxedit?type=43&id='.$platinum->id)->assertJson(['name' => 'MT Platinum 950']);

        // delete: Gold and a type in use are kept, an unused one goes
        foreach ([Metal::GOLD, $this->silver, $platinum->id] as $id) {
            $this->actingAs($this->admin)->post('/ajax/ajaxdelete', ['id' => $id, 'type' => 43])->assertOk();
        }
        $this->assertTrue(DB::table('tbl_metal_type')->where('id', Metal::GOLD)->exists());
        $this->assertTrue(DB::table('tbl_metal_type')->where('id', $this->silver)->exists());
        $this->assertFalse(DB::table('tbl_metal_type')->where('id', $platinum->id)->exists());
    }

    public function test_the_classic_list_shows_every_type_with_its_use(): void
    {
        $this->actingAs($this->admin)->get('/viewmetaltypes')
            ->assertOk()
            ->assertSee('Metal Types')
            ->assertSee('MT Silver')
            ->assertSee('Karat rates')
            ->assertSee('3.50')
            ->assertSee('btndeleteviewmetaltype', false);
    }

    public function test_the_filament_resource_adds_and_edits_a_metal_type(): void
    {
        Filament::setCurrentPanel(Filament::getPanel('admin'));

        Livewire::actingAs($this->admin)->test(ListMetalTypes::class)->assertOk()->assertSee('MT Silver');

        Livewire::actingAs($this->admin)->test(CreateMetalType::class)
            ->fillForm(['name' => 'MT Palladium', 'rate' => 80])
            ->call('create')
            ->assertHasNoFormErrors();
        $palladium = MetalType::where('name', 'MT Palladium')->firstOrFail();
        $this->assertEqualsWithDelta(80.0, $palladium->rate, 1e-9);
        $this->assertSame($this->admin->userid, (int) $palladium->editor);

        Livewire::actingAs($this->admin)->test(CreateMetalType::class)
            ->fillForm(['name' => 'MT Palladium'])
            ->call('create')
            ->assertHasFormErrors(['name' => 'unique']);

        Livewire::actingAs($this->admin)->test(EditMetalType::class, ['record' => $palladium->id])
            ->fillForm(['rate' => 82])
            ->call('save')
            ->assertHasNoFormErrors();
        $this->assertEqualsWithDelta(82.0, (float) $palladium->fresh()->rate, 1e-9);
        // and the cached list follows
        $this->assertEqualsWithDelta(82.0, Metal::rate($palladium->id), 1e-9);
    }

    // ------------------------------------------------------------------ items and branches

    public function test_an_item_takes_its_metal_type_in_both_uis(): void
    {
        $this->actingAs($this->admin)->post('/modals/modaladditem', [
            'saveadditem' => 1, 'metaltypeadditem' => $this->silver, 'karatadditem' => ' 925 ', 'itemcodeadditem' => 'MT-CLASSIC-925',
            'standard_purityadditem' => 0.925, 'actual_purityadditem' => 0.925, 'descriptionadditem' => 'sterling', 'taxableadditem' => 1, 'barcodeableadditem' => 2,
        ])->assertRedirect();
        $classic = DB::table('tbl_item')->where('item_code', 'MT-CLASSIC-925')->first();
        $this->assertSame($this->silver, (int) $classic->metal_type_id);
        $this->assertSame('925', $classic->karat);

        // no metal type sent: Gold
        $this->actingAs($this->admin)->post('/modals/modaladditem', [
            'saveadditem' => 1, 'karatadditem' => '22', 'itemcodeadditem' => 'MT-CLASSIC-22', 'standard_purityadditem' => 0.916,
            'actual_purityadditem' => 0.916, 'descriptionadditem' => 'gold', 'taxableadditem' => 1, 'barcodeableadditem' => 2,
        ])->assertRedirect();
        $this->assertSame(Metal::GOLD, (int) DB::table('tbl_item')->where('item_code', 'MT-CLASSIC-22')->value('metal_type_id'));

        Filament::setCurrentPanel(Filament::getPanel('admin'));
        Livewire::actingAs($this->admin)->test(CreateItem::class)
            ->fillForm(['metal_type_id' => $this->silver])
            ->fillForm([
                'karat' => '999', 'item_code' => 'MT-FILAMENT-999', 'description' => 'fine silver', 'standard_purity' => 0.999,
                'actual_purity' => 0.999, 'taxable' => 1, 'barcodeable' => 2,
            ])
            ->call('create')
            ->assertHasNoFormErrors();
        $filament = DB::table('tbl_item')->where('item_code', 'MT-FILAMENT-999')->first();
        $this->assertSame($this->silver, (int) $filament->metal_type_id);
        $this->assertSame('999', $filament->karat);

        // a Gold item still has to pick a karat
        Livewire::actingAs($this->admin)->test(CreateItem::class)
            ->fillForm([
                'metal_type_id' => Metal::GOLD, 'item_code' => 'MT-FILAMENT-NOKARAT', 'description' => 'gold', 'standard_purity' => 0.75,
                'actual_purity' => 0.75, 'taxable' => 1, 'barcodeable' => 2,
            ])
            ->call('create')
            ->assertHasFormErrors(['karat' => 'required']);
    }

    public function test_a_silver_karat_never_becomes_a_gold_karat_rate(): void
    {
        $this->row('tbl_item', ['karat' => '925', 'item_code' => 'MT-STERLING', 'description' => 'sterling', 'metal_type_id' => $this->silver,
            'standard_purity' => 0.925, 'actual_purity' => 0.925, 'barcodeable' => 2, 'taxable' => 1]);

        $this->assertNotContains('925', MetalRates::karats());
        $this->assertContains('18', MetalRates::karats());
    }

    public function test_a_branch_takes_one_or_more_metal_types_in_both_uis(): void
    {
        $this->actingAs($this->admin)->post('/modals/modaleditbranch', [
            'saveeditbranch' => 1, 'editbranchid' => $this->goldBranch, 'nameeditbranch' => 'MT Gold Branch',
            'metaltypeseditbranch' => [Metal::GOLD, $this->silver],
        ])->assertRedirect();
        $this->assertSame([Metal::GOLD, $this->silver], Metal::forBranch($this->goldBranch));

        // none is refused and changes nothing
        $this->actingAs($this->admin)->post('/modals/modaleditbranch', [
            'saveeditbranch' => 1, 'editbranchid' => $this->goldBranch, 'nameeditbranch' => 'MT Gold Branch',
        ])->assertSessionHas('swal');
        $this->assertSame([Metal::GOLD, $this->silver], Metal::forBranch($this->goldBranch));

        // the edit modal pre-selects them (ajaxedit type 6)
        $this->actingAs($this->admin)->get('/ajax/ajaxedit?type=6&id='.$this->goldBranch)->assertJson(['metal_types' => [Metal::GOLD, $this->silver]]);

        Filament::setCurrentPanel(Filament::getPanel('admin'));
        Livewire::actingAs($this->admin)->test(EditBranch::class, ['record' => $this->goldBranch])
            ->fillForm(['metalTypes' => [Metal::GOLD]])
            ->call('save')
            ->assertHasNoFormErrors();
        $this->assertSame([Metal::GOLD], Metal::forBranch($this->goldBranch));

        Livewire::actingAs($this->admin)->test(EditBranch::class, ['record' => $this->goldBranch])
            ->fillForm(['metalTypes' => []])
            ->call('save')
            ->assertHasFormErrors(['metalTypes' => 'required']);
    }

    // ------------------------------------------------------------------ pickers and the check on save

    public function test_a_branch_only_offers_the_items_of_its_metals(): void
    {
        // classic: getavailableitems() (invoices) and fetchselectitems() (bills, returns)
        $this->assertStringContainsString('*MT-GOLD-18*', getavailableitems($this->goldBranch));
        $this->assertStringNotContainsString('MT-SILVER-RING', getavailableitems($this->goldBranch));
        $this->assertStringContainsString('MT-SILVER-RING', getavailableitems($this->mixedBranch));
        $this->assertStringNotContainsString('MT-SILVER-RING', fetchselectitems($this->goldBranch));
        $this->assertStringContainsString('MT-SILVER-RING', fetchselectitems($this->mixedBranch));
        // a user who sees every branch: every item
        $this->assertStringContainsString('MT-SILVER-RING', fetchselectitems(0));

        // filament
        $gold = ItemPicker::search('MT-', $this->goldBranch);
        $this->assertArrayHasKey(ItemPicker::encode(ItemPicker::NONBARCODE, $this->item['gold']), $gold);
        $this->assertArrayNotHasKey(ItemPicker::encode(ItemPicker::NONBARCODE, $this->item['silver']), $gold);
        $this->assertArrayHasKey(ItemPicker::encode(ItemPicker::NONBARCODE, $this->item['silver']), ItemPicker::search('MT-', $this->mixedBranch));
        $this->assertArrayNotHasKey($this->item['silver'], BillItemPicker::itemOptions($this->goldBranch));
        // the line's own item stays on the list
        $this->assertArrayHasKey($this->item['silver'], BillItemPicker::itemOptions($this->goldBranch, $this->item['silver']));
    }

    public function test_a_document_refuses_an_item_of_a_metal_the_branch_does_not_trade(): void
    {
        $this->assertSame(['MT-SILVER-RING'], Metal::untradedItems($this->goldBranch, [$this->item['gold'], $this->item['silver']]));
        $this->assertSame([], Metal::untradedItems($this->mixedBranch, [$this->item['gold'], $this->item['silver']]));
        $this->assertSame([], Metal::untradedItems('branch', [$this->item['silver']]));

        try {
            Metal::assertTradedAt($this->goldBranch, [$this->item['silver']]);
            $this->fail('a silver line at a gold-only branch is refused');
        } catch (ValidationException $e) {
            $this->assertStringContainsString('MT-SILVER-RING', $e->errors()['data.branch'][0]);
        }

        // the classic bill stops before writing anything
        $bills = DB::table('tbl_bill')->count();
        $this->actingAs($this->admin)->post('/enterbill?branch='.$this->goldBranch, [
            'saveenterbill' => 1, 'enterbillbranch' => $this->goldBranch, 'item_id' => [$this->item['silver']],
        ])->assertSessionHas('swal');
        $this->assertSame($bills, DB::table('tbl_bill')->count());

        // so does a transfer to a branch that does not trade the metal
        $transfers = DB::table('tbl_transfer_metal')->count();
        $this->actingAs($this->admin)->post('/modals/modaltransfermetal', [
            'savetransfermetal' => 1, 'typetransfermetal' => 2, 'itemidtransfermetal' => $this->item['silver'],
            'frombranchtransfermetal' => $this->mixedBranch, 'tobranchtransfermetal' => $this->goldBranch,
        ])->assertSessionHas('swal');
        $this->assertSame($transfers, DB::table('tbl_transfer_metal')->count());
    }

    // ------------------------------------------------------------------ pricing

    public function test_only_a_gold_line_takes_a_karat_rate(): void
    {
        MetalRates::set('18', 380);

        $gold = ['item_id' => $this->item['gold'], 'karat' => '18', 'gweight' => 10, 'purity' => 0.75, 'pweight' => 7.5];
        $silver = ['item_id' => $this->item['silver'], 'karat' => '18', 'gweight' => 10, 'purity' => 0.925, 'pweight' => 9.25];

        // Gold: gross grams × its karat's rate
        $this->assertEqualsWithDelta(3800.0, KaratPricing::metalValue($gold, 2000), 1e-9);
        // Silver with the same karat: pure grams × the silver rate, divided like the page divides
        $this->assertEqualsWithDelta(9.25 * 3.5, KaratPricing::metalValue($silver, 2000), 1e-9);
        $this->assertEqualsWithDelta(9.25 * 3.5 / 2, KaratPricing::metalValue($silver, 2000, 2), 1e-9);
        // the caller's freshly worked out pure weight wins over the stored one
        $this->assertEqualsWithDelta(9.0 * 3.5, KaratPricing::metalValue($silver, 2000, null, 9), 1e-9);
        // Unfix: no metal is valued, whatever it is
        $this->assertNull(KaratPricing::metalValue($gold, 0));
        $this->assertNull(KaratPricing::metalValue($silver, 0));

        // a metal with no rate is 0 — never the gold formula the caller would fall back to
        DB::table('tbl_metal_type')->where('id', $this->silver)->update(['rate' => 0]);
        Metal::flush();
        $this->assertSame(0.0, KaratPricing::metalValue($silver, 2000));
    }

    public function test_the_classic_pages_carry_each_line_metal_and_the_rates(): void
    {
        // the barcode / item replies the entry pages fill .pmetaltype from
        $this->actingAs($this->admin)->get('/ajax/ajaxedit?type=7&id='.$this->item['silver'])->assertJson(['metal_type_id' => $this->silver]);

        $this->actingAs($this->admin)->get('/createinvoice?branch='.$this->mixedBranch)
            ->assertOk()
            ->assertSee('window.ejMetalTypeRates', false)
            ->assertSee('"'.$this->silver.'":3.5', false)
            ->assertSee('class="pmetaltype"', false)
            ->assertSee('MT-SILVER-RING');

        // the line picker of a gold-only branch (the global modals follow the user's own branch)
        $page = $this->actingAs($this->admin)->get('/createinvoice?branch='.$this->goldBranch)->assertOk()->getContent();
        $this->assertSame(1, preg_match('/name="productdetailsid\[\]".*?<\/select><\/td>/s', $page, $picker));
        $this->assertStringContainsString('MT-GOLD-18', $picker[0]);
        $this->assertStringNotContainsString('MT-SILVER-RING', $picker[0]);
    }
}

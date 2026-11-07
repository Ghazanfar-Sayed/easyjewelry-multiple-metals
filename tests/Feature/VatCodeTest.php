<?php

namespace Tests\Feature;

use App\Filament\Resources\Items\Pages\CreateItem;
use App\Filament\Resources\VatCodes\Pages\CreateVatCode;
use App\Filament\Resources\VatCodes\Pages\ListVatCodes;
use App\Models\Item;
use App\Models\User;
use App\Models\VatCode;
use Filament\Facades\Filament;
use Illuminate\Support\Facades\DB;
use Livewire\Livewire;
use Tests\TestCase;

/**
 * VAT codes (App\Models\VatCode): the list and the add / edit / delete of both UIs, and the VAT Code
 * select of the item forms, which decides the item's taxable flag.
 *
 * Runs against the development MySQL database inside a transaction that is always rolled back:
 *
 *   APP_ENV=testing vendor/bin/phpunit --no-configuration tests/Feature/VatCodeTest.php
 */
class VatCodeTest extends TestCase
{
    protected function setUp(): void
    {
        parent::setUp();

        DB::beginTransaction();

        Filament::setCurrentPanel(Filament::getPanel('admin'));
    }

    protected function tearDown(): void
    {
        DB::rollBack();

        parent::tearDown();
    }

    /** The migration seeded the UAE codes and gave every item the one matching its taxable flag. */
    public function test_the_seeded_codes_match_the_items_taxable_flags(): void
    {
        $codes = DB::table('tbl_vat_code')->pluck('rate', 'code')->map(fn ($rate) => (float) $rate)->all();

        $this->assertSame(['SR', 'ZR', 'EX', 'OS'], array_keys(array_intersect_key($codes, array_flip(['SR', 'ZR', 'EX', 'OS']))));
        $this->assertGreaterThan(0, $codes['SR']);
        $this->assertSame(0.0, $codes['ZR']);

        $mismatched = DB::table('tbl_item as i')
            ->join('tbl_vat_code as v', 'v.id', '=', 'i.vat_code_id')
            ->whereRaw('(case when v.rate > 0 then 1 else 2 end) <> i.taxable')
            ->count();
        $this->assertSame(0, $mismatched);
    }

    public function test_the_classic_modals_add_and_edit_a_code(): void
    {
        $admin = $this->admin();

        $this->actingAs($admin)
            ->post('/modals/modaladdvatcode', ['codeaddvatcode' => ' rr ', 'nameaddvatcode' => 'Reverse Charge', 'rateaddvatcode' => '5', 'saveaddvatcode' => 1])
            ->assertRedirect();
        $code = DB::table('tbl_vat_code')->where('code', 'RR')->first();
        $this->assertNotNull($code);
        $this->assertSame(['Reverse Charge', 5.0], [$code->name, (float) $code->rate]);

        // the code is unique
        $this->actingAs($admin)
            ->post('/modals/modaladdvatcode', ['codeaddvatcode' => 'RR', 'nameaddvatcode' => 'Again', 'rateaddvatcode' => '0', 'saveaddvatcode' => 1]);
        $this->assertSame(1, DB::table('tbl_vat_code')->where('code', 'RR')->count());

        // a rate taken to 0 makes its items non-taxable
        $item = $this->item(['vat_code_id' => $code->id, 'taxable' => 1]);
        $this->actingAs($admin)
            ->post('/modals/modaleditvatcode', ['editvatcodeid' => $code->id, 'codeeditvatcode' => 'RR', 'nameeditvatcode' => 'Reverse Charge', 'rateeditvatcode' => '0', 'saveeditvatcode' => 1])
            ->assertRedirect();
        $this->assertSame(0.0, (float) DB::table('tbl_vat_code')->where('id', $code->id)->value('rate'));
        $this->assertSame(2, (int) DB::table('tbl_item')->where('id', $item)->value('taxable'));
    }

    public function test_a_code_in_use_cannot_be_deleted(): void
    {
        $admin = $this->admin();
        $used = DB::table('tbl_vat_code')->insertGetId(['code' => 'T1', 'name' => 'Used', 'rate' => 5]);
        $unused = DB::table('tbl_vat_code')->insertGetId(['code' => 'T2', 'name' => 'Unused', 'rate' => 0]);
        $this->item(['vat_code_id' => $used]);

        $this->actingAs($admin)->post('/ajax/ajaxdelete', ['id' => $used, 'type' => 43])->assertOk();
        $this->actingAs($admin)->post('/ajax/ajaxdelete', ['id' => $unused, 'type' => 43])->assertOk();

        $this->assertTrue(DB::table('tbl_vat_code')->where('id', $used)->exists());
        $this->assertFalse(DB::table('tbl_vat_code')->where('id', $unused)->exists());
    }

    /** The classic Add Item modal: the code wins over the Taxable select. */
    public function test_the_classic_add_item_modal_saves_the_code_and_its_taxable_flag(): void
    {
        $zr = (int) DB::table('tbl_vat_code')->where('code', 'ZR')->value('id');

        $this->actingAs($this->admin())->post('/modals/modaladditem', [
            'karatadditem' => '22', 'itemcodeadditem' => 'VC-TEST-1', 'standard_purityadditem' => 0.916, 'actual_purityadditem' => 0.916,
            'descriptionadditem' => 'VAT code test', 'taxableadditem' => 1, 'barcodeableadditem' => 2, 'vatcodeadditem' => $zr, 'saveadditem' => 1,
        ])->assertRedirect();

        $item = DB::table('tbl_item')->where('item_code', 'VC-TEST-1')->first();
        $this->assertSame([$zr, 2], [(int) $item->vat_code_id, (int) $item->taxable]);

        // the list and the modal show it
        $this->actingAs($this->admin())->get('/viewitems')->assertOk()
            ->assertSee('name="vatcodeadditem"', false)
            ->assertSee('name="vatcodeedititem"', false)
            ->assertSee('ZR — Zero Rated (0%)');
    }

    public function test_the_filament_item_form_takes_the_taxable_flag_from_the_code(): void
    {
        $sr = (int) DB::table('tbl_vat_code')->where('code', 'SR')->value('id');
        $zr = (int) DB::table('tbl_vat_code')->where('code', 'ZR')->value('id');

        // a karat preset picks the code that goes with its flag, a code sets the flag
        Livewire::actingAs($this->admin())
            ->test(CreateItem::class)
            ->fillForm(['karat' => '24-999'])
            ->assertFormSet(['taxable' => 2, 'vat_code_id' => $zr])
            ->fillForm(['vat_code_id' => $sr])
            ->assertFormSet(['taxable' => 1])
            ->fillForm(['item_code' => 'VC-TEST-2', 'description' => 'VAT code test', 'barcodeable' => 2])
            ->call('create')
            ->assertHasNoFormErrors();

        $item = Item::where('item_code', 'VC-TEST-2')->firstOrFail();
        $this->assertSame([$sr, 1], [(int) $item->vat_code_id, (int) $item->taxable]);

        // the model keeps the flag on the code whatever is written
        $item->update(['taxable' => 2]);
        $this->assertSame(1, (int) $item->fresh()->taxable);
    }

    public function test_the_filament_resource_lists_and_adds_codes(): void
    {
        Livewire::actingAs($this->admin())
            ->test(ListVatCodes::class)
            ->assertOk()
            ->assertSee('Standard Rated')
            ->assertSee('Out of Scope');

        Livewire::actingAs($this->admin())
            ->test(CreateVatCode::class)
            ->fillForm(['code' => 'ex2', 'name' => 'Exempt Two', 'rate' => 0])
            ->call('create')
            ->assertHasNoFormErrors();

        $this->assertSame(0.0, (float) VatCode::where('code', 'EX2')->value('rate'));

        $this->actingAs($this->admin())->get('/viewvatcodes')->assertOk()->assertSee('EX2')->assertSee('Exempt Two');
    }

    private function admin(): User
    {
        return User::where('role', 1)->firstOrFail();
    }

    private function item(array $values): int
    {
        return DB::table('tbl_item')->insertGetId($values + [
            'karat' => '22', 'item_code' => 'VC-'.uniqid(), 'description' => 'VAT code test', 'standard_purity' => 0.916,
            'actual_purity' => 0.916, 'barcodeable' => 2, 'taxable' => 1,
        ]);
    }
}

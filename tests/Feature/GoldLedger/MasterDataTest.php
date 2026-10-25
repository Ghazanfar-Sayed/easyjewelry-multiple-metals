<?php

namespace Tests\Feature\GoldLedger;

use App\Filament\Resources\Items\Pages\CreateItem;
use App\Filament\Resources\Items\Pages\EditItem;
use App\Filament\Resources\Openings\Pages\CreateOpening;
use App\Filament\Resources\Openings\Pages\EditOpening;
use App\Filament\Resources\Parties\Pages\EditParty;
use App\Models\Item;
use App\Models\User;
use App\Support\GoldLedger\ItemMetal;
use App\Support\GoldLedger\Ledger;
use App\Support\GoldLedger\SourceType;
use Filament\Forms\Components\Repeater;
use Illuminate\Support\Facades\DB;
use Livewire\Livewire;

/**
 * The master data the gold ledger reads, entered through both UIs: an item's metal
 * (tbl_item.metal), an opening's cost per pure gram (tbl_opening.cost_per_pure_gram) and a
 * party's metal opening balance — and the posting each save makes through GoldLedger::sync().
 *
 *   APP_ENV=testing vendor/bin/phpunit --no-configuration tests/Feature/GoldLedger/MasterDataTest.php
 */
class MasterDataTest extends GoldLedgerTestCase
{
    // ------------------------------------------------------------------ opening cost per pure gram

    public function test_the_classic_open_metal_page_stores_the_cost_and_posts_an_opening_rate_layer(): void
    {
        $item = $this->item();

        $this->classicOpening($item, '300.50')->assertRedirect('/viewopeningsm');

        $id = $this->openingOf($item);
        $this->assertSame('300.50000000', (string) DB::table('tbl_opening')->where('id', $id)->value('cost_per_pure_gram'));

        $layer = $this->pricedLayer($id);
        $this->assertSame(Ledger::BASIS_OPENING_RATE, (int) $layer->cost_basis);
        $this->assertMoney(300.50, $layer->unit_cost);
        $this->assertMoney(9.16 * 300.50, $layer->cost);
    }

    public function test_the_classic_open_metal_page_left_blank_stores_null_and_posts_a_book_rate_layer(): void
    {
        $item = $this->item();

        $this->classicOpening($item, '')->assertRedirect('/viewopeningsm');

        $id = $this->openingOf($item);
        $this->assertNull(DB::table('tbl_opening')->where('id', $id)->value('cost_per_pure_gram'));
        $this->assertSame(Ledger::BASIS_BOOK_RATE, (int) $this->pricedLayer($id)->cost_basis);
    }

    public function test_the_classic_edit_opening_page_reprices_the_opening(): void
    {
        $item = $this->item();
        $id = $this->opening(date('Y-m-d'), [[$item, 10, 9.16, 0]]);
        $this->sync(SourceType::OPENING, $id);
        $this->assertSame(Ledger::BASIS_BOOK_RATE, (int) $this->pricedLayer($id)->cost_basis);

        $this->actingAs($this->admin())->post('/editopening?id='.$id, $this->openingPost($item, '275') + [
            'saveeditopenning' => '1',
            'editopenningbranch' => $this->branch,
            'productindetailsid' => [(string) DB::table('tbl_opening_details')->where('opening_id', $id)->value('id')],
        ])->assertRedirect('/viewopeningsm');

        $this->assertSame('275.00000000', (string) DB::table('tbl_opening')->where('id', $id)->value('cost_per_pure_gram'));
        $layer = $this->pricedLayer($id);
        $this->assertSame(Ledger::BASIS_OPENING_RATE, (int) $layer->cost_basis);
        $this->assertMoney(275, $layer->unit_cost);
    }

    public function test_the_filament_create_opening_page_stores_the_cost_and_posts_an_opening_rate_layer(): void
    {
        $item = $this->item();
        $undo = Repeater::fake();

        try {
            Livewire::actingAs($this->admin())
                ->test(CreateOpening::class)
                ->fillForm([
                    'branch' => $this->branch,
                    'date' => date('Y-m-d'),
                    'cost_per_pure_gram' => 310,
                    'lines' => [[
                        'item_id' => $item, 'description' => 'Ledger test item', 'purity' => 0.916, 'quantity' => 1,
                        'gweight' => 10, 'pweight' => 9.16, 'unitmaking' => 0, 'totalmaking' => 0, 'barcodeable' => 2, 'pieces' => [],
                    ]],
                ])
                ->call('create')
                ->assertHasNoFormErrors();
        } finally {
            $undo();
        }

        $id = $this->openingOf($item);
        $this->assertSame('310.00000000', (string) DB::table('tbl_opening')->where('id', $id)->value('cost_per_pure_gram'));

        $layer = $this->pricedLayer($id);
        $this->assertSame(Ledger::BASIS_OPENING_RATE, (int) $layer->cost_basis);
        $this->assertMoney(310, $layer->unit_cost);
    }

    public function test_the_filament_edit_opening_page_shows_the_cost_and_clearing_it_goes_back_to_the_book_rate(): void
    {
        $item = $this->item();
        $id = $this->opening(date('Y-m-d'), [[$item, 10, 9.16, 0]], 280);
        DB::table('tbl_opening_details')->where('opening_id', $id)->update(['description' => 'Ledger test item']); // required on the form
        $this->sync(SourceType::OPENING, $id);
        $this->assertSame(Ledger::BASIS_OPENING_RATE, (int) $this->pricedLayer($id)->cost_basis);

        Livewire::actingAs($this->admin())
            ->test(EditOpening::class, ['record' => $id])
            ->assertOk()
            ->assertSchemaStateSet(['cost_per_pure_gram' => 280.0])
            ->fillForm(['cost_per_pure_gram' => null])
            ->call('save')
            ->assertHasNoFormErrors();

        $this->assertNull(DB::table('tbl_opening')->where('id', $id)->value('cost_per_pure_gram'));
        $this->assertSame(Ledger::BASIS_BOOK_RATE, (int) $this->pricedLayer($id)->cost_basis);
    }

    // ------------------------------------------------------------------ item metal

    public function test_the_classic_add_item_modal_saves_the_metal_or_derives_it_when_left_on_auto(): void
    {
        $this->classicAddItem('LTSILVER'.uniqid(), 'Plain ring', (string) ItemMetal::SILVER);
        $this->classicAddItem('LTAUTO'.uniqid(), 'Sterling silver chain', '');
        $this->classicAddItem('LTGOLD'.uniqid(), 'Gold ring', '');

        $this->assertSame(ItemMetal::SILVER, $this->metalOf('LTSILVER'));
        $this->assertSame(ItemMetal::SILVER, $this->metalOf('LTAUTO'), 'Auto should derive silver from the description');
        $this->assertSame(ItemMetal::GOLD, $this->metalOf('LTGOLD'), 'Auto should derive gold from the karat');
    }

    public function test_the_filament_item_form_saves_the_metal_or_derives_it_when_blank(): void
    {
        foreach ([['LTFPLAT', ItemMetal::PLATINUM, ItemMetal::PLATINUM], ['LTFAUTO', null, ItemMetal::GOLD]] as [$prefix, $metal, $expected]) {
            Livewire::actingAs($this->admin())
                ->test(CreateItem::class)
                ->fillForm([
                    'karat' => '22', 'item_code' => $prefix.uniqid(), 'description' => 'Ledger test item',
                    'standard_purity' => 0.916, 'actual_purity' => 0.916, 'taxable' => 1, 'barcodeable' => 2, 'metal' => $metal,
                ])
                ->call('create')
                ->assertHasNoFormErrors();

            $this->assertSame($expected, $this->metalOf($prefix));
        }
    }

    public function test_the_metal_changes_freely_before_go_live_even_with_ledger_rows(): void
    {
        $item = $this->itemWithLedgerRows();

        $this->classicEditItem($item, ItemMetal::SILVER)->assertSessionMissing('swal');
        $this->assertSame(ItemMetal::SILVER, (int) DB::table('tbl_item')->where('id', $item)->value('metal'));
    }

    public function test_once_live_the_classic_edit_item_modal_refuses_a_metal_change_on_an_item_with_ledger_rows(): void
    {
        $item = $this->itemWithLedgerRows();
        $this->goLive();

        $this->classicEditItem($item, ItemMetal::SILVER)
            ->assertSessionHas('swal', fn (array $swal) => $swal['text'] === Item::METAL_LOCKED_MESSAGE);
        $this->assertSame(ItemMetal::GOLD, (int) DB::table('tbl_item')->where('id', $item)->value('metal'));

        // the same metal (any other edit) still saves
        $this->classicEditItem($item, ItemMetal::GOLD, 'Renamed')->assertSessionMissing('swal');
        $this->assertSame('Renamed', DB::table('tbl_item')->where('id', $item)->value('description'));

        // an item without ledger rows may still be reclassified
        $fresh = $this->item();
        $this->classicEditItem($fresh, ItemMetal::SILVER)->assertSessionMissing('swal');
        $this->assertSame(ItemMetal::SILVER, (int) DB::table('tbl_item')->where('id', $fresh)->value('metal'));
    }

    public function test_once_live_the_filament_item_form_refuses_a_metal_change_on_an_item_with_ledger_rows(): void
    {
        $item = $this->itemWithLedgerRows();
        $this->goLive();

        Livewire::actingAs($this->admin())
            ->test(EditItem::class, ['record' => $item])
            ->assertSchemaStateSet(['metal' => ItemMetal::GOLD])
            ->fillForm(['metal' => ItemMetal::SILVER])
            ->call('save')
            ->assertHasFormErrors(['metal']);

        $this->assertSame(ItemMetal::GOLD, (int) DB::table('tbl_item')->where('id', $item)->value('metal'));

        Livewire::actingAs($this->admin())
            ->test(EditItem::class, ['record' => $item])
            ->fillForm(['description' => 'Renamed'])
            ->call('save')
            ->assertHasNoFormErrors();

        $this->assertSame('Renamed', DB::table('tbl_item')->where('id', $item)->value('description'));
    }

    // ------------------------------------------------------------------ party metal opening balance

    public function test_both_party_opening_forms_post_the_metal_opening_balance(): void
    {
        $this->actingAs($this->admin())->post('/modals/modaleditpartyopening', [
            'editpartyopeningid' => $this->party, 'metalopeningbalance' => '12.5', 'metalopeningcreditdebitpartyopening' => '1',
            'currencyopeningbalance' => '0', 'currencypartyopening' => '1', 'currencyopeningcreditdebitpartyopening' => '1',
        ])->assertRedirect();

        $this->assertSame('12.500', $this->obligationBalance($this->party));

        Livewire::actingAs($this->admin())
            ->test(EditParty::class, ['record' => $this->party])
            ->callAction('opening', data: [
                'metal_opening_balance' => 4, 'metal_opening_creditdebit' => 0,
                'currency_opening_balance' => 0, 'currency' => 1, 'currency_opening_creditdebit' => 1,
            ])
            ->assertHasNoFormErrors();

        $this->assertSame('-4.000', $this->obligationBalance($this->party));
    }

    // ------------------------------------------------------------------ helpers

    private function admin(): User
    {
        return User::where('role', 1)->firstOrFail();
    }

    /** One non-barcode line of 10 g at 0.916, as the openmetal.php form posts it. */
    private function openingPost(int $item, string $cost): array
    {
        return [
            'date' => date('d/m/Y'),
            'costperpuregram' => $cost,
            'item_id' => [(string) $item], 'productdesc' => ['Ledger test item'], 'productpurity' => ['0.916'], 'productqty' => ['1'],
            'productgweight' => ['10'], 'productpweight' => ['9.16'], 'productunitmaking' => ['0'], 'producttotalmaking' => ['0'],
            'productbarcodeable' => ['2'],
            'totalquantityshow' => '1', 'totalgweightshow' => '10', 'totalpweightshow' => '9.16',
        ];
    }

    private function classicOpening(int $item, string $cost)
    {
        return $this->actingAs($this->admin())->post('/openmetal?branch='.$this->branch, $this->openingPost($item, $cost) + [
            'saveopenmetal' => '1',
            'openmetalbranch' => $this->branch,
        ]);
    }

    private function openingOf(int $item): int
    {
        $id = (int) DB::table('tbl_opening_details')->where('item_id', $item)->orderByDesc('id')->value('opening_id');
        $this->assertGreaterThan(0, $id, 'the opening should have been saved');

        return $id;
    }

    private function pricedLayer(int $openingId): object
    {
        $layer = DB::table('tbl_ledger_layer')
            ->where('source_type', SourceType::OPENING)->where('source_id', $openingId)
            ->where('pool_kind', Ledger::POOL_PRICED)->where('status', Ledger::ACTIVE)
            ->first();
        $this->assertNotNull($layer, 'the opening should have posted a priced layer');

        return $layer;
    }

    private function classicAddItem(string $code, string $description, string $metal): void
    {
        $this->actingAs($this->admin())->post('/modals/modaladditem', [
            'saveadditem' => '1', 'karatadditem' => '22', 'itemcodeadditem' => $code, 'descriptionadditem' => $description,
            'standard_purityadditem' => '0.916', 'actual_purityadditem' => '0.916', 'taxableadditem' => '1',
            'barcodeableadditem' => '2', 'categoryadditem' => '', 'metaladditem' => $metal,
        ])->assertSessionMissing('swal');
    }

    private function classicEditItem(int $item, int $metal, string $description = 'Ledger test item')
    {
        $row = DB::table('tbl_item')->where('id', $item)->first();

        return $this->actingAs($this->admin())->from('/viewitems')->post('/modals/modaledititem', [
            'saveedititem' => '1', 'edititemid' => (string) $item, 'karatedititem' => $row->karat, 'itemcodeedititem' => $row->item_code,
            'descriptionedititem' => $description, 'standard_purityedititem' => (string) $row->standard_purity,
            'actual_purityedititem' => (string) $row->actual_purity, 'taxableedititem' => (string) $row->taxable,
            'barcodeableedititem' => (string) $row->barcodeable, 'categoryedititem' => '', 'metaledititem' => (string) $metal,
        ]);
    }

    private function metalOf(string $codePrefix): int
    {
        $metal = DB::table('tbl_item')->where('item_code', 'like', $codePrefix.'%')->orderByDesc('id')->value('metal');
        $this->assertNotNull($metal, $codePrefix.' should have been saved');

        return (int) $metal;
    }

    /** A gold item that an opening has posted ledger rows for. */
    private function itemWithLedgerRows(): int
    {
        $item = $this->item();
        $this->sync(SourceType::OPENING, $this->opening(date('Y-m-d'), [[$item, 10, 9.16, 0]], 300));
        $this->assertTrue(DB::table('tbl_ledger_layer')->where('item_id', $item)->exists());

        return $item;
    }
}

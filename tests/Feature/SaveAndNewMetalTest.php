<?php

namespace Tests\Feature;

use App\Filament\Pages\TransferMetal;
use App\Filament\Resources\TransactionMetals\Pages\ListTransactionMetals;
use App\Filament\Resources\TransferMetals\TransferMetalResource;
use App\Http\Controllers\Modals\ModaltransfermetalController;
use App\Models\Role;
use App\Models\User;
use App\Support\FormOnce;
use App\Support\MetalTransactionKind;
use App\Support\SaveAndNew;
use Filament\Facades\Filament;
use Filament\Forms\Components\Repeater;
use Illuminate\Foundation\Http\Middleware\VerifyCsrfToken;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Illuminate\Testing\TestResponse;
use Livewire\Livewire;
use Tests\Concerns\InsertsLegacyRows;
use Tests\TestCase;

/**
 * PORT-ERA ADDITION: "Save & Close" / "Save & New" (App\Support\SaveAndNew) on the metal forms:
 * Enter Metal Transaction (normal and P2P) and Transfer Metal (single and multiple), Classic and Filament.
 *
 * Runs against the development MySQL database inside a transaction that is always rolled back:
 *
 *   APP_ENV=testing vendor/bin/phpunit --no-configuration --bootstrap vendor/autoload.php tests/Feature/SaveAndNewMetalTest.php
 */
class SaveAndNewMetalTest extends TestCase
{
    use InsertsLegacyRows;

    private const BRANCH = 1;

    private int $from = 0;

    private int $to = 0;

    private int $nonBarcodeItem = 0;

    private int $branchA = 0;

    private int $branchB = 0;

    private int $barcodeItem = 0;

    protected function setUp(): void
    {
        parent::setUp();

        DB::beginTransaction();

        Filament::setCurrentPanel(Filament::getPanel('admin'));
        $this->withoutMiddleware(VerifyCsrfToken::class);
        $this->actingAs(User::where('role', Role::ADMIN)->firstOrFail());

        [$this->from, $this->to] = DB::table('tbl_party')->where('branch', self::BRANCH)->orderBy('id')->limit(2)->pluck('id')->map(fn ($id) => (int) $id)->all();

        $this->nonBarcodeItem = $this->row('tbl_item', [
            'karat' => '24', 'item_code' => 'SN'.uniqid(), 'description' => 'Save and new test item',
            'standard_purity' => 0.995, 'actual_purity' => 0.995, 'barcodeable' => 2, 'taxable' => 1,
        ]);
        $this->row('tbl_item_nonbarcode', [
            'item_id' => $this->nonBarcodeItem, 'rem_qty' => 10, 'rem_gweight' => 100, 'rem_pweight' => 99.5, 'unitmaking' => 0, 'branch' => self::BRANCH,
        ]);

        $this->branchA = $this->row('tbl_branch', ['name' => 'SN Branch A']);
        $this->branchB = $this->row('tbl_branch', ['name' => 'SN Branch B']);
        $this->barcodeItem = $this->row('tbl_item', ['karat' => '18', 'item_code' => 'SN-ITEM', 'description' => 'SN item', 'standard_purity' => 0.75, 'actual_purity' => 0.75, 'barcodeable' => 1]);
    }

    protected function tearDown(): void
    {
        DB::rollBack();

        parent::tearDown();
    }

    private function barcode(string $code, int $branch): int
    {
        return $this->row('tbl_item_barcode', [
            'item_id' => $this->barcodeItem, 'barcode' => $code, 'in_type' => 4, 'in_ref_id' => 1, 'gweight' => 2, 'pweight' => 1.5, 'purity' => 0.75,
            'branch' => $branch, 'available' => 0, 'layaway' => 0, 'soldtoshopify' => 0, 'description' => 'SN', 'remarks' => '',
            'location' => 0, 'gweighttag' => 0, 'unitmaking' => 3,
        ]);
    }

    private function lastVoucherId(): int
    {
        return (int) DB::table('tbl_transaction_metal_main')->max('id');
    }

    // ------------------------------------------------------------------ metal transaction, Classic

    private function classicTransaction(array $fields): TestResponse
    {
        return $this->post('/entertransactionm?branch='.self::BRANCH, $fields + [
            'saveentertransaction' => 1,
            'entertransactionmbranch' => self::BRANCH,
            'kind' => MetalTransactionKind::NORMAL,
            'type' => 2,
            'party' => $this->from,
            'transactionrefnumber' => 'SN-REF',
            'metalozrate' => 2000, 'metalgrate' => 236.5, 'metalexchangerate' => 3.6725,
            'date' => date('d/m/Y'),
            'memo' => '',
            'item_id' => ['0'.$this->nonBarcodeItem], 'productpurity' => [0.995], 'productqty' => [1],
            'productgweight' => [10], 'productpweight' => [9.95],
        ]);
    }

    public function test_classic_transaction_form_shows_both_buttons(): void
    {
        $this->get('/entertransactionm?branch='.self::BRANCH)->assertOk()
            ->assertSee('id="saveentertransaction"', false)
            ->assertSee('id="saveentertransaction_new"', false)
            ->assertSee('Save &amp; New', false);
    }

    public function test_classic_transaction_save_and_close_goes_to_the_voucher_as_before(): void
    {
        $response = $this->classicTransaction([SaveAndNew::FIELD => SaveAndNew::CLOSE]);
        $id = $this->lastVoucherId();

        $response->assertRedirect(url('/voucherm?id='.$id))->assertSessionMissing(SaveAndNew::NOTICE);

        // a post from a page opened before the buttons (no after_save) answers the same
        $this->classicTransaction([])->assertRedirect(url('/voucherm?id='.$this->lastVoucherId()));

        // a P2P went to the list
        $this->classicTransaction(['kind' => MetalTransactionKind::P2P, 'toparty' => $this->to, SaveAndNew::FIELD => SaveAndNew::CLOSE])
            ->assertRedirect(url('/viewtransactionsm'));
    }

    public function test_classic_transaction_save_and_new_reopens_the_empty_form_with_a_notice(): void
    {
        $before = $this->lastVoucherId();

        $response = $this->classicTransaction([SaveAndNew::FIELD => SaveAndNew::NEW]);
        $id = $this->lastVoucherId();

        $this->assertGreaterThan($before, $id);
        $response->assertRedirect(url('/entertransactionm?branch='.self::BRANCH.'&kind=normal'))
            ->assertSessionHas(SaveAndNew::NOTICE, ['text' => 'Metal transaction #'.$id.' saved', 'url' => '/voucherm?id='.$id, 'link' => 'View / Print']);

        // the notice is shown on the empty form
        $this->get('/entertransactionm?branch='.self::BRANCH.'&kind=normal')->assertOk()
            ->assertSee('Metal transaction #'.$id.' saved')
            ->assertSee('/voucherm?id='.$id, false);
    }

    public function test_classic_p2p_save_and_new_keeps_the_kind_and_links_to_the_list(): void
    {
        $this->classicTransaction(['kind' => MetalTransactionKind::P2P, 'toparty' => $this->to, SaveAndNew::FIELD => SaveAndNew::NEW])
            ->assertRedirect(url('/entertransactionm?branch='.self::BRANCH.'&kind=p2p'))
            ->assertSessionHas(SaveAndNew::NOTICE, ['text' => 'P2P transaction #'.$this->lastVoucherId().' saved', 'url' => '/viewtransactionsm', 'link' => 'View list']);
    }

    public function test_classic_transaction_refusal_is_unchanged_for_save_and_new(): void
    {
        $before = $this->lastVoucherId();

        $this->classicTransaction(['kind' => MetalTransactionKind::P2P, 'toparty' => $this->from, SaveAndNew::FIELD => SaveAndNew::NEW])
            ->assertRedirect(url('/entertransactionm?branch='.self::BRANCH.'&kind=p2p'))
            ->assertSessionHas('swal')
            ->assertSessionMissing(SaveAndNew::NOTICE);

        $this->assertSame($before, $this->lastVoucherId());
    }

    public function test_classic_transaction_save_and_new_is_saved_once_on_a_double_click(): void
    {
        $token = (string) Str::uuid();
        $before = DB::table('tbl_transaction_metal_main')->count();

        $this->classicTransaction([SaveAndNew::FIELD => SaveAndNew::NEW, FormOnce::FIELD => $token])
            ->assertRedirect(url('/entertransactionm?branch='.self::BRANCH.'&kind=normal'));
        $this->classicTransaction([SaveAndNew::FIELD => SaveAndNew::NEW, FormOnce::FIELD => $token])
            ->assertRedirect(url('/entertransactionm?branch='.self::BRANCH.'&kind=normal'))
            ->assertSessionHas('swal');

        $this->assertSame($before + 1, DB::table('tbl_transaction_metal_main')->count());
    }

    // ------------------------------------------------------------------ metal transaction, Filament

    private function panelData(array $overrides = []): array
    {
        // the branch first: changing it clears the party
        return array_merge([
            'branch' => self::BRANCH,
            'kind' => MetalTransactionKind::NORMAL,
            'type' => 2,
            'party' => $this->from,
            'transactionrefnumber' => 'SN-PANEL',
            'metalozrate' => 2000, 'metalgrate' => 236.5, 'metalexchangerate' => 3.6725,
            'date' => date('Y-m-d'),
            'memo' => '',
            'items' => [['item_id' => $this->nonBarcodeItem, 'purity' => 0.995, 'quantity' => 1, 'gweight' => 10, 'pweight' => 9.95]],
        ], $overrides);
    }

    public function test_panel_transaction_modal_has_save_and_close_and_save_and_new(): void
    {
        $html = Livewire::test(ListTransactionMetals::class)
            ->mountAction('create', ['branch' => self::BRANCH])
            ->getMountedActionModalHtml();

        $this->assertStringContainsString('Save &amp; Close', $html);
        $this->assertStringContainsString('Save &amp; New', $html);
    }

    public function test_panel_transaction_save_and_close_saves_and_closes_as_before(): void
    {
        Repeater::fake();
        $before = $this->lastVoucherId();

        Livewire::test(ListTransactionMetals::class)
            ->callAction('create', $this->panelData(), ['branch' => self::BRANCH])
            ->assertHasNoActionErrors()
            ->assertActionNotMounted('create')
            ->assertNotified('Transaction #'.$this->lastVoucherId().' saved');

        $this->assertGreaterThan($before, $this->lastVoucherId());
    }

    public function test_panel_transaction_save_and_new_saves_and_leaves_a_fresh_form(): void
    {
        Repeater::fake();
        $before = $this->lastVoucherId();

        $test = Livewire::test(ListTransactionMetals::class)
            ->callAction('create', $this->panelData(), ['branch' => self::BRANCH, 'another' => true])
            ->assertHasNoActionErrors();

        $id = $this->lastVoucherId();
        $this->assertGreaterThan($before, $id);

        $test->assertNotified('Transaction #'.$id.' saved')
            ->assertActionMounted('create')
            ->assertActionDataSet(fn (array $data) => $data['kind'] === MetalTransactionKind::NORMAL
                && (int) $data['branch'] === self::BRANCH
                && empty($data['transactionrefnumber'])
                && empty($data['party']));
    }

    public function test_panel_p2p_save_and_new_keeps_the_kind(): void
    {
        Repeater::fake();

        Livewire::test(ListTransactionMetals::class)
            ->callAction('createP2p', $this->panelData(['kind' => MetalTransactionKind::P2P, 'to_party' => $this->to]), ['branch' => self::BRANCH, 'another' => true])
            ->assertHasNoActionErrors()
            ->assertNotified('Transaction #'.$this->lastVoucherId().' saved')
            ->assertActionMounted('createP2p')
            ->assertActionDataSet(fn (array $data) => $data['kind'] === MetalTransactionKind::P2P && empty($data['party']) && empty($data['to_party']));
    }

    // ------------------------------------------------------------------ transfer metal, Classic

    private function classicTransfer(int $barcode, array $fields = []): TestResponse
    {
        return $this->from('/viewtransfersmt')->post('/modals/modaltransfermetal', $fields + [
            'savetransfermetal' => 'savetransfermetal',
            'transfermetaldate' => date('d/m/Y'),
            'typetransfermetal' => 1,
            'itemidtransfermetal' => $this->barcodeItem,
            'itemdetailsidtransfermetal' => $barcode,
            'frombranchtransfermetal' => $this->branchA,
            'tobranchtransfermetal' => $this->branchB,
            'quantitytransfermetal' => 1, 'gweighttransfermetal' => 2, 'puritytransfermetal' => 0.75, 'pweighttransfermetal' => 1.5,
        ]);
    }

    private function classicMultiple(array $ids, int $to, array $fields = []): TestResponse
    {
        return $this->from('/viewtransfersmt')->post('/modals/modaltransfermetalmultiple', $fields + [
            'savetransfermetalmultiple' => 'savetransfermetalmultiple',
            'transfermetalmultipledate' => date('d/m/Y'),
            'tobranchtransfermetalmultiple' => $to,
            'itemdetailsidtransfermetalmultiple' => array_map('strval', $ids),
        ]);
    }

    public function test_classic_transfer_modals_show_both_buttons_and_follow_the_branch_check_together(): void
    {
        $this->get('/viewtransfersmt')->assertOk()
            ->assertSee('id="savetransfermetal_new"', false)
            ->assertSee('id="savetransfermetalmultiple_new"', false)
            ->assertSee("$('.save-buttons-savetransfermetal').attr(\"disabled\"", false)
            // no reopen without a Save & New
            ->assertDontSee("$('#transfermetlamodal').modal({backdrop", false);
    }

    public function test_classic_transfer_save_and_close_goes_back_as_before(): void
    {
        $code = $this->barcode('SN-ONE', $this->branchA);

        $this->classicTransfer($code, [SaveAndNew::FIELD => SaveAndNew::CLOSE])
            ->assertRedirect(url('/viewtransfersmt'))
            ->assertSessionMissing(SaveAndNew::NOTICE)
            ->assertSessionMissing(ModaltransfermetalController::REOPEN);

        $this->assertSame(1, DB::table('tbl_transfer_metal')->where('item_details_id', $code)->count());
    }

    public function test_classic_transfer_save_and_new_goes_back_and_reopens_the_modal(): void
    {
        $code = $this->barcode('SN-TWO', $this->branchA);

        $response = $this->classicTransfer($code, [SaveAndNew::FIELD => SaveAndNew::NEW]);
        $id = (int) DB::table('tbl_transfer_metal')->where('item_details_id', $code)->value('id');

        $this->assertGreaterThan(0, $id);
        $response->assertRedirect(url('/viewtransfersmt'))
            ->assertSessionHas(SaveAndNew::NOTICE, ['text' => 'Metal transfer #'.$id.' saved', 'url' => '/viewtransfersmt', 'link' => 'View list'])
            ->assertSessionHas(ModaltransfermetalController::REOPEN, 'transfermetlamodal');

        // the page it went back to opens the single transfer pop-up again (and not the multiple one)
        $this->get('/viewtransfersmt')->assertOk()
            ->assertSee('Metal transfer #'.$id.' saved')
            ->assertSee("$('#transfermetlamodal').modal({backdrop: 'static', keyboard: false});", false)
            ->assertDontSee("$('#transfermetalmultiplemodal').modal({backdrop: 'static', keyboard: false});", false);
    }

    public function test_classic_multiple_save_and_close_is_unchanged(): void
    {
        $code = $this->barcode('SN-M1', $this->branchA);

        $this->classicMultiple([$code], $this->branchB, [SaveAndNew::FIELD => SaveAndNew::CLOSE])
            ->assertRedirect(url('/viewtransfersmt'))
            ->assertSessionHas('swal', fn ($swal) => $swal['title'] === '1 barcode(s) transferred' && $swal['icon'] === 'success')
            ->assertSessionMissing(SaveAndNew::NOTICE)
            ->assertSessionMissing(ModaltransfermetalController::REOPEN);
    }

    public function test_classic_multiple_save_and_new_reopens_the_modal_with_a_notice(): void
    {
        $code = $this->barcode('SN-M2', $this->branchA);

        $this->classicMultiple([$code], $this->branchB, [SaveAndNew::FIELD => SaveAndNew::NEW])
            ->assertRedirect(url('/viewtransfersmt'))
            ->assertSessionHas(SaveAndNew::NOTICE, fn ($notice) => str_starts_with($notice['text'], '1 barcode(s) transferred') && $notice['url'] === '/viewtransfersmt')
            ->assertSessionHas(ModaltransfermetalController::REOPEN, 'transfermetalmultiplemodal')
            ->assertSessionMissing('swal');

        $this->assertSame(1, DB::table('tbl_transfer_metal')->where('item_details_id', $code)->count());

        $this->get('/viewtransfersmt')->assertOk()
            ->assertSee("$('#transfermetalmultiplemodal').modal({backdrop: 'static', keyboard: false});", false);
    }

    public function test_classic_multiple_save_and_new_still_reports_barcodes_left_out(): void
    {
        $moves = $this->barcode('SN-M3', $this->branchA);
        $here = $this->barcode('SN-M4', $this->branchB);

        $this->classicMultiple([$moves, $here], $this->branchB, [SaveAndNew::FIELD => SaveAndNew::NEW])
            ->assertSessionHas(SaveAndNew::NOTICE)
            ->assertSessionHas(ModaltransfermetalController::REOPEN, 'transfermetalmultiplemodal')
            ->assertSessionHas('swal', fn ($swal) => $swal['icon'] === 'warning' && str_contains($swal['text'], 'SN-M4'));
    }

    public function test_classic_multiple_refusal_is_unchanged_for_save_and_new(): void
    {
        $here = $this->barcode('SN-M5', $this->branchB);

        $this->classicMultiple([$here], $this->branchB, [SaveAndNew::FIELD => SaveAndNew::NEW])
            ->assertRedirect(url('/viewtransfersmt'))
            ->assertSessionHas('swal', fn ($swal) => $swal['title'] === 'Nothing was transferred' && $swal['icon'] === 'error')
            ->assertSessionMissing(SaveAndNew::NOTICE)
            ->assertSessionMissing(ModaltransfermetalController::REOPEN);
    }

    // ------------------------------------------------------------------ transfer metal, Filament

    private function fillSingle($test, int $code)
    {
        return $test->set('single.itemdetailsidtransfermetal', (string) $code)
            ->set('single.tobranchtransfermetal', $this->branchB);
    }

    public function test_panel_transfer_page_has_both_buttons_on_both_forms(): void
    {
        Livewire::test(TransferMetal::class)
            ->assertSeeHtml('data-save-and="close"')
            ->assertSeeHtml('data-save-and="new"')
            ->assertSee('Save & Close')
            ->assertSee('Save & New');
    }

    public function test_panel_single_save_and_close_saves_and_goes_to_the_list(): void
    {
        $code = $this->barcode('SN-P1', $this->branchA);

        $this->fillSingle(Livewire::test(TransferMetal::class), $code)
            ->call('saveTransfer')
            ->assertHasNoErrors()
            ->assertNotified('Metal transferred')
            ->assertRedirect(TransferMetalResource::getUrl('index'));

        $this->assertSame(1, DB::table('tbl_transfer_metal')->where('item_details_id', $code)->count());
    }

    public function test_panel_single_save_and_new_saves_and_leaves_a_fresh_form(): void
    {
        $code = $this->barcode('SN-P2', $this->branchA);

        $test = $this->fillSingle(Livewire::test(TransferMetal::class), $code)
            ->call('saveTransfer', true)
            ->assertHasNoErrors();

        $id = (int) DB::table('tbl_transfer_metal')->where('item_details_id', $code)->value('id');
        $this->assertGreaterThan(0, $id);

        $test->assertNotified('Metal transfer #'.$id.' saved')
            ->assertNoRedirect()
            ->assertSet('single.itemdetailsidtransfermetal', null)
            ->assertSet('single.tobranchtransfermetal', null);
        $this->assertSame(date('Y-m-d'), substr((string) $test->get('single.transfermetaldate'), 0, 10));
    }

    public function test_panel_single_save_and_new_button_runs_the_same_save(): void
    {
        $code = $this->barcode('SN-P3', $this->branchA);

        $this->fillSingle(Livewire::test(TransferMetal::class), $code)
            ->call('mountAction', 'saveTransferNew', [], ['schemaComponent' => 'transferForm.transfer-actions'])
            ->assertNoRedirect();

        $this->assertSame(1, DB::table('tbl_transfer_metal')->where('item_details_id', $code)->count());
    }

    public function test_panel_single_refusal_is_unchanged(): void
    {
        $code = $this->barcode('SN-P4', $this->branchA);

        Livewire::test(TransferMetal::class)
            ->set('single.itemdetailsidtransfermetal', (string) $code)
            ->set('single.tobranchtransfermetal', $this->branchA) // same as From
            ->call('saveTransfer', true)
            ->assertHasErrors(['single.tobranchtransfermetal'])
            ->assertSet('single.itemdetailsidtransfermetal', (string) $code);

        $this->assertSame(0, DB::table('tbl_transfer_metal')->where('item_details_id', $code)->count());
    }

    public function test_panel_multiple_save_and_close_and_save_and_new(): void
    {
        $one = $this->barcode('SN-PM1', $this->branchA);
        $two = $this->barcode('SN-PM2', $this->branchA);

        Livewire::test(TransferMetal::class)
            ->set('multiple.tobranchtransfermetalmultiple', $this->branchB)
            ->set('multiple.itemdetailsidtransfermetalmultiple', [(string) $one])
            ->call('saveMultiple', true)
            ->assertHasNoErrors()
            ->assertNotified('1 barcode(s) transferred')
            ->assertNoRedirect()
            ->assertSet('multiple.itemdetailsidtransfermetalmultiple', [])
            ->assertSet('multiple.tobranchtransfermetalmultiple', null);

        Livewire::test(TransferMetal::class)
            ->set('multiple.tobranchtransfermetalmultiple', $this->branchB)
            ->set('multiple.itemdetailsidtransfermetalmultiple', [(string) $two])
            ->call('saveMultiple')
            ->assertNotified('1 barcode(s) transferred')
            ->assertRedirect(TransferMetalResource::getUrl('index'));

        $this->assertSame(2, DB::table('tbl_transfer_metal')->whereIn('item_details_id', [$one, $two])->count());
    }

    public function test_panel_multiple_nothing_transferred_keeps_the_form_for_both_buttons(): void
    {
        $here = $this->barcode('SN-PM3', $this->branchB);

        foreach ([true, false] as $andNew) {
            Livewire::test(TransferMetal::class)
                ->set('multiple.tobranchtransfermetalmultiple', $this->branchB)
                ->set('multiple.itemdetailsidtransfermetalmultiple', [(string) $here])
                ->call('saveMultiple', $andNew)
                ->assertNotified('Nothing was transferred')
                ->assertNoRedirect()
                ->assertSet('multiple.itemdetailsidtransfermetalmultiple', [(string) $here]);
        }
    }
}

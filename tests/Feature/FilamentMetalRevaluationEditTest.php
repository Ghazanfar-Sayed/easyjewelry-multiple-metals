<?php

namespace Tests\Feature;

use App\Filament\Pages\DailyReport\Revaluations;
use App\Filament\Resources\MetalRevaluations\MetalRevaluationResource;
use App\Filament\Resources\MetalRevaluations\Pages\EditMetalRevaluation;
use App\Filament\Resources\MetalRevaluations\Pages\EditNonBarcodeRevaluation;
use App\Filament\Resources\MetalRevaluations\Pages\ViewMetalRevaluation;
use App\Models\Role;
use App\Models\User;
use App\Services\MetalRevaluationWriter as W;
use App\Support\EditGuard;
use App\Support\LegacyAccess;
use Filament\Facades\Filament;
use Illuminate\Foundation\Http\Middleware\VerifyCsrfToken;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Hash;
use Livewire\Livewire;
use Tests\Concerns\InsertsLegacyRows;
use Tests\TestCase;

/**
 * Editing a DRAFT metal revaluation in the Filament panel (/admin/metal-revaluations/{id}/edit and
 * /edit-non-barcode) — the twin of the classic /metalrevaluation?id= and
 * /metalrevaluationnonbarcode?id= — plus the Daily Report Edit link and the panel print sheet
 * /admin/print/metal-revaluation/{id}.
 *
 * The parity tests keep two identical drafts, edit one through the classic POST handler (with the
 * values the classic grid fills its inputs with) and the other through the panel page, and compare
 * every stored column.
 *
 *   APP_ENV=testing vendor/bin/phpunit --no-configuration --bootstrap vendor/autoload.php tests/Feature/FilamentMetalRevaluationEditTest.php
 */
class FilamentMetalRevaluationEditTest extends TestCase
{
    use InsertsLegacyRows;

    private User $admin;

    private int $branch = 1;

    private int $itemId = 0;

    protected function setUp(): void
    {
        parent::setUp();

        DB::beginTransaction();
        LegacyAccess::flush();
        $this->withoutMiddleware(VerifyCsrfToken::class);

        $this->admin = User::where('role', 1)->firstOrFail();
        $this->actingAs($this->admin);
        Filament::setCurrentPanel(Filament::getPanel('admin'));

        $this->itemId = $this->item(1);
    }

    protected function tearDown(): void
    {
        DB::rollBack();
        LegacyAccess::flush();

        parent::tearDown();
    }

    private function item(int $barcodeable): int
    {
        return $this->row('tbl_item', [
            'karat' => '22',
            'item_code' => 'RVEDIT'.uniqid(),
            'description' => 'Revaluation edit test item',
            'standard_purity' => 0.916,
            'actual_purity' => 0.92,
            'barcodeable' => $barcodeable,
            'taxable' => 1,
        ]);
    }

    private function piece(float $gweight, float $rate): int
    {
        return $this->row('tbl_item_barcode', [
            'in_type' => 4, 'in_ref_id' => 0, 'in_ref_details_id' => 0,
            'out_type' => 0, 'out_ref_id' => 0, 'out_ref_details_id' => 0,
            'item_id' => $this->itemId,
            'barcode' => '8'.random_int(100000, 999999),
            'description' => 'Revaluation edit test piece',
            'purity' => 0.92,
            'gweight' => $gweight,
            'gweighttag' => $gweight,
            'remarks' => '',
            'pweight' => round($gweight * 0.92, 3),
            'unitmaking' => $rate,
            'branch' => $this->branch,
            'layaway' => 0, 'available' => 0, 'shopifyid' => 0, 'soldtoshopify' => 0, 'location' => 0,
        ]);
    }

    /** The grid is loaded with the test item only, so the dev database's other stock stays out. */
    private function header(int $itemId, string $reference = 'RV-EDIT'): array
    {
        return [
            'reference' => $reference, 'date' => date('Y-m-d'), 'branch' => $this->branch, 'description' => 'before',
            'filter_karat' => '', 'filter_item_id' => $itemId, 'filter_location' => 0,
        ];
    }

    /** What the classic grid puts in a row's New inputs for a draft line (metalrevaluation.blade.php). */
    private function classicInputs(int $revaluationId, string $key, int $id): array
    {
        $line = DB::table('tbl_metal_revaluation_details')->where('revaluation_id', $revaluationId)->where($key, $id)->first();
        $making = $line !== null && (int) $line->making_overridden === 1;

        return [
            'new_gweight' => (string) ($line->new_gweight ?? ''),
            'new_gweighttag' => (string) ($line->new_gweighttag ?? ''),
            'new_unitmaking' => $making ? (string) $line->new_unitmaking : '',
            'new_amount' => $making ? (string) $line->new_making : '',
        ];
    }

    /** Every stored column of a revaluation except its own identity and edit time. */
    private function stored(int $id): array
    {
        $header = (array) DB::table('tbl_metal_revaluation')->where('id', $id)->first();
        unset($header['id'], $header['created_at'], $header['edited_at']);

        $lines = DB::table('tbl_metal_revaluation_details')->where('revaluation_id', $id)
            ->orderBy('item_details_id')->orderBy('item_id')->get()
            ->map(function ($line) {
                $line = (array) $line;
                unset($line['id'], $line['revaluation_id']);

                return $line;
            })->all();

        return ['header' => $header, 'lines' => $lines];
    }

    private function editedAudits(int $id): int
    {
        return DB::table('tbl_metal_revaluation_audit')->where('revaluation_id', $id)->where('action', 'Edited')->count();
    }

    public function test_editing_a_barcode_draft_in_the_panel_gives_the_same_rows_as_the_classic_edit(): void
    {
        $a = $this->piece(43.580, 8.50);
        $b = $this->piece(10.000, 5.00);
        $c = $this->piece(12.000, 4.00);

        $draft = [$a => ['new_gweight' => '43.100'], $b => ['new_unitmaking' => '6.00']];
        $classicId = W::saveDraft($this->header($this->itemId), $draft, [], 1)['id'];
        $panelId = W::saveDraft($this->header($this->itemId), $draft, [], 1)['id'];
        $this->assertGreaterThan(0, $classicId);

        // what the user types on top of the filled grid, in both UIs
        $changes = [
            $a => ['new_gweight' => '43.000', 'new_gweighttag' => '43.000'],
            $c => ['new_unitmaking' => '9.00'],
        ];

        // classic: the grid's inputs (filled from the draft) + the changes, posted as parallel arrays
        $post = [
            'savemetalrevaluation' => '1', 'metalrevaluationbranch' => $this->branch,
            'revaluationid' => $classicId, EditGuard::FIELD => EditGuard::token('metal_revaluation', $classicId),
            'reference' => 'RV-EDITED', 'date' => date('d/m/Y'), 'description' => 'after',
            'filter_karat' => '', 'filter_item_id' => $this->itemId, 'filter_location' => 0,
        ];
        $expected = [];
        foreach ([$a, $b, $c] as $id) {
            $expected[$id] = array_merge($this->classicInputs($classicId, 'item_details_id', $id), $changes[$id] ?? []);
            $post['revalbarcodeid'][] = $id;
            $post['revalnewgweight'][] = $expected[$id]['new_gweight'];
            $post['revalnewgweighttag'][] = $expected[$id]['new_gweighttag'];
            $post['revalnewunitmaking'][] = $expected[$id]['new_unitmaking'];
            $post['revalnewamount'][] = $expected[$id]['new_amount'];
            $post['revalreason'][] = '';
        }
        $this->post('/metalrevaluation?branch='.$this->branch, $post)->assertRedirect();

        // panel: the page opens on the draft with the same inputs filled, the filter locked
        $page = Livewire::test(EditMetalRevaluation::class, ['record' => $panelId])
            ->assertOk()
            ->assertSet('loaded', true)
            ->assertSet('branch', $this->branch)
            ->assertSet('itemId', $this->itemId)
            ->assertFormFieldDisabled('itemId')
            ->assertActionDoesNotExist('load');

        foreach ([$a, $b, $c] as $id) {
            $page->assertSet('rows.'.$id, $this->classicInputs($panelId, 'item_details_id', $id));
        }

        foreach ($changes as $id => $values) {
            foreach ($values as $field => $value) {
                $page->set('rows.'.$id.'.'.$field, $value);
            }
        }

        $page->set('data.reference', 'RV-EDITED')
            ->set('data.description', 'after')
            ->call('save')
            ->assertRedirect(ViewMetalRevaluation::getUrl(['record' => $panelId]));

        $this->assertSame($this->stored($classicId), $this->stored($panelId));
        $this->assertSame(3, (int) DB::table('tbl_metal_revaluation')->where('id', $panelId)->value('line_count'));
        $this->assertSame(W::STATUS_DRAFT, (int) DB::table('tbl_metal_revaluation')->where('id', $panelId)->value('status'));
        $this->assertSame(1, $this->editedAudits($classicId));
        $this->assertSame(1, $this->editedAudits($panelId));
        $this->assertSame(43.580, (float) DB::table('tbl_item_barcode')->where('id', $a)->value('gweight'), 'a draft moves no stock');
    }

    public function test_editing_a_non_barcode_draft_in_the_panel_gives_the_same_rows_as_the_classic_edit(): void
    {
        $item = $this->item(2);
        $this->row('tbl_item_nonbarcode', ['item_id' => $item, 'rem_qty' => 3, 'rem_gweight' => 25, 'rem_pweight' => 23, 'unitmaking' => 4, 'branch' => $this->branch]);
        $this->row('tbl_item_nonbarcode', ['item_id' => $item, 'rem_qty' => 1, 'rem_gweight' => 5, 'rem_pweight' => 4.6, 'unitmaking' => 6, 'branch' => $this->branch]);

        $draft = [$item => ['new_unitmaking' => '7.00']];
        $classicId = W::saveDraft($this->header($item), [], $draft, 1)['id'];
        $panelId = W::saveDraft($this->header($item), [], $draft, 1)['id'];
        $this->assertGreaterThan(0, $classicId);

        $expected = array_merge($this->classicInputs($classicId, 'item_id', $item), ['new_gweight' => '29.500']);

        $this->post('/metalrevaluationnonbarcode?branch='.$this->branch, [
            'savemetalrevaluation' => '1', 'metalrevaluationbranch' => $this->branch,
            'revaluationid' => $classicId, EditGuard::FIELD => EditGuard::token('metal_revaluation', $classicId),
            'reference' => 'RV-NB-EDITED', 'date' => date('d/m/Y'), 'description' => 'before',
            'filter_karat' => '', 'filter_item_id' => $item,
            'revalitemid' => [$item],
            'revalnbnewgweight' => [$expected['new_gweight']],
            'revalnbnewunitmaking' => [$expected['new_unitmaking']],
            'revalnbnewamount' => [$expected['new_amount']],
            'revalnbreason' => [''],
        ])->assertRedirect();

        $inputs = $this->classicInputs($panelId, 'item_id', $item);
        unset($inputs['new_gweighttag']);

        Livewire::test(EditNonBarcodeRevaluation::class, ['record' => $panelId])
            ->assertOk()
            ->assertSet('loaded', true)
            ->assertSet('rows.'.$item, $inputs)
            ->set('rows.'.$item.'.new_gweight', '29.500')
            ->set('data.reference', 'RV-NB-EDITED')
            ->call('save')
            ->assertRedirect(ViewMetalRevaluation::getUrl(['record' => $panelId]));

        $this->assertSame($this->stored($classicId), $this->stored($panelId));
        $this->assertSame(29.5, (float) DB::table('tbl_metal_revaluation_details')->where('revaluation_id', $panelId)->value('new_gweight'));
        $this->assertSame(1, $this->editedAudits($panelId));
    }

    public function test_each_kind_of_draft_opens_in_its_own_grid(): void
    {
        $barcodeId = W::saveDraft($this->header($this->itemId), [$this->piece(10, 5) => ['new_gweight' => '9.500']], [], 1)['id'];

        $item = $this->item(2);
        $this->row('tbl_item_nonbarcode', ['item_id' => $item, 'rem_qty' => 1, 'rem_gweight' => 5, 'rem_pweight' => 4.6, 'unitmaking' => 6, 'branch' => $this->branch]);
        $nonBarcodeId = W::saveDraft($this->header($item), [], [$item => ['new_gweight' => '4.500']], 1)['id'];

        $this->assertSame(MetalRevaluationResource::getUrl('edit', ['record' => $barcodeId]), MetalRevaluationResource::editUrl($barcodeId));
        $this->assertSame(MetalRevaluationResource::getUrl('edit-non-barcode', ['record' => $nonBarcodeId]), MetalRevaluationResource::editUrl($nonBarcodeId));

        Livewire::test(EditMetalRevaluation::class, ['record' => $nonBarcodeId])
            ->assertRedirect(MetalRevaluationResource::editUrl($nonBarcodeId));
        Livewire::test(EditNonBarcodeRevaluation::class, ['record' => $barcodeId])
            ->assertRedirect(MetalRevaluationResource::editUrl($barcodeId));

        $this->get(MetalRevaluationResource::getUrl('edit', ['record' => $barcodeId]))->assertOk()->assertSee('Draft #'.$barcodeId);
        $this->get(MetalRevaluationResource::getUrl('edit-non-barcode', ['record' => $nonBarcodeId]))->assertOk()->assertSee('Draft #'.$nonBarcodeId);
    }

    public function test_a_posted_revaluation_is_refused(): void
    {
        $piece = $this->piece(10, 5);
        $id = W::saveDraft($this->header($this->itemId), [$piece => ['new_gweight' => '9.500']], [], 1)['id'];
        W::post($id, 1);
        $before = $this->stored($id);

        Livewire::test(EditMetalRevaluation::class, ['record' => $id])
            ->assertRedirect(ViewMetalRevaluation::getUrl(['record' => $id]));

        $this->get(MetalRevaluationResource::getUrl('edit', ['record' => $id]))
            ->assertRedirect(ViewMetalRevaluation::getUrl(['record' => $id]));

        Livewire::test(ViewMetalRevaluation::class, ['record' => $id])->assertActionHidden('edit');

        $this->assertSame($before, $this->stored($id));
        $this->assertSame(0, $this->editedAudits($id));
    }

    public function test_a_draft_posted_while_its_edit_page_is_open_is_not_saved(): void
    {
        $piece = $this->piece(10, 5);
        $id = W::saveDraft($this->header($this->itemId), [$piece => ['new_gweight' => '9.500']], [], 1)['id'];

        $page = Livewire::test(EditMetalRevaluation::class, ['record' => $id])->assertOk();

        W::post($id, 1);
        $before = $this->stored($id);

        $page->set('rows.'.$piece.'.new_gweight', '9.000')
            ->call('save')
            ->assertNoRedirect()
            ->assertNotified('Already posted');

        $this->assertSame($before, $this->stored($id));
        $this->assertSame(0, $this->editedAudits($id));
    }

    public function test_the_view_page_offers_edit_for_a_draft_and_prints_through_the_panel(): void
    {
        $id = W::saveDraft($this->header($this->itemId), [$this->piece(10, 5) => ['new_gweight' => '9.500']], [], 1)['id'];

        Livewire::test(ViewMetalRevaluation::class, ['record' => $id])
            ->assertActionVisible('edit')
            ->assertActionHasUrl('edit', MetalRevaluationResource::getUrl('edit', ['record' => $id]))
            ->assertActionHasUrl('print', route('admin.print.metal-revaluation', ['id' => $id]));
    }

    public function test_the_daily_report_edit_link_opens_the_panel_edit_page(): void
    {
        $draftId = W::saveDraft($this->header($this->itemId, 'RV-DR-EDIT'), [$this->piece(10, 5) => ['new_gweight' => '9.500']], [], 1)['id'];
        $postedId = W::saveDraft($this->header($this->itemId, 'RV-DR-POSTED'), [$this->piece(11, 5) => ['new_gweight' => '10.500']], [], 1)['id'];
        DB::table('tbl_metal_revaluation')->whereIn('id', [$draftId, $postedId])->update(['date' => '2001-02-03']);
        W::post($postedId, 1);

        Livewire::test(Revaluations::class, ['pageFilters' => ['fromdate' => '2001-02-03', 'branch' => 0]])
            ->assertSee('RV-DR-EDIT')
            ->assertSee(MetalRevaluationResource::getUrl('edit', ['record' => $draftId]), false)
            ->assertDontSee(MetalRevaluationResource::getUrl('edit', ['record' => $postedId]), false)
            ->assertDontSee(url('/metalrevaluation?id='.$draftId), false);
    }

    public function test_the_panel_print_sheet_renders_and_needs_the_print_permission(): void
    {
        $id = W::saveDraft($this->header($this->itemId, 'RV-PRINT'), [$this->piece(10, 5) => ['new_gweight' => '9.500']], [], 1)['id'];
        $url = route('admin.print.metal-revaluation', ['id' => $id]);

        $this->assertStringEndsWith('/admin/print/metal-revaluation/'.$id, $url);

        $this->get($url)->assertOk()->assertSee('Metal Revaluation Report')->assertSee('RV-PRINT');
        $this->get(route('admin.print.metal-revaluation', ['id' => 999999999]))->assertNotFound();

        // a role that may view revaluations but not print them
        $role = Role::create(['name' => 'RV print test role', 'allowedurls' => 'viewmetalrevaluations,viewmetalrevaluation']);
        DB::table('tbl_role_permission')->insert(['role_id' => $role->id, 'permission' => 'metal_revaluation.view']);
        $viewer = User::create([
            'username' => 'rv.print.test', 'useremail' => 'rv.print.test@example.com', 'password' => Hash::make('secret'),
            'role' => $role->id, 'branch' => 0, 'deleted' => 0, 'last_activity' => now(),
            'ipv4' => '', 'info' => '', 'notes' => '', 'color' => '', 'dppicid' => 0,
        ]);

        LegacyAccess::flush();
        $this->actingAs($viewer)->get($url)->assertForbidden();

        DB::table('tbl_role_permission')->insert(['role_id' => $role->id, 'permission' => 'metal_revaluation.print']);
        LegacyAccess::flush();
        $this->actingAs($viewer)->get($url)->assertOk()->assertSee('RV-PRINT');
    }
}

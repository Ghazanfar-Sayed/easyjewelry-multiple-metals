<?php

namespace Tests\Feature;

use App\Models\User;
use App\Filament\Resources\MetalRevaluations\Pages\CreateMetalRevaluation;
use App\Filament\Resources\MetalRevaluations\Pages\ViewMetalRevaluation;
use App\Models\MetalRevaluation;
use Livewire\Livewire;
use App\Services\MetalRevaluationWriter as W;
use App\Support\ClosingDate;
use Illuminate\Support\Facades\DB;
use Tests\TestCase;

/**
 * App\Services\MetalRevaluationWriter — the draft / post split that re-values stock.
 *
 * Runs against the development MySQL database inside a transaction that is always rolled back
 * (phpunit.xml pins sqlite :memory:, so it must be bypassed):
 *
 *   APP_ENV=testing vendor/bin/phpunit --no-configuration tests/Feature/MetalRevaluationTest.php
 */
class MetalRevaluationTest extends TestCase
{
    protected int $itemId = 0;

    protected int $branch = 1;

    /** Rows already in the shared dev database: never assert a global count against 0. */
    protected int $baseline = 0;

    protected function setUp(): void
    {
        parent::setUp();

        DB::beginTransaction();

        $this->baseline = DB::table('tbl_metal_revaluation')->count();

        $this->itemId = (int) DB::table('tbl_item')->insertGetId([
            'karat' => '22',
            'item_code' => 'REVALTEST'.uniqid(),
            'description' => 'Revaluation test item',
            'standard_purity' => 0.916,
            'actual_purity' => 0.92,
            'barcodeable' => 1,
            'taxable' => 1,
        ]);
    }

    protected function tearDown(): void
    {
        DB::rollBack();

        parent::tearDown();
    }

    /** One piece in stock, with the spreadsheet's own sample figures. */
    protected function barcode(array $overrides = []): int
    {
        return (int) DB::table('tbl_item_barcode')->insertGetId(array_merge([
            'in_type' => 4, 'in_ref_id' => 0, 'in_ref_details_id' => 0,
            'out_type' => 0, 'out_ref_id' => 0, 'out_ref_details_id' => 0,
            'item_id' => $this->itemId,
            'barcode' => '9'.random_int(10000, 99999),
            'description' => 'Revaluation test piece',
            'purity' => 0.92,
            'gweight' => 43.580,
            'gweighttag' => 43.580,
            'remarks' => '',
            'pweight' => 40.094,
            'unitmaking' => 8.50,
            'branch' => $this->branch,
            'layaway' => 0, 'available' => 0, 'shopifyid' => 0, 'soldtoshopify' => 0, 'location' => 0,
        ], $overrides));
    }

    protected function header(): array
    {
        return ['reference' => 'RV-TEST-1', 'date' => date('Y-m-d'), 'branch' => $this->branch, 'description' => 'test'];
    }

    protected function barcodeRow(int $id): object
    {
        return DB::table('tbl_item_barcode')->where('id', $id)->first();
    }

    // ----------------------------------------------------------------- the dangerous default

    /**
     * The guard that matters most: the grid loads every matching piece and most rows stay blank,
     * and num('') is 0.0 — so a blank New G.Weight must mean "untouched", never zero.
     */
    public function test_a_blank_new_gweight_writes_nothing(): void
    {
        $id = $this->barcode();

        $result = W::saveDraft($this->header(), [$id => ['new_gweight' => '']], [], 1);

        $this->assertSame(0, $result['id'], 'a blank row must not create a document');
        $this->assertSame(0, $result['lines']);
        $this->assertSame($this->baseline, DB::table('tbl_metal_revaluation')->count(), 'no document should have been written');
        $this->assertSame(43.580, (float) $this->barcodeRow($id)->gweight, 'stock must be untouched');
    }

    public function test_whitespace_and_null_are_also_untouched(): void
    {
        $a = $this->barcode();
        $b = $this->barcode();

        $result = W::saveDraft($this->header(), [
            $a => ['new_gweight' => '   '],
            $b => ['new_gweight' => null],
        ], [], 1);

        $this->assertSame(0, $result['id']);
        $this->assertSame(43.580, (float) $this->barcodeRow($a)->gweight);
        $this->assertSame(43.580, (float) $this->barcodeRow($b)->gweight);
    }

    /** A zero or negative new weight is a write-off, not a revaluation: refused and reported. */
    public function test_a_zero_or_negative_new_gweight_is_refused_and_reported(): void
    {
        $zero = $this->barcode();
        $neg = $this->barcode();

        $result = W::saveDraft($this->header(), [
            $zero => ['new_gweight' => '0'],
            $neg => ['new_gweight' => '-5'],
        ], [], 1);

        $this->assertSame(0, $result['id']);
        $this->assertEqualsCanonicalizing([$zero, $neg], $result['invalid']);
        $this->assertSame(43.580, (float) $this->barcodeRow($zero)->gweight);
    }

    // ----------------------------------------------------------------- draft touches no stock

    public function test_save_draft_changes_no_stock_at_all(): void
    {
        $id = $this->barcode();

        $result = W::saveDraft($this->header(), [$id => ['new_gweight' => '43.100']], [], 1);

        $this->assertGreaterThan(0, $result['id']);
        $this->assertSame(1, $result['lines']);

        $row = $this->barcodeRow($id);
        $this->assertSame(43.580, (float) $row->gweight, 'a draft must not move stock');
        $this->assertSame(43.580, (float) $row->gweighttag);
        $this->assertSame(8.50, (float) $row->unitmaking);
        $this->assertSame(40.094, (float) $row->pweight);

        $doc = DB::table('tbl_metal_revaluation')->where('id', $result['id'])->first();
        $this->assertSame(W::STATUS_DRAFT, (int) $doc->status);
        $this->assertSame('RV-TEST-1', $doc->reference);
    }

    public function test_an_unchanged_row_creates_no_document(): void
    {
        $id = $this->barcode();

        // the same weight it already has, to 3 dp
        $result = W::saveDraft($this->header(), [$id => ['new_gweight' => '43.5800']], [], 1);

        $this->assertSame(0, $result['id']);
        $this->assertSame($this->baseline, DB::table('tbl_metal_revaluation')->count(), 'no document should have been written');
    }

    // ----------------------------------------------------------------- posting

    public function test_post_writes_the_new_weights_and_rederives_pweight_in_sql(): void
    {
        $id = $this->barcode();
        $draft = W::saveDraft($this->header(), [$id => ['new_gweight' => '43.100']], [], 1);

        $result = W::post($draft['id'], 1);

        $this->assertSame('posted', $result['status']);
        $this->assertSame(1, $result['posted']);
        $this->assertSame([], $result['skipped']);
        $this->assertSame([], $result['stale']);

        $row = $this->barcodeRow($id);
        $this->assertSame(43.100, (float) $row->gweight);
        $this->assertSame(43.100, (float) $row->gweighttag, 'the tag mirrors the new gross weight');
        // pweight = gweight * purity, recomputed by MySQL, not by PHP
        $this->assertSame(round(43.100 * 0.92, 6), round((float) $row->pweight, 6));

        $doc = DB::table('tbl_metal_revaluation')->where('id', $draft['id'])->first();
        $this->assertSame(W::STATUS_POSTED, (int) $doc->status);
        $this->assertSame(1, (int) $doc->posted_by);
        $this->assertNotNull($doc->posted_at);
    }

    public function test_posting_twice_does_not_apply_the_difference_twice(): void
    {
        $id = $this->barcode();
        $draft = W::saveDraft($this->header(), [$id => ['new_gweight' => '43.100']], [], 1);

        W::post($draft['id'], 1);
        $again = W::post($draft['id'], 1);

        $this->assertSame('already_posted', $again['status']);
        $this->assertSame(0, $again['posted']);
        $this->assertSame(43.100, (float) $this->barcodeRow($id)->gweight);
    }

    public function test_a_posted_revaluation_cannot_be_edited(): void
    {
        $id = $this->barcode();
        $draft = W::saveDraft($this->header(), [$id => ['new_gweight' => '43.100']], [], 1);
        W::post($draft['id'], 1);

        $edit = W::saveDraft($this->header(), [$id => ['new_gweight' => '40.000']], [], 1, $draft['id']);

        $this->assertSame(0, $edit['id'], 'a posted document is immutable');
        $this->assertSame(43.100, (float) $this->barcodeRow($id)->gweight);
    }

    // ----------------------------------------------------------------- the making back-solve

    public function test_an_overridden_new_amount_back_solves_the_unit_making_rate(): void
    {
        $id = $this->barcode();

        // 43.100 g at the old 8.50 rate would be 366.35; the user insists on 370.00
        $draft = W::saveDraft($this->header(), [
            $id => ['new_gweight' => '43.100', 'new_amount' => '370.00'],
        ], [], 1);

        $line = DB::table('tbl_metal_revaluation_details')->where('revaluation_id', $draft['id'])->first();

        $this->assertSame(1, (int) $line->making_overridden);
        $this->assertSame(370.00, (float) $line->new_making);
        $this->assertSame(round(370.00 / 43.100, 2), (float) $line->new_unitmaking);
        $this->assertSame(round(43.580 * 8.50, 2), (float) $line->old_making);

        W::post($draft['id'], 1);

        $this->assertSame(round(370.00 / 43.100, 2), (float) $this->barcodeRow($id)->unitmaking);
    }

    public function test_an_untouched_amount_keeps_the_old_rate_and_rescales_the_making(): void
    {
        $id = $this->barcode();

        $draft = W::saveDraft($this->header(), [$id => ['new_gweight' => '43.100']], [], 1);
        $line = DB::table('tbl_metal_revaluation_details')->where('revaluation_id', $draft['id'])->first();

        $this->assertSame(0, (int) $line->making_overridden);
        $this->assertSame(8.50, (float) $line->new_unitmaking, 'the rate is unchanged');
        $this->assertSame(round(43.100 * 8.50, 2), (float) $line->new_making);
    }

    public function test_the_tag_weight_can_be_overridden_independently(): void
    {
        $id = $this->barcode();

        $draft = W::saveDraft($this->header(), [
            $id => ['new_gweight' => '43.100', 'new_gweighttag' => '43.000'],
        ], [], 1);

        W::post($draft['id'], 1);

        $row = $this->barcodeRow($id);
        $this->assertSame(43.100, (float) $row->gweight);
        $this->assertSame(43.000, (float) $row->gweighttag);
    }

    public function test_differences_are_computed_server_side(): void
    {
        $id = $this->barcode();

        $draft = W::saveDraft($this->header(), [
            // a browser could post anything here; the writer must ignore it and recompute
            $id => ['new_gweight' => '43.100', 'weight_difference' => '999', 'amount_difference' => '999'],
        ], [], 1);

        $line = DB::table('tbl_metal_revaluation_details')->where('revaluation_id', $draft['id'])->first();

        $this->assertSame(round(43.100 - 43.580, 3), (float) $line->weight_difference);
        $this->assertSame(round((43.100 * 8.50) - (43.580 * 8.50), 2), (float) $line->amount_difference);
    }

    // ----------------------------------------------------------------- locks and staleness

    public function test_a_piece_sold_after_drafting_is_skipped_and_its_pweight_is_left_alone(): void
    {
        // a deliberately wrong pweight proves the locked branch recomputes nothing
        $id = $this->barcode(['pweight' => 0]);
        $draft = W::saveDraft($this->header(), [$id => ['new_gweight' => '43.100']], [], 1);

        DB::table('tbl_item_barcode')->where('id', $id)->update(['available' => 1]);

        $result = W::post($draft['id'], 1);

        $this->assertSame([$id], $result['skipped']);
        $this->assertSame(0, $result['posted']);

        $row = $this->barcodeRow($id);
        $this->assertSame(43.580, (float) $row->gweight, 'a sold piece must not be revalued');
        $this->assertSame(0.0, (float) $row->pweight, 'and its pweight must not be recomputed');
    }

    public function test_a_layaway_or_shopify_piece_is_also_skipped(): void
    {
        $lay = $this->barcode();
        $shop = $this->barcode();
        $draft = W::saveDraft($this->header(), [
            $lay => ['new_gweight' => '43.100'],
            $shop => ['new_gweight' => '43.100'],
        ], [], 1);

        DB::table('tbl_item_barcode')->where('id', $lay)->update(['layaway' => 1]);
        DB::table('tbl_item_barcode')->where('id', $shop)->update(['soldtoshopify' => 7]);

        $result = W::post($draft['id'], 1);

        $this->assertEqualsCanonicalizing([$lay, $shop], $result['skipped']);
        $this->assertSame(0, $result['posted']);
    }

    /** Somebody else re-weighed the piece after the draft was taken: refuse, do not overwrite. */
    public function test_a_line_whose_weight_moved_since_drafting_is_refused_as_stale(): void
    {
        $id = $this->barcode();
        $draft = W::saveDraft($this->header(), [$id => ['new_gweight' => '43.100']], [], 1);

        DB::table('tbl_item_barcode')->where('id', $id)->update(['gweight' => 42.000]);

        $result = W::post($draft['id'], 1);

        $this->assertSame([$id], $result['stale']);
        $this->assertSame(0, $result['posted']);
        $this->assertSame(42.000, (float) $this->barcodeRow($id)->gweight, 'the newer weight wins');
    }

    public function test_good_lines_still_post_when_another_line_is_stale(): void
    {
        $ok = $this->barcode();
        $moved = $this->barcode();
        $draft = W::saveDraft($this->header(), [
            $ok => ['new_gweight' => '43.100'],
            $moved => ['new_gweight' => '43.200'],
        ], [], 1);

        DB::table('tbl_item_barcode')->where('id', $moved)->update(['gweight' => 10.000]);

        $result = W::post($draft['id'], 1);

        $this->assertSame(1, $result['posted']);
        $this->assertSame([$moved], $result['stale']);
        $this->assertSame(43.100, (float) $this->barcodeRow($ok)->gweight);
    }

    // ----------------------------------------------------------------- non-barcoded stock

    /**
     * "Stock of item X in branch Y" is a SUM, not a row: adjustNonBarcodeStock() inserts a second
     * signed-delta row whenever the count is not exactly 1, so the write must be a delta.
     */
    public function test_non_barcoded_stock_moves_as_a_delta_across_two_rows(): void
    {
        $itemId = (int) DB::table('tbl_item')->insertGetId([
            'karat' => '22', 'item_code' => 'REVALNB'.uniqid(), 'description' => 'Non-barcoded test',
            'standard_purity' => 0.916, 'actual_purity' => 0.92, 'barcodeable' => 2, 'taxable' => 1,
        ]);

        // two rows for the same item + branch, as the legacy rule produces
        DB::table('tbl_item_nonbarcode')->insert([
            ['item_id' => $itemId, 'rem_qty' => 3, 'rem_gweight' => 30.000, 'rem_pweight' => 27.600, 'branch' => $this->branch],
            ['item_id' => $itemId, 'rem_qty' => 2, 'rem_gweight' => 20.000, 'rem_pweight' => 18.400, 'branch' => $this->branch],
        ]);

        // 50.000 g on hand in total, re-weighed to 49.000
        $draft = W::saveDraft($this->header(), [], [$itemId => ['new_gweight' => '49.000']], 1);

        $line = DB::table('tbl_metal_revaluation_details')->where('revaluation_id', $draft['id'])->first();
        $this->assertSame(50.000, (float) $line->old_gweight, 'the aggregate is a SUM of both rows');
        $this->assertSame(-1.000, (float) $line->weight_difference);

        W::post($draft['id'], 1);

        $agg = DB::table('tbl_item_nonbarcode')->where('item_id', $itemId)->where('branch', $this->branch)
            ->selectRaw('SUM(rem_gweight) g, SUM(rem_pweight) p')->first();

        $this->assertSame(49.000, round((float) $agg->g, 3), 'the delta lands on the aggregate');
        $this->assertSame(round(49.000 * 0.92, 3), round((float) $agg->p, 3));
    }

    // ----------------------------------------------------------------- summary and audit

    public function test_the_header_stores_the_step_six_summary(): void
    {
        $a = $this->barcode();
        $b = $this->barcode(['gweight' => 6.780, 'gweighttag' => 6.780, 'pweight' => 6.238]);

        $draft = W::saveDraft($this->header(), [
            $a => ['new_gweight' => '43.100'],
            $b => ['new_gweight' => '6.800'],
        ], [], 1);

        $doc = DB::table('tbl_metal_revaluation')->where('id', $draft['id'])->first();

        $this->assertSame(2, (int) $doc->line_count);
        $this->assertSame(round(43.580 + 6.780, 3), (float) $doc->old_gweight);
        $this->assertSame(round(43.100 + 6.800, 3), (float) $doc->new_gweight);
        $this->assertSame(round((43.100 + 6.800) - (43.580 + 6.780), 3), (float) $doc->weight_difference);
    }

    public function test_each_action_records_exactly_one_audit_row(): void
    {
        $id = $this->barcode();
        $draft = W::saveDraft($this->header(), [$id => ['new_gweight' => '43.100']], [], 1);

        $this->assertSame(1, DB::table('tbl_metal_revaluation_audit')
            ->where('revaluation_id', $draft['id'])->where('action', 'Added')->count());

        W::saveDraft($this->header(), [$id => ['new_gweight' => '43.200']], [], 1, $draft['id']);

        $this->assertSame(1, DB::table('tbl_metal_revaluation_audit')
            ->where('revaluation_id', $draft['id'])->where('action', 'Edited')->count());

        W::post($draft['id'], 1);

        $this->assertSame(1, DB::table('tbl_metal_revaluation_audit')
            ->where('revaluation_id', $draft['id'])->where('action', 'Posted')->count());
    }

    public function test_the_audit_snapshot_keeps_the_old_values_the_stock_row_has_lost(): void
    {
        $id = $this->barcode();
        $draft = W::saveDraft($this->header(), [
            $id => ['new_gweight' => '43.100', 'new_amount' => '370.00'],
        ], [], 1);

        W::post($draft['id'], 1);

        $audit = DB::table('tbl_metal_revaluation_audit')
            ->where('revaluation_id', $draft['id'])->where('action', 'Posted')->first();

        $snapshot = json_decode((string) $audit->snapshot_json, true);
        $line = $snapshot['lines'][0];

        // the barcode row now holds only the new figures; the old ones survive only here
        $this->assertSame(43.580, (float) $line['old_gweight']);
        $this->assertSame(8.50, (float) $line['old_unitmaking']);
        $this->assertSame(round(43.580 * 8.50, 2), (float) $line['old_making']);
        $this->assertSame('AED', $snapshot['currency']);
        $this->assertSame('Posted', $snapshot['status']);
    }

    // ----------------------------------------------------------------- cap

    public function test_the_row_cap_is_enforced(): void
    {
        $rows = [];
        for ($i = 1; $i <= W::MAX_ROWS + 1; $i++) {
            $rows[$i] = ['new_gweight' => '1.000'];
        }

        $result = W::saveDraft($this->header(), $rows, [], 1);

        $this->assertTrue($result['over_cap']);
        $this->assertSame(0, $result['id']);
        $this->assertSame($this->baseline, DB::table('tbl_metal_revaluation')->count(), 'no document should have been written');
    }

    // ----------------------------------------------------------------- end to end, classic UI

    /**
     * The controller's parallel-array parsing is not covered by the writer tests, so drive the
     * real POST handlers: save a draft, then approve and post it.
     */
    public function test_the_classic_pages_save_a_draft_and_then_post_it(): void
    {
        $admin = User::where('role', 1)->firstOrFail();
        $id = $this->barcode();

        $this->actingAs($admin)->post('/metalrevaluation?branch='.$this->branch, [
            'savemetalrevaluation' => '1',
            'metalrevaluationbranch' => $this->branch,
            'reference' => 'RV-HTTP-1',
            'date' => date('d/m/Y'),
            'description' => 'driven through the real handler',
            'filter_karat' => '22',
            'filter_item_id' => 0,
            'filter_location' => 0,
            'revaluationid' => 0,
            'revalbarcodeid' => [$id],
            'revalnewgweight' => ['43.100'],
            'revalnewgweighttag' => [''],
            'revalnewamount' => [''],
            'revalreason' => ['Polishing loss'],
        ])->assertRedirect();

        $doc = DB::table('tbl_metal_revaluation')->where('reference', 'RV-HTTP-1')->first();

        $this->assertNotNull($doc, 'the POST should have stored a draft');
        $this->assertSame(W::STATUS_DRAFT, (int) $doc->status);
        $this->assertSame('22', $doc->filter_karat);
        $this->assertSame(43.580, (float) $this->barcodeRow($id)->gweight, 'saving must not move stock');

        $line = DB::table('tbl_metal_revaluation_details')->where('revaluation_id', $doc->id)->first();
        $this->assertSame('Polishing loss', $line->reason);

        $this->actingAs($admin)->post('/postmetalrevaluation?id='.$doc->id, [
            'postmetalrevaluation' => '1',
            'revaluationid' => $doc->id,
            'date' => date('d/m/Y'),
        ])->assertRedirect();

        $this->assertSame(W::STATUS_POSTED,
            (int) DB::table('tbl_metal_revaluation')->where('id', $doc->id)->value('status'));

        $row = $this->barcodeRow($id);
        $this->assertSame(43.100, (float) $row->gweight);
        $this->assertSame(43.100, (float) $row->gweighttag);
        $this->assertSame(round(43.100 * 0.92, 6), round((float) $row->pweight, 6));
    }

    /** A blank row posted by the browser must not reach the stock table as a zero. */
    public function test_the_classic_page_ignores_blank_rows(): void
    {
        $admin = User::where('role', 1)->firstOrFail();
        $touched = $this->barcode();
        $untouched = $this->barcode();

        $this->actingAs($admin)->post('/metalrevaluation?branch='.$this->branch, [
            'savemetalrevaluation' => '1',
            'metalrevaluationbranch' => $this->branch,
            'reference' => 'RV-HTTP-2',
            'date' => date('d/m/Y'),
            'revalbarcodeid' => [$touched, $untouched],
            'revalnewgweight' => ['43.100', ''],
            'revalnewgweighttag' => ['', ''],
            'revalnewamount' => ['', ''],
            'revalreason' => ['', ''],
        ])->assertRedirect();

        $doc = DB::table('tbl_metal_revaluation')->where('reference', 'RV-HTTP-2')->first();

        $this->assertSame(1, (int) $doc->line_count, 'only the touched row counts');
        $this->assertSame(1, DB::table('tbl_metal_revaluation_details')
            ->where('revaluation_id', $doc->id)->where('item_details_id', $touched)->count());
        $this->assertSame(0, DB::table('tbl_metal_revaluation_details')
            ->where('revaluation_id', $doc->id)->where('item_details_id', $untouched)->count());
    }

    /** A draft can be deleted through ajaxdelete type 42; a posted revaluation cannot. */
    public function test_ajaxdelete_removes_a_draft_but_not_a_posted_revaluation(): void
    {
        $admin = User::where('role', 1)->firstOrFail();

        $draftId = W::saveDraft($this->header(), [$this->barcode() => ['new_gweight' => '43.100']], [], 1)['id'];

        $this->actingAs($admin)->post('/ajax/ajaxdelete', ['id' => $draftId, 'type' => 42])->assertOk();
        $this->assertSame(0, DB::table('tbl_metal_revaluation')->where('id', $draftId)->count());
        $this->assertSame(1, DB::table('tbl_metal_revaluation_audit')
            ->where('revaluation_id', $draftId)->where('action', 'Deleted')->count());

        $postedId = W::saveDraft($this->header(), [$this->barcode() => ['new_gweight' => '43.200']], [], 1)['id'];
        W::post($postedId, 1);

        $this->actingAs($admin)->post('/ajax/ajaxdelete', ['id' => $postedId, 'type' => 42])->assertOk();
        $this->assertSame(1, DB::table('tbl_metal_revaluation')->where('id', $postedId)->count(),
            'a posted revaluation must survive a delete attempt');
    }

    /** The document view and the report render with real rows. */
    public function test_the_view_and_report_pages_render_a_real_document(): void
    {
        $admin = User::where('role', 1)->firstOrFail();
        $draft = W::saveDraft($this->header(), [$this->barcode() => ['new_gweight' => '43.100']], [], 1);

        $this->actingAs($admin)->get('/viewmetalrevaluation?id='.$draft['id'])
            ->assertOk()->assertSee('Approve')->assertSee('RV-TEST-1');

        $this->actingAs($admin)->get('/metalrevaluationreport?id='.$draft['id'])
            ->assertOk()->assertSee('Metal Revaluation Report');

        W::post($draft['id'], 1);

        $this->actingAs($admin)->get('/viewmetalrevaluation?id='.$draft['id'])
            ->assertOk()->assertSee('Posted');

        $this->actingAs($admin)->get('/viewmetalrevaluations')->assertOk();
        $this->actingAs($admin)->get('/metalrevaluationaudit')->assertOk();
    }

    // ----------------------------------------------------------------- Filament panel

    public function test_the_panel_create_page_loads_stock_and_saves_a_draft(): void
    {
        $admin = User::where('role', 1)->firstOrFail();
        $id = $this->barcode();

        $this->actingAs($admin);

        Livewire::test(CreateMetalRevaluation::class, ['branch' => $this->branch])
            ->assertOk()
            ->call('load')
            ->assertSet('loaded', true)
            ->set('rows.'.$id.'.new_gweight', '43.100')
            ->set('data.reference', 'RV-PANEL-1')
            ->set('data.date', date('Y-m-d'))
            ->call('save');

        $doc = DB::table('tbl_metal_revaluation')->where('reference', 'RV-PANEL-1')->first();

        $this->assertNotNull($doc, 'the panel page should have stored a draft');
        $this->assertSame(W::STATUS_DRAFT, (int) $doc->status);
        $this->assertSame(1, (int) $doc->line_count);
        $this->assertSame(43.580, (float) $this->barcodeRow($id)->gweight, 'saving must not move stock');
    }

    public function test_the_panel_create_page_ignores_untouched_rows(): void
    {
        $admin = User::where('role', 1)->firstOrFail();
        $this->barcode();
        $this->barcode();

        $this->actingAs($admin);

        Livewire::test(CreateMetalRevaluation::class, ['branch' => $this->branch])
            ->call('load')
            ->set('data.reference', 'RV-PANEL-EMPTY')
            ->set('data.date', date('Y-m-d'))
            ->call('save');

        $this->assertSame(0, DB::table('tbl_metal_revaluation')->where('reference', 'RV-PANEL-EMPTY')->count(),
            'every row was left blank, so no document should exist');
    }

    public function test_the_panel_view_page_posts_a_draft_to_stock(): void
    {
        $admin = User::where('role', 1)->firstOrFail();
        $id = $this->barcode();
        $draft = W::saveDraft($this->header(), [$id => ['new_gweight' => '43.100']], [], 1);

        $this->actingAs($admin);

        Livewire::test(ViewMetalRevaluation::class, ['record' => $draft['id']])
            ->assertOk()
            ->call('postRevaluation');

        $this->assertSame(W::STATUS_POSTED,
            (int) DB::table('tbl_metal_revaluation')->where('id', $draft['id'])->value('status'));

        $row = $this->barcodeRow($id);
        $this->assertSame(43.100, (float) $row->gweight);
        $this->assertSame(round(43.100 * 0.92, 6), round((float) $row->pweight, 6));
    }

    public function test_the_panel_view_page_renders_a_posted_revaluation(): void
    {
        $admin = User::where('role', 1)->firstOrFail();
        $draft = W::saveDraft($this->header(), [$this->barcode() => ['new_gweight' => '43.100']], [], 1);
        W::post($draft['id'], 1);

        $this->actingAs($admin);

        Livewire::test(ViewMetalRevaluation::class, ['record' => $draft['id']])
            ->assertOk()
            ->assertSee('Posted');
    }

    public function test_the_model_status_helpers_match_the_writer_constants(): void
    {
        $draft = W::saveDraft($this->header(), [$this->barcode() => ['new_gweight' => '43.100']], [], 1);

        $record = MetalRevaluation::find($draft['id']);
        $this->assertTrue($record->isDraft());
        $this->assertFalse($record->isPosted());

        W::post($draft['id'], 1);

        $record->refresh();
        $this->assertTrue($record->isPosted());
        $this->assertFalse($record->isDraft());
    }

    // ----------------------------------------------------------------- the classic approve flow

    /**
     * The confirmation dialog submits the approve form with a jQuery .submit(), which does NOT
     * carry a submit button's name/value. So the flag the controller (and
     * ClosingDateRules::FORMS) keys on has to be a hidden input, not just the button's name —
     * otherwise Approve & Post bounces straight back and nothing is applied.
     */
    public function test_the_classic_approve_form_carries_its_flag_as_a_hidden_input(): void
    {
        $admin = User::where('role', 1)->firstOrFail();
        $draft = W::saveDraft($this->header(), [$this->barcode() => ['new_gweight' => '43.100']], [], 1);

        $html = $this->actingAs($admin)->get('/viewmetalrevaluation?id='.$draft['id'])
            ->assertOk()->getContent();

        $this->assertStringContainsString(
            '<input type="hidden" name="postmetalrevaluation" value="1">',
            $html,
            'a programmatic submit only sends the flag when it is a hidden input'
        );
    }

    /** Without the flag the guard must refuse, leaving the draft and stock untouched. */
    public function test_posting_without_the_flag_changes_nothing(): void
    {
        $admin = User::where('role', 1)->firstOrFail();
        $id = $this->barcode();
        $draft = W::saveDraft($this->header(), [$id => ['new_gweight' => '43.100']], [], 1);

        $this->actingAs($admin)->post('/postmetalrevaluation?id='.$draft['id'], [
            'revaluationid' => $draft['id'],
            'date' => date('d/m/Y'),
            // no postmetalrevaluation flag
        ])->assertRedirect();

        $this->assertSame(W::STATUS_DRAFT,
            (int) DB::table('tbl_metal_revaluation')->where('id', $draft['id'])->value('status'));
        $this->assertSame(43.580, (float) $this->barcodeRow($id)->gweight);
    }

    /**
     * Posting is a dated, stock-moving write, so it is listed in ClosingDateRules::FORMS. That
     * guard keys on the `postmetalrevaluation` field, so it only fires now that the field is a
     * hidden input — before that, a revaluation could be posted into a closed period unchecked.
     */
    public function test_posting_into_a_closed_period_is_refused(): void
    {
        $closing = ClosingDate::instance();

        if (! $closing->configured()) {
            $this->markTestSkipped('no closing date configured in this environment');
        }

        $admin = User::where('role', 1)->firstOrFail();
        $id = $this->barcode();

        // a date certainly inside the closed period: the day before the branch's closing day
        $closed = $closing->effectiveDate($this->branch);

        if (! $closed) {
            $this->markTestSkipped('branch '.$this->branch.' has no effective closing date');
        }

        $draft = W::saveDraft(
            ['reference' => 'RV-CLOSED', 'date' => $closed, 'branch' => $this->branch, 'description' => ''],
            [$id => ['new_gweight' => '43.100']],
            [],
            1
        );

        $this->assertGreaterThan(0, $draft['id'], 'the draft itself is written by the writer directly');

        $this->actingAs($admin)->post('/postmetalrevaluation?id='.$draft['id'], [
            'postmetalrevaluation' => '1',
            'revaluationid' => $draft['id'],
            'date' => date('d/m/Y', strtotime($closed)),
        ]);

        $this->assertSame(W::STATUS_DRAFT,
            (int) DB::table('tbl_metal_revaluation')->where('id', $draft['id'])->value('status'),
            'a closed-period post must not apply');
        $this->assertSame(43.580, (float) $this->barcodeRow($id)->gweight, 'stock must be untouched');
    }
}

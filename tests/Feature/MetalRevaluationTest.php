<?php

namespace Tests\Feature;

use App\Filament\Resources\MetalRevaluations\Pages\CreateMetalRevaluation;
use App\Filament\Resources\MetalRevaluations\Pages\CreateNonBarcodeRevaluation;
use App\Filament\Resources\MetalRevaluations\Pages\ViewMetalRevaluation;
use App\Filament\Support\ExchangeMath;
use App\Models\MetalRevaluation;
use App\Models\User;
use App\Services\MetalRevaluationWriter as W;
use App\Support\ClosingDate;
use Illuminate\Support\Facades\DB;
use Livewire\Livewire;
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

        $expectedRate = round(370.00 / 43.100, 2);   // 8.58

        $this->assertSame(1, (int) $line->making_overridden);
        $this->assertSame($expectedRate, (float) $line->new_unitmaking);
        $this->assertSame(round(43.580 * 8.50, 2), (float) $line->old_making);

        // Only `unitmaking` is stored on stock, so the recorded amount is what the reports will
        // actually compute from the rounded rate - NOT the figure that was typed. 370.00 over
        // 43.100 g is 8.5847/g, which only survives as 8.58, i.e. 369.80.
        $this->assertSame(round($expectedRate * 43.100, 2), (float) $line->new_making);
        $this->assertNotSame(370.00, (float) $line->new_making);

        W::post($draft['id'], 1);

        $barcode = $this->barcodeRow($id);
        $this->assertSame($expectedRate, (float) $barcode->unitmaking);
        $this->assertSame((float) $line->new_making,
            round((float) $barcode->unitmaking * (float) $barcode->gweight, 2),
            'the document agrees with what the reports derive from stock');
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

        $this->actingAs($admin)->post('/ajax/ajaxdelete', ['id' => $draftId, 'type' => 42, 'void_reason' => 'Entered twice'])->assertOk();
        $this->assertSame(0, DB::table('tbl_metal_revaluation')->where('id', $draftId)->count());
        $this->assertSame(1, DB::table('tbl_metal_revaluation_audit')
            ->where('revaluation_id', $draftId)->where('action', 'Deleted')->count());

        $postedId = W::saveDraft($this->header(), [$this->barcode() => ['new_gweight' => '43.200']], [], 1)['id'];
        W::post($postedId, 1);

        $this->actingAs($admin)->post('/ajax/ajaxdelete', ['id' => $postedId, 'type' => 42, 'void_reason' => 'Entered twice'])->assertOk();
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

    // ----------------------------------------------------------------- making-led revaluation

    /** The main purpose: re-state the making charge with no new weight at all. */
    public function test_making_can_be_changed_without_touching_the_weight(): void
    {
        $id = $this->barcode();

        $draft = W::saveDraft($this->header(), [
            $id => ['new_amount' => '450.00'],   // no new_gweight
        ], [], 1);

        $this->assertGreaterThan(0, $draft['id'], 'a making-only change must create a document');

        $line = DB::table('tbl_metal_revaluation_details')->where('revaluation_id', $draft['id'])->first();

        $this->assertSame(43.580, (float) $line->new_gweight, 'the weight is carried over unchanged');
        $this->assertSame(0.0, (float) $line->weight_difference);
        $this->assertSame(round(450.00 / 43.580, 2), (float) $line->new_unitmaking);

        W::post($draft['id'], 1);

        $row = $this->barcodeRow($id);
        $this->assertSame(43.580, (float) $row->gweight, 'stock weight is untouched');
        $this->assertSame(43.580, (float) $row->gweighttag, 'and so is the printed tag');
        $this->assertSame(round(450.00 / 43.580, 2), (float) $row->unitmaking);
    }

    /** A new unit making rate can be typed directly, which is what the grid binds. */
    public function test_a_new_unit_making_rate_can_be_typed_directly(): void
    {
        $id = $this->barcode();

        $draft = W::saveDraft($this->header(), [$id => ['new_unitmaking' => '9.35']], [], 1);
        $line = DB::table('tbl_metal_revaluation_details')->where('revaluation_id', $draft['id'])->first();

        $this->assertSame(9.35, (float) $line->new_unitmaking);
        $this->assertSame(round(9.35 * 43.580, 2), (float) $line->new_making);
        $this->assertSame(1, (int) $line->making_overridden);

        W::post($draft['id'], 1);
        $this->assertSame(9.35, (float) $this->barcodeRow($id)->unitmaking);
    }

    /** When the grid sends both, the rate wins: it is the only column stock keeps. */
    public function test_the_rate_wins_when_both_making_inputs_arrive(): void
    {
        $id = $this->barcode();

        $draft = W::saveDraft($this->header(), [
            $id => ['new_unitmaking' => '9.35', 'new_amount' => '1.00'],
        ], [], 1);

        $line = DB::table('tbl_metal_revaluation_details')->where('revaluation_id', $draft['id'])->first();

        $this->assertSame(9.35, (float) $line->new_unitmaking);
        $this->assertSame(round(9.35 * 43.580, 2), (float) $line->new_making);
    }

    /** A negative rate is refused rather than stored. */
    public function test_a_negative_rate_is_refused(): void
    {
        $id = $this->barcode();

        $result = W::saveDraft($this->header(), [$id => ['new_unitmaking' => '-1']], [], 1);

        $this->assertSame(0, $result['id']);
        $this->assertSame([$id], $result['invalid']);
    }

    /** Weight and making can move in the same row. */
    public function test_weight_and_making_can_change_together(): void
    {
        $id = $this->barcode();

        $draft = W::saveDraft($this->header(), [
            $id => ['new_gweight' => '43.100', 'new_unitmaking' => '9.00'],
        ], [], 1);

        $line = DB::table('tbl_metal_revaluation_details')->where('revaluation_id', $draft['id'])->first();

        $this->assertSame(43.100, (float) $line->new_gweight);
        $this->assertSame(43.100, (float) $line->new_gweighttag, 'a new weight still mirrors the tag');
        $this->assertSame(9.00, (float) $line->new_unitmaking);
        $this->assertSame(round(9.00 * 43.100, 2), (float) $line->new_making);
    }

    // ----------------------------------------------------------------- the bulk adjustment

    /** The headline feature: raise making across many pieces at once. */
    public function test_bulk_percentage_scales_the_rate_and_the_amount_together(): void
    {
        $this->assertSame(9.35, W::bulkRate(8.50, 43.580, W::BULK_PERCENT, 10));
        $this->assertSame(4.25, W::bulkRate(8.50, 43.580, W::BULK_PERCENT, -50));

        // a percentage on the rate is the same percentage on the amount, whatever the weight
        foreach ([1.0, 43.580, 103.670] as $g) {
            $this->assertEqualsWithDelta(
                W::totalMaking(8.50, $g) * 1.10,
                W::totalMaking(W::bulkRate(8.50, $g, W::BULK_PERCENT, 10), $g),
                0.05,
                'a 10 per cent rate rise is a 10 per cent making rise at '.$g.' g'
            );
        }
    }

    public function test_bulk_fixed_per_gram_adds_to_the_rate(): void
    {
        $this->assertSame(10.50, W::bulkRate(8.50, 43.580, W::BULK_FIXED, 2, W::BASIS_PER_GRAM));
        $this->assertSame(10.50, W::bulkRate(8.50, 5.000, W::BULK_FIXED, 2, W::BASIS_PER_GRAM));

        // a heavier piece therefore gains more money
        $this->assertSame(round(2 * 43.580, 2),
            round(W::totalMaking(10.50, 43.580) - W::totalMaking(8.50, 43.580), 2));
    }

    public function test_bulk_fixed_per_item_spreads_the_figure_over_the_weight(): void
    {
        // +2.00 on a 10 g piece is +0.20 a gram, which is exact at two decimals
        $rate = W::bulkRate(8.50, 10.000, W::BULK_FIXED, 2, W::BASIS_PER_ITEM);

        $this->assertSame(8.70, $rate);
        $this->assertSame(2.00, round(W::totalMaking($rate, 10.000) - W::totalMaking(8.50, 10.000), 2));
    }

    /**
     * Stock stores only a two-decimal rate, so a per-item figure that does not divide evenly by
     * the weight cannot land exactly. The grid shows the real resulting amount before saving.
     */
    public function test_bulk_fixed_per_item_is_limited_by_the_two_decimal_rate(): void
    {
        $rate = W::bulkRate(8.50, 43.580, W::BULK_FIXED, 2, W::BASIS_PER_ITEM);

        $this->assertSame(8.55, $rate, 'the exact rate 8.5459 is not representable');
        $this->assertEqualsWithDelta(
            2.00,
            W::totalMaking($rate, 43.580) - W::totalMaking(8.50, 43.580),
            0.25,
            'close to the requested figure, but not exact'
        );
    }

    public function test_a_bulk_reduction_never_produces_a_negative_rate(): void
    {
        $this->assertSame(0.0, W::bulkRate(8.50, 43.580, W::BULK_FIXED, -999, W::BASIS_PER_GRAM));
        $this->assertSame(0.0, W::bulkRate(8.50, 43.580, W::BULK_PERCENT, -200));
    }

    /** End to end: a bulk rise applied to two pieces and posted. */
    public function test_a_bulk_rise_can_be_drafted_and_posted_across_several_pieces(): void
    {
        $a = $this->barcode();
        $b = $this->barcode(['gweight' => 103.670, 'gweighttag' => 103.670, 'pweight' => 95.376, 'unitmaking' => 8.00]);

        $rows = [];
        foreach ([[$a, 43.580, 8.50], [$b, 103.670, 8.00]] as [$id, $g, $unit]) {
            $rows[$id] = ['new_unitmaking' => (string) W::bulkRate($unit, $g, W::BULK_PERCENT, 10)];
        }

        $draft = W::saveDraft($this->header(), $rows, [], 1);
        $this->assertSame(2, $draft['lines']);

        W::post($draft['id'], 1);

        $this->assertSame(9.35, (float) $this->barcodeRow($a)->unitmaking);
        $this->assertSame(8.80, (float) $this->barcodeRow($b)->unitmaking);

        // weights untouched by a making-only revaluation
        $this->assertSame(43.580, (float) $this->barcodeRow($a)->gweight);
        $this->assertSame(103.670, (float) $this->barcodeRow($b)->gweight);

        $doc = DB::table('tbl_metal_revaluation')->where('id', $draft['id'])->first();
        $this->assertSame(0.0, (float) $doc->weight_difference);
        $this->assertGreaterThan(0, (float) $doc->amount_difference);
    }

    // ----------------------------------------------------------------- bulk tool in the panel

    public function test_the_panel_bulk_tool_raises_making_on_every_row_shown(): void
    {
        $admin = User::where('role', 1)->firstOrFail();
        $a = $this->barcode();
        $b = $this->barcode(['gweight' => 103.670, 'gweighttag' => 103.670, 'pweight' => 95.376, 'unitmaking' => 8.00]);

        $this->actingAs($admin);

        Livewire::test(CreateMetalRevaluation::class, ['branch' => $this->branch])
            ->call('load')
            ->set('bulkValue', '10')
            ->set('bulkMode', W::BULK_PERCENT)
            ->set('bulkScope', 'visible')
            ->call('applyBulk')
            ->assertSet('rows.'.$a.'.new_unitmaking', '9.35')
            ->assertSet('rows.'.$b.'.new_unitmaking', '8.80');
    }

    public function test_the_panel_bulk_tool_can_be_limited_to_ticked_rows(): void
    {
        $admin = User::where('role', 1)->firstOrFail();
        $picked = $this->barcode();
        $other = $this->barcode();

        $this->actingAs($admin);

        Livewire::test(CreateMetalRevaluation::class, ['branch' => $this->branch])
            ->call('load')
            ->set('selected.'.$picked, true)
            ->set('bulkValue', '2')
            ->set('bulkMode', W::BULK_FIXED)
            ->set('bulkBasis', W::BASIS_PER_GRAM)
            ->set('bulkScope', 'selected')
            ->call('applyBulk')
            ->assertSet('rows.'.$picked.'.new_unitmaking', '10.50')
            ->assertSet('rows.'.$other.'.new_unitmaking', '');
    }

    public function test_the_panel_bulk_tool_refuses_an_empty_figure(): void
    {
        $admin = User::where('role', 1)->firstOrFail();
        $id = $this->barcode();

        $this->actingAs($admin);

        Livewire::test(CreateMetalRevaluation::class, ['branch' => $this->branch])
            ->call('load')
            ->set('bulkValue', '')
            ->set('bulkScope', 'visible')
            ->call('applyBulk')
            ->assertSet('rows.'.$id.'.new_unitmaking', '');
    }

    /** Applying twice must not compound: the rate is always taken from what stock holds now. */
    public function test_applying_the_bulk_tool_twice_is_not_compounded(): void
    {
        $admin = User::where('role', 1)->firstOrFail();
        $id = $this->barcode();

        $this->actingAs($admin);

        Livewire::test(CreateMetalRevaluation::class, ['branch' => $this->branch])
            ->call('load')
            ->set('bulkValue', '10')
            ->set('bulkMode', W::BULK_PERCENT)
            ->set('bulkScope', 'visible')
            ->call('applyBulk')
            ->call('applyBulk')
            ->assertSet('rows.'.$id.'.new_unitmaking', '9.35');
    }

    public function test_a_bulk_rise_saved_from_the_panel_posts_to_stock(): void
    {
        $admin = User::where('role', 1)->firstOrFail();
        $id = $this->barcode();

        $this->actingAs($admin);

        Livewire::test(CreateMetalRevaluation::class, ['branch' => $this->branch])
            ->call('load')
            ->set('data.reference', 'RV-BULK-1')
            ->set('data.date', date('Y-m-d'))
            ->set('bulkValue', '10')
            ->set('bulkMode', W::BULK_PERCENT)
            ->set('bulkScope', 'visible')
            ->call('applyBulk')
            ->call('save');

        $doc = DB::table('tbl_metal_revaluation')->where('reference', 'RV-BULK-1')->first();
        $this->assertNotNull($doc);

        W::post((int) $doc->id, 1);

        $row = $this->barcodeRow($id);
        $this->assertSame(9.35, (float) $row->unitmaking);
        $this->assertSame(43.580, (float) $row->gweight, 'a making rise must not move the weight');
    }

    // ----------------------------------------------------------------- search

    public function test_the_panel_search_filters_the_loaded_pieces(): void
    {
        $admin = User::where('role', 1)->firstOrFail();
        $this->barcode(['barcode' => '900111']);
        $this->barcode(['barcode' => '900222']);

        $this->actingAs($admin);

        $page = Livewire::test(CreateMetalRevaluation::class, ['branch' => $this->branch])->call('load');

        // the dev database holds real stock too, so assert relatively: both fixtures are listed
        $all = array_map(fn ($r) => $r->barcode, $page->instance()->visibleRows());
        $this->assertContains('900111', $all);
        $this->assertContains('900222', $all);

        $page->set('search', '900111');
        $this->assertCount(1, $page->instance()->visibleRows());
        $this->assertSame('900111', $page->instance()->visibleRows()[0]->barcode);

        $page->set('search', 'nothing-matches-this');
        $this->assertCount(0, $page->instance()->visibleRows());
    }

    public function test_tick_all_shown_respects_the_search(): void
    {
        $admin = User::where('role', 1)->firstOrFail();
        $this->barcode(['barcode' => '900333']);
        $this->barcode(['barcode' => '900444']);

        $this->actingAs($admin);

        $page = Livewire::test(CreateMetalRevaluation::class, ['branch' => $this->branch])
            ->call('load')
            ->set('search', '900333')
            ->call('tickAllShown');

        $this->assertSame(1, $page->instance()->selectedCount(), 'only the shown row is ticked');
    }

    // ----------------------------------------------------------------- classic grid

    public function test_the_classic_page_posts_a_new_unit_making_rate(): void
    {
        $admin = User::where('role', 1)->firstOrFail();
        $id = $this->barcode();

        $this->actingAs($admin)->post('/metalrevaluation?branch='.$this->branch, [
            'savemetalrevaluation' => '1',
            'metalrevaluationbranch' => $this->branch,
            'reference' => 'RV-RATE-1',
            'date' => date('d/m/Y'),
            'revalbarcodeid' => [$id],
            'revalnewgweight' => [''],
            'revalnewgweighttag' => [''],
            'revalnewunitmaking' => ['9.35'],
            'revalnewamount' => ['407.47'],
            'revalreason' => ['Making re-stated'],
        ])->assertRedirect();

        $doc = DB::table('tbl_metal_revaluation')->where('reference', 'RV-RATE-1')->first();
        $this->assertNotNull($doc);
        $this->assertSame(0.0, (float) $doc->weight_difference, 'making only, so no weight moved');

        $line = DB::table('tbl_metal_revaluation_details')->where('revaluation_id', $doc->id)->first();
        $this->assertSame(9.35, (float) $line->new_unitmaking);
        $this->assertSame(43.580, (float) $line->new_gweight);

        W::post((int) $doc->id, 1);
        $this->assertSame(9.35, (float) $this->barcodeRow($id)->unitmaking);
    }

    /** The save flag is a hidden input, so a programmatic submit still carries it. */
    public function test_the_classic_grid_carries_its_save_flag_as_a_hidden_input(): void
    {
        $admin = User::where('role', 1)->firstOrFail();
        $this->barcode();

        $html = $this->actingAs($admin)
            ->get('/metalrevaluation?branch='.$this->branch.'&loaded=1')
            ->assertOk()->getContent();

        $this->assertStringContainsString(
            '<input type="hidden" name="savemetalrevaluation" value="1">',
            $html
        );
        $this->assertStringContainsString('name="revalnewunitmaking[]"', $html);
        $this->assertStringContainsString('id="rvsearch"', $html);
        $this->assertStringContainsString('id="bulkapply"', $html);
    }

    // ----------------------------------------------------------------- the branch is required

    /**
     * An admin who sees every branch lands on /admin/metal-revaluations/create with no ?branch=,
     * so branch is 0 — which is not a place stock lives. The page used to call
     * fetchbranchname(0), get null back and die with a TypeError. Every other panel test passes
     * an explicit branch, which is exactly why they all missed it.
     */
    public function test_the_panel_create_page_renders_for_an_all_branches_admin(): void
    {
        $admin = User::where('role', 1)->firstOrFail();

        if ((int) $admin->branch !== 0) {
            $this->markTestSkipped('the seeded admin is tied to one branch in this environment');
        }

        $this->actingAs($admin);

        Livewire::test(CreateMetalRevaluation::class)
            ->assertOk()
            ->assertSet('branch', 0)
            ->assertSee('Choose a');
    }

    public function test_branch_name_never_returns_null(): void
    {
        $admin = User::where('role', 1)->firstOrFail();
        $this->actingAs($admin);

        $page = Livewire::test(CreateMetalRevaluation::class)->instance();

        $this->assertIsString($page->branchName());
        $this->assertNotSame('', $page->branchName());
    }

    public function test_loading_without_a_branch_is_refused(): void
    {
        $admin = User::where('role', 1)->firstOrFail();

        if ((int) $admin->branch !== 0) {
            $this->markTestSkipped('the seeded admin is tied to one branch in this environment');
        }

        $this->actingAs($admin);

        $page = Livewire::test(CreateMetalRevaluation::class)
            ->set('data.date', date('Y-m-d'))
            ->call('load')
            ->assertSet('loaded', false);

        $this->assertSame([], $page->instance()->loadedRows());
        $this->assertSame(0, $page->instance()->matchCount());
    }

    public function test_saving_without_a_branch_writes_nothing(): void
    {
        $admin = User::where('role', 1)->firstOrFail();

        if ((int) $admin->branch !== 0) {
            $this->markTestSkipped('the seeded admin is tied to one branch in this environment');
        }

        $this->actingAs($admin);

        Livewire::test(CreateMetalRevaluation::class)
            ->set('data.reference', 'RV-NOBRANCH')
            ->set('data.date', date('Y-m-d'))
            ->call('save');

        $this->assertSame(0, DB::table('tbl_metal_revaluation')->where('reference', 'RV-NOBRANCH')->count());
    }

    public function test_choosing_a_branch_then_loading_works(): void
    {
        $admin = User::where('role', 1)->firstOrFail();

        if ((int) $admin->branch !== 0) {
            $this->markTestSkipped('the seeded admin is tied to one branch in this environment');
        }

        $id = $this->barcode();
        $this->actingAs($admin);

        $page = Livewire::test(CreateMetalRevaluation::class)
            ->set('data.branch', $this->branch)
            ->set('data.date', date('Y-m-d'))
            ->call('load')
            ->assertSet('loaded', true)
            ->assertSet('branch', $this->branch);

        $ids = array_map(fn ($r) => (int) $r->id, $page->instance()->loadedRows());
        $this->assertContains($id, $ids);
        $this->assertSame(fetchbranchname($this->branch), $page->instance()->branchName());
    }

    /** The exact URL from the bug report: a plain GET with no ?branch= must render, not 500. */
    public function test_the_panel_create_url_renders_with_no_branch_in_the_query(): void
    {
        $admin = User::where('role', 1)->firstOrFail();

        $html = $this->actingAs($admin)
            ->get(CreateMetalRevaluation::getUrl())
            ->assertOk()
            ->assertSee('Revalue Metal')
            ->getContent();

        // A native <select> popup is painted from the element's own colours: a transparent
        // background made the options white-on-white in dark mode.
        $this->assertStringContainsString('--ej-field-bg', $html, 'the field colour tokens must ship');
        $this->assertStringContainsString('.dark {', $html, 'with a dark-mode override');
        $this->assertStringNotContainsString('select { padding: .35rem .5rem; border: 1px solid rgba(128,128,128,.35); border-radius: .375rem; background: transparent;', $html);
    }

    /**
     * The classic twin with no ?branch= must render too — it shows the choose-branch modal rather
     * than a grid. Guarded because the panel page died on exactly this case.
     */
    public function test_the_classic_page_renders_with_no_branch_in_the_query(): void
    {
        $admin = User::where('role', 1)->firstOrFail();

        $html = $this->actingAs($admin)->get('/metalrevaluation')->assertOk()->getContent();

        $this->assertStringContainsString('choosebranchmodal', $html,
            'with no branch the page must ask for one');
        $this->assertStringNotContainsString('name="revalbarcodeid[]"', $html,
            'and must not render a grid for every branch at once');
    }

    // ================================================================= NON-BARCODED STOCK
    //
    // The Non-Barcodes half. A row is one AGGREGATE per item + branch, not a piece, so the old
    // figures are a SUM over however many signed-delta rows the legacy rule has left behind, and
    // the making rate lives on tbl_item_nonbarcode.unitmaking with the amount always derived as
    // unitmaking * rem_gweight.

    /** A non-barcodeable item (barcodeable = 2). */
    protected function nonBarcodeItem(): int
    {
        return (int) DB::table('tbl_item')->insertGetId([
            'karat' => '22',
            'item_code' => 'REVALNB'.uniqid(),
            'description' => 'Non-barcoded revaluation test item',
            'standard_purity' => 0.916,
            'actual_purity' => 0.92,
            'barcodeable' => 2,
            'taxable' => 1,
        ]);
    }

    /** One balance row. Several per item + branch is normal — that is what the delta rule makes. */
    protected function nonBarcodeStock(int $itemId, float $qty, float $gweight, float $rate, ?int $branch = null): int
    {
        return (int) DB::table('tbl_item_nonbarcode')->insertGetId([
            'item_id' => $itemId,
            'rem_qty' => $qty,
            'rem_gweight' => $gweight,
            'rem_pweight' => round($gweight * 0.92, 3),
            'unitmaking' => $rate,
            'branch' => $branch ?? $this->branch,
        ]);
    }

    /** What every report derives, and what posting must leave behind. */
    protected function nbAgg(int $itemId, ?int $branch = null): object
    {
        return DB::table('tbl_item_nonbarcode')
            ->where('item_id', $itemId)->where('branch', $branch ?? $this->branch)
            ->selectRaw('COUNT(id) AS n, COALESCE(SUM(rem_qty),0) AS qty,
                         COALESCE(SUM(rem_gweight),0) AS g, COALESCE(SUM(rem_pweight),0) AS p,
                         COALESCE(SUM(unitmaking * rem_gweight),0) AS making,
                         COUNT(DISTINCT unitmaking) AS rates')
            ->first();
    }

    protected function nbLine(int $revaluationId): object
    {
        return DB::table('tbl_metal_revaluation_details')->where('revaluation_id', $revaluationId)->first();
    }

    // ----------------------------------------------------------------- the dangerous default

    public function test_a_blank_non_barcode_row_writes_nothing(): void
    {
        $itemId = $this->nonBarcodeItem();
        $this->nonBarcodeStock($itemId, 5, 50.000, 8.00);

        $result = W::saveDraft($this->header(), [], [$itemId => [
            'new_gweight' => '', 'new_unitmaking' => '', 'new_amount' => '',
        ]], 1);

        $this->assertSame(0, $result['id'], 'nothing typed means nothing saved');
        $this->assertSame($this->baseline, DB::table('tbl_metal_revaluation')->count());

        $agg = $this->nbAgg($itemId);
        $this->assertSame(50.000, round((float) $agg->g, 3));
        $this->assertSame(400.00, round((float) $agg->making, 2));
    }

    public function test_whitespace_and_null_are_also_untouched_for_a_non_barcode_row(): void
    {
        $itemId = $this->nonBarcodeItem();
        $this->nonBarcodeStock($itemId, 5, 50.000, 8.00);

        $this->assertSame(0, W::saveDraft($this->header(), [], [$itemId => [
            'new_gweight' => '   ', 'new_unitmaking' => null, 'new_amount' => "\t",
        ]], 1)['id']);
    }

    public function test_a_zero_or_negative_non_barcode_new_gweight_is_refused_and_reported(): void
    {
        $itemId = $this->nonBarcodeItem();
        $this->nonBarcodeStock($itemId, 5, 50.000, 8.00);

        $zero = W::saveDraft($this->header(), [], [$itemId => ['new_gweight' => '0']], 1);
        $this->assertSame(0, $zero['id']);
        $this->assertSame(['N|'.$itemId], $zero['invalid'], 'reported with the audit line notation');

        $negative = W::saveDraft($this->header(), [], [$itemId => ['new_gweight' => '-5']], 1);
        $this->assertSame(['N|'.$itemId], $negative['invalid']);

        $this->assertSame(50.000, round((float) $this->nbAgg($itemId)->g, 3), 'stock untouched');
    }

    /**
     * With nothing on hand there is no making to re-state, no row for post() to write the rate
     * onto, and no divisor for the rate back-solve — so it is refused even though a rate was typed.
     */
    public function test_a_non_barcode_line_is_refused_when_nothing_is_on_hand(): void
    {
        $itemId = $this->nonBarcodeItem();

        $result = W::saveDraft($this->header(), [], [$itemId => ['new_unitmaking' => '9.00']], 1);

        $this->assertSame(0, $result['id']);
        $this->assertSame(['N|'.$itemId], $result['invalid']);
    }

    /** A barcoded item in the non-barcode array would invent a balance nothing else maintains. */
    public function test_a_barcoded_item_passed_in_the_non_barcode_array_is_refused(): void
    {
        $result = W::saveDraft($this->header(), [], [$this->itemId => ['new_unitmaking' => '9.00']], 1);

        $this->assertSame(0, $result['id']);
        $this->assertSame([], $result['invalid'], 'silently skipped, not reported as a bad figure');
        $this->assertSame(0, (int) DB::table('tbl_item_nonbarcode')->where('item_id', $this->itemId)->count(),
            'and no phantom non-barcode balance row');
    }

    // ----------------------------------------------------------------- old values come from stock

    /** The browser used to have to post `old_amount`; it is now read from stock and ignored. */
    public function test_the_old_non_barcode_rate_and_making_come_from_stock_not_the_browser(): void
    {
        $itemId = $this->nonBarcodeItem();
        $this->nonBarcodeStock($itemId, 5, 50.000, 8.50);

        $draft = W::saveDraft($this->header(), [], [$itemId => [
            'new_unitmaking' => '9.50',
            'old_amount' => '99999',
        ]], 1);

        $line = $this->nbLine($draft['id']);
        $this->assertSame(425.00, (float) $line->old_making, 'SUM(unitmaking * rem_gweight)');
        $this->assertSame(8.50, (float) $line->old_unitmaking);
        $this->assertSame(50.000, (float) $line->old_gweight);
    }

    /** Stock of one item in one branch is a SUM, so the old rate is its weighted average. */
    public function test_the_old_non_barcode_rate_is_the_weighted_average_of_every_row(): void
    {
        $itemId = $this->nonBarcodeItem();
        $this->nonBarcodeStock($itemId, 3, 30.000, 8.00);
        $this->nonBarcodeStock($itemId, 2, 20.000, 10.00);

        $draft = W::saveDraft($this->header(), [], [$itemId => ['new_unitmaking' => '9.00']], 1);
        $line = $this->nbLine($draft['id']);

        $this->assertSame(50.000, (float) $line->old_gweight);
        $this->assertSame(440.00, (float) $line->old_making, '30 x 8 + 20 x 10');
        $this->assertSame(8.80, (float) $line->old_unitmaking, '440 / 50');
        $this->assertSame(5, (int) $line->quantity, 'the piece count is the SUM too');
    }

    /** A delta row another document left at the 0 default dilutes the rate, consistently. */
    public function test_a_zero_rate_row_dilutes_the_old_non_barcode_rate_consistently(): void
    {
        $itemId = $this->nonBarcodeItem();
        $this->nonBarcodeStock($itemId, 3, 30.000, 8.00);
        $this->nonBarcodeStock($itemId, 2, 20.000, 0.00);

        $draft = W::saveDraft($this->header(), [], [$itemId => ['new_unitmaking' => '9.00']], 1);
        $line = $this->nbLine($draft['id']);

        $this->assertSame(240.00, (float) $line->old_making);
        $this->assertSame(4.80, (float) $line->old_unitmaking, '240 / 50');
        $this->assertSame(round(4.80 * 50.000, 2), round((float) $line->old_making, 2),
            'the displayed rate times the weight is the stored amount');
    }

    // ----------------------------------------------------------------- the making arithmetic

    /** The point of the document: re-stating making with no new weight at all. */
    public function test_non_barcode_making_can_be_changed_without_touching_the_weight(): void
    {
        $itemId = $this->nonBarcodeItem();
        $this->nonBarcodeStock($itemId, 5, 50.000, 8.00);

        $draft = W::saveDraft($this->header(), [], [$itemId => ['new_unitmaking' => '9.50']], 1);
        $line = $this->nbLine($draft['id']);

        $this->assertSame(50.000, (float) $line->new_gweight, 'the weight is kept');
        $this->assertSame(0.0, (float) $line->weight_difference);
        $this->assertSame(475.00, (float) $line->new_making);
        $this->assertSame(75.00, (float) $line->amount_difference);
        $this->assertSame(1, (int) $line->making_overridden);
    }

    public function test_a_non_barcode_new_amount_back_solves_the_rate(): void
    {
        $itemId = $this->nonBarcodeItem();
        $this->nonBarcodeStock($itemId, 5, 50.000, 8.00);

        $line = $this->nbLine(W::saveDraft($this->header(), [], [$itemId => ['new_amount' => '520.00']], 1)['id']);

        $this->assertSame(10.40, (float) $line->new_unitmaking, '520 / 50');
        $this->assertSame(520.00, (float) $line->new_making);
    }

    /** The document records what the books will say, not what was typed. */
    public function test_a_non_barcode_amount_that_does_not_divide_evenly_records_the_derived_figure(): void
    {
        $itemId = $this->nonBarcodeItem();
        $this->nonBarcodeStock($itemId, 5, 49.000, 8.00);

        $line = $this->nbLine(W::saveDraft($this->header(), [], [$itemId => ['new_amount' => '370.00']], 1)['id']);

        $this->assertSame(7.55, (float) $line->new_unitmaking, '370 / 49 kept to amount_accuracy');
        $this->assertSame(369.95, (float) $line->new_making, '7.55 x 49, the figure reports will derive');
        $this->assertNotSame(370.00, (float) $line->new_making);
    }

    public function test_the_rate_wins_when_both_non_barcode_making_inputs_arrive(): void
    {
        $itemId = $this->nonBarcodeItem();
        $this->nonBarcodeStock($itemId, 5, 50.000, 8.00);

        $line = $this->nbLine(W::saveDraft($this->header(), [], [$itemId => [
            'new_unitmaking' => '11.00', 'new_amount' => '520.00',
        ]], 1)['id']);

        $this->assertSame(11.00, (float) $line->new_unitmaking);
        $this->assertSame(550.00, (float) $line->new_making, 'derived from the rate, not the amount');
    }

    public function test_a_negative_non_barcode_rate_is_refused(): void
    {
        $itemId = $this->nonBarcodeItem();
        $this->nonBarcodeStock($itemId, 5, 50.000, 8.00);

        $result = W::saveDraft($this->header(), [], [$itemId => ['new_unitmaking' => '-1']], 1);

        $this->assertSame(0, $result['id']);
        $this->assertSame(['N|'.$itemId], $result['invalid']);
    }

    public function test_non_barcode_weight_and_making_can_change_together(): void
    {
        $itemId = $this->nonBarcodeItem();
        $this->nonBarcodeStock($itemId, 5, 50.000, 8.00);

        $line = $this->nbLine(W::saveDraft($this->header(), [], [$itemId => [
            'new_gweight' => '49.000', 'new_unitmaking' => '9.50',
        ]], 1)['id']);

        $this->assertSame(-1.000, (float) $line->weight_difference);
        $this->assertSame(465.50, (float) $line->new_making, '9.50 x 49');
        $this->assertSame(65.50, (float) $line->amount_difference);
        $this->assertSame(round(49.000 * 0.92, 3), (float) $line->new_pweight);
    }

    /** An untouched rate rescales the making with the new weight, as the barcode path does. */
    public function test_an_untouched_non_barcode_rate_rescales_the_making(): void
    {
        $itemId = $this->nonBarcodeItem();
        $this->nonBarcodeStock($itemId, 5, 50.000, 8.00);

        $line = $this->nbLine(W::saveDraft($this->header(), [], [$itemId => ['new_gweight' => '40.000']], 1)['id']);

        $this->assertSame(8.00, (float) $line->new_unitmaking, 'the old rate is kept');
        $this->assertSame(320.00, (float) $line->new_making, '8.00 x 40');
        $this->assertSame(0, (int) $line->making_overridden);
    }

    public function test_an_unchanged_non_barcode_row_creates_no_document(): void
    {
        $itemId = $this->nonBarcodeItem();
        $this->nonBarcodeStock($itemId, 5, 50.000, 8.00);

        $this->assertSame(0, W::saveDraft($this->header(), [], [$itemId => [
            'new_gweight' => '50.000', 'new_unitmaking' => '8.00',
        ]], 1)['id']);
    }

    public function test_non_barcode_differences_are_computed_server_side(): void
    {
        $itemId = $this->nonBarcodeItem();
        $this->nonBarcodeStock($itemId, 5, 50.000, 8.00);

        $line = $this->nbLine(W::saveDraft($this->header(), [], [$itemId => [
            'new_gweight' => '49.000',
            'weight_difference' => '999',
            'amount_difference' => '999',
            'old_amount' => '1',
        ]], 1)['id']);

        $this->assertSame(-1.000, (float) $line->weight_difference);
        $this->assertSame(round(8.00 * 49.000 - 400.00, 2), (float) $line->amount_difference);
    }

    // ----------------------------------------------------------------- posting

    public function test_save_draft_moves_no_non_barcode_stock(): void
    {
        $itemId = $this->nonBarcodeItem();
        $this->nonBarcodeStock($itemId, 5, 50.000, 8.00);

        W::saveDraft($this->header(), [], [$itemId => ['new_gweight' => '49.000', 'new_unitmaking' => '9.50']], 1);

        $agg = $this->nbAgg($itemId);
        $this->assertSame(50.000, round((float) $agg->g, 3));
        $this->assertSame(400.00, round((float) $agg->making, 2));
    }

    /** The rate belongs to the item + branch, not to a row, so every row gets it. */
    public function test_posting_a_non_barcode_line_sets_the_rate_on_every_row(): void
    {
        $itemId = $this->nonBarcodeItem();
        $this->nonBarcodeStock($itemId, 3, 30.000, 8.00);
        $this->nonBarcodeStock($itemId, 2, 20.000, 10.00);

        $draft = W::saveDraft($this->header(), [], [$itemId => ['new_unitmaking' => '9.50']], 1);
        $line = $this->nbLine($draft['id']);

        W::post($draft['id'], 1);

        $agg = $this->nbAgg($itemId);
        $this->assertSame(1, (int) $agg->rates, 'one uniform rate across the pair');
        $this->assertSame(50.000, round((float) $agg->g, 3), 'a making-only post moves no weight');
        $this->assertSame((float) $line->new_making, round((float) $agg->making, 2),
            'SUM(unitmaking * rem_gweight) is exactly what the document promised');
    }

    /**
     * The ordering test. adjustNonBarcodeStock() inserts a third row for the weight delta, and
     * the rate is written AFTER it — so the new row is covered. It fails if the rate UPDATE runs
     * before the delta.
     */
    public function test_a_delta_row_inserted_at_post_time_carries_the_new_rate(): void
    {
        $itemId = $this->nonBarcodeItem();
        $this->nonBarcodeStock($itemId, 3, 30.000, 8.00);
        $this->nonBarcodeStock($itemId, 2, 20.000, 10.00);

        $draft = W::saveDraft($this->header(), [], [$itemId => [
            'new_gweight' => '49.000', 'new_unitmaking' => '9.50',
        ]], 1);
        $line = $this->nbLine($draft['id']);

        W::post($draft['id'], 1);

        $agg = $this->nbAgg($itemId);
        $this->assertSame(3, (int) $agg->n, 'the delta is a third row, never a SET on the others');
        $this->assertSame(1, (int) $agg->rates, 'including the row just inserted');
        $this->assertSame(49.000, round((float) $agg->g, 3));
        $this->assertSame((float) $line->new_pweight, round((float) $agg->p, 3));
        $this->assertSame((float) $line->new_making, round((float) $agg->making, 2));
    }

    /** A making-only post must not litter an all-zero delta row. */
    public function test_a_making_only_non_barcode_post_inserts_no_extra_stock_row(): void
    {
        $itemId = $this->nonBarcodeItem();
        $this->nonBarcodeStock($itemId, 3, 30.000, 8.00);
        $this->nonBarcodeStock($itemId, 2, 20.000, 10.00);

        $draft = W::saveDraft($this->header(), [], [$itemId => ['new_unitmaking' => '9.50']], 1);
        W::post($draft['id'], 1);

        $this->assertSame(2, (int) $this->nbAgg($itemId)->n);
    }

    public function test_posting_twice_does_not_apply_the_non_barcode_difference_twice(): void
    {
        $itemId = $this->nonBarcodeItem();
        $this->nonBarcodeStock($itemId, 5, 50.000, 8.00);

        $draft = W::saveDraft($this->header(), [], [$itemId => ['new_gweight' => '49.000']], 1);
        W::post($draft['id'], 1);
        $again = W::post($draft['id'], 1);

        $this->assertSame('already_posted', $again['status']);
        $this->assertSame(49.000, round((float) $this->nbAgg($itemId)->g, 3));
    }

    /** The rate update must be branch-scoped, or one branch's revaluation re-prices them all. */
    public function test_a_non_barcode_revaluation_does_not_touch_another_branch(): void
    {
        $other = (int) DB::table('tbl_branch')->where('id', '<>', $this->branch)->value('id');
        $this->assertNotNull($other, 'this test needs a second branch');

        $itemId = $this->nonBarcodeItem();
        $this->nonBarcodeStock($itemId, 5, 50.000, 8.00);
        $this->nonBarcodeStock($itemId, 5, 50.000, 8.00, $other);

        $draft = W::saveDraft($this->header(), [], [$itemId => ['new_gweight' => '49.000', 'new_unitmaking' => '9.50']], 1);
        W::post($draft['id'], 1);

        $far = $this->nbAgg($itemId, $other);
        $this->assertSame(50.000, round((float) $far->g, 3), 'the other branch keeps its weight');
        $this->assertSame(400.00, round((float) $far->making, 2), 'and its rate');
    }

    // ----------------------------------------------------------------- staleness

    public function test_a_non_barcode_line_whose_aggregate_weight_moved_since_drafting_is_refused(): void
    {
        $itemId = $this->nonBarcodeItem();
        $this->nonBarcodeStock($itemId, 5, 50.000, 8.00);

        $draft = W::saveDraft($this->header(), [], [$itemId => ['new_unitmaking' => '9.50']], 1);

        // somebody sold 5 g between drafting and approving
        DB::table('tbl_item_nonbarcode')->where('item_id', $itemId)
            ->update(['rem_gweight' => DB::raw('rem_gweight - 5')]);

        $result = W::post($draft['id'], 1);

        $this->assertSame(0, $result['posted']);
        $this->assertSame(['N|'.$itemId], $result['stale']);
        $this->assertSame(8.00, (float) DB::table('tbl_item_nonbarcode')->where('item_id', $itemId)->value('unitmaking'),
            'the rate must not be written against a base that moved');
    }

    /** No rows left means no row to receive the rate — refused rather than silently doing nothing. */
    public function test_a_non_barcode_line_is_stale_when_its_stock_rows_were_deleted(): void
    {
        $itemId = $this->nonBarcodeItem();
        $this->nonBarcodeStock($itemId, 5, 50.000, 8.00);

        $draft = W::saveDraft($this->header(), [], [$itemId => ['new_unitmaking' => '9.50']], 1);

        DB::table('tbl_item_nonbarcode')->where('item_id', $itemId)->delete();

        $result = W::post($draft['id'], 1);

        $this->assertSame(0, $result['posted']);
        $this->assertSame(['N|'.$itemId], $result['stale']);
        $this->assertSame(0, (int) $this->nbAgg($itemId)->n, 'and nothing was created');
    }

    public function test_good_lines_still_post_when_a_non_barcode_line_is_stale(): void
    {
        $barcodeId = $this->barcode();
        $itemId = $this->nonBarcodeItem();
        $this->nonBarcodeStock($itemId, 5, 50.000, 8.00);

        $draft = W::saveDraft(
            $this->header(),
            [$barcodeId => ['new_gweight' => '43.100']],
            [$itemId => ['new_unitmaking' => '9.50']],
            1
        );

        DB::table('tbl_item_nonbarcode')->where('item_id', $itemId)
            ->update(['rem_gweight' => DB::raw('rem_gweight - 5')]);

        $result = W::post($draft['id'], 1);

        $this->assertSame(1, $result['posted'], 'the barcoded line still applies');
        $this->assertSame(['N|'.$itemId], $result['stale']);
        $this->assertSame(43.100, (float) $this->barcodeRow($barcodeId)->gweight);
    }

    // ----------------------------------------------------------------- summary, cap, audit

    public function test_the_header_summary_adds_barcoded_and_non_barcoded_lines_together(): void
    {
        $barcodeId = $this->barcode();
        $itemId = $this->nonBarcodeItem();
        $this->nonBarcodeStock($itemId, 5, 50.000, 8.00);

        $draft = W::saveDraft(
            $this->header(),
            [$barcodeId => ['new_unitmaking' => '9.00']],
            [$itemId => ['new_unitmaking' => '9.50']],
            1
        );

        $doc = DB::table('tbl_metal_revaluation')->where('id', $draft['id'])->first();
        $lines = DB::table('tbl_metal_revaluation_details')->where('revaluation_id', $draft['id'])->get();

        $this->assertSame(2, (int) $doc->line_count);
        $this->assertSame(2, $lines->count());
        $this->assertSame(
            round($lines->sum(fn ($l) => (float) $l->new_making), 2),
            round((float) $doc->new_making, 2),
            'the header total mixes both kinds'
        );
        $this->assertSame(
            round($lines->sum(fn ($l) => (float) $l->amount_difference), 2),
            round((float) $doc->amount_difference, 2)
        );
    }

    public function test_the_row_cap_counts_barcoded_and_non_barcoded_rows_together(): void
    {
        $barcodeRows = array_fill(1, W::MAX_ROWS, ['new_gweight' => '1.000']);
        $itemRows = [1 => ['new_gweight' => '1.000']];

        $result = W::saveDraft($this->header(), $barcodeRows, $itemRows, 1);

        $this->assertTrue($result['over_cap']);
        $this->assertSame(0, $result['id']);
    }

    /** The user's ask, asserted: a non-barcode line now carries a real unit and total making. */
    public function test_the_audit_snapshot_of_a_non_barcode_line_keeps_the_old_rate(): void
    {
        $itemId = $this->nonBarcodeItem();
        $this->nonBarcodeStock($itemId, 5, 50.000, 8.00);

        $draft = W::saveDraft($this->header(), [], [$itemId => ['new_unitmaking' => '9.50']], 1);
        W::post($draft['id'], 1);

        $audit = DB::table('tbl_metal_revaluation_audit')
            ->where('revaluation_id', $draft['id'])->where('action', 'Posted')->first();

        $this->assertNotNull($audit);

        $snapshot = json_decode((string) $audit->snapshot_json, true);
        $line = $snapshot['lines'][0];

        $this->assertSame('Non-barcode', $line['kind']);
        $this->assertSame(8.00, (float) $line['old_unitmaking']);
        $this->assertSame(400.00, (float) $line['old_making']);
        $this->assertSame(9.50, (float) $line['unit_making'], 'no longer zero for non-barcoded stock');
        $this->assertSame(475.00, (float) $line['total_making']);
    }

    // ----------------------------------------------------------------- the classic page

    public function test_the_classic_non_barcode_page_saves_a_draft_and_then_posts_it(): void
    {
        $admin = User::where('role', 1)->firstOrFail();
        $itemId = $this->nonBarcodeItem();
        $this->nonBarcodeStock($itemId, 5, 50.000, 8.00);

        $this->actingAs($admin)->post('/metalrevaluationnonbarcode?branch='.$this->branch, [
            'savemetalrevaluation' => '1',
            'metalrevaluationbranch' => $this->branch,
            'reference' => 'RV-NB-HTTP-1',
            'date' => date('d/m/Y'),
            'description' => 'driven through the real handler',
            'filter_karat' => '22',
            'filter_item_id' => 0,
            'revaluationid' => 0,
            'revalitemid' => [$itemId],
            'revalnbnewgweight' => [''],
            'revalnbnewunitmaking' => ['9.50'],
            'revalnbnewamount' => [''],
            'revalnbreason' => ['Making review'],
        ])->assertRedirect();

        $doc = DB::table('tbl_metal_revaluation')->where('reference', 'RV-NB-HTTP-1')->first();

        $this->assertNotNull($doc, 'the POST should have stored a draft');
        $this->assertSame(W::STATUS_DRAFT, (int) $doc->status);
        $this->assertSame(400.00, round((float) $this->nbAgg($itemId)->making, 2), 'saving must not move stock');

        $line = $this->nbLine((int) $doc->id);
        $this->assertSame(W::KIND_NONBARCODE, (int) $line->barcodeable);
        $this->assertSame(0, (int) $line->item_details_id);
        $this->assertSame('Making review', $line->reason);

        $this->actingAs($admin)->post('/postmetalrevaluation?id='.$doc->id, [
            'postmetalrevaluation' => '1',
            'revaluationid' => $doc->id,
            'date' => date('d/m/Y'),
        ])->assertRedirect();

        $agg = $this->nbAgg($itemId);
        $this->assertSame(475.00, round((float) $agg->making, 2));
        $this->assertSame(9.50, (float) DB::table('tbl_item_nonbarcode')->where('item_id', $itemId)->value('unitmaking'));
    }

    public function test_the_classic_non_barcode_page_ignores_blank_rows(): void
    {
        $admin = User::where('role', 1)->firstOrFail();
        $touched = $this->nonBarcodeItem();
        $untouched = $this->nonBarcodeItem();
        $this->nonBarcodeStock($touched, 5, 50.000, 8.00);
        $this->nonBarcodeStock($untouched, 5, 60.000, 8.00);

        $this->actingAs($admin)->post('/metalrevaluationnonbarcode?branch='.$this->branch, [
            'savemetalrevaluation' => '1',
            'metalrevaluationbranch' => $this->branch,
            'reference' => 'RV-NB-HTTP-2',
            'date' => date('d/m/Y'),
            'revaluationid' => 0,
            'revalitemid' => [$touched, $untouched],
            'revalnbnewgweight' => ['49.000', ''],
            'revalnbnewunitmaking' => ['', ''],
            'revalnbnewamount' => ['', ''],
        ])->assertRedirect();

        $doc = DB::table('tbl_metal_revaluation')->where('reference', 'RV-NB-HTTP-2')->first();

        $this->assertSame(1, (int) $doc->line_count, 'only the typed row becomes a line');
        $this->assertSame($touched, (int) $this->nbLine((int) $doc->id)->item_id);
        $this->assertSame(60.000, round((float) $this->nbAgg($untouched)->g, 3));
    }

    public function test_the_classic_non_barcode_grid_loads_and_carries_its_own_input_family(): void
    {
        $admin = User::where('role', 1)->firstOrFail();
        $itemId = $this->nonBarcodeItem();
        $this->nonBarcodeStock($itemId, 3, 30.000, 8.00);
        $this->nonBarcodeStock($itemId, 2, 20.000, 10.00);

        $html = $this->actingAs($admin)
            ->get('/metalrevaluationnonbarcode?branch='.$this->branch.'&loaded=1')
            ->assertOk()->getContent();

        $this->assertStringContainsString('name="revalitemid[]"', $html);
        $this->assertStringContainsString('name="revalnbnewunitmaking[]"', $html);
        $this->assertStringContainsString('savemetalrevaluation', $html, 'the closing-date flag must be a hidden input');
        $this->assertStringContainsString('2 rows', $html, 'a multi-row aggregate is badged');
        $this->assertStringNotContainsString('name="revalbarcodeid[]"', $html,
            'the barcode input family must never appear on this page');
        $this->assertStringNotContainsString('name="revalnewgweighttag[]"', $html,
            'non-barcoded stock has no printed tag');
    }

    /** The grid only offers stock that is actually on hand. */
    public function test_the_classic_non_barcode_grid_skips_items_with_no_stock(): void
    {
        $admin = User::where('role', 1)->firstOrFail();
        $empty = $this->nonBarcodeItem();
        $this->nonBarcodeStock($empty, 0, 0.000, 0.00);

        $html = $this->actingAs($admin)
            ->get('/metalrevaluationnonbarcode?branch='.$this->branch.'&loaded=1')
            ->assertOk()->getContent();

        // the grid's own hidden input, not a bare value="id" — the Item code filter lists every
        // non-barcodeable item, stock or no stock, so its <option> carries that id too
        $this->assertStringNotContainsString('name="revalitemid[]" value="'.$empty.'"', $html);
    }

    public function test_editing_a_draft_prefills_its_non_barcode_lines(): void
    {
        $admin = User::where('role', 1)->firstOrFail();
        $itemId = $this->nonBarcodeItem();
        $this->nonBarcodeStock($itemId, 5, 50.000, 8.00);

        $draft = W::saveDraft(
            ['reference' => 'RV-NB-EDIT', 'date' => date('Y-m-d'), 'branch' => $this->branch, 'description' => ''],
            [], [$itemId => ['new_unitmaking' => '9.50']], 1
        );

        $html = $this->actingAs($admin)
            ->get('/metalrevaluationnonbarcode?id='.$draft['id'])
            ->assertOk()->getContent();

        $this->assertStringContainsString('Draft #'.$draft['id'], $html);
        $this->assertStringContainsString('value="9.5"', $html, 'the typed rate comes back into the grid');
    }

    public function test_the_classic_non_barcode_page_renders_with_no_branch_in_the_query(): void
    {
        $admin = User::where('role', 1)->firstOrFail();

        $html = $this->actingAs($admin)->get('/metalrevaluationnonbarcode')->assertOk()->getContent();

        $this->assertStringContainsString('choosebranchmodal', $html);
        $this->assertStringNotContainsString('name="revalitemid[]"', $html);
    }

    /** A mixed-kind document has to read correctly on the shared view and print pages. */
    public function test_the_view_and_report_pages_render_a_non_barcode_document(): void
    {
        $admin = User::where('role', 1)->firstOrFail();
        $itemId = $this->nonBarcodeItem();
        $this->nonBarcodeStock($itemId, 5, 50.000, 8.00);

        $draft = W::saveDraft($this->header(), [], [$itemId => ['new_unitmaking' => '9.50']], 1);

        foreach (['/viewmetalrevaluation?id=', '/metalrevaluationreport?id='] as $url) {
            $html = $this->actingAs($admin)->get($url.$draft['id'])->assertOk()->getContent();
            $this->assertStringContainsString('Non-barcode', $html, $url.' must name the kind');
        }
    }

    /** Both view pages print through the report sheet, for a draft and for a posted document. */
    public function test_the_view_pages_have_a_print_button_that_opens_the_report(): void
    {
        $admin = User::where('role', 1)->firstOrFail();
        $draft = W::saveDraft($this->header(), [$this->barcode() => ['new_gweight' => '43.100']], [], 1);
        $reportUrl = url('/metalrevaluationreport?id='.$draft['id']);

        $this->actingAs($admin);

        foreach ([false, true] as $posted) {
            if ($posted) {
                W::post($draft['id'], 1);
            }

            Livewire::test(ViewMetalRevaluation::class, ['record' => $draft['id']])
                ->assertActionVisible('print')
                ->assertActionHasLabel('print', 'Print')
                // the panel prints through its own sheet (/admin/print/metal-revaluation/{id})
                ->assertActionHasUrl('print', route('admin.print.metal-revaluation', ['id' => $draft['id']]))
                ->assertActionShouldOpenUrlInNewTab('print');

            $this->get('/viewmetalrevaluation?id='.$draft['id'])
                ->assertOk()
                ->assertSee($reportUrl, false)
                ->assertSee('</i> Print', false);

            $this->get($reportUrl)
                ->assertOk()
                ->assertSee('window.print()', false)
                ->assertSee('A4 landscape', false)
                ->assertSee('New Pure Weight')
                ->assertSee($posted ? 'Posted' : 'Draft');
        }
    }

    // ----------------------------------------------------------------- the report helper

    public function test_the_non_barcode_making_rate_helper_is_the_weighted_average(): void
    {
        $itemId = $this->nonBarcodeItem();
        $this->nonBarcodeStock($itemId, 3, 30.000, 8.00);
        $this->nonBarcodeStock($itemId, 2, 20.000, 10.00);

        $this->assertSame(8.80, round(fetchnonbarcodemakingrate($itemId, $this->branch), 2));
        $this->assertSame(8.80, round(fetchnonbarcodemakingrate($itemId, 'branch'), 2),
            'the all-branches sentinel');
        $this->assertSame(0.0, fetchnonbarcodemakingrate($this->nonBarcodeItem(), $this->branch),
            'no stock means no rate, which is what the reports printed before this existed');
    }

    /** A stock IN blends; a stock OUT leaves the rate alone. The whole Phase-3 rule in one test. */
    public function test_a_stock_in_blends_the_rate_and_a_stock_out_leaves_it_alone(): void
    {
        $itemId = $this->nonBarcodeItem();
        $this->nonBarcodeStock($itemId, 5, 50.000, 8.00);

        // 50 g at 8.00 (=400) plus 50 g at 12.00 (=600) is 100 g worth 1000, a rate of 10.00
        nonbarcode_blend_rate($itemId, $this->branch, 50.000, 12.00);
        DB::table('tbl_item_nonbarcode')->where('item_id', $itemId)
            ->update(['rem_gweight' => DB::raw('rem_gweight + 50')]);

        $agg = $this->nbAgg($itemId);
        $this->assertSame(10.00, round((float) $agg->making / (float) $agg->g, 2));
        $this->assertSame(1000.00, round((float) $agg->making, 2));

        // a zero-weight arrival is a no-op rather than a division by nothing
        nonbarcode_blend_rate($itemId, $this->branch, 0.0, 99.00);
        $this->assertSame(10.00, round((float) DB::table('tbl_item_nonbarcode')->where('item_id', $itemId)->value('unitmaking'), 2));
    }

    // ----------------------------------------------------------------- the panel page

    public function test_the_panel_non_barcode_page_loads_stock_and_saves_a_draft(): void
    {
        $admin = User::where('role', 1)->firstOrFail();
        $itemId = $this->nonBarcodeItem();
        $this->nonBarcodeStock($itemId, 3, 30.000, 8.00);
        $this->nonBarcodeStock($itemId, 2, 20.000, 10.00);

        $page = Livewire::actingAs($admin)
            ->test(CreateNonBarcodeRevaluation::class, ['branch' => $this->branch])
            ->set('data.branch', $this->branch)
            ->set('data.date', date('Y-m-d'))
            ->set('data.reference', 'RV-NB-PANEL-1')
            ->call('load');

        $rows = $page->instance()->loadedRows();
        $ours = array_values(array_filter($rows, fn ($r) => (int) $r->id === $itemId));

        $this->assertCount(1, $ours, 'the aggregate is one row, not one per balance row');
        $this->assertSame(50.000, round((float) $ours[0]->gweight, 3));
        $this->assertSame(8.80, round((float) $ours[0]->unitmaking, 2), 'the weighted average');
        $this->assertSame(440.00, round((float) $ours[0]->making, 2));
        $this->assertSame(2, (int) $ours[0]->stock_rows);

        $page->set('rows.'.$itemId.'.new_unitmaking', '9.50')->call('save');

        $doc = DB::table('tbl_metal_revaluation')->where('reference', 'RV-NB-PANEL-1')->first();

        $this->assertNotNull($doc);
        $this->assertSame(1, (int) $doc->line_count);
        $this->assertSame(W::KIND_NONBARCODE, (int) $this->nbLine((int) $doc->id)->barcodeable);
        $this->assertSame(440.00, round((float) $this->nbAgg($itemId)->making, 2), 'saving moves no stock');
    }

    public function test_the_panel_non_barcode_page_ignores_untouched_rows(): void
    {
        $admin = User::where('role', 1)->firstOrFail();
        $itemId = $this->nonBarcodeItem();
        $this->nonBarcodeStock($itemId, 5, 50.000, 8.00);

        Livewire::actingAs($admin)
            ->test(CreateNonBarcodeRevaluation::class, ['branch' => $this->branch])
            ->set('data.branch', $this->branch)
            ->set('data.date', date('Y-m-d'))
            ->set('data.reference', 'RV-NB-PANEL-2')
            ->call('load')
            ->call('save');

        $this->assertNull(DB::table('tbl_metal_revaluation')->where('reference', 'RV-NB-PANEL-2')->first());
    }

    /**
     * The bulk tool's one non-barcode-specific wrinkle: these items start at a rate of 0, and a
     * percentage of 0 is 0 — so a first rate has to be set with a fixed figure.
     */
    public function test_the_panel_non_barcode_bulk_tool_needs_a_fixed_figure_at_a_zero_rate(): void
    {
        $admin = User::where('role', 1)->firstOrFail();
        $itemId = $this->nonBarcodeItem();
        $this->nonBarcodeStock($itemId, 5, 50.000, 0.00);

        $page = Livewire::actingAs($admin)
            ->test(CreateNonBarcodeRevaluation::class, ['branch' => $this->branch])
            ->set('data.branch', $this->branch)
            ->set('data.date', date('Y-m-d'))
            ->call('load');

        $page->set('bulkMode', W::BULK_PERCENT)->set('bulkValue', '10')
            ->set('bulkScope', 'visible')->call('applyBulk')
            ->assertSet('rows.'.$itemId.'.new_unitmaking', '0.00');

        $page->set('bulkMode', W::BULK_FIXED)->set('bulkBasis', W::BASIS_PER_GRAM)
            ->set('bulkValue', '8.50')->call('applyBulk')
            ->assertSet('rows.'.$itemId.'.new_unitmaking', '8.50')
            ->assertSet('rows.'.$itemId.'.new_amount', '425.00');
    }

    /** The rate is taken from stock, not from the cell, so Apply twice is not compounded. */
    public function test_applying_the_panel_non_barcode_bulk_tool_twice_is_not_compounded(): void
    {
        $admin = User::where('role', 1)->firstOrFail();
        $itemId = $this->nonBarcodeItem();
        $this->nonBarcodeStock($itemId, 5, 50.000, 10.00);

        Livewire::actingAs($admin)
            ->test(CreateNonBarcodeRevaluation::class, ['branch' => $this->branch])
            ->set('data.branch', $this->branch)
            ->set('data.date', date('Y-m-d'))
            ->call('load')
            ->set('bulkMode', W::BULK_PERCENT)->set('bulkValue', '10')
            ->set('bulkScope', 'visible')
            ->call('applyBulk')
            ->call('applyBulk')
            ->assertSet('rows.'.$itemId.'.new_unitmaking', '11.00');
    }

    public function test_the_panel_non_barcode_search_filters_the_loaded_items(): void
    {
        $admin = User::where('role', 1)->firstOrFail();
        $mine = $this->nonBarcodeItem();
        $this->nonBarcodeStock($mine, 5, 50.000, 8.00);

        $code = (string) DB::table('tbl_item')->where('id', $mine)->value('item_code');

        $page = Livewire::actingAs($admin)
            ->test(CreateNonBarcodeRevaluation::class, ['branch' => $this->branch])
            ->set('data.branch', $this->branch)
            ->set('data.date', date('Y-m-d'))
            ->call('load')
            ->set('search', $code);

        $visible = $page->instance()->visibleRows();

        $this->assertCount(1, $visible);
        $this->assertSame($mine, (int) $visible[0]->id);

        $page->call('tickAllShown');
        $this->assertSame(1, $page->instance()->selectedCount(), 'tick-all respects the search');
    }

    /** The panel page must render with no ?branch= — the barcode twin once died on exactly this. */
    public function test_the_panel_non_barcode_page_renders_with_no_branch_in_the_query(): void
    {
        $admin = User::where('role', 1)->firstOrFail();

        Livewire::actingAs($admin)->test(CreateNonBarcodeRevaluation::class)->assertOk();
    }

    // ----------------------------------------------------------------- a rate is never negative

    /**
     * A making rate can never be negative — the writer refuses a typed one and bulkRate() clamps —
     * so a document line carrying a negative making must not be able to drive stock making
     * negative. This is not hypothetical: the development database has a purchase line with
     * unitmaking = -496, which would otherwise subtract 49,600 of making from the balance sheet.
     */
    public function test_a_negative_incoming_rate_cannot_make_the_stored_rate_negative(): void
    {
        $itemId = $this->nonBarcodeItem();
        $this->nonBarcodeStock($itemId, 5, 50.000, 8.00);

        ExchangeMath::adjustNonBarcodeStock($itemId, $this->branch, 5, 50.000, 46.000, -496.00);

        $this->assertSame(0.0, (float) DB::table('tbl_item_nonbarcode')
            ->where('item_id', $itemId)->value('unitmaking'));
        $this->assertSame(0.0, round((float) $this->nbAgg($itemId)->making, 2));
    }

    /** A blend that would land just below zero is clamped, not stored. */
    public function test_a_blend_that_would_go_negative_is_clamped(): void
    {
        $itemId = $this->nonBarcodeItem();
        $this->nonBarcodeStock($itemId, 5, 50.000, 2.00);

        // (2.00 x 50 + 50 x -10.00) / 100 = -4.00
        ExchangeMath::adjustNonBarcodeStock($itemId, $this->branch, 5, 50.000, 46.000, -10.00);

        $this->assertSame(0.0, (float) DB::table('tbl_item_nonbarcode')
            ->where('item_id', $itemId)->value('unitmaking'));
    }

    /** The clamp must not disturb an ordinary blend. */
    public function test_a_legitimate_blend_is_unaffected_by_the_clamp(): void
    {
        $itemId = $this->nonBarcodeItem();
        $this->nonBarcodeStock($itemId, 5, 50.000, 8.00);

        // (8.00 x 50 + 50 x 12.00) / 100 = 10.00
        ExchangeMath::adjustNonBarcodeStock($itemId, $this->branch, 5, 50.000, 46.000, 12.00);

        $this->assertSame(10.00, round((float) DB::table('tbl_item_nonbarcode')
            ->where('item_id', $itemId)->value('unitmaking'), 2));
    }

    /** The read side is guarded too, so a rate already on disk cannot poison a report. */
    public function test_the_making_rate_helper_never_reports_a_negative_rate(): void
    {
        $negativeRate = $this->nonBarcodeItem();
        $this->nonBarcodeStock($negativeRate, 1, 100.000, -496.00);

        $this->assertSame(0.0, fetchnonbarcodemakingrate($negativeRate, $this->branch));

        // a negative aggregate weight would otherwise flip the sign of a perfectly good rate
        $negativeWeight = $this->nonBarcodeItem();
        $this->nonBarcodeStock($negativeWeight, -1, -10.000, 8.00);

        $this->assertSame(0.0, fetchnonbarcodemakingrate($negativeWeight, $this->branch));
    }

    /**
     * The audit log and its red/green diff must read a non-barcoded line too. The diff is shared
     * with the invoice audit, so a missing key there shows up as a broken page rather than an
     * exception in the writer.
     */
    public function test_the_audit_log_pages_render_a_non_barcode_document(): void
    {
        $admin = User::where('role', 1)->firstOrFail();
        $itemId = $this->nonBarcodeItem();
        $this->nonBarcodeStock($itemId, 5, 50.000, 8.00);

        $draft = W::saveDraft($this->header(), [], [$itemId => ['new_unitmaking' => '9.50']], 1);

        // edit it, so the diff has a before AND an after to render
        W::saveDraft($this->header(), [], [$itemId => ['new_unitmaking' => '10.50']], 1, $draft['id']);
        W::post($draft['id'], 1);

        $this->actingAs($admin)->get('/metalrevaluationaudit')->assertOk();

        $events = DB::table('tbl_metal_revaluation_audit')
            ->where('revaluation_id', $draft['id'])->orderBy('id')->get();

        $this->assertSame(['Added', 'Edited', 'Posted'], $events->pluck('action')->all());

        // the detail page keys on the AUDIT ROW's id, not the document's
        $edited = $events->firstWhere('action', 'Edited');

        $html = $this->actingAs($admin)
            ->get('/metalrevaluationauditdetail?id='.$edited->id)
            ->assertOk()->getContent();

        $this->assertStringContainsString('Non-barcode', $html, 'the line must name its kind');
    }
}

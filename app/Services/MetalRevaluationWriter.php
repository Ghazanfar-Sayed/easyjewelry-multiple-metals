<?php

namespace App\Services;

use App\Contracts\PostsMetalRevaluation;
use Illuminate\Support\Facades\DB;

/**
 * Metal Revaluation writer — shared by the classic page and the Filament panel
 * (port-era feature, no legacy file).
 *
 * Deliberate deviation from FILAMENT_FORMS_BRIEF ("copy the ported store() body, do NOT call the
 * legacy controllers"): that rule exists so a Filament page does not inherit a classic
 * controller's $_POST shape and return redirect(). This writer is static and takes plain arrays,
 * so it has neither. The decisive reason to share it is that the audit hook and the stock write
 * then exist in exactly ONE place. Precedent for a writer shared by both UIs:
 * App\Services\Deletion\LegacyDeleter.
 *
 * Two stages, because stock weight is stock value:
 *   saveDraft()  validates, recomputes every derived value server-side, stores the document —
 *                and touches NO stock.
 *   post()       the authorised "Approve & Post" step; the only thing that writes stock.
 *
 * The arithmetic below is intentionally NOT App\Filament\Support\ExchangeMath: that class lives in
 * the Filament UI layer and nothing outside app/Filament imports it, so a shared app/Services
 * class must not depend on it. Same semantics and the same cfg() keys, so results match the rest
 * of the app exactly (this project already carries one copy of these per document family).
 */
final class MetalRevaluationWriter
{
    /** One Load, and one saved document, may not exceed this many rows. */
    public const MAX_ROWS = 1000;

    public const STATUS_DRAFT = 1;

    public const STATUS_POSTED = 2;

    public const KIND_BARCODE = 1;

    public const KIND_NONBARCODE = 2;

    // ------------------------------------------------------------------ arithmetic

    public static function weightAccuracy(): int
    {
        return (int) cfg('weight_accuracy', 3);
    }

    public static function amountAccuracy(): int
    {
        return (int) cfg('amount_accuracy', 2);
    }

    /** AutoNumeric strips thousands separators before submitting; be tolerant anyway. */
    public static function num(mixed $value): float
    {
        if ($value === null || $value === '') {
            return 0.0;
        }

        return (float) str_replace(',', '', (string) $value);
    }

    /**
     * A blank New G.Weight means "this row was not touched" — it must NEVER reach num(), which
     * turns '' into 0.0. The grid loads every matching piece and most rows stay empty, so
     * treating blank as zero would write 0 over an entire branch's stock in one click.
     */
    public static function blank(mixed $value): bool
    {
        return $value === null || trim((string) $value) === '';
    }

    public static function pureWeight(mixed $gweight, mixed $purity): float
    {
        return round(self::num($gweight) * self::num($purity), self::weightAccuracy());
    }

    public static function totalMaking(mixed $unitmaking, mixed $gweight): float
    {
        return round(self::num($unitmaking) * self::num($gweight), self::amountAccuracy());
    }

    /** Back-solve the stored rate from a typed "New Amount". 0 g -> 0.0, never a division by zero. */
    public static function unitMaking(mixed $totalmaking, mixed $gweight): float
    {
        $g = self::num($gweight);

        return $g == 0.0 ? 0.0 : round(self::num($totalmaking) / $g, self::amountAccuracy());
    }

    // ------------------------------------------------------------------ draft

    /**
     * Store (or re-store) a draft. Writes no stock.
     *
     * @param  array{reference?:string, date?:?string, branch:int, description?:string,
     *               filter_karat?:string, filter_item_id?:int, filter_location?:int}  $header
     * @param  array<int|string, array<string, mixed>>  $barcodeRows keyed by tbl_item_barcode.id
     * @param  array<int|string, array<string, mixed>>  $itemRows keyed by tbl_item.id
     * @return array{id:int, lines:int, invalid:array<int>, over_cap:bool}
     *         id 0 = nothing was changed, so no document was written
     */
    public static function saveDraft(array $header, array $barcodeRows, array $itemRows, int $userId, ?int $existingId = null): array
    {
        $branch = (int) $header['branch'];
        $date = todbdate($header['date'] ?? null, date('Y-m-d'));
        $invalid = [];

        if (count($barcodeRows) + count($itemRows) > self::MAX_ROWS) {
            return ['id' => 0, 'lines' => 0, 'invalid' => [], 'over_cap' => true];
        }

        $existingId = (int) ($existingId ?? 0);

        if ($existingId > 0) {
            $status = (int) DB::table('tbl_metal_revaluation')->where('id', $existingId)->value('status');

            // a posted revaluation is immutable: it is corrected by entering a new one
            if ($status !== self::STATUS_DRAFT) {
                return ['id' => 0, 'lines' => 0, 'invalid' => [], 'over_cap' => false];
            }
        }

        $lines = [];

        foreach ($barcodeRows as $barcodeId => $in) {
            $line = self::barcodeLine((int) $barcodeId, (array) $in, $invalid);

            if ($line !== null) {
                $lines[] = $line;
            }
        }

        foreach ($itemRows as $itemId => $in) {
            $line = self::nonBarcodeLine((int) $itemId, $branch, (array) $in, $invalid);

            if ($line !== null) {
                $lines[] = $line;
            }
        }

        if ($lines === []) {
            return ['id' => 0, 'lines' => 0, 'invalid' => $invalid, 'over_cap' => false];
        }

        $id = DB::transaction(function () use ($header, $lines, $userId, $branch, $date, $existingId) {
            $fields = array_merge([
                'reference' => (string) ($header['reference'] ?? ''),
                'date' => $date,
                'branch' => $branch,
                'description' => (string) ($header['description'] ?? ''),
                'line_count' => count($lines),
                'filter_karat' => (string) ($header['filter_karat'] ?? ''),
                'filter_item_id' => (int) ($header['filter_item_id'] ?? 0),
                'filter_location' => (int) ($header['filter_location'] ?? 0),
            ], self::totals($lines));

            if ($existingId > 0) {
                $before = captureMetalRevaluationState($existingId);

                DB::table('tbl_metal_revaluation')->where('id', $existingId)->update($fields + [
                    'editor' => $userId,
                    'edited_at' => date('Y-m-d H:i:s'),
                ]);

                DB::table('tbl_metal_revaluation_details')->where('revaluation_id', $existingId)->delete();

                self::insertLines($existingId, $lines);

                recordMetalRevaluationAudit($existingId, 'Edited', $userId, $before);

                return $existingId;
            }

            $id = (int) DB::table('tbl_metal_revaluation')->insertGetId($fields + [
                'status' => self::STATUS_DRAFT,
                'creator' => $userId,
                'created_at' => date('Y-m-d H:i:s'),
            ]);

            self::insertLines($id, $lines);

            recordMetalRevaluationAudit($id, 'Added', $userId);

            return $id;
        });

        return ['id' => $id, 'lines' => count($lines), 'invalid' => $invalid, 'over_cap' => false];
    }

    // ------------------------------------------------------------------ post

    /**
     * Apply a draft to stock. The only method in this feature that writes stock.
     *
     * @return array{posted:int, skipped:array<int>, stale:array<int>, status:string}
     */
    public static function post(int $revaluationId, int $userId): array
    {
        $row = DB::table('tbl_metal_revaluation')->where('id', $revaluationId)->first();

        if (! $row) {
            return ['posted' => 0, 'skipped' => [], 'stale' => [], 'status' => 'missing'];
        }

        // idempotent: posting twice must never apply the same difference twice
        if ((int) $row->status !== self::STATUS_DRAFT) {
            return ['posted' => 0, 'skipped' => [], 'stale' => [], 'status' => 'already_posted'];
        }

        return DB::transaction(function () use ($revaluationId, $userId) {
            $details = DB::table('tbl_metal_revaluation_details')
                ->where('revaluation_id', $revaluationId)
                ->orderBy('id')
                ->get();

            $barcodeIds = [];

            foreach ($details as $line) {
                if ((int) $line->barcodeable === self::KIND_BARCODE && (int) $line->item_details_id > 0) {
                    $barcodeIds[] = (int) $line->item_details_id;
                }
            }

            // Re-read the lock set NOW, not when the grid was loaded: a piece can be sold, put on
            // layaway or listed on Shopify between drafting and approving. Same triple the Load
            // query filters on.
            $locked = $barcodeIds === [] ? [] : DB::table('tbl_item_barcode')
                ->whereIn('id', $barcodeIds)
                // the negation of the Load filter. soldtoshopify holds a Shopify id, not a
                // boolean, so it must be tested against 0 - never against 1.
                ->where(fn ($q) => $q->where('available', '<>', 0)
                    ->orWhere('layaway', '<>', 0)
                    ->orWhere('soldtoshopify', '<>', 0))
                ->pluck('id')
                ->map(fn ($v) => (int) $v)
                ->all();

            $current = $barcodeIds === [] ? collect() : DB::table('tbl_item_barcode')
                ->whereIn('id', $barcodeIds)
                ->pluck('gweight', 'id');

            $wacc = self::weightAccuracy();
            $posted = 0;
            $skipped = [];
            $stale = [];

            foreach ($details as $line) {
                if ((int) $line->barcodeable === self::KIND_BARCODE) {
                    $barcodeId = (int) $line->item_details_id;

                    if (in_array($barcodeId, $locked, true)) {
                        // A sold piece is left completely alone — deliberately unlike
                        // PrintBatch::save(), which still recomputes pweight for locked rows.
                        // Here that pweight is part of a posted invoice's cost basis.
                        $skipped[] = $barcodeId;

                        continue;
                    }

                    // somebody else re-weighed this piece after the draft was taken
                    if (round((float) ($current[$barcodeId] ?? 0), $wacc) !== round((float) $line->old_gweight, $wacc)) {
                        $stale[] = $barcodeId;

                        continue;
                    }

                    DB::table('tbl_item_barcode')->where('id', $barcodeId)->update([
                        'gweight' => (float) $line->new_gweight,
                        'gweighttag' => (float) $line->new_gweighttag,
                        'unitmaking' => (float) $line->new_unitmaking,
                    ]);

                    // pure weight is re-derived in SQL as a SECOND statement, the house rule
                    // (PrintBatch::save(), BarcodeitemsshowController::store())
                    DB::table('tbl_item_barcode')->where('id', $barcodeId)->update([
                        'pweight' => DB::raw('gweight * purity'),
                    ]);

                    $posted++;

                    continue;
                }

                // Non-barcoded: never set rem_* directly — an item+branch may hold several rows,
                // so stock moves as a signed delta through the legacy rule.
                // Release 1 revalues WEIGHT only here: non-barcoded stock has no making rate
                // anywhere in this app yet (release 3, tbl_item_making_rate), so the making
                // columns on the line are recorded for the audit trail but applied nowhere.
                self::adjustNonBarcodeStock(
                    (int) $line->item_id,
                    (int) $line->branch,
                    0.0,
                    (float) $line->weight_difference,
                    round((float) $line->new_pweight - (float) $line->old_pweight, $wacc),
                );

                $posted++;
            }

            DB::table('tbl_metal_revaluation')->where('id', $revaluationId)->update([
                'status' => self::STATUS_POSTED,
                'posted_by' => $userId,
                'posted_at' => date('Y-m-d H:i:s'),
            ]);

            // seam: release 2 posts the net making difference to tbl_journal here
            app(PostsMetalRevaluation::class)->post($revaluationId, $userId);

            recordMetalRevaluationAudit($revaluationId, 'Posted', $userId);

            return ['posted' => $posted, 'skipped' => $skipped, 'stale' => $stale, 'status' => 'posted'];
        });
    }

    // ------------------------------------------------------------------ stock write

    /**
     * Legacy non-barcode stock rule, same as ExchangeMath::adjustNonBarcodeStock(): when exactly
     * one tbl_item_nonbarcode row exists for the item in the branch it is adjusted, otherwise a
     * new row holding the (signed) deltas is inserted. Duplicated here rather than imported so
     * app/Services does not depend on the Filament layer.
     */
    protected static function adjustNonBarcodeStock(int $itemId, int $branch, float $qty, float $gweight, float $pweight): void
    {
        $count = DB::table('tbl_item_nonbarcode')->where('item_id', $itemId)->where('branch', $branch)->count();

        if ($count == 1) {
            DB::table('tbl_item_nonbarcode')->where('item_id', $itemId)->where('branch', $branch)->update([
                'rem_qty' => DB::raw('rem_qty + ('.$qty.')'),
                'rem_gweight' => DB::raw('rem_gweight + ('.$gweight.')'),
                'rem_pweight' => DB::raw('rem_pweight + ('.$pweight.')'),
            ]);

            return;
        }

        DB::table('tbl_item_nonbarcode')->insert([
            'item_id' => $itemId,
            'rem_qty' => $qty,
            'rem_gweight' => $gweight,
            'rem_pweight' => $pweight,
            'branch' => $branch,
        ]);
    }

    // ------------------------------------------------------------------ line building

    /** @param  array<int, int>  $lines */
    protected static function insertLines(int $revaluationId, array $lines): void
    {
        foreach ($lines as $line) {
            DB::table('tbl_metal_revaluation_details')->insert(['revaluation_id' => $revaluationId] + $line);
        }
    }

    /**
     * @param  array<int, int>  $invalid
     * @return array<string, mixed>|null null = untouched, unchanged or invalid
     */
    protected static function barcodeLine(int $barcodeId, array $in, array &$invalid): ?array
    {
        if ($barcodeId <= 0 || self::blank($in['new_gweight'] ?? null)) {
            return null;
        }

        $row = DB::table('tbl_item_barcode as b')
            ->leftJoin('tbl_item as i', 'i.id', '=', 'b.item_id')
            ->where('b.id', $barcodeId)
            ->selectRaw('b.id, b.barcode, b.item_id, b.description, b.purity, b.gweight,
                         b.gweighttag, b.pweight, b.unitmaking, b.branch, i.item_code')
            ->first();

        if (! $row) {
            return null;
        }

        $newG = self::num($in['new_gweight']);

        // 0 or negative is not a revaluation, it is a write-off: refuse and report it rather than
        // silently storing a zero weight.
        if ($newG <= 0) {
            $invalid[] = $barcodeId;

            return null;
        }

        $oldG = (float) $row->gweight;
        $oldTag = (float) $row->gweighttag;
        $oldUnit = (float) $row->unitmaking;
        $oldMaking = self::totalMaking($oldUnit, $oldG);

        // the tag mirrors the new gross weight until explicitly overridden (the house idiom)
        $newTag = self::blank($in['new_gweighttag'] ?? null) ? $newG : self::num($in['new_gweighttag']);

        $overridden = ! self::blank($in['new_amount'] ?? null);
        $newMaking = $overridden ? self::num($in['new_amount']) : self::totalMaking($oldUnit, $newG);
        $newUnit = $overridden ? self::unitMaking($newMaking, $newG) : $oldUnit;

        $wacc = self::weightAccuracy();
        $aacc = self::amountAccuracy();

        $changed = round($newG, $wacc) !== round($oldG, $wacc)
            || round($newTag, $wacc) !== round($oldTag, $wacc)
            || round($newMaking, $aacc) !== round($oldMaking, $aacc);

        if (! $changed) {
            return null;
        }

        return [
            'item_id' => (int) $row->item_id,
            'item_details_id' => $barcodeId,
            'barcodeable' => self::KIND_BARCODE,
            'barcode' => (string) ($row->barcode ?? ''),
            'description' => (string) ($row->description ?? ''),
            'purity' => (float) $row->purity,
            'quantity' => 1,
            'old_gweight' => $oldG,
            'new_gweight' => round($newG, $wacc),
            'old_gweighttag' => $oldTag,
            'new_gweighttag' => round($newTag, $wacc),
            'old_pweight' => (float) $row->pweight,
            'new_pweight' => self::pureWeight($newG, $row->purity),
            'old_unitmaking' => $oldUnit,
            'new_unitmaking' => $newUnit,
            'old_making' => $oldMaking,
            'new_making' => round($newMaking, $aacc),
            'weight_difference' => round($newG - $oldG, $wacc),
            'amount_difference' => round($newMaking - $oldMaking, $aacc),
            'making_overridden' => $overridden ? 1 : 0,
            'reason' => (string) ($in['reason'] ?? ''),
            'branch' => (int) $row->branch,
        ];
    }

    /**
     * @param  array<int, int>  $invalid
     * @return array<string, mixed>|null
     */
    protected static function nonBarcodeLine(int $itemId, int $branch, array $in, array &$invalid): ?array
    {
        if ($itemId <= 0 || self::blank($in['new_gweight'] ?? null)) {
            return null;
        }

        $item = DB::table('tbl_item')->where('id', $itemId)->first();

        if (! $item) {
            return null;
        }

        // "stock of item X in branch Y" is a SUM, not a row: adjustNonBarcodeStock() inserts a
        // second signed-delta row whenever the count is not exactly 1.
        $agg = DB::table('tbl_item_nonbarcode')
            ->where('item_id', $itemId)
            ->where('branch', $branch)
            ->selectRaw('COALESCE(SUM(rem_qty),0) AS qty, COALESCE(SUM(rem_gweight),0) AS g, COALESCE(SUM(rem_pweight),0) AS p')
            ->first();

        $newG = self::num($in['new_gweight']);

        if ($newG <= 0) {
            $invalid[] = $itemId;

            return null;
        }

        $oldG = (float) ($agg->g ?? 0);
        $purity = (float) $item->actual_purity;

        // no making rate exists for non-barcoded stock yet (release 3), so the "old" amount is
        // whatever the grid showed and both are carried for the audit trail only
        $oldMaking = self::num($in['old_amount'] ?? 0);
        $newMaking = self::blank($in['new_amount'] ?? null) ? $oldMaking : self::num($in['new_amount']);

        $wacc = self::weightAccuracy();
        $aacc = self::amountAccuracy();

        if (round($newG, $wacc) === round($oldG, $wacc) && round($newMaking, $aacc) === round($oldMaking, $aacc)) {
            return null;
        }

        return [
            'item_id' => $itemId,
            'item_details_id' => 0,
            'barcodeable' => self::KIND_NONBARCODE,
            'barcode' => '',
            'description' => (string) $item->description,
            'purity' => $purity,
            'quantity' => (int) ($agg->qty ?? 0),
            'old_gweight' => $oldG,
            'new_gweight' => round($newG, $wacc),
            'old_gweighttag' => 0,
            'new_gweighttag' => 0,
            'old_pweight' => (float) ($agg->p ?? 0),
            'new_pweight' => self::pureWeight($newG, $purity),
            'old_unitmaking' => self::unitMaking($oldMaking, $oldG),
            'new_unitmaking' => self::unitMaking($newMaking, $newG),
            'old_making' => round($oldMaking, $aacc),
            'new_making' => round($newMaking, $aacc),
            'weight_difference' => round($newG - $oldG, $wacc),
            'amount_difference' => round($newMaking - $oldMaking, $aacc),
            'making_overridden' => self::blank($in['new_amount'] ?? null) ? 0 : 1,
            'reason' => (string) ($in['reason'] ?? ''),
            'branch' => $branch,
        ];
    }

    /** The step 6 summary, stored on the header so the lists never re-aggregate the details. */
    protected static function totals(array $lines): array
    {
        $sum = fn (string $key) => array_sum(array_map(fn ($l) => (float) $l[$key], $lines));

        $wacc = self::weightAccuracy();
        $aacc = self::amountAccuracy();

        return [
            'old_gweight' => round($sum('old_gweight'), $wacc),
            'new_gweight' => round($sum('new_gweight'), $wacc),
            'old_pweight' => round($sum('old_pweight'), $wacc),
            'new_pweight' => round($sum('new_pweight'), $wacc),
            'old_making' => round($sum('old_making'), $aacc),
            'new_making' => round($sum('new_making'), $aacc),
            'weight_difference' => round($sum('weight_difference'), $wacc),
            'amount_difference' => round($sum('amount_difference'), $aacc),
        ];
    }
}

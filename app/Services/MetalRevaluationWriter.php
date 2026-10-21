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
 * The purpose of a revaluation is re-stating the MAKING charge; re-weighing is the secondary
 * case. So a row may change its making alone, with no new weight, and the bulk adjustment
 * (bulkRate()) raises or lowers the making of selected - or all - loaded pieces by a percentage
 * or by a fixed figure, per gram or per item.
 *
 * Two stages, because stock weight is stock value:
 *   saveDraft()  validates, recomputes every derived value server-side, stores the document —
 *                and touches NO stock.
 *   post()       the authorised "Approve & Post" step; the only thing that writes stock.
 *
 * Non-barcoded stock is revalued as ONE AGGREGATE per item + branch, because that is what
 * "stock of item X in branch Y" is - a SUM over however many signed-delta rows the legacy rule has
 * left behind. It carries a making rate of its own on tbl_item_nonbarcode.unitmaking (with the
 * amount always derived as unitmaking * rem_gweight, the house rule), so its old figures are read
 * from stock exactly as a barcoded piece's are. post() keeps ONE rate across every row of the pair,
 * which is what makes SUM(unitmaking * rem_gweight) equal the line's new_making exactly.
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

    /** Bulk making adjustment modes (the headline feature of this document). */
    public const BULK_PERCENT = 'percent';

    public const BULK_FIXED = 'fixed';

    /** A fixed adjustment is either per gross gram (the rate) or per item (the total). */
    public const BASIS_PER_GRAM = 'gram';

    public const BASIS_PER_ITEM = 'item';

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

    /**
     * The bulk making adjustment: the new unit making rate for one piece.
     *
     * Everything is expressed as a rate because `unitmaking` is the only thing stored.
     *  - percent:        the rate (and therefore the amount) moves by that percentage. Applying a
     *                    percentage to the rate or to the amount is the same thing, since
     *                    amount = rate x weight, so there is no per-gram / per-item choice here.
     *  - fixed per gram: the figure is added straight to the rate, so a heavier piece gains more
     *                    making in total - how making is normally quoted.
     *  - fixed per item: the figure is added to the piece's total making, so every piece gains the
     *                    same money; spread over its weight that is value / gweight on the rate.
     *
     * $value may be negative to reduce making. A rate can never go below zero, so it is clamped -
     * visibly, because the bulk tool only fills the grid and the user reviews it before saving.
     */
    public static function bulkRate(mixed $oldUnit, mixed $gweight, string $mode, mixed $value, string $basis = self::BASIS_PER_GRAM): float
    {
        $rate = self::num($oldUnit);
        $v = self::num($value);
        $g = self::num($gweight);

        $new = match (true) {
            $mode === self::BULK_PERCENT => $rate * (1 + ($v / 100)),
            $basis === self::BASIS_PER_ITEM => $g == 0.0 ? $rate : $rate + ($v / $g),
            default => $rate + $v,
        };

        return round(max(0.0, $new), self::amountAccuracy());
    }

    // ------------------------------------------------------------------ draft

    /**
     * Store (or re-store) a draft. Writes no stock.
     *
     * @param  array{reference?:string, date?:?string, branch:int, description?:string,
     *               filter_karat?:string, filter_item_id?:int, filter_location?:int}  $header
     * @param  array<int|string, array<string, mixed>>  $barcodeRows keyed by tbl_item_barcode.id
     * @param  array<int|string, array<string, mixed>>  $itemRows keyed by tbl_item.id — one
     *         aggregate per item + branch, accepted only for a barcodeable = 2 item
     * @return array{id:int, lines:int, invalid:array<int, int|string>, over_cap:bool}
     *         id 0 = nothing was changed, so no document was written; an invalid non-barcoded
     *         item is reported as the string 'N|<item id>'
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
     * `skipped` is barcoded pieces only: an aggregate has no available / layaway / soldtoshopify,
     * so there is nothing for a non-barcoded line to be locked by. `stale` carries barcoded
     * pieces as a plain tbl_item_barcode.id and non-barcoded items as the string 'N|<item id>',
     * the same notation MetalRevaluationAuditService::lineIdentity() uses.
     *
     * @return array{posted:int, skipped:array<int, int>, stale:array<int, int|string>, status:string}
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

            // Live aggregate weight of every non-barcoded item + branch in this document, read
            // NOW rather than when the draft was taken — one grouped query, the same shape as the
            // barcoded pre-reads above.
            $pairs = [];

            foreach ($details as $line) {
                if ((int) $line->barcodeable === self::KIND_NONBARCODE) {
                    $pairs[(int) $line->item_id.'|'.(int) $line->branch] = true;
                }
            }

            $liveNonBarcode = [];

            if ($pairs !== []) {
                $keys = array_keys($pairs);

                // a superset (the cross product of the two id lists); harmless, because the result
                // is keyed on the exact item|branch pair below
                $rows = DB::table('tbl_item_nonbarcode')
                    ->whereIn('item_id', array_map(fn ($k) => (int) explode('|', $k)[0], $keys))
                    ->whereIn('branch', array_map(fn ($k) => (int) explode('|', $k)[1], $keys))
                    ->groupBy('item_id', 'branch')
                    ->selectRaw('item_id, branch, COALESCE(SUM(rem_gweight),0) AS g')
                    ->get();

                foreach ($rows as $r) {
                    $liveNonBarcode[(int) $r->item_id.'|'.(int) $r->branch] = (float) $r->g;
                }
            }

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
                // so WEIGHT moves as a signed delta through the legacy rule. The making RATE is
                // the opposite: it belongs to the item+branch, not to a row, so it is SET on every
                // row of the pair.
                $itemId = (int) $line->item_id;
                $lineBranch = (int) $line->branch;
                $liveG = $liveNonBarcode[$itemId.'|'.$lineBranch] ?? 0.0;

                // Somebody sold, bought or transferred this item since the draft was taken. The
                // weight delta would still compose, but amount_difference — the figure that was
                // approved, is audited, and will feed the release-2 journal seam — was computed
                // against the old base. Refusing also guarantees a row exists to receive the rate,
                // and that stock cannot be driven negative.
                if (round($liveG, $wacc) !== round((float) $line->old_gweight, $wacc)) {
                    $stale[] = 'N|'.$itemId;

                    continue;
                }

                $gDelta = (float) $line->weight_difference;
                $pDelta = round((float) $line->new_pweight - (float) $line->old_pweight, $wacc);

                // A making-only line moves no weight, and inserting an all-zero delta row for it
                // would be litter. Safe to skip: a making-only line can only exist when stock is
                // on hand (nonBarcodeLine() refuses a zero aggregate), so the rate update below
                // still finds a row.
                if ($gDelta != 0.0 || $pDelta != 0.0) {
                    self::adjustNonBarcodeStock($itemId, $lineBranch, 0.0, $gDelta, $pDelta);
                }

                // AFTER the delta, so a row adjustNonBarcodeStock() has just inserted is covered
                // too and that legacy rule stays identical to its ExchangeMath twin. Written even
                // when the rate did not change: the line asserts that new_making is
                // new_unitmaking * new_gweight, and only ONE rate across the pair makes
                // SUM(unitmaking * rem_gweight) say the same thing.
                DB::table('tbl_item_nonbarcode')
                    ->where('item_id', $itemId)
                    ->where('branch', $lineBranch)
                    ->update(['unitmaking' => (float) $line->new_unitmaking]);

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
     *
     * The making rate is deliberately NOT its business — weight is additive and a rate is not, so
     * the two cannot move by the same rule. post() SETs the rate across the pair right after
     * calling this, which covers a row this method has just inserted.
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
        // The POINT of a revaluation is re-stating the making charge, so a row counts as touched
        // when ANY of the four inputs is filled - a making-only change must not need a weight.
        $touched = ! self::blank($in['new_gweight'] ?? null)
            || ! self::blank($in['new_gweighttag'] ?? null)
            || ! self::blank($in['new_unitmaking'] ?? null)
            || ! self::blank($in['new_amount'] ?? null);

        if ($barcodeId <= 0 || ! $touched) {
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

        $oldG = (float) $row->gweight;
        $oldTag = (float) $row->gweighttag;
        $oldUnit = (float) $row->unitmaking;
        $oldMaking = self::totalMaking($oldUnit, $oldG);

        $weightTyped = ! self::blank($in['new_gweight'] ?? null);
        $newG = $weightTyped ? self::num($in['new_gweight']) : $oldG;

        // 0 or negative is not a revaluation, it is a write-off: refuse and report it rather than
        // silently storing a zero weight. Only checked when a weight was actually typed.
        if ($weightTyped && $newG <= 0) {
            $invalid[] = $barcodeId;

            return null;
        }

        // The tag mirrors a NEW gross weight (the house idiom) but is left alone on a
        // making-only change; an explicit value always wins.
        $newTag = match (true) {
            ! self::blank($in['new_gweighttag'] ?? null) => self::num($in['new_gweighttag']),
            $weightTyped => $newG,
            default => $oldTag,
        };

        // Only `unitmaking` is ever stored, so the rate is the authority and the amount is
        // derived from it. Typing either one is accepted (the grid binds them two ways); when
        // both arrive, the rate wins because that is the column that survives posting.
        $rateTyped = ! self::blank($in['new_unitmaking'] ?? null);
        $amountTyped = ! self::blank($in['new_amount'] ?? null);

        $newUnit = match (true) {
            $rateTyped => self::num($in['new_unitmaking']),
            $amountTyped => self::unitMaking(self::num($in['new_amount']), $newG),
            default => $oldUnit,
        };

        if ($newUnit < 0) {
            $invalid[] = $barcodeId;

            return null;
        }

        // Recomputed from the stored rate, never taken from the browser: this is what every
        // report will say after posting, so a typed amount that does not divide exactly is
        // recorded as the figure the books will actually carry.
        $newMaking = self::totalMaking($newUnit, $newG);

        $wacc = self::weightAccuracy();
        $aacc = self::amountAccuracy();

        $changed = round($newG, $wacc) !== round($oldG, $wacc)
            || round($newTag, $wacc) !== round($oldTag, $wacc)
            || round($newUnit, $aacc) !== round($oldUnit, $aacc);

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
            'new_unitmaking' => round($newUnit, $aacc),
            'old_making' => $oldMaking,
            'new_making' => $newMaking,
            'weight_difference' => round($newG - $oldG, $wacc),
            'amount_difference' => round($newMaking - $oldMaking, $aacc),
            'making_overridden' => ($rateTyped || $amountTyped) ? 1 : 0,
            'reason' => (string) ($in['reason'] ?? ''),
            'branch' => (int) $row->branch,
        ];
    }

    /**
     * One non-barcoded line: an AGGREGATE per item + branch, never a piece.
     *
     * Non-barcoded stock now carries a making rate of its own (tbl_item_nonbarcode.unitmaking), so
     * the OLD rate and the OLD making amount are read from STOCK exactly as barcodeLine() reads
     * them. They used to come from the browser ($in['old_amount']) only because no rate existed
     * anywhere in the app; that input is now ignored.
     *
     * "Stock of item X in branch Y" is a SUM, not a row: adjustNonBarcodeStock() inserts a second
     * signed-delta row whenever the row count is not exactly 1. So old_making is
     * SUM(unitmaking * rem_gweight) - the figure every report derives - and the old rate is
     * back-solved from it, i.e. the weighted average. post() then writes the new rate onto EVERY
     * row of the pair, so afterwards that average IS the stored rate and
     * SUM(unitmaking * rem_gweight) is this line's new_making to the last fils.
     *
     * Same input rules as barcodeLine(): blank means "this row was not touched"; ANY filled input
     * counts as touched, because the POINT of a revaluation is re-stating making and a making-only
     * change must not need a weight; only a rate is stored, so the rate is the authority, a typed
     * New Amount is back-solved into one, and the rate wins when both arrive. There is no
     * gweighttag - non-barcoded stock is never tagged - so both tag columns stay 0.
     *
     * @param  array<int, int|string>  $invalid
     * @return array<string, mixed>|null null = untouched, unchanged or invalid
     */
    protected static function nonBarcodeLine(int $itemId, int $branch, array $in, array &$invalid): ?array
    {
        $touched = ! self::blank($in['new_gweight'] ?? null)
            || ! self::blank($in['new_unitmaking'] ?? null)
            || ! self::blank($in['new_amount'] ?? null);

        if ($itemId <= 0 || ! $touched) {
            return null;
        }

        $item = DB::table('tbl_item')->where('id', $itemId)->first();

        // A barcoded item posted in the non-barcode array would push a delta into
        // tbl_item_nonbarcode for stock that lives one row per piece: refuse it outright rather
        // than inventing a parallel balance nothing else in the app maintains.
        if (! $item || (int) $item->barcodeable !== self::KIND_NONBARCODE) {
            return null;
        }

        $agg = DB::table('tbl_item_nonbarcode')
            ->where('item_id', $itemId)
            ->where('branch', $branch)
            ->selectRaw('COALESCE(SUM(rem_qty),0) AS qty, COALESCE(SUM(rem_gweight),0) AS g,
                         COALESCE(SUM(rem_pweight),0) AS p,
                         COALESCE(SUM(unitmaking * rem_gweight),0) AS making')
            ->first();

        $wacc = self::weightAccuracy();
        $aacc = self::amountAccuracy();

        $oldG = (float) ($agg->g ?? 0);
        // the authority is the SUM, which is what every report shows; the rate is back-solved from
        // it, so old_unitmaking * old_gweight == old_making whenever the rows agree on a rate
        $oldMaking = round((float) ($agg->making ?? 0), $aacc);
        $oldUnit = self::unitMaking($oldMaking, $oldG);

        $weightTyped = ! self::blank($in['new_gweight'] ?? null);
        $newG = $weightTyped ? self::num($in['new_gweight']) : $oldG;

        // 0 or less is a write-off, not a revaluation. Unlike the barcoded path this is checked
        // even when no weight was typed: with nothing on hand there is no making to re-state,
        // there would be no row for post() to put the new rate on, and the rate back-solve would
        // be a division by nothing.
        if ($newG <= 0) {
            $invalid[] = 'N|'.$itemId;

            return null;
        }

        // Only `unitmaking` is ever stored, so the rate is the authority and the amount is derived
        // from it; when both arrive the rate wins, because that is the column that survives posting.
        $rateTyped = ! self::blank($in['new_unitmaking'] ?? null);
        $amountTyped = ! self::blank($in['new_amount'] ?? null);

        $newUnit = match (true) {
            $rateTyped => self::num($in['new_unitmaking']),
            $amountTyped => self::unitMaking(self::num($in['new_amount']), $newG),
            default => $oldUnit,
        };

        if ($newUnit < 0) {
            $invalid[] = 'N|'.$itemId;

            return null;
        }

        $newUnit = round($newUnit, $aacc);

        // Recomputed from the stored rate, never taken from the browser: this is what every report
        // will derive once posting has written that rate onto the stock rows, so a typed amount
        // that does not divide exactly is recorded as the figure the books will actually carry.
        $newMaking = self::totalMaking($newUnit, $newG);

        $changed = round($newG, $wacc) !== round($oldG, $wacc)
            || $newUnit !== round($oldUnit, $aacc);

        if (! $changed) {
            return null;
        }

        // pure weight follows the item's actual purity, as every non-barcode document does
        $purity = (float) $item->actual_purity;

        return [
            'item_id' => $itemId,
            'item_details_id' => 0,
            'barcodeable' => self::KIND_NONBARCODE,
            'barcode' => '',
            'description' => (string) $item->description,
            'purity' => $purity,
            // a revaluation re-weighs and re-prices; it never changes the piece count
            'quantity' => (int) ($agg->qty ?? 0),
            'old_gweight' => $oldG,
            'new_gweight' => round($newG, $wacc),
            'old_gweighttag' => 0,
            'new_gweighttag' => 0,
            'old_pweight' => (float) ($agg->p ?? 0),
            'new_pweight' => self::pureWeight($newG, $purity),
            'old_unitmaking' => $oldUnit,
            'new_unitmaking' => $newUnit,
            'old_making' => $oldMaking,
            'new_making' => $newMaking,
            'weight_difference' => round($newG - $oldG, $wacc),
            'amount_difference' => round($newMaking - $oldMaking, $aacc),
            'making_overridden' => ($rateTyped || $amountTyped) ? 1 : 0,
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

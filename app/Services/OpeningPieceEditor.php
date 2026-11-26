<?php

namespace App\Services;

use App\Support\Legacy;
use App\Support\OpeningPricing;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

/**
 * Correcting the pieces of a LOCKED metal opening (tbl_opening.locked = 1, the stock brought in at a
 * fresh start) — shared by the classic page (EditopeningController) and the Filament panel
 * (EditOpening), like MetalRevaluationWriter.
 *
 * Why not the ordinary opening edit: that one deletes the lines and re-creates every piece (the
 * panel even under new barcode numbers) with one description, purity and making for the whole line,
 * which stock already tagged and on the shelves must never go through. Here nothing is deleted or
 * re-created: each piece is corrected in place, as the barcode pages (Print Batch,
 * BarcodeitemsshowController) and a posted revaluation do — the fields are written and the pure weight
 * follows with DB::raw('gweight * purity'), the house rule. Then, unlike those pages, the opening
 * line of every corrected piece and the opening's header totals are re-added from the pieces, so the
 * three agree again: the stock pages and the stock value read the pieces, the shareholder in "From"
 * (fetchpartbals(), party statements, gold sheet) and the Trial Balance read the opening lines.
 *
 * Rules:
 *  - administrators only (Legacy::role() === 1), only on a locked opening that has pieces;
 *  - only a piece still in stock may change — sold / moved out (available), on layaway or listed on
 *    Shopify (soldtoshopify holds an id) stay as they are, the rule of validateeditanddeletein() and
 *    of the ordinary edit's "$tid" count, re-read inside the transaction;
 *  - nothing is added or removed: no piece, no line, no date, no "From" (the fresh start stays as it
 *    was brought in; a piece that is not there is taken out by a document);
 *  - a blank field keeps the stored value (a blank never becomes 0), and a value is only "changed"
 *    when it differs at the precision the form shows, so posting an untouched form back changes nothing;
 *  - the making RATE (unitmaking) is what stock stores; a typed total making is turned into a rate
 *    (total / gross weight) when it does not agree with the typed rate;
 *  - the edit is one OpeningAuditService "Edited" event with the before / after snapshot (which
 *    carries the pieces, so a corrected piece shows in the log even when its line did not move).
 */
final class OpeningPieceEditor
{
    /** Decimals a purity is compared at (the forms show it with up to this many). */
    public const PURITY_DECIMALS = 6;

    public const IN_TYPE = 4; // tbl_item_barcode.in_type of a metal opening

    public const NOTE = 'This opening holds the stock brought in at the fresh start. As an administrator you can correct its pieces that are still in stock: description, purity, gross weight, tag weight, making and remarks. The opening lines and totals follow the pieces. Sold, layaway and Shopify pieces, the date, "From" and the items stay as they are.';

    /** May the signed-in user correct the pieces of this opening (a tbl_opening row or its id)? */
    public static function allowed(object|int|null $opening): bool
    {
        if (is_int($opening)) {
            $opening = DB::table('tbl_opening')->where('id', $opening)->first();
        }

        return $opening !== null
            && ! empty($opening->locked)
            && Legacy::role() === 1
            && DB::table('tbl_item_barcode')->where('in_type', self::IN_TYPE)->where('in_ref_id', (int) $opening->id)->exists();
    }

    /** A piece that has left stock, is on layaway or is listed on Shopify cannot change. */
    public static function editable(object $piece): bool
    {
        return (int) $piece->available === 0 && (int) $piece->layaway === 0 && (int) $piece->soldtoshopify === 0;
    }

    public static function status(object $piece): string
    {
        return match (true) {
            (int) $piece->available !== 0 => 'Sold / out of stock',
            (int) $piece->layaway !== 0 => 'On layaway',
            (int) $piece->soldtoshopify !== 0 => 'Listed on Shopify',
            default => 'In stock',
        };
    }

    /**
     * The opening's lines with their pieces, for both forms.
     *
     * @return list<array{id:int, item_id:int, item_code:string, barcodeable:int, row:object, pieces:list<array>}>
     */
    public static function lines(int $openingId): array
    {
        $pieces = DB::table('tbl_item_barcode')
            ->where('in_type', self::IN_TYPE)->where('in_ref_id', $openingId)
            ->orderBy('id')->get()->groupBy('in_ref_details_id');

        $lines = [];
        foreach (DB::table('tbl_opening_details as d')->leftJoin('tbl_item as i', 'i.id', '=', 'd.item_id')
            ->where('d.opening_id', $openingId)->orderBy('d.id')->get(['d.*', 'i.item_code', 'i.barcodeable']) as $d) {
            $lines[] = [
                'id' => (int) $d->id,
                'item_id' => (int) $d->item_id,
                'item_code' => (string) $d->item_code,
                'barcodeable' => (int) $d->barcodeable,
                'row' => $d,
                'pieces' => array_map(fn ($p) => [
                    'id' => (int) $p->id,
                    'barcode' => (string) $p->barcode,
                    'description' => (string) $p->description,
                    'purity' => (float) $p->purity,
                    'gweight' => (float) $p->gweight,
                    'gweighttag' => (float) $p->gweighttag,
                    'pweight' => (float) $p->pweight,
                    'unitmaking' => (float) $p->unitmaking,
                    'totalmaking' => round((float) $p->unitmaking * (float) $p->gweight, MetalRevaluationWriter::amountAccuracy()),
                    'remarks' => (string) $p->remarks,
                    'editable' => self::editable($p),
                    'status' => self::status($p),
                ], ($pieces[$d->id] ?? collect())->all()),
            ];
        }

        return $lines;
    }

    /**
     * Correct the pieces and re-add their lines and the opening's totals, in one transaction with
     * the audit event.
     *
     * @param  array<int|string, array<string, mixed>>  $input  barcode id => description, purity,
     *                                                          gweight, gweighttag, unitmaking, totalmaking, remarks
     * @return array{changed: list<string>, skipped: list<string>} barcode numbers corrected / refused as read-only
     *
     * @throws ValidationException a value that cannot be stored (nothing is written then)
     */
    public static function save(int $openingId, array $input, int $userId): array
    {
        $opening = DB::table('tbl_opening')->where('id', $openingId)->first();
        if (! self::allowed($opening)) {
            throw ValidationException::withMessages(['pieces' => 'Only an administrator can correct the pieces of a locked opening.']);
        }

        return DB::transaction(function () use ($openingId, $input, $userId) {
            $before = captureOpeningState($openingId);

            // re-read inside the transaction: a piece sold since the form opened is refused now
            $stored = DB::table('tbl_item_barcode')
                ->where('in_type', self::IN_TYPE)->where('in_ref_id', $openingId)
                ->whereIn('id', array_map('intval', array_keys($input)))
                ->lockForUpdate()->get()->keyBy('id');

            $updates = [];
            $skipped = [];
            $errors = [];
            foreach ($input as $id => $values) {
                $piece = $stored[(int) $id] ?? null;
                if ($piece === null || ! is_array($values)) {
                    continue; // not a piece of this opening
                }

                $problems = [];
                $new = self::changes($piece, $values, $problems);
                if ($new === []) {
                    continue;
                }
                if (! self::editable($piece)) {
                    $skipped[] = (string) $piece->barcode;

                    continue;
                }
                array_push($errors, ...$problems);
                $updates[(int) $id] = $new;
            }

            if ($errors !== []) {
                throw ValidationException::withMessages(['pieces' => implode(' ', $errors)]);
            }

            $lines = [];
            foreach ($updates as $id => $new) {
                DB::table('tbl_item_barcode')->where('id', $id)->update($new);
                DB::table('tbl_item_barcode')->where('id', $id)->update(['pweight' => DB::raw('gweight * purity')]);
                $lines[(int) $stored[$id]->in_ref_details_id] = true;
            }

            foreach (array_keys($lines) as $detailId) {
                self::readdLine($openingId, $detailId);
            }
            if ($lines !== []) {
                self::readdTotals($openingId);
                recordOpeningAudit($openingId, 'Edited', $userId, $before);
            }

            return [
                'changed' => array_values(array_map(fn ($id) => (string) $stored[$id]->barcode, array_keys($updates))),
                'skipped' => $skipped,
            ];
        });
    }

    /**
     * The columns of one piece that the input changes (empty when nothing changes). A problem with a
     * value is added to $errors.
     */
    private static function changes(object $piece, array $values, array &$errors): array
    {
        $w = MetalRevaluationWriter::weightAccuracy();
        $a = MetalRevaluationWriter::amountAccuracy();
        $num = fn ($v) => MetalRevaluationWriter::num($v);
        $blank = fn ($key) => ! array_key_exists($key, $values) || MetalRevaluationWriter::blank($values[$key]);
        $differs = fn ($typed, $stored, int $decimals) => round($num($typed), $decimals) !== round((float) $stored, $decimals);
        $label = 'Barcode '.$piece->barcode.':';

        $new = [];

        if (! $blank('description') && trim((string) $values['description']) !== (string) $piece->description) {
            $description = trim((string) $values['description']);
            if (mb_strlen($description) > 500) {
                $errors[] = $label.' the description is longer than 500 characters.';
            }
            $new['description'] = $description;
        }

        // remarks may be cleared: a posted blank is a value here
        if (array_key_exists('remarks', $values) && trim((string) $values['remarks']) !== (string) $piece->remarks) {
            $remarks = trim((string) $values['remarks']);
            if (mb_strlen($remarks) > 200) {
                $errors[] = $label.' the remarks are longer than 200 characters.';
            }
            $new['remarks'] = $remarks;
        }

        if (! $blank('purity') && $differs($values['purity'], $piece->purity, self::PURITY_DECIMALS)) {
            $purity = $num($values['purity']);
            if ($purity <= 0 || $purity > 1) {
                $errors[] = $label.' the purity must be more than 0 and at most 1.';
            }
            $new['purity'] = $purity;
        }

        $gweight = (float) $piece->gweight;
        if (! $blank('gweight') && $differs($values['gweight'], $piece->gweight, $w)) {
            $gweight = $num($values['gweight']);
            if ($gweight <= 0) {
                $errors[] = $label.' the gross weight must be more than 0 (a piece that is not there is taken out with a document).';
            }
            $new['gweight'] = $gweight;
        }

        if (! $blank('gweighttag') && $differs($values['gweighttag'], $piece->gweighttag, $w)) {
            $tag = $num($values['gweighttag']);
            if ($tag < 0) {
                $errors[] = $label.' the tag weight cannot be negative.';
            }
            $new['gweighttag'] = $tag;
        }

        // the rate is what stock stores; a typed total that disagrees with the typed rate wins
        $unit = $blank('unitmaking') ? (float) $piece->unitmaking : $num($values['unitmaking']);
        if (! $blank('totalmaking') && round($num($values['totalmaking']), $a) !== MetalRevaluationWriter::totalMaking($unit, $gweight)) {
            $unit = MetalRevaluationWriter::unitMaking($values['totalmaking'], $gweight);
        }
        if ($differs($unit, $piece->unitmaking, $a)) {
            if ($unit < 0) {
                $errors[] = $label.' the making cannot be negative.';
            }
            $new['unitmaking'] = $unit;
        }

        return $new;
    }

    /**
     * One opening line = the sum of its pieces: quantity, gross and pure weight, making (each piece's
     * unitmaking x gweight, as every report derives it), the rate and purity they average to, and the
     * pieces' description when they all share one.
     */
    private static function readdLine(int $openingId, int $detailId): void
    {
        $a = MetalRevaluationWriter::amountAccuracy();

        $sum = DB::table('tbl_item_barcode')
            ->where('in_type', self::IN_TYPE)->where('in_ref_id', $openingId)->where('in_ref_details_id', $detailId)
            ->selectRaw('count(*) as q, coalesce(sum(gweight), 0) as g, coalesce(sum(pweight), 0) as p, coalesce(sum(round(unitmaking * gweight, '.$a.')), 0) as m')
            ->selectRaw('count(distinct purity) as purities, min(purity) as purity, count(distinct description) as descriptions, min(description) as description')
            ->first();

        if ((int) $sum->q === 0) {
            return;
        }

        $g = (float) $sum->g;
        $line = [
            'quantity' => (int) $sum->q,
            'gweight' => $g,
            'pweight' => (float) $sum->p,
            'totalmaking' => round((float) $sum->m, $a),
            'unitmaking' => MetalRevaluationWriter::unitMaking($sum->m, $g),
            'purity' => (int) $sum->purities === 1 ? (float) $sum->purity : ($g == 0.0 ? 0.0 : round((float) $sum->p / $g, self::PURITY_DECIMALS)),
        ];
        if ((int) $sum->descriptions === 1) {
            $line['description'] = (string) $sum->description;
        }

        // a priced opening (Fix, or Unfix With Hedge: App\Support\OpeningPricing) keeps the rate per pure
        // gram the line was priced at: its metal value follows the corrected pure weight
        $was = DB::table('tbl_opening_details')->where('id', $detailId)->where('opening_id', $openingId)->first(['pweight', 'metalvalue']);
        if ($was !== null && (float) $was->metalvalue != 0.0) {
            $line['metalvalue'] = (float) $was->pweight != 0.0 ? round((float) $was->metalvalue * $line['pweight'] / (float) $was->pweight, $a) : (float) $was->metalvalue;
        }

        DB::table('tbl_opening_details')->where('id', $detailId)->where('opening_id', $openingId)->update($line);
    }

    /** The header totals = the sums of the lines (openmetal.php totalcalc(); subtotal = total making). */
    private static function readdTotals(int $openingId): void
    {
        $t = DB::table('tbl_opening_details')->where('opening_id', $openingId)
            ->selectRaw('coalesce(sum(quantity), 0) as q, coalesce(sum(gweight), 0) as g, coalesce(sum(pweight), 0) as p, coalesce(sum(totalmaking), 0) as m, coalesce(sum(metalvalue), 0) as v')
            ->first();

        DB::table('tbl_opening')->where('id', $openingId)->update([
            'totalquantity' => (float) $t->q,
            'totalgweight' => (float) $t->g,
            'totalpweight' => (float) $t->p,
            'subtotalmaking' => (float) $t->m,
            'totalmaking' => (float) $t->m,
            'totalmetalvalue' => round((float) $t->v, MetalRevaluationWriter::amountAccuracy()),
        ]);

        // a hedged opening's fixings follow its corrected lines
        OpeningPricing::raiseHedge($openingId);
    }
}

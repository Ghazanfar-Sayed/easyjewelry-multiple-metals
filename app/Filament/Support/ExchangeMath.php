<?php

namespace App\Filament\Support;

use Illuminate\Support\Facades\DB;
use Illuminate\Support\HtmlString;
use Illuminate\Support\Str;

/**
 * Formulas and stock writes shared by the Filament Metal Exchange, Metal Opening and
 * Metal Stocktaking forms.
 *
 * Formulas are the legacy page JavaScript (exchangemetal.php / openmetal.php /
 * modals/modalentersubdetails.php):
 *   pure weight   = gross weight x purity
 *   total making  = unit making x gross weight
 *   unit making   = total making / gross weight
 *   piece pweight = piece gweight x line purity
 *
 * The stock writes are copied from the ported controllers' store() bodies
 * (ExchangemetalController, EditexchangemetalController, OpenmetalController,
 * EditopeningController) so create and edit share one implementation.
 */
class ExchangeMath
{
    public const EXCHANGE_IN_TYPE = 3;   // tbl_item_barcode.in_type / out_type for metal exchanges

    public const OPENING_IN_TYPE = 4;    // tbl_item_barcode.in_type for metal openings

    public const TYPE_OUT = 1;           // exchange line "From" (leaves stock)

    public const TYPE_IN = 2;            // exchange line "To" (enters stock)

    public static function weightAccuracy(): int
    {
        return (int) cfg('weight_accuracy', 3);
    }

    public static function amountAccuracy(): int
    {
        return (int) cfg('amount_accuracy', 2);
    }

    /** AutoNumeric stripped thousands separators before submitting. */
    public static function num(mixed $value): float
    {
        if ($value === null || $value === '') {
            return 0.0;
        }

        return (float) str_replace(',', '', (string) $value);
    }

    public static function pureWeight(mixed $gweight, mixed $purity): float
    {
        return round(self::num($gweight) * self::num($purity), self::weightAccuracy());
    }

    public static function totalMaking(mixed $unitmaking, mixed $gweight): float
    {
        return round(self::num($unitmaking) * self::num($gweight), self::amountAccuracy());
    }

    public static function unitMaking(mixed $totalmaking, mixed $gweight): float
    {
        $g = self::num($gweight);

        return $g == 0.0 ? 0.0 : round(self::num($totalmaking) / $g, self::amountAccuracy());
    }

    public static function fmtWeight(mixed $value): string
    {
        return number_format(self::num($value), self::weightAccuracy()).' g';
    }

    public static function fmtAmount(mixed $value): string
    {
        return number_format(self::num($value), self::amountAccuracy()).' '.fetchcurrencyabb(1);
    }

    /**
     * Server-side recomputation of one line (never trust the browser): pure weight is always
     * gweight x purity; unit / total making are only derived when the other one is blank, exactly
     * like the legacy page submitted the (rounded) values the user last typed.
     */
    public static function normaliseLine(array $line): array
    {
        $line['purity'] = self::num($line['purity'] ?? 0);
        $line['quantity'] = (int) self::num($line['quantity'] ?? 0);
        $line['gweight'] = self::num($line['gweight'] ?? 0);
        $line['pweight'] = self::pureWeight($line['gweight'], $line['purity']);

        $hasUnit = ($line['unitmaking'] ?? '') !== '' && $line['unitmaking'] !== null;
        $hasTotal = ($line['totalmaking'] ?? '') !== '' && $line['totalmaking'] !== null;

        if ($hasUnit && ! $hasTotal) {
            $line['totalmaking'] = self::totalMaking($line['unitmaking'], $line['gweight']);
        } elseif ($hasTotal && ! $hasUnit) {
            $line['unitmaking'] = self::unitMaking($line['totalmaking'], $line['gweight']);
        }

        $line['unitmaking'] = self::num($line['unitmaking'] ?? 0);
        $line['totalmaking'] = self::num($line['totalmaking'] ?? 0);
        $line['description'] = (string) ($line['description'] ?? '');
        $line['item_id'] = (int) ($line['item_id'] ?? 0);
        $line['item_details_id'] = (int) ($line['item_details_id'] ?? 0);
        $line['barcodeable'] = (int) ($line['barcodeable'] ?? 0);
        $line['type'] = (int) ($line['type'] ?? 0);
        $line['pieces'] = array_values(array_map(fn ($p) => [
            'id' => (int) ($p['id'] ?? 0),
            'gweight' => self::num($p['gweight'] ?? 0),
            'gweighttag' => self::num($p['gweighttag'] ?? 0),
            'remarks' => (string) ($p['remarks'] ?? ''),
            'location' => (int) ($p['location'] ?? 0),
        ], (array) ($line['pieces'] ?? [])));

        return $line;
    }

    /** exchangemetal.php totalcalc(): sums of gross / pure weight and making per direction. */
    public static function exchangeTotals(?array $lines): array
    {
        $t = [
            self::TYPE_IN => ['gweight' => 0.0, 'pweight' => 0.0, 'making' => 0.0],
            self::TYPE_OUT => ['gweight' => 0.0, 'pweight' => 0.0, 'making' => 0.0],
        ];

        foreach ((array) $lines as $line) {
            $type = (int) ($line['type'] ?? 0);
            if (! isset($t[$type])) {
                continue;
            }
            $t[$type]['gweight'] += self::num($line['gweight'] ?? 0);
            $t[$type]['pweight'] += self::num($line['pweight'] ?? 0);
            $t[$type]['making'] += self::num($line['totalmaking'] ?? 0);
        }

        return $t;
    }

    /** openmetal.php totalcalc(): quantity / gross / pure / making sums. */
    public static function openingTotals(?array $lines): array
    {
        $t = ['quantity' => 0.0, 'gweight' => 0.0, 'pweight' => 0.0, 'making' => 0.0];

        foreach ((array) $lines as $line) {
            $t['quantity'] += self::num($line['quantity'] ?? 0);
            $t['gweight'] += self::num($line['gweight'] ?? 0);
            $t['pweight'] += self::num($line['pweight'] ?? 0);
            $t['making'] += self::num($line['totalmaking'] ?? 0);
        }

        return $t;
    }

    /** Sum of the piece gross weights entered in the sub-details modal (totaleachrowgeweight). */
    public static function piecesGrossWeight(?array $pieces): float
    {
        $sum = 0.0;
        foreach ((array) $pieces as $piece) {
            $sum += self::num($piece['gweight'] ?? 0);
        }

        return $sum;
    }

    /**
     * modalentersubdetails.php: one row per piece of the line quantity. Existing rows are kept,
     * extra rows are dropped from the end, and for a single piece the gross weight (and tag weight)
     * default to the line's gross weight.
     */
    public static function resizePieces(?array $pieces, int $quantity, mixed $lineGweight = null): array
    {
        $pieces = (array) $pieces;
        $quantity = max(0, $quantity);
        $pieces = array_slice($pieces, 0, $quantity, true);

        while (count($pieces) < $quantity) {
            $pieces[(string) Str::uuid()] = self::emptyPiece();
        }

        if ($quantity === 1 && $lineGweight !== null && $lineGweight !== '') {
            $key = array_key_first($pieces);
            $pieces[$key]['gweight'] = self::num($lineGweight);
            $pieces[$key]['gweighttag'] = self::num($lineGweight);
        }

        return $pieces;
    }

    public static function emptyPiece(): array
    {
        return ['barcode' => null, 'gweight' => null, 'gweighttag' => null, 'remarks' => '', 'location' => null];
    }

    // ------------------------------------------------------------------ stock writes

    /**
     * Insert one barcode row for a piece (store(): insertGetId + generatebarcode). Returns the barcode id.
     * With $keep = [id, barcode] the row is re-inserted under its old id and number (an edit), as
     * EditopeningController does, so the printed tag still matches it.
     */
    public static function insertPiece(int $inType, int $inRefId, int $inRefDetailsId, array $line, array $piece, int $branch, ?array $keep = null): int
    {
        $pweight = self::num($piece['gweight'] ?? 0) * self::num($line['purity'] ?? 0);

        $row = [
            'in_type' => $inType,
            'in_ref_id' => $inRefId,
            'in_ref_details_id' => $inRefDetailsId,
            'item_id' => (int) $line['item_id'],
            'description' => (string) ($line['description'] ?? ''),
            'purity' => self::num($line['purity'] ?? 0),
            'gweight' => self::num($piece['gweight'] ?? 0),
            'gweighttag' => self::num($piece['gweighttag'] ?? 0),
            'remarks' => (string) ($piece['remarks'] ?? ''),
            'location' => (int) ($piece['location'] ?? 0),
            'pweight' => $pweight,
            'unitmaking' => self::num($line['unitmaking'] ?? 0),
            'branch' => $branch,
        ];

        if ($keep !== null) {
            DB::table('tbl_item_barcode')->insert(['id' => (int) $keep[0], 'barcode' => (string) $keep[1]] + $row);

            return (int) $keep[0];
        }

        $barcodeId = DB::table('tbl_item_barcode')->insertGetId($row);

        DB::table('tbl_item_barcode')->where('id', $barcodeId)->update(['barcode' => generatebarcode($barcodeId)]);

        return $barcodeId;
    }

    /**
     * Legacy non-barcode stock rule: when exactly one tbl_item_nonbarcode row exists for the item
     * in the branch it is adjusted, otherwise a new row holding the (signed) deltas is inserted.
     *
     * $unitmaking is the making rate of the stock ARRIVING. Weight is additive and a rate is not,
     * so the two cannot move by the same rule, and the direction decides what happens to the rate:
     * a stock IN blends the incoming rate into what is already on hand (a moving average over the
     * making value), while a stock OUT leaves the rate alone because stock leaves at the
     * prevailing rate. The sign of $gweight is the direction, so every caller only has to hand
     * over its line's rate.
     */
    public static function adjustNonBarcodeStock(int $itemId, int $branch, float $qty, float $gweight, float $pweight, float $unitmaking = 0.0): void
    {
        $count = DB::table('tbl_item_nonbarcode')->where('item_id', $itemId)->where('branch', $branch)->count();

        if ($count == 1) {
            // its own statement, BEFORE the deltas: MySQL evaluates UPDATE assignments left to
            // right, so a blend folded into the array below would silently depend on whether
            // `unitmaking` were listed before `rem_gweight` (see nonbarcode_blend_rate())
            if ($gweight > 0) {
                nonbarcode_blend_rate($itemId, $branch, $gweight, $unitmaking);
            }

            DB::table('tbl_item_nonbarcode')->where('item_id', $itemId)->where('branch', $branch)->update([
                'rem_qty' => DB::raw('rem_qty + ('.$qty.')'),
                'rem_gweight' => DB::raw('rem_gweight + ('.$gweight.')'),
                'rem_pweight' => DB::raw('rem_pweight + ('.$pweight.')'),
            ]);
        } else {
            // There is no single row to blend with. An IN starts at the incoming rate; an OUT
            // carries the prevailing rate on its negative row, so SUM(unitmaking * rem_gweight)
            // loses exactly the value that left. Read before the insert, which is what it is.
            DB::table('tbl_item_nonbarcode')->insert([
                'item_id' => $itemId,
                'rem_qty' => $qty,
                'rem_gweight' => $gweight,
                'rem_pweight' => $pweight,
                'unitmaking' => $gweight > 0 ? $unitmaking : fetchnonbarcodemakingrate($itemId, $branch),
                'branch' => $branch,
            ]);
        }
    }

    /**
     * Unconditional "+= delta" on an existing non-barcode row (the edit pages' reversal loop).
     *
     * Same rate rule as adjustNonBarcodeStock(): the sign of $gweight is the direction.
     */
    protected static function shiftNonBarcodeStock(int $itemId, int $branch, float $qty, float $gweight, float $pweight, float $unitmaking = 0.0): void
    {
        if ($gweight > 0) {
            nonbarcode_blend_rate($itemId, $branch, $gweight, $unitmaking);
        }

        DB::table('tbl_item_nonbarcode')->where('item_id', $itemId)->where('branch', $branch)->update([
            'rem_qty' => DB::raw('rem_qty + ('.$qty.')'),
            'rem_gweight' => DB::raw('rem_gweight + ('.$gweight.')'),
            'rem_pweight' => DB::raw('rem_pweight + ('.$pweight.')'),
        ]);
    }

    /**
     * ExchangemetalController::store() loop body for one line. Returns the number of barcodes created.
     */
    public static function applyExchangeLine(int $exchangeId, int $branch, array $line): int
    {
        $line = self::normaliseLine($line);
        $created = 0;

        $detailId = DB::table('tbl_exchange_metal_details')->insertGetId([
            'exchange_metal_id' => $exchangeId,
            'item_id' => $line['item_id'],
            'item_details_id' => $line['item_details_id'],
            'description' => $line['description'],
            'purity' => $line['purity'],
            'quantity' => $line['quantity'],
            'gweight' => $line['gweight'],
            'pweight' => $line['pweight'],
            'unitmaking' => $line['unitmaking'],
            'totalmaking' => $line['totalmaking'],
            'branch' => $branch,
            'type' => $line['type'],
        ]);

        if ($line['barcodeable'] === 1) {
            if ($line['type'] === self::TYPE_OUT) {
                DB::table('tbl_item_barcode')->where('id', $line['item_details_id'])->update([
                    'out_type' => self::EXCHANGE_IN_TYPE,
                    'out_ref_id' => $exchangeId,
                    'out_ref_details_id' => $detailId,
                    'available' => 1,
                ]);
            } elseif ($line['type'] === self::TYPE_IN) {
                foreach ($line['pieces'] as $piece) {
                    self::insertPiece(self::EXCHANGE_IN_TYPE, $exchangeId, $detailId, $line, $piece, $branch);
                    $created++;
                }
            }
        } elseif ($line['barcodeable'] === 2) {
            $sign = $line['type'] === self::TYPE_OUT ? -1 : ($line['type'] === self::TYPE_IN ? 1 : 0);
            if ($sign !== 0) {
                self::adjustNonBarcodeStock($line['item_id'], $branch, $sign * $line['quantity'], $sign * $line['gweight'], $sign * $line['pweight'], $line['unitmaking']);
            }
        }

        return $created;
    }

    /** EditexchangemetalController::store(): undo every existing detail row, then delete them. */
    public static function reverseExchangeDetails(int $exchangeId): void
    {
        foreach (DB::table('tbl_exchange_metal_details')->where('exchange_metal_id', $exchangeId)->get() as $d) {
            $barcodeable = (int) DB::table('tbl_item')->where('id', $d->item_id)->value('barcodeable');

            if ($barcodeable === 1) {
                if ((int) $d->type === self::TYPE_OUT) {
                    DB::table('tbl_item_barcode')->where('id', $d->item_details_id)->update([
                        'out_type' => 0, 'out_ref_id' => 0, 'out_ref_details_id' => 0, 'available' => 0,
                    ]);
                } elseif ((int) $d->type === self::TYPE_IN) {
                    DB::table('tbl_item_barcode')->where('in_type', self::EXCHANGE_IN_TYPE)->where('in_ref_id', $exchangeId)->delete();
                }
            } elseif ($barcodeable === 2) {
                if ((int) $d->type === self::TYPE_OUT) {
                    self::shiftNonBarcodeStock((int) $d->item_id, (int) $d->branch, +$d->quantity, +$d->gweight, +$d->pweight, (float) $d->unitmaking);
                } elseif ((int) $d->type === self::TYPE_IN) {
                    self::shiftNonBarcodeStock((int) $d->item_id, (int) $d->branch, -$d->quantity, -$d->gweight, -$d->pweight);
                }
            }
        }

        DB::table('tbl_exchange_metal_details')->where('exchange_metal_id', $exchangeId)->delete();
    }

    /**
     * OpenmetalController::store() loop body for one line. Returns the number of NEW barcodes created.
     *
     * On an edit ($reusable from reverseOpeningDetails(): the in-stock pieces it removed, id => barcode)
     * a piece that names one of them comes back under its old id and number; a piece of this opening
     * that was kept (sold, on layaway or on Shopify) is only moved onto the new line, unchanged; anything
     * else is a new piece with a new barcode. The database decides, never the posted flags.
     */
    public static function applyOpeningLine(int $openingId, int $branch, array $line, array $reusable = []): int
    {
        $line = self::normaliseLine($line);
        $created = 0;

        $detailId = DB::table('tbl_opening_details')->insertGetId([
            'opening_id' => $openingId,
            'item_id' => $line['item_id'],
            'description' => $line['description'],
            'purity' => $line['purity'],
            'quantity' => $line['quantity'],
            'gweight' => $line['gweight'],
            'pweight' => $line['pweight'],
            'unitmaking' => $line['unitmaking'],
            'totalmaking' => $line['totalmaking'],
            'branch' => $branch,
        ]);

        if ($line['barcodeable'] === 1) {
            foreach ($line['pieces'] as $piece) {
                $id = (int) ($piece['id'] ?? 0);

                if ($id > 0 && isset($reusable[$id])) {
                    self::insertPiece(self::OPENING_IN_TYPE, $openingId, $detailId, $line, $piece, $branch, [$id, $reusable[$id]]);

                    continue;
                }

                if ($id > 0 && DB::table('tbl_item_barcode')->where('id', $id)
                    ->where('in_type', self::OPENING_IN_TYPE)->where('in_ref_id', $openingId)->exists()) {
                    // kept by reverseOpeningDetails(): sold, on layaway or on Shopify
                    DB::table('tbl_item_barcode')->where('id', $id)->update(['in_ref_details_id' => $detailId]);

                    continue;
                }

                self::insertPiece(self::OPENING_IN_TYPE, $openingId, $detailId, $line, $piece, $branch);
                $created++;
            }
        } elseif ($line['barcodeable'] === 2) {
            self::adjustNonBarcodeStock($line['item_id'], $branch, $line['quantity'], $line['gweight'], $line['pweight'], $line['unitmaking']);
        }

        return $created;
    }

    /**
     * EditopeningController::store(): undo every existing detail row, then delete them. As there, only
     * the pieces still in stock are removed; sold, layaway and Shopify pieces stay (applyOpeningLine()
     * moves them onto the new line). Returns the removed pieces, id => barcode, for re-use.
     *
     * @return array<int, string>
     */
    public static function reverseOpeningDetails(int $openingId): array
    {
        $removed = [];

        foreach (DB::table('tbl_opening_details')->where('opening_id', $openingId)->get() as $d) {
            $barcodeable = (int) DB::table('tbl_item')->where('id', $d->item_id)->value('barcodeable');

            if ($barcodeable === 1) {
                $inStock = DB::table('tbl_item_barcode')
                    ->where('in_type', self::OPENING_IN_TYPE)->where('in_ref_id', $openingId)->where('in_ref_details_id', $d->id)
                    ->where('available', 0)->where('layaway', 0)->where('soldtoshopify', 0);
                $removed += (clone $inStock)->pluck('barcode', 'id')->map(fn ($b) => (string) $b)->all();
                $inStock->delete();
            } elseif ($barcodeable === 2) {
                self::shiftNonBarcodeStock((int) $d->item_id, (int) $d->branch, -$d->quantity, -$d->gweight, -$d->pweight);
            }
        }

        DB::table('tbl_opening_details')->where('opening_id', $openingId)->delete();

        return $removed;
    }

    /** Barcodes of pieces of the opening left on a line that is gone: a sold / layaway / Shopify piece was dropped from the form. */
    public static function orphanedOpeningPieces(int $openingId): array
    {
        return DB::table('tbl_item_barcode as b')
            ->where('b.in_type', self::OPENING_IN_TYPE)->where('b.in_ref_id', $openingId)
            ->whereNotExists(fn ($q) => $q->from('tbl_opening_details as d')->whereColumn('d.id', 'b.in_ref_details_id'))
            ->pluck('b.barcode')->map(fn ($b) => (string) $b)->all();
    }

    /**
     * Pieces of an existing detail row for the edit forms (ajaxfetchbarcodedetails):
     * keyed like a Repeater state, with the barcode number for the item label.
     */
    public static function existingPieces(int $inType, int $inRefId, int $inRefDetailsId): array
    {
        $pieces = [];
        $rows = DB::table('tbl_item_barcode')
            ->where('in_type', $inType)->where('in_ref_id', $inRefId)->where('in_ref_details_id', $inRefDetailsId)
            ->orderBy('id')->get();

        foreach ($rows as $row) {
            $pieces[(string) Str::uuid()] = [
                'id' => (int) $row->id,
                'barcode' => $row->barcode,
                // an opening's sold, layaway or Shopify piece: shown, not changed (reverseOpeningDetails() keeps
                // the row); the exchange edit still re-creates every piece, so it gets no read-only pieces
                'readonly' => $inType === self::OPENING_IN_TYPE
                    && ((int) ($row->available ?? 0) || (int) ($row->layaway ?? 0) || (int) ($row->soldtoshopify ?? 0)) ? 1 : 0,
                'gweight' => (float) $row->gweight,
                'gweighttag' => (float) $row->gweighttag,
                'remarks' => (string) $row->remarks,
                'location' => (int) $row->location ?: null,
            ];
        }

        return $pieces;
    }

    // ------------------------------------------------------------------ stocktaking

    /** newstocktaking.php: every unsold barcode of the branch (and location, 0 = all). */
    public static function stocktakingBarcodeIds(int $branch, int $location = 0): array
    {
        $query = DB::table('tbl_item_barcode')->where('available', 0)->where('branch', $branch);
        if ($location !== 0) {
            $query->where('location', $location);
        }

        return $query->orderBy('id')->pluck('id')->map(fn ($id) => (int) $id)->all();
    }

    /** @return array{quantity:int, gweight:float, pweight:float} */
    public static function stocktakingTotals(array $ids): array
    {
        if ($ids === []) {
            return ['quantity' => 0, 'gweight' => 0.0, 'pweight' => 0.0];
        }

        $row = DB::table('tbl_item_barcode')->whereIn('id', $ids)
            ->selectRaw('COUNT(*) AS q, COALESCE(SUM(gweight), 0) AS g, COALESCE(SUM(pweight), 0) AS p')->first();

        return ['quantity' => count($ids), 'gweight' => (float) ($row->g ?? 0), 'pweight' => (float) ($row->p ?? 0)];
    }

    /** The legacy list of barcode input-groups (barcode, description, weight, location code). */
    public static function stocktakingListHtml(array $ids, string $color): HtmlString
    {
        if ($ids === []) {
            return new HtmlString('<span class="text-gray-400">None</span>');
        }

        $accuracy = self::weightAccuracy();
        $rows = DB::table('tbl_item_barcode as b')->leftJoin('tbl_location as l', 'l.id', '=', 'b.location')
            ->whereIn('b.id', $ids)->get(['b.id', 'b.barcode', 'b.description', 'b.gweight', 'b.location', 'l.code'])
            ->keyBy('id');

        $html = '<div class="text-sm space-y-1">';
        foreach ($ids as $id) {
            $r = $rows[$id] ?? null;
            if (! $r) {
                continue;
            }
            $html .= '<div><b>'.e($r->barcode).'</b> &nbsp;'.e($r->description)
                .' &nbsp;<span style="color:'.$color.'">'.number_format((float) $r->gweight, $accuracy).' g</span>'
                .((int) $r->location !== 0 ? ' &nbsp;<b>'.e((string) $r->code).'</b>' : '')
                .'</div>';
        }

        return new HtmlString($html.'</div>');
    }

    /** "12,34,56," - the legacy longtext format of availableitems / missingitems. */
    public static function idList(array $ids): string
    {
        return $ids === [] ? '' : implode(',', array_map('intval', $ids)).',';
    }

    public static function idsFromList(?string $list): array
    {
        return array_values(array_map('intval', array_filter(explode(',', (string) $list), fn ($v) => trim($v) !== '')));
    }
}

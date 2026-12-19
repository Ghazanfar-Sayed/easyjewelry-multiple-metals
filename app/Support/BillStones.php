<?php

namespace App\Support;

use App\Filament\Support\InvoiceMath;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;

/**
 * Stones on purchase bills (App\Support\Stones), shared by the Classic bill pages (enterbill, enterbill1,
 * enterbillwholesale, editbill, editbillwholesale) and the panel's App\Filament\Resources\Bills\Support\BillWriter:
 *
 *  - a line stores stone_weight / stone_rate / stone_value (ClassicDocumentInput::normalize() works the value
 *    out again on the server and puts it in productstonevalue[]);
 *  - a barcoded piece keeps its own stone weight (Classic dstoneweight[], panel pieces[].dstoneweight; a
 *    one-piece line takes the line's when none is given), its stone cost in the base currency (piece stone
 *    weight × the line's stone rate) and a pure weight of (gross − stones) × purity; the pieces' stone
 *    weights add up to the line's;
 *  - a non-barcode line adds its stone grams and their cost (base currency) to the item's stock row
 *    (App\Support\StoneStock), and editing / deleting the bill takes them out again.
 */
final class BillStones
{
    /** The Classic modal's per-piece stone weight, index-aligned with dgweight[]. */
    public const PIECE_FIELD = 'dstoneweight';

    /**
     * A line's stone columns from the Classic post (after ClassicDocumentInput::normalize()).
     *
     * @return array{stone_weight: float, stone_rate: float, stone_value: float}
     */
    public static function requestLine(Request $request, int $i): array
    {
        $value = fn (string $field): mixed => array_values((array) $request->input(Stones::REQUEST_FIELDS[$field], []))[$i] ?? 0;

        return [
            'stone_weight' => InvoiceMath::weight(max(0.0, InvoiceMath::num($value('stone_weight')))),
            'stone_rate' => round(max(0.0, InvoiceMath::num($value('stone_rate'))), 8),
            'stone_value' => InvoiceMath::amount(InvoiceMath::num($value('stone_value'))),
        ];
    }

    /**
     * The header's stone totals from the Classic post (ClassicDocumentInput::normalize() sums them).
     *
     * @return array{totalstoneweight: float, totalstonevalue: float}
     */
    public static function requestTotals(Request $request): array
    {
        return [
            'totalstoneweight' => InvoiceMath::weight(InvoiceMath::num($request->input('totalstoneweight', 0))),
            'totalstonevalue' => InvoiceMath::amount(InvoiceMath::num($request->input('totalstonevalue', 0))),
        ];
    }

    /**
     * The stone weight of each piece of a line: the posted one, or — a line of one piece whose piece carries
     * none — the line's own.
     *
     * @param  array<int|string, mixed>  $posted  piece key => posted stone weight (null / '' = none)
     * @return array<int|string, float>
     */
    public static function pieceWeights(array $posted, float $lineStoneWeight): array
    {
        $weights = array_map(fn (mixed $weight): float => InvoiceMath::weight(max(0.0, InvoiceMath::num($weight))), $posted);

        if (count($weights) === 1 && array_sum($weights) <= 0) {
            $weights[array_key_first($weights)] = InvoiceMath::weight(max(0.0, $lineStoneWeight));
        }

        return $weights;
    }

    /**
     * The Classic post's stone weight of every piece of line $i (keys of dgweight[]), see pieceWeights().
     *
     * @param  list<int|string>  $pieceKeys
     * @return array<int|string, float>
     */
    public static function requestPieceWeights(Request $request, array $pieceKeys, float $lineStoneWeight): array
    {
        $posted = array_values((array) $request->input(self::PIECE_FIELD, []));

        return self::pieceWeights(array_combine($pieceKeys, array_map(fn ($x) => $posted[$x] ?? null, $pieceKeys)) ?: [], $lineStoneWeight);
    }

    /**
     * The keys of the Classic modal rows (dproductid[] / dgweight[] ...) that belong to line $i.
     *
     * @return list<int>
     */
    public static function requestPieceKeys(Request $request, int $i): array
    {
        $item = array_values((array) $request->input('item_id', []))[$i] ?? null;
        $types = array_values((array) $request->input('countrowtypes', []));

        return array_values(array_filter(array_keys(array_values((array) $request->input('dproductid', [])), $item), fn (int $x): bool => $i == ($types[$x] ?? null)));
    }

    /**
     * The making per gram the STOCK keeps for a bill line: a line's unit making is per gram of its net weight
     * (WinGold's Making Rate × Net Weight, App\Support\Stones), while every stock report values the making as
     * unitmaking × GROSS weight (tbl_item_barcode / tbl_item_nonbarcode), so with stones the rate is scaled by
     * net ÷ gross and the stock's making still adds up to the line's making. Without stones it is the line's rate.
     */
    public static function stockUnitMaking(mixed $unitmaking, mixed $gweight, mixed $stoneWeight): float
    {
        $unitmaking = InvoiceMath::num($unitmaking);
        $gross = InvoiceMath::num($gweight);
        if (InvoiceMath::num($stoneWeight) <= 0 || $gross <= 0) {
            return $unitmaking;
        }

        return $unitmaking * Stones::netWeight($gross, $stoneWeight) / $gross;
    }

    /**
     * tbl_item_barcode columns of a piece: its pure weight from the net weight, its stones and their cost.
     *
     * @return array{pweight: float, stone_weight: float, stone_value: float}
     */
    public static function pieceColumns(mixed $gweight, float $stoneWeight, mixed $purity, mixed $stoneRate): array
    {
        return [
            'pweight' => Stones::netWeight($gweight, $stoneWeight) * InvoiceMath::num($purity),
            'stone_weight' => $stoneWeight,
            'stone_value' => Stones::baseValue($stoneWeight, $stoneRate),
        ];
    }

    /**
     * Why the pieces' stone weights cannot be saved, or null: on a barcoded line with stones they must add
     * up to the line's stone weight, and no piece may hold more stones than its gross weight.
     *
     * @param  array<int|string, float>  $pieceStones
     * @param  array<int|string, mixed>  $pieceGross
     */
    public static function pieceError(int $line, float $lineStoneWeight, array $pieceStones, array $pieceGross): ?string
    {
        $accuracy = InvoiceMath::weightAccuracy();
        foreach ($pieceStones as $key => $stones) {
            if ($stones > InvoiceMath::num($pieceGross[$key] ?? 0) + 0.5 / (10 ** $accuracy)) {
                return 'Line '.$line.': a piece cannot hold more stones than its gross weight.';
            }
        }

        $sum = InvoiceMath::weight(array_sum($pieceStones));
        if (($lineStoneWeight > 0 || $sum > 0) && abs($sum - $lineStoneWeight) > 0.5 / (10 ** $accuracy)) {
            return 'Line '.$line.': the pieces\' stone weights ('.number_format($sum, $accuracy).' g) must add up to the line\'s stone weight ('
                .number_format($lineStoneWeight, $accuracy).' g).';
        }

        return null;
    }

    /** pieceError() for every barcoded line of a Classic post (pieces marked readonly are counted too). */
    public static function requestError(Request $request): ?string
    {
        $barcodeable = array_values((array) $request->input('productbarcodeable', []));
        $gross = array_values((array) $request->input('dgweight', []));

        foreach (array_keys(array_values((array) $request->input('item_id', []))) as $i) {
            if ((int) ($barcodeable[$i] ?? 0) !== 1) {
                continue;
            }
            $keys = self::requestPieceKeys($request, $i);
            if ($keys === []) {
                continue;
            }
            $line = self::requestLine($request, $i);
            $error = self::pieceError($i + 1, $line['stone_weight'], self::requestPieceWeights($request, $keys, $line['stone_weight']),
                array_combine($keys, array_map(fn (int $x) => $gross[$x] ?? 0, $keys)));
            if ($error !== null) {
                return $error;
            }
        }

        return null;
    }

    /** A non-barcode purchase line: its stone grams and their cost (base currency) into the item's stock row. */
    public static function stockIn(int $itemId, int $branch, mixed $stoneWeight, mixed $stoneRate): void
    {
        $weight = InvoiceMath::num($stoneWeight);
        if ($weight > 0) {
            StoneStock::add($itemId, $branch, $weight, Stones::baseValue($weight, $stoneRate));
        }
    }

    /** The stones a saved non-barcode bill line brought in, taken out again (the bill edited or deleted). */
    public static function stockOut(object $detail): void
    {
        $weight = InvoiceMath::num($detail->stone_weight ?? 0);
        if ($weight > 0) {
            StoneStock::add((int) $detail->item_id, (int) $detail->branch, -$weight, -Stones::baseValue($weight, $detail->stone_rate ?? 0));
        }
    }

    /**
     * Each barcode of a bill with its stored stone weight (the Classic edit pages hand it to the pieces modal).
     *
     * @return array<int, float>
     */
    public static function pieceStonesOf(int $billId): array
    {
        return DB::table('tbl_item_barcode')->where('in_type', 1)->where('in_ref_id', $billId)
            ->pluck('stone_weight', 'id')->map(fn ($weight): float => (float) $weight)->all();
    }

    /** Whether a document (header row) or any of its lines carries stones: the prints / view pages show their columns only then. */
    public static function shown(object|array|null $header, iterable $lines = []): bool
    {
        if (InvoiceMath::num(((array) $header)['totalstoneweight'] ?? 0) > 0) {
            return true;
        }
        foreach ($lines as $line) {
            $line = (array) $line;
            if (InvoiceMath::num($line['stone_weight'] ?? ($line['detail']->stone_weight ?? 0)) > 0) {
                return true;
            }
        }

        return false;
    }
}

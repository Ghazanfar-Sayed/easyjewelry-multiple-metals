<?php

namespace App\Support;

use App\Filament\Support\TransactionMath;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;

/**
 * The fixing(s) an invoice or a bill raises when it is saved "With Hedge" (invoicehedgetype /
 * billhedgetype = 1). New with the metal types, no legacy file: the legacy pages inserted one
 * tbl_fix_metal row for the whole document (rates of the document, its total pure weight,
 * amount = subtotal − making) and every Classic / Filament save of an invoice or a bill now goes
 * through raise().
 *
 * A fixing is always for ONE metal (tbl_fix_metal.metal_type_id):
 *
 *   - a document whose lines are all of one metal raises the one row exactly as before, stamped
 *     with that metal;
 *   - a document with lines of several metals raises one row per metal, in Metal::all() order
 *     (Gold first):
 *       pweight  the pure weight of that metal's lines;
 *       amount   Σ (line subtotal − line making) of that metal's lines: the metal value the lines
 *                charged, the per-line form of the document's "subtotal − making";
 *       rate     Gold keeps the document's Rate (Ounce) / Rate (g) / $-AED rate; another metal its
 *                own rate per pure gram (Metal::rate(), the rate its lines are priced at) as Rate (g)
 *                and that in $ per ounce as Rate (Ounce) — 0 on a document that prices no metal
 *                (Rate (Ounce) 0);
 *       memo     the document plus the metal ("Invoice #12 · Silver"); the Fixing Ref stays the
 *                document's ("Invoice #12"), the Fixing # is each row's own id as for any fixing.
 *     The first metal takes what is left of the document's weight and amount, so the rows always add
 *     up to the one fixing the document raised before (the currency side of the books is unchanged).
 *
 * Every save of the document deletes and re-inserts its rows (as before); they belong to the
 * document's own audit log (FixMetalAuditService) and its edit guard covers them by invoice_id /
 * bill_id (EditGuard). MetalLedgerService::fixingsOf() reads a document with several fixings as
 * per-metal ones, and a document's ONLY fixing the old way (split by the document's lines).
 */
final class DocumentFixing
{
    /**
     * Insert the fixing(s) of a hedged document. Every row (one per metal) takes its Buy / Sell type
     * from App\Support\HedgeFixing::type($document, $documentType): an Unfix bill or an opening Buys, a
     * Fix bill Sells, an Unfix invoice Sells, a Fix invoice Buys.
     *
     * @param  string  $document  'bill', 'invoice' or 'opening'
     * @param  array<string, mixed>  $row  the one row the document raised before (every column but type and metal_type_id)
     * @param  iterable<array<string, mixed>>  $lines  each line's item_id, pweight, subtotal and totalmaking
     * @param  mixed  $documentType  billtype / invoicetype / openingtype (1 = Unfix, 2 = Fix)
     * @return list<int> the tbl_fix_metal ids, first metal first
     */
    public static function raise(string $document, array $row, iterable $lines, mixed $documentType): array
    {
        $row['type'] = HedgeFixing::type($document, $documentType);
        $parts = self::parts($lines);

        if (count($parts) < 2) {
            // one metal (or no line at all): the fixing of before, now with its metal — and, for a metal
            // other than Gold, that metal's own rate: the document's Rate (Ounce) is the gold rate, so a
            // Silver-only document's fixing read pure weight × the gold rate (in Edit Fixing too)
            $row['metal_type_id'] = array_key_first($parts) ?? Metal::GOLD;

            return [(int) DB::table('tbl_fix_metal')->insertGetId(self::metalRates($row, $row['metal_type_id']))];
        }

        $first = array_key_first($parts);
        $pweight = (float) ($row['pweight'] ?? 0);
        $amount = (float) ($row['amount'] ?? 0);
        $rows = [];

        foreach ($parts as $metal => $part) {
            if ($metal === $first) {
                continue;
            }
            $rows[$metal] = self::metalRow($row, $metal, $part['pweight'], $part['amount']);
            $pweight -= $rows[$metal]['pweight'];
            $amount -= $rows[$metal]['amount'];
        }

        $rows = [$first => self::metalRow($row, $first, $pweight, $amount)] + $rows;

        return array_values(array_map(fn (array $metalRow) => (int) DB::table('tbl_fix_metal')->insertGetId($metalRow), $rows));
    }

    /**
     * The lines of a Classic invoice / bill POST (item_id[], productpweight[], productsubtotal[],
     * producttotalmaking[]), in the shape raise() reads.
     *
     * @return list<array{item_id: int, pweight: float, subtotal: float, totalmaking: float}>
     */
    public static function requestLines(Request $request): array
    {
        $items = array_values((array) $request->input('item_id', []));
        $pweights = array_values((array) $request->input('productpweight', []));
        $subtotals = array_values((array) $request->input('productsubtotal', []));
        $makings = array_values((array) $request->input('producttotalmaking', []));

        $lines = [];
        foreach ($items as $i => $itemId) {
            $lines[] = [
                'item_id' => (int) $itemId,
                'pweight' => self::num($pweights[$i] ?? 0),
                'subtotal' => self::num($subtotals[$i] ?? 0),
                'totalmaking' => self::num($makings[$i] ?? 0),
            ];
        }

        return $lines;
    }

    /**
     * How the Metal field of a fixing raised from a document reads: "Follows Invoice #12" for a
     * document's only fixing (one metal, or an old fixing of a mixed document, split by its lines),
     * "Silver · Invoice #12" for one of the per-metal fixings of a mixed document. Null for a
     * stand-alone fixing.
     */
    public static function linkLabel(?object $fixing): ?string
    {
        if ($fixing === null) {
            return null;
        }

        [$column, $noun] = match (true) {
            (int) ($fixing->invoice_id ?? 0) > 0 => ['invoice_id', 'Invoice'],
            (int) ($fixing->bill_id ?? 0) > 0 => ['bill_id', 'Bill'],
            // the hedge of a metal opening (App\Support\OpeningPricing)
            (int) ($fixing->opening_id ?? 0) > 0 => ['opening_id', 'Opening'],
            default => [null, null],
        };

        if ($column === null) {
            return null;
        }

        $document = $noun.' #'.(int) $fixing->{$column};
        $siblings = DB::table('tbl_fix_metal')->where($column, (int) $fixing->{$column})->count();

        return $siblings > 1 ? Metal::label($fixing->metal_type_id ?? null).' · '.$document : 'Follows '.$document;
    }

    /**
     * Pure weight and metal value of the lines per metal, in Metal::all() order.
     *
     * @param  iterable<array<string, mixed>>  $lines
     * @return array<int, array{pweight: float, amount: float}>
     */
    private static function parts(iterable $lines): array
    {
        $sums = [];
        foreach ($lines as $line) {
            $itemId = (int) ($line['item_id'] ?? 0);
            if ($itemId <= 0) {
                continue;
            }
            $metal = Metal::ofItem($itemId);
            $sums[$metal]['pweight'] = ($sums[$metal]['pweight'] ?? 0.0) + self::num($line['pweight'] ?? 0);
            $sums[$metal]['amount'] = ($sums[$metal]['amount'] ?? 0.0)
                + self::num($line['subtotal'] ?? 0) - self::num($line['totalmaking'] ?? 0);
        }

        return array_intersect_key(array_replace(array_fill_keys(array_keys(Metal::all()), null), $sums), $sums);
    }

    /** @param  array<string, mixed>  $row */
    private static function metalRow(array $row, int $metal, float $pweight, float $amount): array
    {
        $row['metal_type_id'] = $metal;
        $row['pweight'] = TransactionMath::roundWeight($pweight);
        $row['amount'] = TransactionMath::roundAmount($amount);
        $row['memo'] = trim((string) ($row['memo'] ?? '')).' · '.Metal::label($metal);

        return self::metalRates($row, $metal);
    }

    /**
     * The rates of a fixing of $metal: Gold keeps the document's Rate (Ounce) / Rate (g); another metal
     * takes its own rate per pure gram (Metal::rate(), the rate its lines were priced at) as Rate (g) and
     * that in $ per ounce as Rate (Ounce) — 0 on a document that prices no metal (Rate (Ounce) 0) — so
     * the fixing's amount is its pure weight at its own Rate (g), as Edit Fixing works it out.
     *
     * @param  array<string, mixed>  $row
     * @return array<string, mixed>
     */
    private static function metalRates(array $row, int $metal): array
    {
        if ($metal !== Metal::GOLD) {
            $grate = (float) ($row['metalozrate'] ?? 0) > 0 ? Metal::rate($metal) : 0.0;
            $row['metalgrate'] = $grate;
            $row['metalozrate'] = TransactionMath::gToOz($grate, $row['metalexchangerate'] ?? 0);
        }

        return $row;
    }

    private static function num(mixed $value): float
    {
        return is_numeric($value) ? (float) $value : (float) str_replace(',', '', (string) $value);
    }
}

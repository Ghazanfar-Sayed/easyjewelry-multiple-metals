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
 *       amount   Σ (line subtotal − line making) of that metal's lines (the metal value the lines
 *                charged), scaled to the document's fixing amount: a hedged document's rounding is
 *                absorbed by its fixing (HedgeFixing::amount() = total − total making), shared pro rata,
 *                the largest metal taking the cent the shares leave;
 *       rate     Gold keeps the document's Rate (Ounce) / Rate (g) / $-AED rate; another metal its
 *                own rate per pure gram (Metal::rate(), the rate its lines are priced at) as Rate (g)
 *                and that in $ per ounce as Rate (Ounce) — 0 on a document that prices no metal
 *                (Rate (Ounce) 0);
 *       memo     the document plus the metal ("Invoice #12 · Silver"); the Fixing Ref stays the
 *                document's ("Invoice #12"), the Fixing # is each row's own id as for any fixing.
 *     The first metal takes what is left of the document's weight, the largest what is left of its
 *     amount, so the rows always add up to the one fixing the document raises.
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
     * @param  iterable<array<string, mixed>>  $lines  each line's item_id, pweight, subtotal, totalmaking and
     *                                                 stone_value (App\Support\Stones; missing = no stones)
     * @param  mixed  $documentType  billtype / invoicetype / openingtype (1 = Unfix, 2 = Fix)
     * @param  array<int, float>  $metalRates  metal => the document's own price of one pure gram of that metal,
     *                                         in place of its Metal Types rate (a non-gold purchase bill's
     *                                         metal_rate, App\Support\BillMetalRate::fixingRates())
     * @return list<int> the tbl_fix_metal ids, first metal first
     */
    public static function raise(string $document, array $row, iterable $lines, mixed $documentType, array $metalRates = []): array
    {
        $row['type'] = HedgeFixing::type($document, $documentType);
        $parts = self::parts($lines);

        if (count($parts) < 2) {
            // one metal (or no line at all): the fixing of before, now with its metal — and, for a metal
            // other than Gold, that metal's own rate: the document's Rate (Ounce) is the gold rate, so a
            // Silver-only document's fixing read pure weight × the gold rate (in Edit Fixing too)
            $row['metal_type_id'] = array_key_first($parts) ?? Metal::GOLD;

            return [(int) DB::table('tbl_fix_metal')->insertGetId(self::metalRates($row, $row['metal_type_id'], $metalRates))];
        }

        $first = array_key_first($parts);
        $pweight = (float) ($row['pweight'] ?? 0);
        $amount = (float) ($row['amount'] ?? 0);
        $rows = [];

        // the amounts: each metal's share of the row's amount, pro rata of its lines' metal value — a hedged
        // document's amount is total − total making (HedgeFixing::amount(), the rounding absorbed), so the
        // metals carry the rounding in proportion; the largest takes what rounding the shares leaves, so they
        // add up to the amount. Without rounding every metal keeps its lines' metal value exactly.
        $values = array_map(fn (array $part) => $part['amount'], $parts);
        $sum = array_sum($values);
        $largest = array_search(max($values), $values, true);
        $amounts = [];
        foreach ($values as $metal => $value) {
            if ($metal !== $largest) {
                $amounts[$metal] = TransactionMath::roundAmount(abs($sum) > 1e-9 ? $value * $amount / $sum : $value);
            }
        }
        $amounts[$largest] = $amount - array_sum($amounts);

        foreach ($parts as $metal => $part) {
            if ($metal === $first) {
                continue;
            }
            $rows[$metal] = self::metalRow($row, $metal, $part['pweight'], $amounts[$metal], $metalRates);
            $pweight -= $rows[$metal]['pweight'];
        }

        // the first metal takes what is left of the weight
        $rows = [$first => self::metalRow($row, $first, $pweight, $amounts[$first], $metalRates)] + $rows;

        return array_values(array_map(fn (array $metalRow) => (int) DB::table('tbl_fix_metal')->insertGetId($metalRow), $rows));
    }

    /**
     * The lines of a Classic invoice / bill POST (item_id[], productpweight[], productsubtotal[],
     * producttotalmaking[], productstonevalue[] — the stone value the server's normalize step worked
     * out), in the shape raise() reads.
     *
     * @return list<array{item_id: int, pweight: float, subtotal: float, totalmaking: float, stone_value: float}>
     */
    public static function requestLines(Request $request): array
    {
        $items = array_values((array) $request->input('item_id', []));
        $pweights = array_values((array) $request->input('productpweight', []));
        $subtotals = array_values((array) $request->input('productsubtotal', []));
        $makings = array_values((array) $request->input('producttotalmaking', []));
        $stones = array_values((array) $request->input(Stones::REQUEST_FIELDS['stone_value'], []));

        $lines = [];
        foreach ($items as $i => $itemId) {
            $lines[] = [
                'item_id' => (int) $itemId,
                'pweight' => self::num($pweights[$i] ?? 0),
                'subtotal' => self::num($subtotals[$i] ?? 0),
                'totalmaking' => self::num($makings[$i] ?? 0),
                'stone_value' => self::num($stones[$i] ?? 0),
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
            // the fixing a Purchase Fixing voucher raises when its Fixing Type is Hedge (App\Support\PurchaseFixingHedge)
            (int) ($fixing->purchase_fixing_id ?? 0) > 0 => ['purchase_fixing_id', 'Fixing & Premium'],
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
     * The document a fixing belongs to ("Bill #5", "Invoice #12", "Opening #3"), when that document
     * still exists; null for a stand-alone fixing (or a leftover whose document is gone).
     *
     * Such a fixing is raised, re-raised and removed by its document's own save / Unfix / delete,
     * so it is never edited or deleted on its own (it would leave the document hedged without it).
     */
    public static function owner(?object $fixing): ?string
    {
        if ($fixing === null) {
            return null;
        }

        foreach (['invoice_id' => ['tbl_invoice', 'Invoice'], 'bill_id' => ['tbl_bill', 'Bill'], 'opening_id' => ['tbl_opening', 'Opening'], 'purchase_fixing_id' => ['tbl_purchase_fixing', 'Fixing & Premium']] as $column => [$table, $noun]) {
            $id = (int) ($fixing->{$column} ?? 0);
            if ($id > 0 && DB::table($table)->where('id', $id)->exists()) {
                return $noun.' #'.$id;
            }
        }

        return null;
    }

    /** owner() of the fixing with this id. */
    public static function ownerOf(int $fixingId): ?string
    {
        return self::owner(DB::table('tbl_fix_metal')->where('id', $fixingId)->first(['invoice_id', 'bill_id', 'opening_id', 'purchase_fixing_id']));
    }

    /** Why the fixing cannot be edited / deleted on its own ($owner = owner()), for tooltips and refusals. */
    public static function lockMessage(string $owner): string
    {
        $noun = strtolower(strtok($owner, ' '));

        return 'This fixing belongs to '.$owner.'. It changes with the '.$noun.': Unfix, edit or delete the '.$noun.' instead.';
    }

    /**
     * Pure weight and metal value (subtotal − making − stones) of the lines per metal, in Metal::all() order.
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
                + self::num($line['subtotal'] ?? 0) - self::num($line['totalmaking'] ?? 0) - self::num($line['stone_value'] ?? 0);
        }

        return array_intersect_key(array_replace(array_fill_keys(array_keys(Metal::all()), null), $sums), $sums);
    }

    /**
     * @param  array<string, mixed>  $row
     * @param  array<int, float>  $metalRates  see raise()
     */
    private static function metalRow(array $row, int $metal, float $pweight, float $amount, array $metalRates = []): array
    {
        $row['metal_type_id'] = $metal;
        $row['pweight'] = TransactionMath::roundWeight($pweight);
        $row['amount'] = TransactionMath::roundAmount($amount);
        $row['memo'] = trim((string) ($row['memo'] ?? '')).' · '.Metal::label($metal);

        return self::metalRates($row, $metal, $metalRates);
    }

    /**
     * The rates of a fixing of $metal: Gold keeps the document's Rate (Ounce) / Rate (g); another metal
     * takes its own rate per pure gram (Metal::rate(), the rate its lines were priced at) as Rate (g) and
     * that in $ per ounce as Rate (Ounce) — 0 on a document that prices no metal (Rate (Ounce) 0) — so
     * the fixing's amount is its pure weight at its own Rate (g), as Edit Fixing works it out.
     * A document that prices the metal at its own rate ($metalRates: a non-gold purchase bill's metal_rate,
     * App\Support\BillMetalRate) gives the fixing that rate instead of Metal::rate().
     *
     * @param  array<string, mixed>  $row
     * @param  array<int, float>  $metalRates  see raise()
     * @return array<string, mixed>
     */
    private static function metalRates(array $row, int $metal, array $metalRates = []): array
    {
        if ($metal !== Metal::GOLD) {
            $grate = match (true) {
                array_key_exists($metal, $metalRates) => (float) $metalRates[$metal],
                (float) ($row['metalozrate'] ?? 0) > 0 => Metal::rate($metal),
                default => 0.0,
            };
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

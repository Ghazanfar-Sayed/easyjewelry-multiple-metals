<?php

namespace App\Services;

use App\Support\Metal;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;

/**
 * The Party Statement split by metal (metal types, no legacy file) — shared by the Filament page and
 * its print sheet (App\Filament\Pages\Reports\PartyStatement) and the Classic pages
 * (PartystatementController, Partystatement1Controller).
 *
 * A ledger row of either UI may carry `parts`: metal => ['w' => pure weight, 'a' => amount] of the
 * metals other than Gold it moves (a null part = the whole row value); Gold is what they leave of the
 * row. splitRow() turns a row into one row per metal, sections() into one statement per metal, each
 * with its own opening, running pure-weight and amount balances and closing. Rows with no metal of
 * their own (currency vouchers, journals, the currency opening) are Gold's, the default metal, so the
 * amounts of all sections add up to the party's balance and each metal's closing is
 * PartyBalanceService::metalBalances() of that metal.
 *
 * What the screens show of it: a metal tab is grams only (gramSectionOf(): no currency, no money-only
 * rows); money lives only on the "All metals" tab (currencyRows()). The split amounts stay in
 * sections() for the combined print of a party with one metal.
 *
 * Which metal, as PartyBalanceService and the Trial Balance's metal sheets split them: a document, a
 * metal voucher and a Metal Opening by the metal of their line items; a fixing by
 * MetalLedgerService::fixingShares(); a position and a party opening by their own metal.
 */
final class PartyStatementMetals
{
    /**
     * The non-gold part of a document: the pure weight and the amount of its lines whose item is
     * another metal, per metal. Gold takes the rest of the row (Metal::normalise: no item = Gold).
     *
     * @return array<int, array{w: float|null, a: float|null}>
     */
    public static function lineParts(string $details, string $key, int|string $docId, string $amountColumn): array
    {
        $lines = DB::table($details.' as d')
            ->leftJoin('tbl_item as i', 'i.id', '=', 'd.item_id')
            ->where('d.'.$key, $docId)
            ->groupBy('i.metal_type_id')
            ->selectRaw('i.metal_type_id as metal, coalesce(sum(d.pweight), 0) as w, coalesce(sum(d.'.$amountColumn.'), 0) as a')
            ->get();

        return self::otherMetals($lines);
    }

    /** A metal voucher: the pure weight of its lines whose item is another metal (no amount). */
    public static function transactionParts(int|string $voucherId, array $range): array
    {
        $lines = DB::table('tbl_transaction_metal as d')
            ->leftJoin('tbl_item as i', 'i.id', '=', 'd.item_id')
            ->whereBetween('d.date', $range)
            ->where('d.transaction_metal_id', $voucherId)
            ->groupBy('i.metal_type_id')
            ->selectRaw('i.metal_type_id as metal, coalesce(sum(d.pweight), 0) as w, 0 as a')
            ->get();

        return self::otherMetals($lines);
    }

    /**
     * The parts of many fixings at once: fixing id => parts, each metal's share of its pure weight and
     * amount exactly as the Trial Balance's metal sheets take it (MetalLedgerService::fixingShares():
     * raised from a mixed invoice / bill, that document's split; otherwise its own metal).
     *
     * @param  iterable<object>  $fixings  tbl_fix_metal rows (id, pweight, amount)
     * @return array<int, array<int, array{w: float, a: float}>>
     */
    public static function fixingParts(iterable $fixings): array
    {
        $fixings = Collection::make($fixings);
        $others = array_values(array_diff(array_keys(Metal::all()), [Metal::GOLD]));
        $parts = [];

        if ($fixings->isEmpty() || $others === []) {
            return $parts;
        }

        $ledger = new MetalLedgerService;
        foreach ($others as $metal) {
            $shares = $ledger->fixingShares($metal, $fixings->pluck('id'));
            foreach ($fixings as $fixing) {
                $share = (float) ($shares[(int) $fixing->id] ?? 0.0);
                if ($share != 0.0) {
                    $parts[(int) $fixing->id][$metal] = ['w' => (float) $fixing->pweight * $share, 'a' => (float) $fixing->amount * $share];
                }
            }
        }

        return $parts;
    }

    /** A row that belongs wholly to one metal (a null part = the whole row value). */
    public static function singleMetalParts(mixed $metal): array
    {
        $metal = Metal::normalise($metal);

        return $metal === Metal::GOLD ? [] : [$metal => ['w' => null, 'a' => null]];
    }

    /**
     * One ledger row as metal => [metal_debit, metal_credit, currency_debit, currency_credit]:
     * every other metal its part (on the side the row moves), Gold the rest.
     *
     * @return array<int, array{metal_debit: float, metal_credit: float, currency_debit: float, currency_credit: float}>
     */
    public static function splitRow(array $r): array
    {
        $gold = [
            'metal_debit' => (float) $r['metal_debit'], 'metal_credit' => (float) $r['metal_credit'],
            'currency_debit' => (float) $r['currency_debit'], 'currency_credit' => (float) $r['currency_credit'],
        ];
        $out = [];

        foreach ($r['parts'] ?? [] as $metal => $part) {
            $mine = [];
            foreach (array_keys($gold) as $field) {
                $whole = (float) $r[$field];
                $piece = str_starts_with($field, 'metal') ? $part['w'] : $part['a'];
                $mine[$field] = $whole == 0.0 ? 0.0 : ($piece === null ? $whole : (float) $piece);
                $gold[$field] -= $mine[$field];
            }
            $out[(int) $metal] = $mine;
        }

        return [Metal::GOLD => $gold] + $out;
    }

    /**
     * The statement per metal: Gold first, then every other metal the party has moved. Each
     * section has its own opening, rows with running pure-weight and amount balances, and closing.
     *
     * @param  array{0: float, 1: float}  $opening  overall [pure, currency] opening balance
     * @param  array<int, array<string, mixed>>  $ledger  sorted rows of the period
     * @param  array<int, array<string, mixed>>  $prior  rows before the period (already in $opening)
     * @return list<array{metal: int, name: string, rows: list<array<string, mixed>>, closing_metal: float, closing_currency: float}>
     */
    public static function sections(object $party, array $opening, array $ledger, array $prior, int $weight, int $amount): array
    {
        $names = Metal::options();
        $open = [];

        // the party's own metal opening (tbl_party) is in the opening of its metal
        $partyMetal = Metal::normalise($party->metal_opening_metal_type_id ?? null, $names);
        $metalOpening = (float) ($party->metal_opening_balance ?? 0) * ((int) ($party->metal_opening_creditdebit ?? 0) === 0 ? -1 : 1);
        if ($partyMetal !== Metal::GOLD && $metalOpening != 0.0) {
            $open[$partyMetal] = [$metalOpening, 0.0];
        }
        foreach ($prior as $r) {
            foreach (self::splitRow($r) as $metal => $v) {
                if ($metal === Metal::GOLD) {
                    continue;
                }
                $open[$metal][0] = ($open[$metal][0] ?? 0.0) + $v['metal_debit'] - $v['metal_credit'];
                $open[$metal][1] = ($open[$metal][1] ?? 0.0) + $v['currency_debit'] - $v['currency_credit'];
            }
        }
        // Gold: what the other metals leave of the overall opening
        $open[Metal::GOLD] = [
            (float) $opening[0] - array_sum(array_column($open, 0)),
            (float) $opening[1] - array_sum(array_column($open, 1)),
        ];

        $rowsBy = [];
        foreach ($ledger as $r) {
            foreach (self::splitRow($r) as $metal => $v) {
                if (abs($v['metal_debit']) + abs($v['metal_credit']) + abs($v['currency_debit']) + abs($v['currency_credit']) > 0.0000001) {
                    $rowsBy[$metal][] = array_merge($r, $v);
                }
            }
        }

        $sections = [];
        foreach ($names as $metal => $name) {
            [$pure, $money] = $open[$metal] ?? [0.0, 0.0];
            if ($metal !== Metal::GOLD && empty($rowsBy[$metal]) && round($pure, $weight) == 0.0 && round($money, $amount) == 0.0) {
                continue;
            }

            $sections[] = self::section($metal, $name, $pure, $money, $rowsBy[$metal] ?? [], $weight, $amount);
        }

        return $sections;
    }

    /**
     * The section of one metal (a metal tab), or an empty one — a zero opening and no rows — for a
     * metal the party never moved.
     *
     * @param  list<array<string, mixed>>  $sections  sections()
     * @return array{metal: int, name: string, rows: list<array<string, mixed>>, closing_metal: float, closing_currency: float}
     */
    public static function sectionOf(array $sections, int $metal, int $weight, int $amount): array
    {
        foreach ($sections as $section) {
            if ($section['metal'] === $metal) {
                return $section;
            }
        }

        return self::section($metal, Metal::label($metal), 0.0, 0.0, [], $weight, $amount);
    }

    /**
     * A metal tab (both UIs, and the print sheet of a metal tab): grams only — money lives only on
     * the "All metals" tab. That metal's opening, the rows that move that metal (its pure weight
     * debit / credit and running balance) and its closing; a row that moves none of it (a currency
     * voucher, a journal, a fixing's or document's money of another metal) is left out, and no
     * currency field is kept. The closing is PartyBalanceService::metalBalances() of that metal.
     *
     * @param  list<array<string, mixed>>  $sections  sections()
     * @return array{metal: int, name: string, rows: list<array<string, mixed>>, closing_metal: float}
     */
    public static function gramSectionOf(array $sections, int $metal, int $weight, int $amount): array
    {
        return self::gramSection(self::sectionOf($sections, $metal, $weight, $amount));
    }

    /**
     * One section of sections() as grams only (see gramSectionOf()).
     *
     * @param  array{metal: int, name: string, rows: list<array<string, mixed>>, closing_metal: float}  $section
     * @return array{metal: int, name: string, rows: list<array<string, mixed>>, closing_metal: float}
     */
    public static function gramSection(array $section): array
    {
        $money = ['currency_debit', 'currency_credit', 'currency_balance'];
        $rows = [];
        foreach ($section['rows'] as $i => $r) {
            // the opening row stays; a row that moves none of this metal goes
            if ($i > 0 && abs((float) $r['metal_debit']) + abs((float) $r['metal_credit']) <= 0.0000001) {
                continue;
            }
            $rows[] = array_diff_key($r, array_flip($money));
        }

        return [
            'metal' => $section['metal'],
            'name' => $section['name'],
            'rows' => $rows,
            'closing_metal' => $section['closing_metal'],
        ];
    }

    /**
     * The currency ledger of the "All metals" tab: the opening row, then only the rows that move
     * money, each with its running currency balance.
     *
     * @param  list<array<string, mixed>>  $ledger  sorted rows of the period
     * @return list<array<string, mixed>>
     */
    public static function currencyRows(float $opening, array $ledger, int $amount): array
    {
        $money = round($opening, $amount);
        $rows = [[
            'date' => null, 'type' => 'Opening Balance', 'doc_id' => '-', 'reference' => '-',
            'currency_debit' => max($money, 0.0), 'currency_credit' => max(-$money, 0.0), 'currency_balance' => $money,
        ]];

        foreach ($ledger as $r) {
            if (abs((float) $r['currency_debit']) + abs((float) $r['currency_credit']) <= 0.0000001) {
                continue;
            }
            $money = round($money + (float) $r['currency_debit'] - (float) $r['currency_credit'], $amount);
            $rows[] = array_merge($r, ['currency_balance' => $money]);
        }

        return $rows;
    }

    /** @param  list<array<string, mixed>>  $ledger  the metal's rows, its own parts already merged in */
    private static function section(int $metal, string $name, float $pure, float $money, array $ledger, int $weight, int $amount): array
    {
        $pure = round($pure, $weight);
        $money = round($money, $amount);

        $rows = [[
            'date' => null, 'type' => 'Opening Balance', 'doc_id' => '-', 'reference' => '-',
            'metal_debit' => max($pure, 0.0), 'metal_credit' => max(-$pure, 0.0), 'metal_balance' => $pure,
            'currency_debit' => max($money, 0.0), 'currency_credit' => max(-$money, 0.0), 'currency_balance' => $money,
        ]];
        foreach ($ledger as $r) {
            $pure = round($pure + $r['metal_debit'] - $r['metal_credit'], $weight);
            $money = round($money + $r['currency_debit'] - $r['currency_credit'], $amount);
            $rows[] = array_merge($r, ['metal_balance' => $pure, 'currency_balance' => $money]);
        }

        return ['metal' => $metal, 'name' => $name, 'rows' => $rows, 'closing_metal' => $pure, 'closing_currency' => $money];
    }

    /**
     * @param  iterable<object>  $lines  rows of metal, w (pure weight), a (amount)
     * @return array<int, array{w: float, a: float}>
     */
    private static function otherMetals(iterable $lines): array
    {
        $parts = [];
        foreach ($lines as $line) {
            $metal = Metal::normalise($line->metal);
            if ($metal === Metal::GOLD) {
                continue;
            }
            $parts[$metal]['w'] = ($parts[$metal]['w'] ?? 0.0) + (float) $line->w;
            $parts[$metal]['a'] = ($parts[$metal]['a'] ?? 0.0) + (float) $line->a;
        }

        return $parts;
    }
}

<?php

namespace App\Support;

use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * The Hedge Voucher of a hedged purchase bill / sales invoice: the second page of the document's print
 * (and the stand-alone /billhedgevoucher, /hedgevoucher pages), as the legacy Tax Bill printed it
 * (Al Othmaniy MPF-1443 → "Sale Hedge Voucher" SHV-1443: Pure Gold 1,000.001 g, 500,000.56;
 * "Credited GOLD(g)" and "Debited AED", amounts in words).
 *
 * Its figures are the document's fixing rows (tbl_fix_metal.bill_id / invoice_id, App\Support\HedgeFixing),
 * not the document: one row per fixing (one per metal on a document with lines of several metals), the
 * pure weight and the metal amount of each. Its type follows the fixing's direction:
 *
 *   Sell fixing (type 1)  "Sale Hedge Voucher"      SHV-<number>   Credited <METAL>(g), Debited <currency>
 *   Buy fixing  (type 0)  "Purchase Hedge Voucher"  PHV-<number>   Debited <METAL>(g), Credited <currency>
 *
 * (a hedged Fix bill and a hedged Unfix invoice Sell, a hedged Unfix bill and a hedged Fix invoice Buy).
 * <number> is the number the first page prints after its prefix: the document id. A document W/O Hedge
 * has no voucher, even if an old fixing is still linked to it.
 *
 * Its footer (decision 2026-11-30) is not the fixing's own debit / credit but the NET effect of the whole
 * document with its hedge on the party (net()): what the party statement moves for this document, by the
 * rules of App\Services\PartyBalanceService (+ = debited, the party owes; − = credited, it is owed):
 *
 *   bill     Unfix (billtype 1)       −pure grams, −totalmaking       Fix (2)  −total
 *   invoice  Unfix (invoicetype 1)    +pure grams, +totalmaking       Fix (2)  +total
 *   fixing   Buy (type 0)             +pweight, −amount               Sell (1) −pweight, +amount
 *
 * With the fixing = total − totalmaking (App\Support\HedgeFixing::amount()) the money row is always the
 * document's total making, e.g. demo Bill #1 (Fix + Hedge, total 552,500, totalmaking 52,500, Sell fixing
 * 1,000 g / 500,000.00): "Credited GOLD(g) 1,000.000" and "Credited AED 52,500.00"; a hedged Unfix bill
 * nets its grams to 0.000 and credits fixing + making + VAT.
 *
 * Stones (App\Support\Stones, user 2026-12-19): a document whose lines carry stones prints them under the
 * fixing (stones()): each such line's gross weight, stone weight, net weight (gross − stones), stone rate per
 * gram (base currency) and stone value. The fixing's grams and amount never include them: the pure weight is
 * net × purity and the fixing amount total − totalmaking leaves the stone value (part of totalmaking) out.
 */
final class DocumentHedgeVoucher
{
    /** kind => [header table, fixing link column, hedge column] */
    public const KINDS = [
        'bill' => ['tbl_bill', 'bill_id', 'billhedgetype'],
        'invoice' => ['tbl_invoice', 'invoice_id', 'invoicehedgetype'],
    ];

    /** Gold's metal type id (App\Support\Metal::GOLD where the database has metal types). */
    private const GOLD = 1;

    /** @var array<int, string>|null metal type id => name (tbl_metal_type where the database has it) */
    private static ?array $metalNames = null;

    /**
     * The voucher pages of a document: one per fixing direction (a hedge raises one direction, so normally one).
     *
     * @return list<array{type: int, title: string, prefix: string, number: string, rows: list<array{desc: string, metal: string, pweight: float, amount: float}>,
     *     pweight: float, amount: float, metals: list<array{label: string, pweight: float}>, currency: string, ozrate: float, gramrate: float, ratemetal: string|null,
     *     net: array{metals: list<array{label: string, credited: bool, pweight: float}>, money: array{credited: bool, amount: float}, currency: string},
     *     stones: array{rows: list<array{desc: string, gweight: float, stone_weight: float, net_weight: float, stone_rate: float, stone_value: float}>,
     *         gweight: float, stone_weight: float, net_weight: float, stone_value: float, rate_currency: string, currency: string}|null}>
     */
    public static function pages(string $kind, ?object $document): array
    {
        if ($document === null || ! isset(self::KINDS[$kind])) {
            return [];
        }
        [, $link, $hedgeColumn] = self::KINDS[$kind];

        if ((int) ($document->{$hedgeColumn} ?? 0) !== HedgeFixing::HEDGE) {
            return [];
        }

        $fixings = DB::table('tbl_fix_metal')->where($link, (int) $document->id)->orderBy('id')->get();
        if ($fixings->isEmpty()) {
            return [];
        }

        // the footer: the document's net effect on the party, the same on every page of the document
        $net = self::net($kind, $document, $fixings);
        // the document's stones, apart from the fixing (null without any)
        $stones = self::stones($kind, $document);

        $pages = [];
        // Sell first: the direction of a hedged Fix bill / Unfix invoice (the legacy page order)
        foreach ($fixings->groupBy(fn ($f) => (int) $f->type)->sortKeysDesc() as $type => $group) {
            $sell = (int) $type === HedgeFixing::SELL;
            $rows = [];
            $metals = [];
            foreach ($group as $fixing) {
                $metal = self::metalName((int) ($fixing->metal_type_id ?? 1));
                $rows[] = ['desc' => 'Pure '.$metal, 'metal' => $metal, 'pweight' => (float) $fixing->pweight, 'amount' => (float) $fixing->amount];
                $metals[$metal] = ($metals[$metal] ?? 0.0) + (float) $fixing->pweight;
            }
            $first = $group->first();

            $pages[] = [
                'type' => (int) $type,
                'title' => $sell ? 'Sale Hedge Voucher' : 'Purchase Hedge Voucher',
                'prefix' => $sell ? 'SHV' : 'PHV',
                'number' => ($sell ? 'SHV' : 'PHV').'-'.$document->id,
                'rows' => $rows,
                'pweight' => (float) $group->sum(fn ($f) => (float) $f->pweight),
                'amount' => (float) $group->sum(fn ($f) => (float) $f->amount),
                'metals' => array_map(fn (string $name, float $grams) => ['label' => strtoupper($name).'(g)', 'pweight' => $grams], array_keys($metals), array_values($metals)),
                'currency' => (string) fetchcurrencyabb($first->currency ?? $document->currency ?? 1),
                'ozrate' => (float) ($first->metalozrate ?? 0),
                'gramrate' => PrintGoldRate::gram($first),
                // a page of one metal other than Gold (a non-gold bill's / invoice's hedge, App\Support\DocumentMetalRate) prints that
                // metal's rate per pure gram, not a gold ounce rate: the metal's name, else null
                'ratemetal' => self::rateMetal($group),
                'net' => $net,
                'stones' => $stones,
            ];
        }

        return $pages;
    }

    /** The metal name of a voucher page whose fixings are all of one metal other than Gold, else null. */
    private static function rateMetal(iterable $fixings): ?string
    {
        $metals = [];
        foreach ($fixings as $fixing) {
            $metals[(int) ($fixing->metal_type_id ?? self::GOLD) ?: self::GOLD] = true;
        }

        return count($metals) === 1 && ! isset($metals[self::GOLD]) ? self::metalName((int) array_key_first($metals)) : null;
    }

    /**
     * The net effect of a hedged document and its fixing rows on the party (see the class comment): per
     * metal the pure grams, and the money, each with its side (credited = the party is owed). A zero takes
     * the document's own side (a bill credits its supplier, an invoice debits its customer), so a hedged
     * Unfix bill prints "Credited GOLD(g) 0.000". Gold is the document's pure weight less its lines of the
     * other metals (as PartyBalanceService::metalBalances() splits it); without metal types it is all Gold.
     *
     * @param  iterable<object>|null  $fixings  its tbl_fix_metal rows (null: read here)
     * @return array{metals: list<array{label: string, credited: bool, pweight: float}>, money: array{credited: bool, amount: float}, currency: string}
     */
    public static function net(string $kind, object $document, ?iterable $fixings = null): array
    {
        [$table, $link] = self::KINDS[$kind];
        $typeColumn = $kind === 'bill' ? 'billtype' : 'invoicetype';
        // the stored row: the figures the party statement reads
        $stored = DB::table($table)->where('id', (int) $document->id)->first() ?? $document;
        $fixings ??= DB::table('tbl_fix_metal')->where($link, (int) $document->id)->orderBy('id')->get();

        // + = the party is debited (owes), − = credited
        $sign = $kind === 'bill' ? -1.0 : 1.0;
        $grams = [];
        $money = 0.0;
        $type = (int) ($stored->{$typeColumn} ?? 0);
        if ($type === HedgeFixing::UNFIX) {
            $money += $sign * (float) ($stored->totalmaking ?? 0);
            $total = (float) ($stored->totalpweight ?? 0);
            $others = self::otherMetalGrams($kind, (int) $document->id);
            // no "GOLD(g) 0.000" line on a document of only other metals (a silver invoice)
            $gold = $total - array_sum($others);
            if ($others === [] || round($gold, (int) cfg('weight_accuracy')) != 0) {
                $grams[self::GOLD] = $sign * $gold;
            }
            foreach ($others as $metal => $pweight) {
                $grams[$metal] = $sign * $pweight;
            }
        } elseif ($type === HedgeFixing::FIX) {
            $money += $sign * (float) ($stored->total ?? 0);
        }

        foreach ($fixings as $fixing) {
            $buy = (int) $fixing->type === HedgeFixing::BUY;
            $metal = (int) ($fixing->metal_type_id ?? self::GOLD) ?: self::GOLD;
            $grams[$metal] = ($grams[$metal] ?? 0.0) + ($buy ? 1 : -1) * (float) $fixing->pweight;
            $money += ($buy ? -1 : 1) * (float) $fixing->amount;
        }
        ksort($grams);

        $weightAccuracy = (int) cfg('weight_accuracy');
        $amountAccuracy = (int) cfg('amount_accuracy');
        $side = function (float $value, int $accuracy) use ($kind): bool {
            $value = round($value, $accuracy);

            return $value == 0 ? $kind === 'bill' : $value < 0;
        };

        $party = DB::table('tbl_party')->where('id', (int) ($stored->party ?? 0))->first();
        $first = collect($fixings)->first();

        return [
            'metals' => array_values(array_map(fn (int $metal, float $value) => [
                'label' => strtoupper(self::metalName($metal)).'(g)',
                'credited' => $side($value, $weightAccuracy),
                'pweight' => abs(round($value, $weightAccuracy)),
            ], array_keys($grams), array_values($grams))),
            'money' => ['credited' => $side($money, $amountAccuracy), 'amount' => abs(round($money, $amountAccuracy))],
            // the party's balance is in its own currency
            'currency' => (string) fetchcurrencyabb($party->currency ?? $first->currency ?? $stored->currency ?? 1),
        ];
    }

    /**
     * The lines of a document that carry stones (App\Support\Stones), for the voucher's stones table; null
     * when it has none (a document without stones prints its voucher as before).
     *
     * @return array{rows: list<array{desc: string, gweight: float, stone_weight: float, net_weight: float, stone_rate: float, stone_value: float}>,
     *     gweight: float, stone_weight: float, net_weight: float, stone_value: float, rate_currency: string, currency: string}|null
     */
    public static function stones(string $kind, object $document): ?array
    {
        [$table] = self::KINDS[$kind];
        [$details, $key] = $kind === 'bill' ? ['tbl_bill_details', 'bill_id'] : ['tbl_invoice_details', 'invoice_id'];
        if (! Schema::hasColumn($details, 'stone_weight')) {
            return null;
        }

        $rows = [];
        foreach (DB::table($details)->where($key, (int) $document->id)->where('stone_weight', '>', 0)->orderBy('id')->get() as $line) {
            $rows[] = [
                'desc' => (string) $line->description,
                'gweight' => (float) $line->gweight,
                'stone_weight' => (float) $line->stone_weight,
                'net_weight' => Stones::netWeight($line->gweight, $line->stone_weight),
                'stone_rate' => (float) $line->stone_rate,
                'stone_value' => (float) $line->stone_value,
            ];
        }
        if ($rows === []) {
            return null;
        }

        $currency = DB::table($table)->where('id', (int) $document->id)->value('currency') ?? $document->currency ?? 1;
        $sum = fn (string $field): float => array_sum(array_column($rows, $field));

        return [
            'rows' => $rows,
            'gweight' => $sum('gweight'),
            'stone_weight' => $sum('stone_weight'),
            'net_weight' => $sum('net_weight'),
            'stone_value' => $sum('stone_value'),
            // the stone rate is per gram in the base currency, the value in the document's currency
            'rate_currency' => (string) fetchcurrencyabb(1),
            'currency' => (string) fetchcurrencyabb($currency),
        ];
    }

    /** @return array<int, float> metal type id => pure grams of the document's lines of the metals but Gold */
    private static function otherMetalGrams(string $kind, int $id): array
    {
        if (! Schema::hasColumn('tbl_item', 'metal_type_id')) {
            return [];
        }
        [$details, $key] = $kind === 'bill' ? ['tbl_bill_details', 'bill_id'] : ['tbl_invoice_details', 'invoice_id'];

        return DB::table($details.' as d')
            ->join('tbl_item as i', 'i.id', '=', 'd.item_id')
            ->where('d.'.$key, $id)
            ->where('i.metal_type_id', '<>', self::GOLD)
            ->groupBy('i.metal_type_id')
            ->get(['i.metal_type_id as metal', DB::raw('coalesce(sum(d.pweight), 0) as grams')])
            ->mapWithKeys(fn ($row) => [(int) $row->metal => (float) $row->grams])
            ->all();
    }

    /** The name of a metal type ("Gold" where the database has no metal types). */
    public static function metalName(int $id): string
    {
        if (self::$metalNames === null) {
            self::$metalNames = Schema::hasTable('tbl_metal_type')
                ? DB::table('tbl_metal_type')->pluck('name', 'id')->map(fn ($name) => trim((string) $name))->all()
                : [];
        }

        $name = self::$metalNames[$id] ?? '';

        return $name !== '' ? $name : 'Gold';
    }

    /** Tests and long-running workers: forget the cached metal names. */
    public static function flush(): void
    {
        self::$metalNames = null;
    }
}

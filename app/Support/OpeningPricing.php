<?php

namespace App\Support;

use App\Filament\Support\BillMath;
use Illuminate\Support\Facades\DB;

/**
 * Fix / Unfix, Hedge and the gold Rate (Ounce) of a Metal Opening (new, no legacy file). A metal
 * opening behaves like a purchase bill bought from the shareholder in its "From":
 *
 *   Unfix (default, every opening before this)  the shareholder is owed the GRAMS of each metal and
 *                                                the making in money; the stock comes in. No rate.
 *   Fix                                          the metal is priced at the opening's rate — Gold at
 *                                                its own Rate (Ounce): pure weight × Rate (g)
 *                                                (BillMath::metalValue(), the formula of Enter Bill's
 *                                                Manual Rate and of the Metal Fixing page), any other
 *                                                metal at its Metal Types rate per pure gram
 *                                                (Metal::rate()) — so the shareholder is owed MONEY
 *                                                (metal value + making) and no grams. Never at the
 *                                                navbar Karat Rates: they are a price per GROSS gram
 *                                                of today, while the opening stores and shows only its
 *                                                own Rate (Ounce) / Rate (g), and a hedge fixing's
 *                                                amount must be its pure weight × its rate.
 *   Unfix + Hedge                                as Unfix, plus one Metal Fixing per metal for the
 *                                                shareholder (App\Support\DocumentFixing, linked by
 *                                                tbl_fix_metal.opening_id) at the same rates, so the
 *                                                grams owed are fixed into money. The fixing is a BUY
 *                                                (type 0, Currency to Metal): the company buys the grams
 *                                                it owes the shareholder (a Sell would double them).
 *
 * The values are worked out on the server from what is stored, never taken from the browser: sync()
 * after every write of an opening (Open Metal and Edit Opening in both UIs, Opening Balances' Stock tab)
 * prices each line into tbl_opening_details.metalvalue (in the shareholder's currency, like the making),
 * totals it into tbl_opening.totalmetalvalue and deletes and re-raises the hedge fixings. The line
 * value is kept on a hedged Unfix opening too (it is the fixings' amount); every reader counts it as
 * money owed only when the opening is Fix (isFix() / FIX_SQL).
 */
final class OpeningPricing
{
    public const UNFIX = 1;

    public const FIX = 2;

    public const HEDGE = 1;

    public const NO_HEDGE = 2;

    /** tbl_fix_metal.type of a hedge fixing: 0 = Buy (Currency to Metal), as App\Support\HedgeFixing::type('opening', Unfix) */
    public const HEDGE_FIXING_TYPE = HedgeFixing::BUY;

    public const TYPES = [self::UNFIX => 'Unfix', self::FIX => 'Fix'];

    public const HEDGES = [self::HEDGE => 'Hedge', self::NO_HEDGE => 'W/O Hedge'];

    /** SQL: a line's metal value as money owed, $alias the tbl_opening alias, $details the tbl_opening_details one. */
    public static function fixValueSql(string $alias = 'o', string $details = 'd'): string
    {
        return "(case when {$alias}.openingtype = ".self::FIX." then coalesce({$details}.metalvalue, 0) else 0 end)";
    }

    /** SQL: a line's pure weight owed to the shareholder (none on a Fix opening). */
    public static function unfixWeightSql(string $column, string $alias = 'o'): string
    {
        return "(case when {$alias}.openingtype = ".self::FIX." then 0 else {$column} end)";
    }

    public static function type(mixed $value): int
    {
        return (int) $value === self::FIX ? self::FIX : self::UNFIX;
    }

    /** Only an Unfix opening is hedged. */
    public static function hedge(mixed $type, mixed $value): int
    {
        return self::type($type) === self::UNFIX && (int) $value === self::HEDGE ? self::HEDGE : self::NO_HEDGE;
    }

    public static function isFix(object|array|null $opening): bool
    {
        return self::type(data_get($opening, 'openingtype')) === self::FIX;
    }

    public static function isHedged(object|array|null $opening): bool
    {
        return self::hedge(data_get($opening, 'openingtype'), data_get($opening, 'openinghedgetype')) === self::HEDGE;
    }

    /** Does the opening carry a rate (Fix, or Unfix with Hedge)? */
    public static function priced(mixed $type, mixed $hedge): bool
    {
        return self::type($type) === self::FIX || self::hedge($type, $hedge) === self::HEDGE;
    }

    /** "Unfix" / "Fix" / "Unfix · Hedge" of an opening row. */
    public static function label(object|array|null $opening): string
    {
        return self::TYPES[self::type(data_get($opening, 'openingtype'))].(self::isHedged($opening) ? ' · Hedge' : '');
    }

    /**
     * The header columns of an opening from a form / request: type, hedge and the rates. An unpriced
     * opening (Unfix W/O Hedge) stores no rate; Rate (g) always follows Rate (Ounce) and $/AED (BillMath);
     * exchangerate is the shareholder's currency rate today (tbl_currency, 1 for the base / none).
     *
     * @param  array<string, mixed>  $input  openingtype, openinghedgetype, metalozrate, metalexchangerate
     * @return array<string, int|float>
     */
    public static function headerColumns(array $input, int $fromParty): array
    {
        $type = self::type($input['openingtype'] ?? self::UNFIX);
        $hedge = self::hedge($type, $input['openinghedgetype'] ?? self::NO_HEDGE);

        if (! self::priced($type, $hedge)) {
            return ['openingtype' => $type, 'openinghedgetype' => $hedge, 'metalozrate' => 0.0, 'metalgrate' => 0.0, 'metalexchangerate' => 0.0, 'exchangerate' => 1.0];
        }

        $ozrate = BillMath::r(BillMath::n($input['metalozrate'] ?? 0));
        $exchange = BillMath::n($input['metalexchangerate'] ?? 0);
        $exchange = $exchange > 0 ? BillMath::r($exchange) : BillMath::r((float) cfg('usd_aed_rate'));

        return [
            'openingtype' => $type,
            'openinghedgetype' => $hedge,
            'metalozrate' => $ozrate,
            'metalgrate' => BillMath::gramRateFromOzRate($ozrate, $exchange),
            'metalexchangerate' => $exchange,
            'exchangerate' => self::partyRate($fromParty),
        ];
    }

    /** What a priced opening needs: a Rate (Ounce) above 0 (Enter Bill requires it too). Null = fine. */
    public static function error(array $input): ?string
    {
        if (self::priced($input['openingtype'] ?? self::UNFIX, $input['openinghedgetype'] ?? self::NO_HEDGE)
            && ! (BillMath::n($input['metalozrate'] ?? 0) > 0)) {
            return self::type($input['openingtype'] ?? self::UNFIX) === self::FIX
                ? 'A Fix opening needs the Rate (Ounce) it is priced at.'
                : 'A hedged opening needs the Rate (Ounce) its fixings are made at.';
        }

        return null;
    }

    /** The shareholder's currency rate (base currency per unit), 1 for the base currency or none. */
    public static function partyRate(int $party): float
    {
        $rate = (float) (DB::table('tbl_party as p')->join('tbl_currency as c', 'c.id', '=', 'p.currency')
            ->where('p.id', $party)->value('c.exchange_rate') ?? 0);

        return $rate > 0 ? $rate : 1.0;
    }

    /**
     * The metal value of one line at the opening's rate, in the shareholder's currency: a Gold line at
     * pure weight / grams_per_ounce_rate × Rate (Ounce) (= pure weight × Rate (g), as Enter Bill's Manual
     * Rate and the Metal Fixing page price it), another metal at pure weight × its own rate per pure
     * gram; divided by the shareholder's rate. The karat rates never price an opening (see the class).
     *
     * @param  array<string, mixed>  $line  item_id, pweight
     * @param  array<string, mixed>  $header  metalozrate, exchangerate
     */
    public static function lineValue(array $line, array $header): float
    {
        $ozrate = BillMath::n($header['metalozrate'] ?? 0);
        if (! ($ozrate > 0)) {
            return 0.0;
        }

        $pweight = BillMath::n($line['pweight'] ?? 0);
        $metal = Metal::ofItem($line['item_id'] ?? 0);
        $base = $metal === Metal::GOLD
            ? BillMath::metalValue($pweight, $ozrate, 1, false)
            : Metal::value($metal, 0.0, $pweight);
        $rate = BillMath::n($header['exchangerate'] ?? 1);

        return BillMath::a($rate > 0 ? $base / $rate : $base);
    }

    /**
     * Price a saved opening and raise its hedge: every line's metalvalue (0 on an unpriced opening),
     * the header's totalmetalvalue, then the fixings (raiseHedge()). Run inside the save's transaction,
     * after the lines are written and before the audit snapshot.
     */
    public static function sync(int $openingId): void
    {
        $opening = DB::table('tbl_opening')->where('id', $openingId)->first();
        if ($opening === null) {
            return;
        }

        $priced = self::priced($opening->openingtype ?? self::UNFIX, $opening->openinghedgetype ?? self::NO_HEDGE);
        $header = ['metalozrate' => $opening->metalozrate ?? 0, 'exchangerate' => $opening->exchangerate ?? 1];
        $total = 0.0;

        foreach (DB::table('tbl_opening_details')->where('opening_id', $openingId)->orderBy('id')->get() as $d) {
            $value = $priced ? self::lineValue((array) $d, $header) : 0.0;
            $total += $value;
            if ((float) ($d->metalvalue ?? 0) != $value) {
                DB::table('tbl_opening_details')->where('id', $d->id)->update(['metalvalue' => $value]);
            }
        }

        DB::table('tbl_opening')->where('id', $openingId)->update(['totalmetalvalue' => BillMath::a($total)]);

        self::raiseHedge($openingId);
    }

    /**
     * Delete the hedge fixings of an opening and, for an Unfix opening With Hedge that has a shareholder,
     * raise them again from what is stored: one Buy fixing per metal (DocumentFixing::raise()) of the
     * shareholder, dated as the opening, pure weight of that metal's lines, amount their metalvalue,
     * Gold at the opening's Rate (Ounce) / Rate (g) / $-AED, another metal at its own rate.
     *
     * @return list<int> the tbl_fix_metal ids
     */
    public static function raiseHedge(int $openingId): array
    {
        self::dropHedge($openingId);

        $opening = DB::table('tbl_opening')->where('id', $openingId)->first();
        if ($opening === null || ! self::isHedged($opening) || (int) $opening->from_party === 0) {
            return [];
        }

        $lines = DB::table('tbl_opening_details')->where('opening_id', $openingId)->orderBy('id')->get()
            ->map(fn ($d) => [
                'item_id' => (int) $d->item_id,
                'pweight' => (float) $d->pweight,
                // DocumentFixing reads a line's metal value as subtotal − making
                'subtotal' => (float) $d->metalvalue + (float) $d->totalmaking,
                'totalmaking' => (float) $d->totalmaking,
            ])->all();
        if ($lines === []) {
            return [];
        }

        $memo = 'Opening #'.$openingId;

        return DocumentFixing::raise('opening', [
            'fixingrefnumber' => $memo,
            'metalozrate' => (float) $opening->metalozrate,
            'metalgrate' => (float) $opening->metalgrate,
            'metalexchangerate' => (float) $opening->metalexchangerate,
            'date' => $opening->date,
            'party' => (int) $opening->from_party,
            'currency' => (int) DB::table('tbl_party')->where('id', (int) $opening->from_party)->value('currency'),
            'exchangerate' => (float) ($opening->exchangerate ?: 1),
            'memo' => $memo,
            'pweight' => array_sum(array_column($lines, 'pweight')),
            'amount' => array_sum(array_map(fn (array $l) => $l['subtotal'] - $l['totalmaking'], $lines)),
            'invoice_id' => 0,
            'bill_id' => 0,
            'opening_id' => $openingId,
            'branch' => (int) $opening->branch,
            'creator' => (int) $opening->creator,
        ], $lines, HedgeFixing::UNFIX);   // only an Unfix opening is hedged (hedge())
    }

    /** Remove the hedge fixings of an opening (its delete, or an edit before they are raised again). */
    public static function dropHedge(int $openingId): void
    {
        if ($openingId > 0) {
            DB::table('tbl_fix_metal')->where('opening_id', $openingId)->delete();
        }
    }
}

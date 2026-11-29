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
 */
final class DocumentHedgeVoucher
{
    /** kind => [header table, fixing link column, hedge column] */
    public const KINDS = [
        'bill' => ['tbl_bill', 'bill_id', 'billhedgetype'],
        'invoice' => ['tbl_invoice', 'invoice_id', 'invoicehedgetype'],
    ];

    /** @var array<int, string>|null metal type id => name (tbl_metal_type where the database has it) */
    private static ?array $metalNames = null;

    /**
     * The voucher pages of a document: one per fixing direction (a hedge raises one direction, so normally one).
     *
     * @return list<array{type: int, title: string, prefix: string, number: string, rows: list<array{desc: string, metal: string, pweight: float, amount: float}>,
     *     pweight: float, amount: float, metals: list<array{label: string, pweight: float}>, currency: string, ozrate: float, gramrate: float}>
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
            ];
        }

        return $pages;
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

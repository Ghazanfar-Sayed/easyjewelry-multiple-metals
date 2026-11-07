<?php

namespace App\Services;

use App\Support\Metal;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * The gold rate of each karat, shared by every user (tbl_metal_rate).
 *
 * A rate is the price of one **gross** gram of metal at that karat, in the base currency — the
 * same thing the navbar's "22K g/AED" box always meant. That is deliberately not purity × a pure
 * rate: a shop quotes 18K with its own margin, and the whole point of the per-karat rates is to
 * let that margin differ.
 *
 * Karat "22" is kept mirrored with tbl_config.metal_rate in both directions, so fetchgoldrate(),
 * the document metalozrate / metalgrate fields and the suggest-price modals behave exactly as
 * they did before this existed.
 *
 * A karat with no rate (0) means "not priced": the entry pages then fall back to their original
 * pure-weight × document-rate formula, so nothing changes until a rate is actually set.
 */
class MetalRates
{
    /** The karat the navbar's existing "22K g/AED" box owns. */
    public const PRIMARY_KARAT = '22';

    /** @var array<string, float>|null karat => rate, read once per request */
    private static ?array $cache = null;

    /** @return array<string, float> karat => rate, in the order the karats are listed */
    public static function all(): array
    {
        if (self::$cache !== null) {
            return self::$cache;
        }

        if (! self::available()) {
            return self::$cache = [];
        }

        $stored = DB::table('tbl_metal_rate')->pluck('rate', 'karat');

        $rates = [];
        foreach (self::karats() as $karat) {
            $rates[$karat] = (float) ($stored[$karat] ?? 0);
        }

        return self::$cache = $rates;
    }

    public static function for(?string $karat): float
    {
        return self::all()[trim((string) $karat)] ?? 0.0;
    }

    /**
     * Every karat that needs a rate: the ones the Gold items use plus any already stored, natural
     * order so "18, 21, 22, 24-995, 24-999, 24-9999, 999" reads the way the trade writes it.
     * Another metal's fineness (a silver "925") is no gold karat: that metal has its own rate
     * (App\Support\Metal::rate()).
     *
     * @return list<string>
     */
    public static function karats(): array
    {
        // only Gold items take a karat rate; before the metal-type migration (a fresh install runs
        // the tbl_metal_rate migration first) every item is Gold
        $items = DB::table('tbl_item');
        if (Schema::hasColumn('tbl_item', 'metal_type_id')) {
            $items->where('metal_type_id', Metal::GOLD);
        }
        $karats = $items->distinct()->pluck('karat')->all();

        if (self::available()) {
            $karats = array_merge($karats, DB::table('tbl_metal_rate')->pluck('karat')->all());
        }

        $karats = array_values(array_unique(array_filter(array_map('trim', $karats), fn ($k) => $k !== '')));

        usort($karats, 'strnatcasecmp');

        return $karats;
    }

    /** Stores one karat's rate; karat 22 also writes tbl_config.metal_rate. */
    public static function set(string $karat, float $rate, int $userId = 0): void
    {
        $karat = trim($karat);

        if ($karat === '' || ! self::available()) {
            return;
        }

        DB::table('tbl_metal_rate')->updateOrInsert(
            ['karat' => $karat],
            ['rate' => $rate, 'editor' => $userId, 'edited_at' => now()],
        );

        if ($karat === self::PRIMARY_KARAT) {
            DB::table('tbl_config')->where('id', 1)->update(['metal_rate' => $rate]);
        }

        self::$cache = null;
    }

    /**
     * Gives every karat in use a row, seeding karat 22 from the rate the navbar already held and
     * the others from purity × the pure rate that 22K implies — the price the entry pages were
     * charging for them anyway, so turning the feature on changes no totals until a rate is edited.
     */
    public static function sync(int $userId = 0): void
    {
        if (! self::available()) {
            return;
        }

        $primary = (float) (DB::table('tbl_config')->where('id', 1)->value('metal_rate') ?? 0);
        $purities = self::purities();
        $primaryPurity = $purities[self::PRIMARY_KARAT] ?? 0.0;
        $pureRate = $primaryPurity > 0 ? $primary / $primaryPurity : 0.0;

        $existing = DB::table('tbl_metal_rate')->pluck('karat')->all();

        foreach (self::karats() as $karat) {
            if (in_array($karat, $existing, true)) {
                continue;
            }

            $rate = $karat === self::PRIMARY_KARAT
                ? $primary
                : round($pureRate * ($purities[$karat] ?? 0), 4);

            DB::table('tbl_metal_rate')->insert([
                'karat' => $karat,
                'rate' => $rate,
                'editor' => $userId,
                'edited_at' => now(),
            ]);
        }

        self::$cache = null;
    }

    /**
     * karat => the purity its items carry (the highest when a karat is used with more than one,
     * e.g. 22 appears as both 0.916 and 0.92).
     *
     * @return array<string, float>
     */
    public static function purities(): array
    {
        $purities = [];

        foreach (DB::table('tbl_item')->select('karat', 'standard_purity')->get() as $item) {
            $karat = trim((string) $item->karat);
            $purity = (float) $item->standard_purity;

            if ($karat !== '' && $purity > ($purities[$karat] ?? 0)) {
                $purities[$karat] = $purity;
            }
        }

        return $purities;
    }

    /** False before the migration has run, so the layout can be rendered on an un-migrated database. */
    private static function available(): bool
    {
        return DB::getSchemaBuilder()->hasTable('tbl_metal_rate');
    }
}

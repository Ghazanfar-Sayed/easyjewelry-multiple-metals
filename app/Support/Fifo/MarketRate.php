<?php

namespace App\Support\Fifo;

use App\Filament\Support\BillMath;
use Illuminate\Support\Facades\DB;

/**
 * The gold rate "on a date", the last resort of ReferencePrice: the average metalozrate
 * recorded that day on the bills, invoices, returns, metal vouchers and fixings, else the
 * latest earlier day, else the earliest later day, else fetchgoldrate(). perGram() turns it
 * into the base-currency value of one pure gram, with the same formula as the document lines
 * (BillMath::metalValue). It is a *gold* rate — the documents of silver items carry it too.
 */
final class MarketRate
{
    private const SOURCES = ['tbl_bill', 'tbl_invoice', 'tbl_sales_return', 'tbl_purchase_return', 'tbl_transaction_metal', 'tbl_fix_metal'];

    /** @var list<string> */
    private array $dates = [];

    /** @var list<float> */
    private array $rates = [];

    private float $fallback;

    public function __construct()
    {
        $union = null;
        foreach (self::SOURCES as $table) {
            $q = DB::table($table)->select('date', 'metalozrate')->where('metalozrate', '>', 0)->whereNotNull('date');
            $union = $union ? $union->unionAll($q) : $q;
        }

        $rows = DB::query()->fromSub($union, 'r')
            ->selectRaw('date, avg(metalozrate) as rate')
            ->groupBy('date')
            ->orderBy('date')
            ->get();

        foreach ($rows as $row) {
            $this->dates[] = (string) $row->date;
            $this->rates[] = (float) $row->rate;
        }

        $this->fallback = (float) fetchgoldrate();
    }

    /** Ounce rate on a Y-m-d date. */
    public function ounce(string $date): float
    {
        return self::pick($this->dates, $this->rates, $date) ?? $this->fallback;
    }

    /**
     * The value of the last date <= $date, else the first one (null when there is none).
     *
     * @param  list<string>  $dates  ascending Y-m-d
     * @param  list<float>  $values  aligned with $dates
     */
    public static function pick(array $dates, array $values, string $date): ?float
    {
        if ($dates === []) {
            return null;
        }

        $lo = 0;
        $hi = count($dates) - 1;
        $found = -1;
        while ($lo <= $hi) {
            $mid = intdiv($lo + $hi, 2);
            if ($dates[$mid] <= $date) {
                $found = $mid;
                $lo = $mid + 1;
            } else {
                $hi = $mid - 1;
            }
        }

        return $values[max($found, 0)];
    }

    /** Base-currency value of one pure gram on a Y-m-d date. */
    public function perGram(string $date): float
    {
        return BillMath::metalValue(1, $this->ounce($date), 1, false);
    }
}

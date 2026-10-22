<?php

namespace App\Support;

use Illuminate\Support\Carbon;

/**
 * The "Date filter" presets of the report pages — the Profit & Loss Statement
 * (Classic TradingprofitandlossController + Filament Reports\TradingProfitAndLoss) is the
 * first page to use them.
 *
 * The page keeps the legacy ?fromdate / ?todate pair: a preset only works out that pair, so
 * a link with dates but no ?period still lands on "Custom Date" with those dates applied.
 *
 * The periods still running (This Month, This Year) cover the WHOLE month / year so a
 * document dated later in the period is never hidden; the finished ones (Last Week, Last
 * Month, Last Year) are the complete calendar week / month / year before this one, and
 * Last 3 / 6 Months are the rolling windows of that length ending today. "All" has no
 * bounds at all.
 */
class ReportPeriod
{
    /** What a report opens on when nothing is asked for: the current month. */
    public const DEFAULT = 'this_month';

    /** @var array<string, string> value => label, in the order of the select */
    public const PERIODS = [
        'today' => 'Today',
        'this_month' => 'This Month',
        'last_week' => 'Last Week',
        'last_month' => 'Last Month',
        'last_3_months' => 'Last 3 Months',
        'last_6_months' => 'Last 6 Months',
        'this_year' => 'This Year',
        'last_year' => 'Last Year',
        'all' => 'All',
        'custom' => 'Custom Date',
    ];

    /** An unknown / missing period is the default one. */
    public static function normalise(?string $period): string
    {
        return ($period !== null && isset(static::PERIODS[$period])) ? $period : static::DEFAULT;
    }

    public static function label(?string $period): string
    {
        return static::PERIODS[static::normalise($period)];
    }

    /**
     * The first and last day of the period as Y-m-d. Either end is null when it is open
     * ("All", or a Custom Date with that box left empty), which the reports read as
     * "from the beginning" / "up to today".
     *
     * @param  string|null  $from  the From box, any legacy date format (Custom Date only)
     * @param  string|null  $to  the To box, any legacy date format (Custom Date only)
     * @return array{0: ?string, 1: ?string}
     */
    public static function range(?string $period, ?string $from = null, ?string $to = null): array
    {
        $today = Carbon::today();

        return match (static::normalise($period)) {
            'today' => [$today->toDateString(), $today->toDateString()],
            'last_week' => [
                $today->copy()->subWeek()->startOfWeek()->toDateString(),
                $today->copy()->subWeek()->endOfWeek()->toDateString(),
            ],
            'last_month' => [
                $today->copy()->subMonthNoOverflow()->startOfMonth()->toDateString(),
                $today->copy()->subMonthNoOverflow()->endOfMonth()->toDateString(),
            ],
            'last_3_months' => [$today->copy()->subMonthsNoOverflow(3)->addDay()->toDateString(), $today->toDateString()],
            'last_6_months' => [$today->copy()->subMonthsNoOverflow(6)->addDay()->toDateString(), $today->toDateString()],
            'this_year' => [$today->copy()->startOfYear()->toDateString(), $today->copy()->endOfYear()->toDateString()],
            'last_year' => [
                $today->copy()->subYear()->startOfYear()->toDateString(),
                $today->copy()->subYear()->endOfYear()->toDateString(),
            ],
            'all' => [null, null],
            'custom' => [todbdate($from), todbdate($to)],
            default => [$today->copy()->startOfMonth()->toDateString(), $today->copy()->endOfMonth()->toDateString()],
        };
    }

    /** True while the From / To boxes are the ones driving the range. */
    public static function isCustom(?string $period): bool
    {
        return static::normalise($period) === 'custom';
    }

    /**
     * The period a request is really asking for: no ?period but a legacy ?fromdate / ?todate
     * (an old bookmark, a link from another report) means a custom range.
     */
    public static function fromRequest(?string $period, ?string $from = null, ?string $to = null): string
    {
        if ($period === null || $period === '') {
            return (filled($from) || filled($to)) ? 'custom' : static::DEFAULT;
        }

        return static::normalise($period);
    }
}

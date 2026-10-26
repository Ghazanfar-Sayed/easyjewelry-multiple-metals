<?php

namespace App\Support;

use Illuminate\Support\Carbon;

/**
 * The "Dates" list of a QuickBooks report, for the reports that copy QuickBooks (the Trial
 * Balance is the first one). App\Support\ReportPeriod is the shorter list of the Profit & Loss
 * Statement and is left as it is.
 *
 * As in QuickBooks the From / To boxes always show the range the chosen entry stands for:
 * picking an entry fills them, and typing a date into either box turns the list to "Custom".
 * A link with ?fromdate / ?todate but no ?dates therefore lands on "Custom" with those dates.
 *
 *  - "… -to-date" ends today, or for the "Last …" entries on the same day of that earlier
 *    week / month / quarter / year; the plain entries run to their last day.
 *  - The fiscal year starts in January (FISCAL_YEAR_START_MONTH — the app has no setting for
 *    it), so a fiscal quarter is a calendar quarter.
 *  - Weeks start on Monday, the way ReportPeriod's "Last Week" counts them.
 *  - "All" has no bounds at all.
 */
class DateMacro
{
    /**
     * What the report opens on. QuickBooks opens a Trial Balance on This Month-to-date but
     * then shows the income and expense accounts for the whole fiscal year anyway; opening on
     * This Fiscal Year-to-date gives those same figures with the From box saying so.
     */
    public const DEFAULT = 'this_fiscal_year_to_date';

    /** First month of the fiscal year (1 = January). */
    public const FISCAL_YEAR_START_MONTH = 1;

    /** @var array<string, string> value => label, in the order of the QuickBooks list */
    public const PRESETS = [
        'all' => 'All',
        'today' => 'Today',
        'this_week' => 'This Week',
        'this_week_to_date' => 'This Week-to-date',
        'this_month' => 'This Month',
        'this_month_to_date' => 'This Month-to-date',
        'this_fiscal_quarter' => 'This Fiscal Quarter',
        'this_fiscal_quarter_to_date' => 'This Fiscal Quarter-to-date',
        'this_fiscal_year' => 'This Fiscal Year',
        'this_fiscal_year_to_date' => 'This Fiscal Year-to-date',
        'yesterday' => 'Yesterday',
        'last_week' => 'Last Week',
        'last_week_to_date' => 'Last Week-to-date',
        'last_month' => 'Last Month',
        'last_month_to_date' => 'Last Month-to-date',
        'last_fiscal_quarter' => 'Last Fiscal Quarter',
        'last_fiscal_quarter_to_date' => 'Last Fiscal Quarter-to-date',
        'last_fiscal_year' => 'Last Fiscal Year',
        'last_fiscal_year_to_date' => 'Last Fiscal Year-to-date',
        'next_week' => 'Next Week',
        'next_4_weeks' => 'Next 4 Weeks',
        'next_month' => 'Next Month',
        'next_fiscal_quarter' => 'Next Fiscal Quarter',
        'next_fiscal_year' => 'Next Fiscal Year',
        'custom' => 'Custom',
    ];

    /** An unknown / missing entry is the default one. */
    public static function normalise(?string $macro): string
    {
        return ($macro !== null && isset(static::PRESETS[$macro])) ? $macro : static::DEFAULT;
    }

    public static function label(?string $macro): string
    {
        return static::PRESETS[static::normalise($macro)];
    }

    public static function isCustom(?string $macro): bool
    {
        return static::normalise($macro) === 'custom';
    }

    /**
     * The entry a request is really asking for: no ?dates but a ?fromdate / ?todate (an old
     * bookmark, a link from another report) is a custom range.
     */
    public static function fromRequest(?string $macro, ?string $from = null, ?string $to = null): string
    {
        if ($macro === null || $macro === '') {
            return (filled($from) || filled($to)) ? 'custom' : static::DEFAULT;
        }

        return static::normalise($macro);
    }

    /**
     * The first and last day of the entry as Y-m-d. Either end is null when it is open ("All",
     * or a Custom range with that box left empty).
     *
     * @param  string|null  $from  the From box, any legacy date format (Custom only)
     * @param  string|null  $to  the To box, any legacy date format (Custom only)
     * @return array{0: ?string, 1: ?string}
     */
    public static function range(?string $macro, ?string $from = null, ?string $to = null, ?Carbon $today = null): array
    {
        $t = ($today ?? Carbon::today())->copy()->startOfDay();

        $week = $t->copy()->startOfWeek(Carbon::MONDAY);
        $month = $t->copy()->startOfMonth();
        $year = static::fiscalYearStart($t);
        $quarter = $year->copy()->addMonthsNoOverflow(3 * intdiv((int) $year->diffInMonths($t), 3));

        $range = match (static::normalise($macro)) {
            'all' => [null, null],
            'today' => [$t, $t],
            'this_week' => [$week, $week->copy()->addDays(6)],
            'this_week_to_date' => [$week, $t],
            'this_month' => [$month, $month->copy()->endOfMonth()],
            'this_month_to_date' => [$month, $t],
            'this_fiscal_quarter' => [$quarter, $quarter->copy()->addMonthsNoOverflow(3)->subDay()],
            'this_fiscal_quarter_to_date' => [$quarter, $t],
            'this_fiscal_year' => [$year, $year->copy()->addYear()->subDay()],
            'this_fiscal_year_to_date' => [$year, $t],
            'yesterday' => [$t->copy()->subDay(), $t->copy()->subDay()],
            'last_week' => [$week->copy()->subWeek(), $week->copy()->subDay()],
            'last_week_to_date' => [$week->copy()->subWeek(), $t->copy()->subWeek()],
            'last_month' => [$month->copy()->subMonthNoOverflow(), $month->copy()->subDay()],
            'last_month_to_date' => [$month->copy()->subMonthNoOverflow(), $t->copy()->subMonthNoOverflow()],
            'last_fiscal_quarter' => [$quarter->copy()->subMonthsNoOverflow(3), $quarter->copy()->subDay()],
            'last_fiscal_quarter_to_date' => [$quarter->copy()->subMonthsNoOverflow(3), $t->copy()->subMonthsNoOverflow(3)],
            'last_fiscal_year' => [$year->copy()->subYear(), $year->copy()->subDay()],
            'last_fiscal_year_to_date' => [$year->copy()->subYear(), $t->copy()->subYearNoOverflow()],
            'next_week' => [$week->copy()->addWeek(), $week->copy()->addWeek()->addDays(6)],
            'next_4_weeks' => [$week->copy()->addWeek(), $week->copy()->addWeeks(5)->subDay()],
            'next_month' => [$month->copy()->addMonthNoOverflow(), $month->copy()->addMonthNoOverflow()->endOfMonth()],
            'next_fiscal_quarter' => [$quarter->copy()->addMonthsNoOverflow(3), $quarter->copy()->addMonthsNoOverflow(6)->subDay()],
            'next_fiscal_year' => [$year->copy()->addYear(), $year->copy()->addYears(2)->subDay()],
            'custom' => [todbdate($from), todbdate($to)],
        };

        return array_map(fn ($d) => $d instanceof Carbon ? $d->toDateString() : $d, $range);
    }

    /** The first day of the fiscal year that contains $date. */
    public static function fiscalYearStart(Carbon $date): Carbon
    {
        $start = $date->copy()->startOfDay()->setDate($date->year, static::FISCAL_YEAR_START_MONTH, 1);

        return $start->greaterThan($date) ? $start->subYear() : $start;
    }
}

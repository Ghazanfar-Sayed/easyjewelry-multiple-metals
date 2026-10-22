<?php

namespace Tests\Unit;

use App\Support\ReportPeriod;
use Illuminate\Support\Carbon;
use PHPUnit\Framework\Attributes\DataProvider;
use Tests\TestCase;

/**
 * The "Date filter" presets of the report pages (App\Support\ReportPeriod).
 *
 * No database: the class is pure date arithmetic, so the clock is frozen on a Thursday in
 * the middle of a month and every preset is pinned down against it.
 *
 *   APP_ENV=testing vendor/bin/phpunit --no-configuration tests/Unit/ReportPeriodTest.php
 */
class ReportPeriodTest extends TestCase
{
    /** A Thursday, so "Last Week" is unmistakably the Monday-to-Sunday before it. */
    private const TODAY = '2026-10-22';

    protected function setUp(): void
    {
        parent::setUp();

        Carbon::setTestNow(self::TODAY);
    }

    protected function tearDown(): void
    {
        Carbon::setTestNow();

        parent::tearDown();
    }

    /** @return array<string, array{0: string, 1: ?string, 2: ?string}> */
    public static function periods(): array
    {
        return [
            'today' => ['today', '2026-10-22', '2026-10-22'],
            // the periods still running cover the whole month / year, so a document dated
            // later in them is never hidden
            'this month' => ['this_month', '2026-10-01', '2026-10-31'],
            'this year' => ['this_year', '2026-01-01', '2026-12-31'],
            // the finished ones are the complete calendar week / month / year before this one
            'last week' => ['last_week', '2026-10-12', '2026-10-18'],
            'last month' => ['last_month', '2026-09-01', '2026-09-30'],
            'last year' => ['last_year', '2025-01-01', '2025-12-31'],
            // and 3 / 6 months are the rolling windows of that length ending today
            'last 3 months' => ['last_3_months', '2026-07-23', '2026-10-22'],
            'last 6 months' => ['last_6_months', '2026-04-23', '2026-10-22'],
            // "All" has no bounds at all: the report reads it as "everything up to today"
            'all' => ['all', null, null],
        ];
    }

    #[DataProvider('periods')]
    public function test_every_preset_resolves_to_its_range(string $period, ?string $from, ?string $to): void
    {
        $this->assertSame([$from, $to], ReportPeriod::range($period));
    }

    public function test_custom_date_uses_the_from_and_to_boxes(): void
    {
        $this->assertSame(['2026-02-01', '2026-02-15'], ReportPeriod::range('custom', '01/02/2026', '15/02/2026'));

        // an empty box stays open: the report falls back to the beginning / today
        $this->assertSame([null, '2026-02-15'], ReportPeriod::range('custom', '', '15/02/2026'));
        $this->assertSame(['2026-02-01', null], ReportPeriod::range('custom', '01/02/2026', null));
    }

    public function test_the_boxes_are_ignored_outside_custom_date(): void
    {
        $this->assertSame(['2026-10-22', '2026-10-22'], ReportPeriod::range('today', '01/02/2026', '15/02/2026'));
    }

    public function test_a_report_without_a_period_opens_on_the_current_month(): void
    {
        $this->assertSame('this_month', ReportPeriod::DEFAULT);
        $this->assertSame('this_month', ReportPeriod::fromRequest(null));
        $this->assertSame('this_month', ReportPeriod::fromRequest(''));

        // an unknown value cannot break a page either
        $this->assertSame('this_month', ReportPeriod::fromRequest('last_fortnight'));
        $this->assertSame(['2026-10-01', '2026-10-31'], ReportPeriod::range(null));
    }

    /** An old link carrying only ?fromdate / ?todate still means what it always meant. */
    public function test_dates_without_a_period_are_a_custom_range(): void
    {
        $this->assertSame('custom', ReportPeriod::fromRequest(null, '18/10/2026', '18/10/2026'));
        $this->assertSame('custom', ReportPeriod::fromRequest(null, null, '18/10/2026'));
        $this->assertTrue(ReportPeriod::isCustom(ReportPeriod::fromRequest(null, '18/10/2026')));
    }

    public function test_the_select_offers_the_nine_choices_of_the_brief(): void
    {
        $this->assertSame(
            ['today', 'this_month', 'last_week', 'last_month', 'last_3_months', 'last_6_months', 'this_year', 'last_year', 'all', 'custom'],
            array_keys(ReportPeriod::PERIODS)
        );

        $this->assertSame('Custom Date', ReportPeriod::label('custom'));
    }
}

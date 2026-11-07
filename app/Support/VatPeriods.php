<?php

namespace App\Support;

use App\Services\SiteConfig;
use Illuminate\Support\Facades\DB;

/**
 * The VAT return periods of the company (tbl_config.vat_period, chosen on the VAT Report page): the
 * quarters the tax authority gave it — they start in January, February or March — or months.
 * The VAT Report and the VAT Reports pages turn them into their period buttons.
 *
 * The buttons are the periods that end in the current year, so with the legacy quarters (starting
 * in February, the default) the first one is Nov-Dec-Jan starting in the previous year, exactly
 * the four buttons the legacy page hard-coded.
 */
final class VatPeriods
{
    public const MONTHLY = 0;

    /** tbl_config.vat_period => label: the month the first quarter starts in, or monthly. */
    public const OPTIONS = [
        1 => 'Quarterly: Jan-Feb-Mar, Apr-May-Jun, Jul-Aug-Sep, Oct-Nov-Dec',
        2 => 'Quarterly: Feb-Mar-Apr, May-Jun-Jul, Aug-Sep-Oct, Nov-Dec-Jan',
        3 => 'Quarterly: Mar-Apr-May, Jun-Jul-Aug, Sep-Oct-Nov, Dec-Jan-Feb',
        self::MONTHLY => 'Monthly',
    ];

    public const DEFAULT = 2;

    /** The configured period (an OPTIONS key). */
    public static function setting(): int
    {
        $value = (int) cfg('vat_period', self::DEFAULT);

        return array_key_exists($value, self::OPTIONS) ? $value : self::DEFAULT;
    }

    /**
     * The periods that end in $year (default: this year), oldest first: [label, from, to] with
     * Y-m-d dates; a quarter is labelled by its months ("Nov-Dec-Jan"), a month by its name.
     *
     * @return array<int, array{0: string, 1: string, 2: string}>
     */
    public static function periods(?int $setting = null, ?int $year = null): array
    {
        $setting ??= self::setting();
        $year ??= (int) date('Y');
        $length = $setting === self::MONTHLY ? 1 : 3;

        // the first period ending in $year ends in month $setting + 2 (a quarter) or January (a month)
        $firstEnd = $length === 1 ? 1 : (($setting + 1) % 3) + 1;

        $periods = [];
        for ($end = $firstEnd; $end <= 12; $end += $length) {
            $last = mktime(0, 0, 0, $end + 1, 0, $year);
            $first = mktime(0, 0, 0, $end - $length + 1, 1, $year);

            $months = [];
            for ($m = 0; $m < $length; $m++) {
                $months[] = date('M', mktime(0, 0, 0, $end - $length + 1 + $m, 1, $year));
            }

            $periods[] = [
                $length === 1 ? date('F', $last) : implode('-', $months),
                date('Y-m-d', $first),
                date('Y-m-d', $last),
            ];
        }

        return $periods;
    }

    /** Store the period (an OPTIONS key) in tbl_config. */
    public static function save(int $setting): void
    {
        if (! array_key_exists($setting, self::OPTIONS)) {
            return;
        }

        DB::table('tbl_config')->where('id', 1)->update(['vat_period' => $setting]);
        app(SiteConfig::class)->refresh();
    }

    /** Who may change it: whoever may change the General Settings (the VAT rate lives there). */
    public static function canChange(): bool
    {
        return LegacyAccess::allows('generalset');
    }
}

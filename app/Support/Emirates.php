<?php

namespace App\Support;

use App\Services\SiteConfig;
use Illuminate\Support\Facades\DB;

/**
 * The seven emirates (FTA plan F2). The VAT 201 return splits standard-rated supplies by the
 * emirate where they take place (Boxes 1a–1g); for a shop that is the branch's emirate, and a
 * branch without one falls back to the company's emirate (Settings > General).
 *
 * Codes are the UAE subdivision codes the e-invoicing standard also uses (PINT-AE ibr-128-ae).
 */
class Emirates
{
    /** code => name, in VAT-return box order */
    public const LIST = [
        'AUH' => 'Abu Dhabi',
        'DXB' => 'Dubai',
        'SHJ' => 'Sharjah',
        'AJM' => 'Ajman',
        'UAQ' => 'Umm Al Quwain',
        'RAK' => 'Ras Al Khaimah',
        'FUJ' => 'Fujairah',
    ];

    /** code => VAT 201 box for its standard-rated supplies */
    public const RETURN_BOX = [
        'AUH' => '1a',
        'DXB' => '1b',
        'SHJ' => '1c',
        'AJM' => '1d',
        'UAQ' => '1e',
        'RAK' => '1f',
        'FUJ' => '1g',
    ];

    public static function valid(?string $code): bool
    {
        return $code !== null && array_key_exists($code, self::LIST);
    }

    /** A posted value as a stored code: a known code, or '' (none). */
    public static function normalize(mixed $code): string
    {
        $code = strtoupper(trim((string) $code));

        return self::valid($code) ? $code : '';
    }

    public static function name(?string $code): string
    {
        return self::LIST[$code ?? ''] ?? '';
    }

    public static function company(): string
    {
        return self::normalize(app(SiteConfig::class)->get('emirate'));
    }

    /** The emirate of a branch's supplies: its own, else the company's ('' when neither is set). */
    public static function forBranch(?int $branch): string
    {
        $own = $branch ? self::normalize(DB::table('tbl_branch')->where('id', $branch)->value('emirate')) : '';

        return $own !== '' ? $own : self::company();
    }
}

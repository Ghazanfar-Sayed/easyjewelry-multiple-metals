<?php

namespace App\Services\OpeningImport;

use Illuminate\Support\Facades\DB;

/**
 * Placeholder contact numbers for imported parties: tbl_party's unique key is (contact_number, currency,
 * branch) and the old system's trial balance carries no phone. The same format as the default
 * shareholder's (Party::freeContactNumber(): ten digits, 0000000000 upwards), skipping every number the
 * branch already uses (compared on their digits without leading zeros). One query, then in memory.
 */
final class ContactNumbers
{
    /** @var array<string, true> */
    private array $used = [];

    private int $next = 0;

    public function __construct(int $branch, int $currency)
    {
        foreach (DB::table('tbl_party')->where('branch', $branch)->pluck('contact_number') as $number) {
            $this->used[self::digits((string) $number)] = true;
        }
    }

    public function next(): string
    {
        do {
            $number = sprintf('%010d', $this->next++);
        } while (isset($this->used[self::digits($number)]));
        $this->used[self::digits($number)] = true;

        return $number;
    }

    private static function digits(string $number): string
    {
        return ltrim(preg_replace('/\D/', '', $number) ?? '', '0');
    }
}

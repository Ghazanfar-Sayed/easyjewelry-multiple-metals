<?php

namespace App\Support;

/**
 * The metal tabs of a report (added with the metal types, no legacy file): Gold | Silver | Platinum …
 * in the report header, one per metal the branch shown trades (every metal for a user who sees all
 * branches, Metal::options()), so grams of different metals are never added together.
 *
 * Reports where money is the point (sales, purchases, P&L …) also offer a first tab "All metals"
 * ($withAll) that shows the money only; a pure gram report has none. With a single metal there is no
 * tab bar at all (and no "All metals" either: that one metal is the whole report).
 *
 * Keys are the Trial Balance's (App\Services\MetalLedgerService::sheets()): 'gold', 'metal-<id>' for
 * any other metal type, plus 'all' for "All metals". The request value is ?metal=<key> on both UIs;
 * a missing or unknown key (or a metal the branch does not trade) is the default tab: "All metals"
 * when offered, else the first metal (Gold first, see Metal::all()).
 *
 * Classic: resources/views/partials/metal-tabs.blade.php. Filament: the HasMetalTabs trait
 * (App\Filament\Pages\Reports\Support) + filament/pages/reports/metal-tabs.blade.php.
 */
final class MetalTabs
{
    public const ALL = 'all';

    public const ALL_LABEL = 'All metals';

    /** The open tab's key. */
    public readonly string $current;

    /**
     * @param  array<string, array{0: string, 1: ?int}>  $tabs  key => [label, metal id (null: all metals)]
     */
    private function __construct(public readonly array $tabs, mixed $value)
    {
        $this->current = is_string($value) && array_key_exists($value, $tabs) ? $value : (string) array_key_first($tabs);
    }

    /**
     * The tabs of a report for $branch (a branch id, or 0 / null / a column sentinel such as 'branch'
     * for every branch) with the tab ?metal=$value asked for.
     */
    public static function make(int|string|null $branch, mixed $value = null, bool $withAll = false): self
    {
        return new self(self::tabs($branch, $withAll), $value);
    }

    /**
     * The tab list: "All metals" first when asked for and more than one metal applies, then a tab per
     * metal the branch trades.
     *
     * @return array<string, array{0: string, 1: ?int}> key => [label, metal id (null: all metals)]
     */
    public static function tabs(int|string|null $branch, bool $withAll = false): array
    {
        $tabs = [];

        foreach (Metal::options($branch) as $metal => $label) {
            $tabs[self::key($metal)] = [$label, $metal];
        }

        return $withAll && count($tabs) > 1 ? [self::ALL => [self::ALL_LABEL, null]] + $tabs : $tabs;
    }

    /** The key of a metal's tab: 'gold' or 'metal-<metal type id>'. */
    public static function key(int $metal): string
    {
        return $metal === Metal::GOLD ? 'gold' : 'metal-'.$metal;
    }

    /** The metal a key stands for (any metal type, whatever the branch), null for "All metals" / an unknown key. */
    public static function metalOfKey(mixed $key): ?int
    {
        if ($key === 'gold') {
            return Metal::GOLD;
        }

        if (is_string($key) && preg_match('/^metal-(\d+)$/', $key, $m) && isset(Metal::all()[(int) $m[1]])) {
            return (int) $m[1];
        }

        return null;
    }

    /** The metal of the open tab, null on "All metals" (no filter). */
    public function metal(): ?int
    {
        return $this->tabs[$this->current][1] ?? null;
    }

    /** Whether the open tab is "All metals" (a money report hides its gram columns there). */
    public function isAll(): bool
    {
        return $this->current === self::ALL;
    }

    /**
     * The metals of the tabs, "All metals" left out: metal type id => label, Gold first. A report whose
     * "All metals" tab shows one gram column per metal (Party Balances) draws them from this.
     *
     * @return array<int, string>
     */
    public function metals(): array
    {
        $metals = [];
        foreach ($this->tabs as [$label, $metal]) {
            if ($metal !== null) {
                $metals[$metal] = $label;
            }
        }

        return $metals;
    }

    /** Whether the tab bar is shown: only when there is more than one tab. */
    public function show(): bool
    {
        return count($this->tabs) > 1;
    }

    /** The open tab's label, null without a tab bar. */
    public function label(): ?string
    {
        return $this->show() ? $this->tabs[$this->current][0] : null;
    }

    /** A report title with the open metal: "Fixing Report — Silver" (unchanged without a tab bar or on "All metals"). */
    public function title(string $title): string
    {
        return $this->show() && $this->metal() !== null ? $title.' — '.$this->label() : $title;
    }
}

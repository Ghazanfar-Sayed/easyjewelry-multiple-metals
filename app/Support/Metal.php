<?php

namespace App\Support;

use App\Services\MetalRates;
use Illuminate\Database\Query\Builder;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

/**
 * The metal types the shop trades (new, no legacy file): tbl_metal_type, kept by the administrator
 * on Metal Types (App\Models\MetalType, viewmetaltypes / the Filament resource).
 *
 * Every item has exactly one (tbl_item.metal_type_id) and every branch trades one or more
 * (tbl_branch_metal_type): the item pickers of a branch's documents only offer the items of its
 * metals. The three records that move a party's metal without an item to tell the metal by — a
 * stand-alone fixing, a position and a party's metal opening — store theirs too
 * (tbl_fix_metal.metal_type_id, tbl_position.metal_type_id, tbl_party.metal_opening_metal_type_id),
 * so the Trial Balance can keep a sheet per metal (App\Services\MetalLedgerService).
 *
 * Gold is id 1 and always exists. It is the only metal priced by the karat rates (tbl_metal_rate,
 * App\Services\MetalRates); any other metal is priced by its own `rate`, the base-currency price of
 * one PURE gram (App\Filament\Support\KaratPricing, window.ejKaratValue in the classic layout).
 * A value that is no metal reads as Gold, the default of every metal column.
 *
 * The list is read once per application instance (so per request, and per test).
 */
final class Metal
{
    public const GOLD = 1;

    /** @var array{app: int, metals: array<int, object>, branches: array<int, list<int>>, items: array<int, int>}|null */
    private static ?array $cache = null;

    /**
     * Whether the site is licensed for gold only (GOLD_ONLY in .env, set on the server only): the Metal Types
     * page and its permissions are closed for everyone (App\Support\LegacyAccess), a new metal type is refused
     * (App\Models\MetalType) and the panel's forms do not ask for a metal. A metal the data already has is
     * kept and still shown, the way a branch above BRANCH_LIMIT is.
     */
    public static function goldOnly(): bool
    {
        return (bool) config('legacy.gold_only', false);
    }

    /**
     * Every metal type, Gold first and then the others by name.
     *
     * @return array<int, object{id: int, name: string, rate: float}> id => row
     */
    public static function all(): array
    {
        return self::cache()['metals'];
    }

    /**
     * id => name, Gold first; only the metals $branch trades when one is given (see forBranch()).
     *
     * @return array<int, string>
     */
    public static function options(int|string|null $branch = null): array
    {
        $traded = self::forBranch($branch);
        $options = [];

        foreach (self::all() as $id => $metal) {
            if ($traded === null || in_array($id, $traded, true)) {
                $options[$id] = $metal->name;
            }
        }

        return $options;
    }

    /** The metal a stored value stands for: a known metal type, otherwise Gold. */
    public static function normalise(mixed $metal, ?array $options = null): int
    {
        $options ??= self::options();

        return is_numeric($metal) && isset($options[(int) $metal]) ? (int) $metal : self::GOLD;
    }

    /** @param  array<int, string>|null  $options  self::options(), when the caller already has it */
    public static function label(mixed $metal, ?array $options = null): string
    {
        $options ??= self::options();

        return $options[self::normalise($metal, $options)] ?? (self::all()[self::GOLD]->name ?? 'Gold');
    }

    public static function isGold(mixed $metal): bool
    {
        return self::normalise($metal) === self::GOLD;
    }

    /** Base-currency price of one pure gram of a non-gold metal (0 = not priced; Gold uses the karat rates). */
    public static function rate(mixed $metal): float
    {
        return (float) (self::all()[self::normalise($metal)]->rate ?? 0);
    }

    /**
     * The metal ids a branch trades, or null for "every metal" — a user who sees all branches
     * (Legacy::branch() 0, or a column sentinel such as "branch"). A branch with no row reads as Gold.
     *
     * @return list<int>|null
     */
    public static function forBranch(int|string|null $branch): ?array
    {
        if ($branch === null || $branch === '' || ! is_numeric($branch) || (int) $branch === 0) {
            return null;
        }

        return self::cache()['branches'][(int) $branch] ?? [self::GOLD];
    }

    public static function tradedAt(int|string|null $branch, mixed $metal): bool
    {
        $traded = self::forBranch($branch);

        return $traded === null || in_array(self::normalise($metal), $traded, true);
    }

    /**
     * Limit an item query (tbl_item, or anything with the item's metal column) to the metals $branch
     * trades; no filter for a user who sees all branches.
     */
    public static function whereTraded(Builder $query, int|string|null $branch, string $column = 'metal_type_id'): Builder
    {
        $traded = self::forBranch($branch);

        return $traded === null ? $query : $query->whereIn($column, $traded);
    }

    /**
     * A subquery of the ids of the items whose metal $branch trades — for a query on rows that carry
     * an item_id (barcodes, stock) — or null for a user who sees all branches.
     */
    public static function tradedItemIds(int|string|null $branch): ?Builder
    {
        $traded = self::forBranch($branch);

        return $traded === null ? null : DB::table('tbl_item')->select('id')->whereIn('metal_type_id', $traded);
    }

    /**
     * Limit rows that store their own metal column (tbl_fix_metal, tbl_position, …) to one metal —
     * a report's metal tab (App\Support\MetalTabs); null = every metal, no filter. Gold also takes
     * 0, NULL and any value that is no metal (any more), the way normalise() reads them.
     */
    public static function whereMetal(Builder $query, ?int $metal, string $column = 'metal_type_id'): Builder
    {
        if ($metal === null) {
            return $query;
        }

        if ($metal !== self::GOLD) {
            return $query->where($column, $metal);
        }

        $others = array_values(array_diff(array_keys(self::all()), [self::GOLD]));

        return $others === []
            ? $query
            : $query->where(fn (Builder $q) => $q->whereNull($column)->orWhereNotIn($column, $others));
    }

    /**
     * Limit rows that carry an item (barcodes, document lines, stock: $itemColumn) to the items of
     * one metal; null = every metal, no filter. A row whose item is unknown reads as Gold (ofItem()).
     */
    public static function whereItemMetal(Builder $query, ?int $metal, string $itemColumn = 'item_id'): Builder
    {
        if ($metal === null) {
            return $query;
        }

        if ($metal !== self::GOLD) {
            return $query->whereIn($itemColumn, self::itemsOf($metal));
        }

        $others = array_values(array_diff(array_keys(self::all()), [self::GOLD]));

        // Gold: every row but the ones whose item is of another metal
        return $others === []
            ? $query
            : $query->where(fn (Builder $q) => $q->whereNull($itemColumn)
                ->orWhereNotIn($itemColumn, DB::table('tbl_item')->select('id')->whereIn('metal_type_id', $others)));
    }

    /** A subquery of the ids of the items of one metal (for Gold also the items without a known metal). */
    public static function itemsOf(int $metal): Builder
    {
        return self::whereMetal(DB::table('tbl_item')->select('id'), $metal);
    }

    /**
     * The base-currency value of some stock or weight of a metal — the one valuation of every report:
     * Gold by its karat rate (App\Services\MetalRates: the price of one GROSS gram at that karat, as the
     * home card and the stock pages value it), any other metal by its own rate per PURE gram (rate()).
     * 0 while the rate is not set. KaratPricing::metalValue() prices a document line the same way.
     */
    public static function value(mixed $metal, float $gweight, float $pweight, ?string $karat = null): float
    {
        if (self::normalise($metal) === self::GOLD) {
            return $gweight * MetalRates::for($karat);
        }

        return $pweight * self::rate($metal);
    }

    /** value() of an item's stock: its metal from the item, its karat from the item unless given. */
    public static function valueOfItem(mixed $itemId, float $gweight, float $pweight, ?string $karat = null): float
    {
        $karat ??= (string) DB::table('tbl_item')->where('id', (int) $itemId)->value('karat');

        return self::value(self::ofItem($itemId), $gweight, $pweight, $karat);
    }

    /** The metal of an item (Gold for an unknown item). */
    public static function ofItem(mixed $itemId): int
    {
        $itemId = (int) $itemId;
        $cache = &self::cache();

        if (! array_key_exists($itemId, $cache['items'])) {
            $cache['items'][$itemId] = self::normalise(DB::table('tbl_item')->where('id', $itemId)->value('metal_type_id'));
        }

        return $cache['items'][$itemId];
    }

    /**
     * The codes of the items whose metal $branch does not trade — what a document of that branch
     * must refuse (the pickers already hide them; this is the check on save).
     *
     * @param  iterable<mixed>  $itemIds
     * @return list<string>
     */
    public static function untradedItems(int|string|null $branch, iterable $itemIds): array
    {
        $traded = self::forBranch($branch);
        $ids = array_values(array_unique(array_filter(array_map('intval', is_array($itemIds) ? $itemIds : iterator_to_array($itemIds)))));

        if ($traded === null || $ids === []) {
            return [];
        }

        return DB::table('tbl_item')->whereIn('id', $ids)->whereNotIn('metal_type_id', $traded)
            ->orderBy('item_code')->pluck('item_code')->map(fn ($code) => (string) $code)->all();
    }

    /**
     * The Filament create pages' check on save: a validation error on the Branch field when a line's
     * item is of a metal the branch does not trade.
     *
     * @param  iterable<mixed>  $itemIds
     *
     * @throws ValidationException
     */
    public static function assertTradedAt(int|string|null $branch, iterable $itemIds, string $field = 'data.branch'): void
    {
        if (($codes = self::untradedItems($branch, $itemIds)) !== []) {
            throw ValidationException::withMessages([$field => self::untradedMessage($branch, $codes)]);
        }
    }

    /** The message a document shows when untradedItems() is not empty. */
    public static function untradedMessage(int|string|null $branch, array $codes): string
    {
        $name = (string) DB::table('tbl_branch')->where('id', (int) $branch)->value('name');

        return 'This branch'.($name !== '' ? ' ('.$name.')' : '').' does not trade the metal of: '.implode(', ', $codes).'.';
    }

    /**
     * The known metal ids of a submitted multi-select (the branch forms).
     *
     * @return list<int>
     */
    public static function fromInput(mixed $values): array
    {
        $known = self::all();

        return array_values(array_unique(array_filter(
            array_map('intval', is_array($values) ? $values : [$values]),
            fn (int $id) => isset($known[$id]),
        )));
    }

    /** Replace the metals a branch trades (tbl_branch_metal_type). */
    public static function syncBranch(int|string $branch, array $metals): void
    {
        DB::transaction(function () use ($branch, $metals) {
            DB::table('tbl_branch_metal_type')->where('branch_id', (int) $branch)->delete();
            DB::table('tbl_branch_metal_type')->insert(array_map(
                fn (int $metal) => ['branch_id' => (int) $branch, 'metal_type_id' => $metal],
                $metals,
            ));
        });

        self::flush();
    }

    /** Forget the cached list (after a metal type, an item's metal or a branch's metals changed). */
    public static function flush(): void
    {
        self::$cache = null;
    }

    /** @return array{app: int, metals: array<int, object>, branches: array<int, list<int>>, items: array<int, int>} */
    private static function &cache(): array
    {
        $app = spl_object_id(app());

        if (self::$cache === null || self::$cache['app'] !== $app) {
            $metals = [];
            foreach (DB::table('tbl_metal_type')->orderByRaw('id = '.self::GOLD.' desc')->orderBy('name')->get(['id', 'name', 'rate']) as $row) {
                $metals[(int) $row->id] = (object) ['id' => (int) $row->id, 'name' => (string) $row->name, 'rate' => (float) $row->rate];
            }

            $branches = [];
            foreach (DB::table('tbl_branch_metal_type')->orderBy('metal_type_id')->get() as $row) {
                if (isset($metals[(int) $row->metal_type_id])) {
                    $branches[(int) $row->branch_id][] = (int) $row->metal_type_id;
                }
            }

            self::$cache = ['app' => $app, 'metals' => $metals, 'branches' => $branches, 'items' => []];
        }

        return self::$cache;
    }
}

<?php

namespace App\Support;

/**
 * QuickBooks layout for a report's account list: every sub-account right under its parent,
 * indented by its level, and after the last one a "Total <parent>" line with the parent's own
 * amount plus all of its sub-accounts'.
 *
 * The report keeps its own order among accounts on the same level (e.g. newest movement first)
 * and its own filter. A parent its filter hides still shows as a heading while one of its
 * sub-accounts shows; with $rollUp off there are no headings and no totals, only the indent.
 * A sub-account whose parent is not in the list (other type, other branch, filtered out of the
 * query) is listed as a top-level account.
 */
final class AccountTree
{
    /**
     * @param  iterable<object>  $accounts  rows with id, type and parent_account, in report order
     * @param  callable(object): bool  $shows  whether the account's own row passes the report's filter
     * @param  callable(object): float  $amount  what the account adds to its parent's total
     * @return list<array{kind: 'account'|'total', account: object, depth: int, total?: float}>
     */
    public static function rows(iterable $accounts, callable $shows, callable $amount, bool $rollUp = true): array
    {
        $byId = [];
        foreach ($accounts as $account) {
            $byId[(int) $account->id] = $account;
        }

        // a parent counts only when it is listed too, with the same type
        $parentOf = function (object $account) use ($byId): int {
            $parent = (int) ($account->parent_account ?? 0);

            return $parent > 0 && $parent !== (int) $account->id && isset($byId[$parent])
                && (int) $byId[$parent]->type === (int) $account->type ? $parent : 0;
        };

        $children = [];
        $roots = [];
        foreach ($byId as $id => $account) {
            $parent = $parentOf($account);
            if ($parent === 0) {
                $roots[] = $id;
            } else {
                $children[$parent][] = $id;
            }
        }

        // a loop of parents (bad data) has no root: its first account is listed as a top-level one
        $reached = [];
        $mark = function (int $id) use (&$mark, &$reached, $children): void {
            $reached[$id] = true;
            foreach ($children[$id] ?? [] as $child) {
                if (! isset($reached[$child])) {
                    $mark($child);
                }
            }
        };
        foreach ($roots as $root) {
            $mark($root);
        }
        foreach ($byId as $id => $account) {
            if (! isset($reached[$id])) {
                $roots[] = $id;
                $mark($id);
            }
        }

        $rows = [];
        $walk = function (int $id, int $depth, array $seen) use (&$walk, &$rows, $byId, $children, $shows, $amount, $rollUp): array {
            $account = $byId[$id];
            $seen[$id] = true;
            $own = (bool) $shows($account);

            $total = (float) $amount($account);
            $childShown = false;

            $before = $rows;
            $rows = [];
            foreach ($children[$id] ?? [] as $child) {
                if (isset($seen[$child])) {
                    continue;
                }
                [$shown, $subTotal] = $walk($child, $depth + 1, $seen);
                $childShown = $childShown || $shown;
                $total += $subTotal;
            }
            $subRows = $rows;
            $rows = $before;

            $visible = $own || ($rollUp && $childShown);
            if ($visible) {
                $rows[] = ['kind' => 'account', 'account' => $account, 'depth' => $depth];
            }
            array_push($rows, ...$subRows);
            if ($rollUp && $childShown) {
                $rows[] = ['kind' => 'total', 'account' => $account, 'depth' => $depth, 'total' => $total];
            }

            return [$visible, $total];
        };

        foreach ($roots as $root) {
            $walk($root, 0, []);
        }

        return $rows;
    }

    /** Left padding for an account at this level, for the Name cell of an HTML report. */
    public static function indent(int $depth, float $step = 1.25): string
    {
        return $depth > 0 ? 'padding-left:'.($depth * $step).'rem' : '';
    }
}

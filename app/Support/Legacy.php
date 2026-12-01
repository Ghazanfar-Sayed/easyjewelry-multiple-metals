<?php

namespace App\Support;

use App\Services\MetalRates;
use App\Services\SiteConfig;
use Illuminate\Contracts\Database\Query\Builder;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\DB;

/**
 * Request-scoped values that includes/header.php used to compute from
 * $_SESSION: the "branch" / "salesman" SQL sentinels, the current user row,
 * and the ?branch= suffix used by sidebar links.
 *
 * Legacy trick preserved: when a user can see all branches the old code
 * wrote `where branch = branch` (always true). sessionBranch() returns the
 * literal string "branch" in that case and an integer otherwise, and
 * branchWhere() applies it safely.
 */
class Legacy
{
    public static function user()
    {
        return Auth::user();
    }

    public static function userId(): int
    {
        return (int) (Auth::user()->userid ?? 0);
    }

    /** 0 = all branches. */
    public static function branch(): int
    {
        return (int) (Auth::user()->branch ?? 0);
    }

    public static function role(): int
    {
        return (int) (Auth::user()->role ?? 0);
    }

    /** "branch" (all) or the branch id. */
    public static function sessionBranch(): int|string
    {
        return self::branch() === 0 ? 'branch' : self::branch();
    }

    /** "id" (all) or the branch id — used against tbl_branch. */
    public static function sessionBranchForTblBranch(): int|string
    {
        return self::branch() === 0 ? 'id' : self::branch();
    }

    /** "from_branch" (all) or the branch id — used against tbl_transfer_metal. */
    public static function sessionBranchForTblTm(): int|string
    {
        return self::branch() === 0 ? 'from_branch' : self::branch();
    }

    /** "?branch=0" or "?branch=N" — appended to sidebar links. */
    public static function branchGetId(): string
    {
        return '?branch='.self::branch();
    }

    /** "salesman" (admin, or the "documents of all users" permission: sees everyone) or the user id. */
    public static function sessionRoleForSalesman(): int|string
    {
        return self::seesAllUsers() ? 'salesman' : self::userId();
    }

    /** "creator" (admin, or the "documents of all users" permission: sees everyone) or the user id. */
    public static function sessionRoleForCreator(): int|string
    {
        return self::seesAllUsers() ? 'creator' : self::userId();
    }

    /** Legacy: only role 1 saw other users' documents; other roles can now be given that permission. */
    public static function seesAllUsers(): bool
    {
        return self::role() === 1 || LegacyAccess::can(Permissions::ALL_USERS);
    }

    /**
     * Apply a legacy branch/role sentinel to a query builder.
     * $value may be a column-name sentinel ("branch", "id", "from_branch",
     * "salesman", "creator"), 0/null/"" (no filter) or an id.
     */
    public static function scope(Builder $query, string $column, int|string|null $value): Builder
    {
        if ($value === null || $value === '' || $value === 0 || $value === '0' || ! is_numeric($value)) {
            return $query;
        }

        return $query->where($column, (int) $value);
    }

    /**
     * Raw SQL fragment "column = value" honouring the sentinel convention,
     * for pages that build raw SQL. Non-numeric sentinels become "col = col".
     */
    public static function sql(string $column, int|string|null $value): string
    {
        if ($value === null || $value === '' || ! is_numeric($value)) {
            return $column.' = '.$column;
        }

        return $column.' = '.(int) $value;
    }

    /** Every variable includes/header.php + config/main.php used to define. */
    public static function vars(): array
    {
        $user = Auth::user();

        return array_merge(app(SiteConfig::class)->vars(), [
            'rowuser' => $user,
            'userid' => self::userId(),
            'role' => self::role(),
            'branch' => self::branch(),
            'sessionbranch' => self::sessionBranch(),
            'sessionbranchfortblbranch' => self::sessionBranchForTblBranch(),
            'sessionbranchfortbltm' => self::sessionBranchForTblTm(),
            'branchgetid' => self::branchGetId(),
            'sessionroleforsalesman' => self::sessionRoleForSalesman(),
            'sessionroleforcreator' => self::sessionRoleForCreator(),
            // added after the port: the navbar / topbar karat rates (partials/metal-rates)
            'metalRates' => $rates = MetalRates::all(),
            'rateKarats' => array_keys($rates),
        ]);
    }

    /** Branch rows visible to the current user (sidebar). */
    public static function visibleBranches()
    {
        return self::scope(DB::table('tbl_branch'), 'id', self::sessionBranchForTblBranch())->orderBy('id')->get();
    }

    /**
     * Route the user lands on after login (index.php). Port-era: everyone starts on the home
     * dashboard (Pages\HomeController — tiles and widgets filtered by the role); the legacy landing
     * pages (daily report for admins, Create Invoice for role 2, Shopify for role 3) stay in the
     * menu. A role that may open no classic page at all still starts in the panel, and so does a
     * request of the panel itself (PanelLink::isPanel()): the panel never sends its users to Classic.
     */
    public static function homeRedirect()
    {
        if (PanelLink::isPanel()) {
            return redirect(PanelLink::panelUrl());
        }

        if (in_array(self::role(), [1, 2, 3], true) || Permissions::landingPage() !== null) {
            return redirect('/home');
        }

        return redirect('/admin');
    }
}

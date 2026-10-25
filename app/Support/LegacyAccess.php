<?php

namespace App\Support;

use App\Http\Middleware\EnsureAllowedUrl;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\DB;

/**
 * The permission model shared by the classic UI and the Filament panel. Role 1 (admin) may do
 * everything; every other role:
 *
 *  - may open the legacy pages listed in tbl_role.allowedurls ("createinvoice.php,viewinvoices.php,...")
 *    -> allows('viewitems');
 *  - may do what its tbl_role_permission rows grant ("invoice.print", see App\Support\Permissions)
 *    -> can('invoice.print'), also available as Gate / $user->can() / @can.
 *
 * Saving a role rewrites allowedurls from its permissions, so both answers agree.
 */
class LegacyAccess
{
    protected static array $cache = [];

    protected static array $permissionCache = [];

    /** @param  string|array<string>  $pages  legacy page names without ".php" */
    public static function allows(string|array $pages): bool
    {
        $user = Auth::user();
        if (! $user) {
            return false;
        }
        if ((int) $user->role === 1) {
            return true;
        }

        $allowed = self::allowedPages((int) $user->role);
        foreach ((array) $pages as $page) {
            if (in_array($page, $allowed, true)) {
                return true;
            }
        }

        return false;
    }

    /**
     * True when the user (default: the logged-in one) has the permission ("invoice.print"),
     * or one of them when an array is given.
     *
     * @param  string|array<string>  $permissions
     */
    public static function can(string|array $permissions, $user = null): bool
    {
        $user ??= Auth::user();
        if (! $user) {
            return false;
        }
        if ((int) $user->role === 1) {
            return true;
        }

        $granted = self::permissions((int) $user->role);
        foreach ((array) $permissions as $permission) {
            if (isset($granted[$permission])) {
                return true;
            }
        }

        return false;
    }

    /** @return array<string> page names without ".php" */
    public static function allowedPages(int $roleId): array
    {
        if (! isset(self::$cache[$roleId])) {
            $raw = (string) DB::table('tbl_role')->where('id', $roleId)->value('allowedurls');
            self::$cache[$roleId] = array_values(array_filter(array_map(
                fn ($p) => preg_replace('/\.php$/', '', trim($p)),
                explode(',', $raw)
            )));
        }

        return self::$cache[$roleId];
    }

    /** @return array<string, true> permission => true */
    public static function permissions(int $roleId): array
    {
        return self::$permissionCache[$roleId] ??= array_fill_keys(
            DB::table('tbl_role_permission')->where('role_id', $roleId)->pluck('permission')->all(),
            true
        );
    }

    /**
     * What the classic layout disables on a page for the logged-in role (null for admins):
     *
     *  - actions: on a resource's list / view pages, the record buttons (classes btnedit*, btndelete*,
     *    btnprint*) of the actions the role lacks;
     *  - pages:   links to legacy pages the role may not open (create / edit / print links ...);
     *  - modals:  buttons opening a modal form whose permission the role lacks (Permissions::MODALS).
     *
     * The server checks the same rules (allowed.url, /ajax/ajaxdelete, /modals/*, print pages); this
     * only keeps the buttons from leading to a refusal.
     *
     * @return array{actions: array<string>, pages: array<string, true>, modals: array<string>}|null
     */
    public static function classicRules(?string $page): ?array
    {
        $user = Auth::user();
        if (! $user || (int) $user->role === 1) {
            return null;
        }

        $actions = [];
        $subject = $page !== null ? Permissions::viewSubjectOf($page) : null;
        if ($subject !== null) {
            foreach (['edit', 'delete', 'print'] as $action) {
                if (isset(Permissions::RESOURCES[$subject][2][$action]) && ! self::can(Permissions::key($subject, $action))) {
                    $actions[] = $action;
                }
            }
        }

        $allowed = array_flip(self::allowedPages((int) $user->role));
        $pages = [];
        foreach (Permissions::allPages() as $name) {
            // a page added after the port is opened through the legacy page it is aliased to
            // (EnsureAllowedUrl::ALIASES, e.g. the Gold Ledger reports by profitandlosssheet.php);
            // an admin-only page never is
            $alias = in_array($name, Permissions::ADMIN_ONLY_PAGES, true) ? $name : (EnsureAllowedUrl::ALIASES[$name] ?? $name);
            if (! isset($allowed[$name]) && ! isset($allowed[$alias])) {
                $pages[$name] = true;
            }
        }

        $modals = [];
        foreach (Permissions::MODALS as [$elementId, $permission]) {
            if (! self::can($permission)) {
                $modals[$elementId] = $elementId;
            }
        }

        return ['actions' => $actions, 'pages' => $pages, 'modals' => array_values($modals)];
    }

    /** Forget the per-request cache (after a role was saved). */
    public static function flush(): void
    {
        self::$cache = [];
        self::$permissionCache = [];
    }
}

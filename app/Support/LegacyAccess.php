<?php

namespace App\Support;

use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\DB;

/**
 * The legacy permission model, reused by the Filament panel: role 1 (admin)
 * may open everything; other roles may only open the legacy pages listed in
 * tbl_role.allowedurls ("createinvoice.php,viewinvoices.php,...").
 *
 * Filament resources and pages declare which legacy page(s) they replace and
 * ask LegacyAccess::allows('viewitems') before showing themselves.
 */
class LegacyAccess
{
    protected static array $cache = [];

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
}

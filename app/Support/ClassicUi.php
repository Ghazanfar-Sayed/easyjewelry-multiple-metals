<?php

namespace App\Support;

use App\Http\Controllers\AttachmentController;
use App\Http\Controllers\Auth\ChangePasswordController;
use App\Http\Controllers\Auth\LoginController;
use App\Http\Controllers\Auth\TwoFactorController;
use App\Http\Controllers\BackupController;
use App\Services\SiteConfig;
use Illuminate\Http\Request;
use Illuminate\Routing\Route;

/**
 * Settings > General > Classic UI (tbl_config.classic_ui): the Classic pages (AdminLTE, root URLs) on or
 * off. Off, only the panel (/admin) is used: App\Http\Middleware\ClassicUiSwitch sends every Classic page
 * to its panel page (config/classic_redirects.php) and refuses the Classic forms and AJAX calls, and
 * PanelLink treats every request as a panel one (home, sign-in, permission redirects go to /admin).
 *
 * Shared routes stay on whatever the setting: /admin/*, Livewire, Filament exports, the AI endpoints,
 * storage, the Shopify webhooks and /up.
 */
class ClassicUi
{
    /** Controllers of the Classic UI besides App\Http\Controllers\Pages|Modals|Ajax. */
    public const CONTROLLERS = [
        LoginController::class,
        ChangePasswordController::class,
        TwoFactorController::class,
        AttachmentController::class.'@upload',
        AttachmentController::class.'@download',
        BackupController::class.'@download',
    ];

    /** Classic routes that are closures: the legacy entry points. */
    public const CLOSURE_URIS = ['index', '{page}.php', 'ajax/{name}.php'];

    /** Is the Classic UI switched on? (on until an administrator switches it off) */
    public static function enabled(): bool
    {
        try {
            return (int) (app(SiteConfig::class)->row()->classic_ui ?? 1) !== 0;
        } catch (\Throwable) {
            return true;
        }
    }

    /** Is this route part of the Classic UI? */
    public static function isClassicRoute(?Route $route): bool
    {
        if ($route === null) {
            return false;
        }

        $uri = trim($route->uri(), '/');
        if ($uri === 'admin' || str_starts_with($uri, 'admin/')) {
            return false;
        }

        $action = (string) $route->getActionName();
        foreach (['Pages', 'Modals', 'Ajax'] as $kind) {
            if (str_starts_with($action, 'App\\Http\\Controllers\\'.$kind.'\\')) {
                return true;
            }
        }

        foreach (self::CONTROLLERS as $controller) {
            if ($action === $controller || str_starts_with($action, $controller.'@')) {
                return true;
            }
        }

        return $action === 'Closure' && in_array($uri, self::CLOSURE_URIS, true);
    }

    /**
     * The panel URL a Classic GET request goes to: its entry of config/classic_redirects.php with the
     * placeholders filled from the query (?id= for {id} / {record}), /admin for a page not listed.
     */
    public static function redirectFor(Request $request): string
    {
        $route = $request->route();
        $path = $route instanceof Route ? trim($route->uri(), '/') : trim($request->path(), '/');
        if ($path === '{page}.php' && $route instanceof Route) {
            $path = (string) $route->parameter('page');
        }

        $target = config('classic_redirects.'.$path) ?? config('classic_redirects')[$path] ?? '/admin';
        $query = $request->query();
        if (is_array($target)) {
            $target = filled($query['id'] ?? null) ? $target[1] : $target[0];
        }

        return url(self::fill((string) $target, $query));
    }

    /** Fills {id} / {record} / {name} from the query; an unfilled one cuts the path back to its list. */
    public static function fill(string $target, array $query): string
    {
        [$path, $targetQuery] = array_pad(explode('?', $target, 2), 2, '');

        $segments = [];
        foreach (explode('/', $path) as $segment) {
            if (preg_match('/^\{(\w+)\}$/', $segment, $m)) {
                $key = $m[1] === 'record' ? 'id' : $m[1];
                $value = $query[$key] ?? null;
                if (! is_scalar($value) || (string) $value === '' || ! preg_match('/^[\w-]+$/', (string) $value)) {
                    break; // /admin/bills/{record}/edit without an id -> /admin/bills
                }
                $segment = (string) $value;
            }
            $segments[] = $segment;
        }

        $url = implode('/', $segments) ?: '/admin';

        // the filters the panel pages read with the same names (party / account statement, branch)
        $keep = array_intersect_key($query, array_flip(['party', 'account', 'branch', 'location']));
        parse_str($targetQuery, $fixed);
        $all = array_filter($fixed + $keep, fn ($v) => is_scalar($v) && (string) $v !== '');

        return $all === [] ? $url : $url.'?'.http_build_query($all);
    }
}

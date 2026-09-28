<?php

namespace App\Providers\Filament;

use App\Filament\Pages\Auth\EditProfile;
use App\Filament\Pages\BranchStock;
use App\Filament\Pages\DailyReport;
use App\Filament\Pages\Auth\Login;
use App\Services\SiteConfig;
use Filament\Http\Middleware\Authenticate;
use Filament\Http\Middleware\AuthenticateSession;
use Filament\Http\Middleware\DisableBladeIconComponents;
use Filament\Http\Middleware\DispatchServingFilamentEvent;
use App\Support\Legacy;
use App\Support\LegacyAccess;
use Filament\Actions\Action;
use Filament\Navigation\NavigationGroup;
use Filament\Navigation\NavigationItem;
use Filament\Support\Enums\Width;
use Filament\Support\Icons\Heroicon;
use Filament\Panel;
use Filament\PanelProvider;
use Filament\Support\Colors\Color;
use Filament\View\PanelsRenderHook;
use Filament\Widgets\AccountWidget;
use Illuminate\Cookie\Middleware\AddQueuedCookiesToResponse;
use Illuminate\Cookie\Middleware\EncryptCookies;
use Illuminate\Foundation\Http\Middleware\PreventRequestForgery;
use Illuminate\Routing\Middleware\SubstituteBindings;
use Illuminate\Session\Middleware\StartSession;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Illuminate\View\Middleware\ShareErrorsFromSession;
use Throwable;

/**
 * The new Tailwind/Filament UI. It runs at /admin next to the ported
 * AdminLTE pages during the transition and shares the same session, users
 * and role rules (see App\Support\LegacyAccess).
 *
 * Navigation groups mirror the legacy sidebar so users keep their bearings.
 */
class AdminPanelProvider extends PanelProvider
{
    /** Sidebar sections in the legacy order. */
    public const GROUPS = [
        'Trading', 'Scheme', 'Loan',
        'Metal Sales', 'Metal Sales Return', 'Metal Purchases', 'Metal Layaway', 'Metal Purchase Return',
        'Metal Transfers', 'Metal Exchanges', 'Inventory Locations', 'Metal Items', 'Metal Fixings',
        'Metal Barcodes', 'Metal Stocktakings', 'Metal Transactions', 'Currency Transactions',
        'Orders', 'Bank Transfers', 'Reminders', 'Reports', 'Parties', 'Cheques', 'Journals',
        'Openings', 'Accounts', 'Users', 'Settings', 'Shopify',
    ];

    /**
     * Sidebar links to the ported AdminLTE pages that have no Filament
     * replacement yet (label => [path, group, sort]). Remove an entry as soon
     * as a resource/page takes over.
     */
    public const LEGACY_LINKS = [
        // Empty: every legacy page now has a Filament equivalent. The classic UI is
        // still fully available at its own URLs and from the "Classic UI" user-menu item.
    ];

    /** Legacy sidebar icon of each group (Font Awesome -> Heroicon). Items inside groups carry no icon, like the old panel. */
    public const GROUP_ICONS = [
        'Trading' => Heroicon::OutlinedPresentationChartLine,      // fa-chart-line
        'Scheme' => Heroicon::OutlinedBanknotes,                    // fa-money-check
        'Loan' => Heroicon::OutlinedDocumentCurrencyDollar,        // fa-file-invoice-dollar
        'Metal Sales' => Heroicon::OutlinedShoppingCart,            // fa-cash-register
        'Metal Sales Return' => Heroicon::OutlinedArrowUturnLeft,   // fa-arrow-left
        'Metal Purchases' => Heroicon::OutlinedShoppingBag,         // fa-shopping-basket
        'Metal Layaway' => Heroicon::OutlinedBookmark,              // fa-bookmark
        'Metal Purchase Return' => Heroicon::OutlinedArrowUturnLeft,
        'Metal Transfers' => Heroicon::OutlinedArrowsRightLeft,     // fa-exchange-alt
        'Metal Exchanges' => Heroicon::OutlinedArrowPathRoundedSquare, // fa-random
        'Inventory Locations' => Heroicon::OutlinedMapPin,          // fa-map-pin
        'Metal Items' => Heroicon::OutlinedSparkles,                // fa-gem
        'Metal Fixings' => Heroicon::OutlinedWrenchScrewdriver,     // fa-toolbox
        'Metal Barcodes' => Heroicon::OutlinedQrCode,               // fa-barcode
        'Metal Stocktakings' => Heroicon::OutlinedClipboardDocumentCheck,
        'Metal Transactions' => Heroicon::OutlinedCircleStack,      // fa-coins
        'Currency Transactions' => Heroicon::OutlinedBanknotes,     // fa-money-bill-wave
        'Orders' => Heroicon::OutlinedClipboardDocumentList,        // fa-clipboard-list
        'Bank Transfers' => Heroicon::OutlinedArrowsRightLeft,
        'Reminders' => Heroicon::OutlinedClock,                     // fa-clock
        'Reports' => Heroicon::OutlinedChartBar,                    // fa-clipboard-check
        'Parties' => Heroicon::OutlinedUsers,                       // fa-people-arrows
        'Cheques' => Heroicon::OutlinedReceiptPercent,              // fa-receipt
        'Journals' => Heroicon::OutlinedBookOpen,                   // fa-book
        'Openings' => Heroicon::OutlinedFolderOpen,                 // fa-folder-open
        'Accounts' => Heroicon::OutlinedBuildingLibrary,            // fa-university
        'Users' => Heroicon::OutlinedUserGroup,                     // fa-users
        'Settings' => Heroicon::OutlinedCog6Tooth,                  // fa-cogs
        'Shopify' => Heroicon::OutlinedBuildingStorefront,          // fa-store
    ];

    /** Legacy pages that expect ?branch= */
    protected const BRANCH_PAGES = ['exchangemetal', 'fixmetal', 'openmetal', 'newstocktaking', 'createscheme'];

    /** @return array<NavigationItem> */
    public static function legacyNavigationItems(): array
    {
        $items = [];
        foreach (self::LEGACY_LINKS as $label => [$path, $group, $sort]) {
            $page = ltrim($path, '/');
            $needsBranch = str_starts_with($page, 'create') || str_starts_with($page, 'enter') || in_array($page, self::BRANCH_PAGES, true);
            $items[] = NavigationItem::make($label)
                ->url(fn () => url($path.($needsBranch ? '?branch='.Legacy::branch() : '')))
                ->group($group)
                ->sort($sort)
                ->icon($group === null ? Heroicon::OutlinedPresentationChartBar : null)
                ->visible(fn () => LegacyAccess::allows($page));
        }

        // Legacy sidebar: one top-level item per branch right after Daily Report (role 1 only).
        // The branch list is read here, at panel registration, so it must survive a database
        // that has no tables yet (php artisan migrate on a fresh deployment) — hence the guard.
        // Per-user filtering happens in visible(), which Filament evaluates per request.
        $sort = 1;
        foreach (self::branchRows() as $branch) {
            $items[] = NavigationItem::make($branch->name)
                ->url(fn () => BranchStock::getUrl(['branch' => $branch->id]))
                ->group(null)
                ->sort(++$sort)
                ->icon(Heroicon::OutlinedBuildingOffice2)
                ->isActiveWhen(fn () => (int) request()->query('branch') === (int) $branch->id
                    && request()->routeIs('filament.admin.pages.branch-stock'))
                ->visible(fn () => Legacy::role() === 1
                    && LegacyAccess::allows('branch')
                    && (Legacy::branch() === 0 || Legacy::branch() === (int) $branch->id));
        }

        return $items;
    }

    /**
     * Branches for the sidebar, or an empty list when the database is not reachable
     * or not migrated yet (artisan commands must keep working on a fresh database).
     *
     * @return iterable<object>
     */
    protected static function branchRows(): iterable
    {
        try {
            if (! Schema::hasTable('tbl_branch')) {
                return [];
            }

            return DB::table('tbl_branch')->orderBy('id')->get(['id', 'name']);
        } catch (Throwable) {
            return [];
        }
    }

    public function panel(Panel $panel): Panel
    {
        return $panel
            ->default()
            ->id('admin')
            ->path('admin')
            ->login(Login::class)
            ->profile(EditProfile::class, isSimple: false)
            ->brandName(fn () => (string) app(SiteConfig::class)->get('company_name', 'Easy Jewelry'))
            ->brandLogo(fn () => asset('assets/logo/'.app(SiteConfig::class)->get('widelogopicid').'.png'))
            ->brandLogoHeight('2.5rem')
            ->favicon(asset('favicon.ico'))
            // Antique gold to match the logo; layout chrome (onyx bars, linen canvas) is in public/css/ej-filament-theme.css.
            ->colors([
                'primary' => Color::hex('#b8892b'),
                'gray' => Color::Stone,
            ])
            ->renderHook(PanelsRenderHook::STYLES_AFTER, fn (): string => '<link rel="stylesheet" href="'
                .asset('css/ej-filament-theme.css').'?v='.@filemtime(public_path('css/ej-filament-theme.css')).'">')
            ->navigationGroups(array_map(fn (string $g) => NavigationGroup::make($g)->icon(self::GROUP_ICONS[$g] ?? null)->collapsed(), self::GROUPS))
            // Legacy pages not yet rebuilt in Filament stay reachable from the panel sidebar.
            ->navigationItems(self::legacyNavigationItems())
            ->userMenuItems([
                Action::make('classic-ui')
                    ->label('Classic UI')
                    ->url(fn () => url('/dailyreport'))
                    ->icon(Heroicon::OutlinedArrowUturnLeft),
            ])
            ->sidebarCollapsibleOnDesktop()
            // Full-width content (no fi-width-7xl cap), like the old AdminLTE pages.
            ->maxContentWidth(Width::Full)
            ->unsavedChangesAlerts()
            ->discoverResources(in: app_path('Filament/Resources'), for: 'App\Filament\Resources')
            ->discoverPages(in: app_path('Filament/Pages'), for: 'App\Filament\Pages')
            ->pages([
                // The legacy landing page for admins was the daily report.
                DailyReport::class,
            ])
            ->discoverWidgets(in: app_path('Filament/Widgets'), for: 'App\Filament\Widgets')
            ->widgets([
                AccountWidget::class,
            ])
            ->middleware([
                EncryptCookies::class,
                AddQueuedCookiesToResponse::class,
                StartSession::class,
                AuthenticateSession::class,
                ShareErrorsFromSession::class,
                PreventRequestForgery::class,
                SubstituteBindings::class,
                DisableBladeIconComponents::class,
                DispatchServingFilamentEvent::class,
            ])
            ->authMiddleware([
                Authenticate::class,
            ]);
    }
}

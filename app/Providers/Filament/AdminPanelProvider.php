<?php

namespace App\Providers\Filament;

use App\Filament\Pages\Auth\EditProfile;
use App\Filament\Pages\Auth\Login;
use App\Filament\Pages\BranchStock;
use App\Filament\Pages\DailyReport;
use App\Filament\Pages\Help;
use App\Filament\Pages\Reports\PartyBalances;
use App\Http\Middleware\EnsurePasswordCurrent;
use App\Http\Middleware\EnsureTwoFactorSetUp;
use App\Services\SiteConfig;
use App\Services\SystemAlerts;
use App\Support\ClassicUi;
use App\Support\Legacy;
use App\Support\LegacyAccess;
use App\Support\Permissions;
use App\Support\SoftwareIdentity;
use Filament\Actions\Action;
use Filament\Auth\MultiFactor\App\AppAuthentication;
use Filament\Auth\MultiFactor\Email\EmailAuthentication;
use Filament\Http\Middleware\Authenticate;
use Filament\Http\Middleware\AuthenticateSession;
use Filament\Http\Middleware\DisableBladeIconComponents;
use Filament\Http\Middleware\DispatchServingFilamentEvent;
use Filament\Navigation\NavigationGroup;
use Filament\Navigation\NavigationItem;
use Filament\Panel;
use Filament\PanelProvider;
use Filament\Support\Colors\Color;
use Filament\Support\Enums\Width;
use Filament\Support\Icons\Heroicon;
use Filament\View\PanelsRenderHook;
use Filament\Widgets\AccountWidget;
use Illuminate\Cookie\Middleware\AddQueuedCookiesToResponse;
use Illuminate\Cookie\Middleware\EncryptCookies;
use Illuminate\Foundation\Http\Middleware\PreventRequestForgery;
use Illuminate\Routing\Middleware\SubstituteBindings;
use Illuminate\Session\Middleware\StartSession;
use Illuminate\Support\Facades\Blade;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Illuminate\View\Middleware\ShareErrorsFromSession;
use Throwable;

/**
 * The new Tailwind/Filament UI. It runs at /admin next to the ported
 * AdminLTE pages during the transition and shares the same session, users
 * and role rules (see App\Support\LegacyAccess).
 *
 * Navigation: the same centers as the classic sidebar (CENTERS), so users keep their bearings.
 */
class AdminPanelProvider extends PanelProvider
{
    /**
     * The sidebar's centers, QuickBooks style (its Customer Center, Vendor Center and Report Center): every
     * page is found under the part of the business it serves, not the table behind it. The classic
     * sidebar (resources/views/layouts/app.blade.php, data-section) has the same centers, names, icons and
     * order, so a user switching UIs finds a page in the same place. Inside a center the groups follow the
     * task flow: the documents first, then the lists, then the center's reports; the groups are the
     * subheadings. Only Home, Daily Report, the audit logs, System Alerts, Help and the Branches group sit above them.
     *
     * Filament has one level of grouping, so the center level is drawn on top of it: every group of a
     * center carries data-ej-section (navigationGroup() below) and public/assets/js/ej-sidebar-sections.js
     * puts the center's heading, with its icon, above the first one. The centers are an accordion: one is
     * open at a time. 'fa' is the classic sidebar's Font Awesome icon of the center.
     *
     * @var array<string, array{label: string, icon: Heroicon, fa: string, groups: list<string>}>
     */
    public const CENTERS = [
        'customers' => ['label' => 'Customer Center', 'icon' => Heroicon::OutlinedUserCircle, 'fa' => 'fa-handshake',
            'groups' => ['Metal Sales', 'Sales Return Credit Notes', 'Orders', 'Metal Layaway', 'Scheme', 'Loan', 'Parties', 'Reminders']],
        'suppliers' => ['label' => 'Supplier Center', 'icon' => Heroicon::OutlinedTruck, 'fa' => 'fa-truck',
            'groups' => ['Metal Purchases', 'Purchase Return Debit Notes']],
        'inventory' => ['label' => 'Inventory Center', 'icon' => Heroicon::OutlinedArchiveBox, 'fa' => 'fa-boxes',
            'groups' => ['Metal Transfers', 'Metal Stocktakings', 'Inventory Locations', 'Metal Items', 'Metal Barcodes']],
        'metal' => ['label' => 'Metal Center', 'icon' => Heroicon::OutlinedSquare3Stack3d, 'fa' => 'fa-layer-group',
            'groups' => ['Metal Transactions', 'Metal Fixings', 'Metal Exchanges', 'Metal Revaluations', 'Trading']],
        'accounts' => ['label' => 'Account Center', 'icon' => Heroicon::OutlinedWallet, 'fa' => 'fa-wallet',
            'groups' => ['Currency Transactions', 'Cheques', 'Bank Transfers', 'Journals', 'Accounts', 'Openings']],
        'reports' => ['label' => 'Report Center', 'icon' => Heroicon::OutlinedChartPie, 'fa' => 'fa-chart-pie',
            'groups' => ['Company & Financial', 'Sales & Purchases', 'Stock & Metal', 'Accountant', 'Opening Balances']],
        'vat' => ['label' => 'VAT Center', 'icon' => Heroicon::OutlinedPercentBadge, 'fa' => 'fa-percent',
            'groups' => ['VAT Filing', 'VAT Codes', 'VAT Registers']],
        'admin' => ['label' => 'Admin Center', 'icon' => Heroicon::OutlinedAdjustmentsHorizontal, 'fa' => 'fa-user-cog',
            'groups' => ['Users', 'Settings', 'Shopify', 'AI Assistant']],
    ];

    /** The group that holds one item per branch; it sits above the centers and belongs to none of them. */
    public const BRANCHES_GROUP = 'Branches';

    /** Sidebar groups in order: every center's groups. */
    public const GROUPS = [
        ...self::CENTERS['customers']['groups'],
        ...self::CENTERS['suppliers']['groups'],
        ...self::CENTERS['inventory']['groups'],
        ...self::CENTERS['metal']['groups'],
        ...self::CENTERS['accounts']['groups'],
        ...self::CENTERS['reports']['groups'],
        ...self::CENTERS['vat']['groups'],
        ...self::CENTERS['admin']['groups'],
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

    /** Sidebar icon of each group (classic Font Awesome -> Heroicon), by center. Items inside groups carry no icon, like the old panel. */
    public const GROUP_ICONS = [
        self::BRANCHES_GROUP => Heroicon::OutlinedBuildingOffice2,  // the branches (above the centers)
        // Customer Center
        'Metal Sales' => Heroicon::OutlinedShoppingCart,            // fa-cash-register
        'Sales Return Credit Notes' => Heroicon::OutlinedArrowUturnLeft,   // fa-arrow-left
        'Orders' => Heroicon::OutlinedClipboardDocumentList,        // fa-clipboard-list
        'Metal Layaway' => Heroicon::OutlinedBookmark,              // fa-bookmark
        'Scheme' => Heroicon::OutlinedBanknotes,                    // fa-money-check
        'Loan' => Heroicon::OutlinedDocumentCurrencyDollar,        // fa-file-invoice-dollar
        'Parties' => Heroicon::OutlinedUsers,                       // fa-people-arrows
        'Reminders' => Heroicon::OutlinedClock,                     // fa-clock
        // Supplier Center
        'Metal Purchases' => Heroicon::OutlinedShoppingBag,         // fa-shopping-basket
        'Purchase Return Debit Notes' => Heroicon::OutlinedArrowUturnLeft,
        // Inventory Center
        'Metal Transfers' => Heroicon::OutlinedArrowsRightLeft,     // fa-exchange-alt
        'Metal Stocktakings' => Heroicon::OutlinedClipboardDocumentCheck,
        'Inventory Locations' => Heroicon::OutlinedMapPin,          // fa-map-pin
        'Metal Items' => Heroicon::OutlinedSparkles,                // fa-gem
        'Metal Barcodes' => Heroicon::OutlinedQrCode,               // fa-barcode
        // Metal Center
        'Metal Transactions' => Heroicon::OutlinedCircleStack,      // fa-coins
        'Metal Fixings' => Heroicon::OutlinedWrenchScrewdriver,     // fa-toolbox
        'Metal Exchanges' => Heroicon::OutlinedArrowPathRoundedSquare, // fa-random
        'Metal Revaluations' => Heroicon::OutlinedScale,            // fa-balance-scale
        'Trading' => Heroicon::OutlinedPresentationChartLine,      // fa-chart-line
        // Account Center
        'Currency Transactions' => Heroicon::OutlinedBanknotes,     // fa-money-bill-wave
        'Cheques' => Heroicon::OutlinedReceiptPercent,              // fa-receipt
        'Bank Transfers' => Heroicon::OutlinedArrowsRightLeft,
        'Journals' => Heroicon::OutlinedBookOpen,                   // fa-book
        'Accounts' => Heroicon::OutlinedBuildingLibrary,            // fa-university
        'Openings' => Heroicon::OutlinedFolderOpen,                 // fa-folder-open
        // Report Center (after the QuickBooks Report Center categories)
        'Company & Financial' => Heroicon::OutlinedPresentationChartBar, // fa-chart-bar
        'Sales & Purchases' => Heroicon::OutlinedDocumentChartBar,  // fa-file-invoice
        'Stock & Metal' => Heroicon::OutlinedCubeTransparent,       // fa-cubes
        'Accountant' => Heroicon::OutlinedCalculator,               // fa-calculator
        'Opening Balances' => Heroicon::OutlinedFlag,               // fa-flag (QuickBooks Report Center > Opening Balances)
        // VAT Center
        'VAT Filing' => Heroicon::OutlinedDocumentCheck,            // fa-file-signature
        'VAT Codes' => Heroicon::OutlinedTag,                       // fa-tags
        'VAT Registers' => Heroicon::OutlinedTableCells,            // fa-table
        // Admin Center
        'Users' => Heroicon::OutlinedUserGroup,                     // fa-users
        'Settings' => Heroicon::OutlinedCog6Tooth,                  // fa-cogs
        'Shopify' => Heroicon::OutlinedBuildingStorefront,          // fa-store
        'AI Assistant' => Heroicon::OutlinedChatBubbleLeftRight,    // fa-robot (added after the port)
    ];

    /** Legacy pages that expect ?branch= */
    protected const BRANCH_PAGES = ['exchangemetal', 'metalrevaluation', 'fixmetal', 'openmetal', 'newstocktaking', 'createscheme'];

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

        // Legacy sidebar: the branches, in id order, in one collapsible group of their own (BRANCHES_GROUP),
        // above the centers: closed, it is one line; opened, it lists every branch the user may open
        // (role 1 only). The branch list is read here, at panel registration, so it must survive a database
        // that has no tables yet (php artisan migrate on a fresh deployment) — hence the guard.
        // Per-user filtering happens in visible(), which Filament evaluates per request; a group with no
        // visible branch is not shown at all.
        $sort = 0;
        foreach (self::branchRows() as $branch) {
            $items[] = NavigationItem::make($branch->name)
                ->url(fn () => BranchStock::getUrl(['branch' => $branch->id]))
                ->group(self::BRANCHES_GROUP)
                ->sort(++$sort)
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

    /**
     * One navigation group, tagged with its center. In the expanded sidebar a group shows only while
     * its center is the open one; the icon rail always shows every group icon, so nothing is out of
     * reach there. A group outside every center (none today) is left as it is.
     */
    public static function navigationGroup(string $label): NavigationGroup
    {
        $group = NavigationGroup::make($label)->icon(self::GROUP_ICONS[$label] ?? null)->collapsed();

        $center = self::centerOf($label);

        if ($center === null) {
            return $group;
        }

        // data-ej-folded (hidden by ej-filament-layout.css in the expanded sidebar only) rather than
        // x-show: an x-show here would wait on the x-collapse of the group's own item list, and when
        // both change at once (clearing the menu search) Alpine never finished hiding the group.
        return $group->extraSidebarAttributes([
            'data-ej-section' => $center,
            'data-ej-section-label' => e(self::CENTERS[$center]['label']),
            'x-bind:data-ej-folded' => "\$store.ejNavSections.isOpen('{$center}') ? false : true",
        ]);
    }

    /** Key of the center a group sits under, or null for a group outside every center. */
    public static function centerOf(string $group): ?string
    {
        foreach (self::CENTERS as $key => $center) {
            if (in_array($group, $center['groups'], true)) {
                return $key;
            }
        }

        return null;
    }

    /** <script> from public/assets/js, cache-busted by its modification time. */
    protected static function script(string $file): string
    {
        return '<script src="'.asset('assets/js/'.$file).'?v='.@filemtime(public_path('assets/js/'.$file)).'"></script>';
    }

    /** <link> to a stylesheet in public/css, cache-busted by its modification time. */
    protected static function stylesheet(string $file): string
    {
        return '<link rel="stylesheet" href="'.asset('css/'.$file).'?v='.@filemtime(public_path('css/'.$file)).'">';
    }

    /**
     * The desktop sidebar starts as the icon rail. Filament persists the expanded /
     * collapsed state per browser (localStorage "isOpenDesktop", default expanded), so
     * collapse it once; from then on the user's own toggle is remembered. Runs in the
     * <head>, before Alpine reads the stored value.
     */
    protected static function railDefaultScript(): string
    {
        return <<<'HTML'
            <script>
                try {
                    if (localStorage.getItem('ej-sidebar-rail') === null) {
                        localStorage.setItem('isOpenDesktop', 'false');
                        if (window.innerWidth >= 1024) localStorage.setItem('isOpen', 'false');
                        localStorage.setItem('ej-sidebar-rail', '1');
                    }
                } catch (e) {}
            </script>
            HTML;
    }

    public function panel(Panel $panel): Panel
    {
        return $panel
            ->default()
            ->id('admin')
            ->path('admin')
            ->login(Login::class)
            ->profile(EditProfile::class, isSimple: false)
            // Two-factor authentication (App\Support\TwoFactor, also used by the Classic login): an
            // authenticator app with recovery codes, or a code by e-mail, managed on the profile page.
            // "Required" is fixed when the routes are registered, so it is on for the panel and
            // EnsureTwoFactorSetUp decides per user (only config legacy.two_factor.required_roles).
            ->multiFactorAuthentication([
                AppAuthentication::make()->recoverable()->regenerableRecoveryCodes(),
                EmailAuthentication::make(),
            ], isRequired: true)
            ->multiFactorAuthenticationRequiredMiddlewareName(EnsureTwoFactorSetUp::class)
            ->brandName(fn () => (string) app(SiteConfig::class)->get('company_name', 'Easy Jewelry'))
            ->brandLogo(fn () => asset('assets/logo/'.app(SiteConfig::class)->get('widelogopicid').'.png'))
            ->brandLogoHeight('2.5rem')
            ->favicon(asset('favicon.ico'))
            // "Navy & Pearl": corporate blue with Slate grays; layout chrome (navy topbar, dark navy
            // Quickbook-style sidebar, pearl canvas) is in public/css/ej-filament-theme.css. Tailwind's blue shifted one step so
            // shade 600 — buttons, links and active states — is exactly #1D4ED8 (Color::hex() would
            // keep only the hue and render it lighter).
            ->colors([
                'primary' => [
                    50 => '#eff6ff', 100 => '#dbeafe', 200 => '#bfdbfe', 300 => '#93c5fd', 400 => '#60a5fa',
                    500 => '#2563eb', 600 => '#1d4ed8', 700 => '#1e40af', 800 => '#1e3a8a', 900 => '#172554',
                    950 => '#0f1a3d',
                ],
                'gray' => Color::Slate,
            ])
            // Colors (ej-filament-theme.css), then spacing / density / icon rail (ej-filament-layout.css).
            ->renderHook(PanelsRenderHook::STYLES_AFTER, fn (): string => self::stylesheet('ej-filament-theme.css')
                .self::stylesheet('ej-filament-layout.css')
                // the Home page and the "+ New" menu (shared with the classic layout)
                .self::stylesheet('ej-home.css'))
            // Party Balances only: its tokens, direction chips and summary strip (shared with the classic page)
            ->renderHook(PanelsRenderHook::STYLES_AFTER, fn (): string => self::stylesheet('ej-party-balances.css'), scopes: PartyBalances::class)
            // The sidebar centers (CENTERS): registers its Alpine store on alpine:init, so it loads in the <head>.
            ->renderHook(PanelsRenderHook::HEAD_END, fn (): string => self::railDefaultScript().self::script('ej-sidebar-sections.js'))
            // The classic navbar's rate bar (Spot $, 22K g/AED, per-karat rates) in the panel
            // topbar too — one shared set of rates for both UIs (App\Services\MetalRates).
            // After the logo, not TOPBAR_START: that hook renders before the brand, which put
            // the rates to the left of it and pushed the logo into the middle of the bar.
            ->renderHook(PanelsRenderHook::TOPBAR_LOGO_AFTER, fn (): string => view('filament.metal-rates')->render())
            // "+ New": create anything from any page (App\Support\QuickActions, as in the classic navbar).
            ->renderHook(PanelsRenderHook::GLOBAL_SEARCH_BEFORE, fn (): string => view('filament.quick-new')->render())
            // The reminder box: the classic navbar's reminders, on the same side of the bar as there.
            ->renderHook(PanelsRenderHook::GLOBAL_SEARCH_BEFORE, fn (): string => view('filament.reminders')->render())
            // FTA plan F21: open system alerts (administrators), with their count
            ->renderHook(PanelsRenderHook::GLOBAL_SEARCH_BEFORE, fn (): string => SystemAlerts::visible() ? Blade::render(
                '<x-filament::icon-button tag="a" :href="$href" icon="heroicon-o-exclamation-triangle" :color="$count ? \'warning\' : \'gray\'" :badge="$count ?: null" badge-color="danger" label="System alerts" />',
                ['href' => \App\Filament\Pages\SystemAlerts::getUrl(), 'count' => SystemAlerts::count()],
            ) : '')
            // FTA plan F23: "?" opens the manual's chapter about this page (App\Support\Manual::PAGES)
            ->renderHook(PanelsRenderHook::GLOBAL_SEARCH_BEFORE, fn (): string => Blade::render(
                '<x-filament::icon-button tag="a" :href="$href" icon="heroicon-o-question-mark-circle" color="gray" label="Help: the manual\'s chapter about this page" />',
                ['href' => Help::linkFor(request()->path())],
            ))
            // The floating AI Assistant button (added after the port), the same one the classic layout shows.
            ->renderHook(PanelsRenderHook::BODY_END, fn (): string => view('ai.partials.launcher')->render())
            // Menu search above the sidebar links (filters them as you type; "/" focuses it).
            ->renderHook(PanelsRenderHook::SIDEBAR_NAV_START, fn (): string => view('filament.sidebar-search')->render())
            // Quickbook-style sidebar chrome: the brand (logo tile, company name) above the links and the
            // user card (picture, name, role, sign out) below them. Styles in ej-filament-layout.css.
            ->renderHook(PanelsRenderHook::SIDEBAR_START, fn (): string => view('filament.sidebar-brand')->render())
            ->renderHook(PanelsRenderHook::SIDEBAR_FOOTER, fn (): string => view('filament.sidebar-user')->render())
            ->navigationGroups(array_map(fn (string $g) => self::navigationGroup($g), [self::BRANCHES_GROUP, ...self::GROUPS]))
            // Legacy pages not yet rebuilt in Filament stay reachable from the panel sidebar.
            ->navigationItems(self::legacyNavigationItems())
            ->userMenuItems([
                Action::make('classic-ui')
                    ->label('Classic UI')
                    // The classic landing page of the role (Legacy::homeRedirect()); hidden for roles that
                    // may open no classic page, and for everyone when the Classic UI is switched off.
                    ->url(fn () => url('/'))
                    ->visible(fn () => ClassicUi::enabled() && (in_array(Legacy::role(), [1, 2, 3], true) || Permissions::landingPage() !== null))
                    ->icon(Heroicon::OutlinedArrowUturnLeft),
                // FTA plan F1: the software name and version (App\Support\SoftwareIdentity), for information only.
                Action::make('software-version')
                    ->label(fn (): string => SoftwareIdentity::productVersion())
                    ->disabled()
                    ->icon(Heroicon::OutlinedInformationCircle),
            ])
            // Collapsed = a 64px icon rail: group icons open their items in a flyout menu,
            // every icon has a tooltip; the topbar chevron expands the full sidebar.
            ->sidebarCollapsibleOnDesktop()
            ->sidebarWidth('17rem')
            ->collapsedSidebarWidth('4rem')
            // Full-width content (no fi-width-7xl cap), like the old AdminLTE pages.
            ->maxContentWidth(Width::Full)
            ->unsavedChangesAlerts()
            ->discoverResources(in: app_path('Filament/Resources'), for: 'App\Filament\Resources')
            ->discoverPages(in: app_path('Filament/Pages'), for: 'App\Filament\Pages')
            ->pages([
                // The home dashboard (/admin), then the daily report — the legacy landing page for admins.
                \App\Filament\Pages\Home::class,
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
                // FTA plan F18: a password an admin gave, or an expired one, is changed first
                EnsurePasswordCurrent::class,
            ]);
    }
}

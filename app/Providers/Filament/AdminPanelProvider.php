<?php

namespace App\Providers\Filament;

use App\Filament\Pages\Auth\EditProfile;
use App\Filament\Pages\Auth\Login;
use App\Filament\Pages\BranchStock;
use App\Filament\Pages\DailyReport;
use App\Filament\Pages\Help;
use App\Http\Middleware\EnsurePasswordCurrent;
use App\Http\Middleware\EnsureTwoFactorSetUp;
use App\Services\SiteConfig;
use App\Services\SystemAlerts;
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
 * Navigation groups mirror the legacy sidebar so users keep their bearings.
 */
class AdminPanelProvider extends PanelProvider
{
    /** Groups above the first section, always on screen (AI Assistant: added after the port). */
    public const EVERYDAY_GROUPS = ['Reminders', 'Search', 'AI Assistant'];

    /**
     * The sidebar's sections — the classic sidebar's section headers (resources/views/layouts/app.blade.php,
     * data-section) with the groups laid out under each: a page is found by the part of the business it
     * belongs to, not by the table behind it. Keys match the classic data-section keys.
     *
     * Filament has one level of grouping, so the section level is drawn on top of it: every group of a
     * section carries data-ej-section (navigationGroups() below) and public/assets/js/ej-sidebar-sections.js
     * puts a heading above the first one. Like classic, the sections are an accordion: one is open at a time.
     */
    public const SECTIONS = [
        'sales' => ['label' => 'Sales', 'groups' => ['Metal Sales', 'Sales Return Credit Notes', 'Orders', 'Metal Layaway']],
        'purchasing' => ['label' => 'Purchasing', 'groups' => ['Metal Purchases', 'Purchase Return Debit Notes']],
        'inventory' => ['label' => 'Inventory', 'groups' => ['Metal Items', 'Metal Barcodes', 'Metal Transfers', 'Metal Exchanges', 'Inventory Locations', 'Metal Stocktakings']],
        'position' => ['label' => 'Metal Position', 'groups' => ['Metal Fixings', 'Trading', 'Metal Revaluations']],
        'parties' => ['label' => 'Parties & Settlements', 'groups' => ['Parties', 'Metal Transactions', 'Currency Transactions', 'Scheme', 'Loan']],
        'accounting' => ['label' => 'Accounting', 'groups' => ['Accounts', 'Journals', 'Cheques', 'Bank Transfers', 'Openings']],
        'reports' => ['label' => 'Reports', 'groups' => ['Reports', 'VAT Reports']],
        'admin' => ['label' => 'Administration', 'groups' => ['Users', 'Settings', 'Shopify']],
    ];

    /** Sidebar groups in order: the everyday groups, then every section's groups. */
    public const GROUPS = [
        ...self::EVERYDAY_GROUPS,
        ...self::SECTIONS['sales']['groups'],
        ...self::SECTIONS['purchasing']['groups'],
        ...self::SECTIONS['inventory']['groups'],
        ...self::SECTIONS['position']['groups'],
        ...self::SECTIONS['parties']['groups'],
        ...self::SECTIONS['accounting']['groups'],
        ...self::SECTIONS['reports']['groups'],
        ...self::SECTIONS['admin']['groups'],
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
        'Sales Return Credit Notes' => Heroicon::OutlinedArrowUturnLeft,   // fa-arrow-left
        'Metal Purchases' => Heroicon::OutlinedShoppingBag,         // fa-shopping-basket
        'Metal Layaway' => Heroicon::OutlinedBookmark,              // fa-bookmark
        'Purchase Return Debit Notes' => Heroicon::OutlinedArrowUturnLeft,
        'Metal Transfers' => Heroicon::OutlinedArrowsRightLeft,     // fa-exchange-alt
        'Metal Exchanges' => Heroicon::OutlinedArrowPathRoundedSquare, // fa-random
        'Metal Revaluations' => Heroicon::OutlinedScale, // fa-balance-scale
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
        'VAT Reports' => Heroicon::OutlinedCalculator,             // added after the port
        'Parties' => Heroicon::OutlinedUsers,                       // fa-people-arrows
        'Cheques' => Heroicon::OutlinedReceiptPercent,              // fa-receipt
        'Journals' => Heroicon::OutlinedBookOpen,                   // fa-book
        'Openings' => Heroicon::OutlinedFolderOpen,                 // fa-folder-open
        'Accounts' => Heroicon::OutlinedBuildingLibrary,            // fa-university
        'Users' => Heroicon::OutlinedUserGroup,                     // fa-users
        'Search' => Heroicon::OutlinedMagnifyingGlass,              // fa-search (added after the port)
        'AI Assistant' => Heroicon::OutlinedChatBubbleLeftRight,    // fa-robot (added after the port)
        'Settings' => Heroicon::OutlinedCog6Tooth,                  // fa-cogs
        'Shopify' => Heroicon::OutlinedBuildingStorefront,          // fa-store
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

        // Legacy sidebar: one top-level item per branch, in id order, after Daily Report (sort 1), the
        // Audit Log (2), the System Audit Log (3) and System Alerts (4) and before Help (99) (role 1 only).
        // They start at 10 so pages added at the top level never land between two branches.
        // The branch list is read here, at panel registration, so it must survive a database
        // that has no tables yet (php artisan migrate on a fresh deployment) — hence the guard.
        // Per-user filtering happens in visible(), which Filament evaluates per request.
        $sort = 9;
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

    /**
     * One navigation group, tagged with its section. A group outside every section (the everyday
     * groups) is left as it is. In the expanded sidebar a group shows only while its section is the
     * open one; the icon rail always shows every group icon, so nothing is out of reach there.
     */
    public static function navigationGroup(string $label): NavigationGroup
    {
        $group = NavigationGroup::make($label)->icon(self::GROUP_ICONS[$label] ?? null)->collapsed();

        $section = self::sectionOf($label);

        if ($section === null) {
            return $group;
        }

        // data-ej-folded (hidden by ej-filament-layout.css in the expanded sidebar only) rather than
        // x-show: an x-show here would wait on the x-collapse of the group's own item list, and when
        // both change at once (clearing the menu search) Alpine never finished hiding the group.
        return $group->extraSidebarAttributes([
            'data-ej-section' => $section,
            'data-ej-section-label' => e(self::SECTIONS[$section]['label']),
            'x-bind:data-ej-folded' => "\$store.ejNavSections.isOpen('{$section}') ? false : true",
        ]);
    }

    /** Key of the section a group sits under, or null for a group above the sections. */
    public static function sectionOf(string $group): ?string
    {
        foreach (self::SECTIONS as $key => $section) {
            if (in_array($group, $section['groups'], true)) {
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
            // "Navy & Pearl": corporate blue with Slate grays; layout chrome (navy topbar, pearl sidebar
            // and canvas) is in public/css/ej-filament-theme.css. Tailwind's blue shifted one step so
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
                .self::stylesheet('ej-filament-layout.css'))
            // The sidebar sections (SECTIONS): registers its Alpine store on alpine:init, so it loads in the <head>.
            ->renderHook(PanelsRenderHook::HEAD_END, fn (): string => self::railDefaultScript().self::script('ej-sidebar-sections.js'))
            // The classic navbar's rate bar (Spot $, 22K g/AED, per-karat rates) in the panel
            // topbar too — one shared set of rates for both UIs (App\Services\MetalRates).
            // After the logo, not TOPBAR_START: that hook renders before the brand, which put
            // the rates to the left of it and pushed the logo into the middle of the bar.
            ->renderHook(PanelsRenderHook::TOPBAR_LOGO_AFTER, fn (): string => view('filament.metal-rates')->render())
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
            ->navigationGroups(array_map(fn (string $g) => self::navigationGroup($g), self::GROUPS))
            // Legacy pages not yet rebuilt in Filament stay reachable from the panel sidebar.
            ->navigationItems(self::legacyNavigationItems())
            ->userMenuItems([
                Action::make('classic-ui')
                    ->label('Classic UI')
                    // The classic landing page of the role (Legacy::homeRedirect()); hidden for roles that
                    // may open no classic page.
                    ->url(fn () => url('/'))
                    ->visible(fn () => in_array(Legacy::role(), [1, 2, 3], true) || Permissions::landingPage() !== null)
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
                // FTA plan F18: a password an admin gave, or an expired one, is changed first
                EnsurePasswordCurrent::class,
            ]);
    }
}

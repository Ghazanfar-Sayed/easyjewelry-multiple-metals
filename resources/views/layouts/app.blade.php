{{--
  Port of includes/header.php + includes/footer.php: the AdminLTE shell
  (navbar, sidebar menu, global modals, shared scripts) every authenticated
  page is rendered inside.

  Pages: @extends('layouts.app') and put their <div class="content-wrapper">
  in @section('content'); page scripts go in @push('scripts').
--}}
@php
    $rowuser = auth()->user();
    $role = (int) $rowuser->role;
    $visibleBranches = \App\Support\Legacy::visibleBranches();

    // Role permissions (App\Support\Permissions): $page = may open the legacy page(s),
    // $can = has the permission(s). Role 1 passes both.
    $isAdmin = $role == 1;
    $page = fn (string|array $pages): bool => \App\Support\LegacyAccess::allows($pages);
    $can = fn (string|array $permissions): bool => \App\Support\LegacyAccess::can($permissions);
    $classicRules = \App\Support\LegacyAccess::classicRules(request()->route()?->getName());

    // Nearest 3 upcoming reminders (navbar buttons of the newer legacy header.php)
    $reminderItems = array_slice(\App\Services\UpcomingReminders::all(), 0, \App\Services\UpcomingReminders::VISIBLE);
    $remindersUrl = $page('viewreminders') ? url('/viewreminders') : null;
@endphp
<!DOCTYPE html>
<html lang="en">
<head>
  <meta charset="utf-8">
  <meta name="viewport" content="width=device-width, initial-scale=1">
  <meta name="csrf-token" content="{{ csrf_token() }}">
  <title> Portal | {{ $company_name }} </title>
  @include('partials.cdns')
  {{-- the home dashboard and the "+ New" menu (shared with the panel) --}}
  <link rel="stylesheet" href="{{ asset('css/ej-home.css') }}?v={{ @filemtime(public_path('css/ej-home.css')) }}">
  <link rel="stylesheet" href="{{ asset('assets/css/ej-classic-sidebar.css') }}?v={{ @filemtime(public_path('assets/css/ej-classic-sidebar.css')) }}">
  <style>
  i{
    color:white;
  }
  .usernotes{
    width: 100%;
    height: 500px;
    background-color:yellow;
    border-radius: 25px;
  }

  /* TOP NAVBAR — three groups (rates, reminders, tools) on one 31px control height.
     Wraps onto a second row on narrow screens instead of pushing icons off-screen. */
  .main-header.navbar{
    flex-wrap:wrap;
    row-gap:6px;
    min-height:57px;
  }
  .ej-nav-group{
    display:flex;
    align-items:center;
    gap:8px;
    margin:0;
    padding:0;
    list-style:none;
  }
  /* Sidebar center headers: the menu is grouped into the centers of the business, QuickBooks
     style (Customer Center, Supplier Center, ...), so a page is found by what it is for. Clicking
     one folds the whole center away; the choice is kept in localStorage per browser. The look of
     the whole sidebar (Quickbook style) is public/assets/css/ej-classic-sidebar.css; this one rule
     stays here so the accordion still folds if that file does not load. */
  .main-sidebar .nav-sidebar > .ej-section-hidden{
    display:none;
  }
  .ej-nav-divider{
    width:1px;
    height:24px;
    margin:0 12px;
    background:rgba(255,255,255,.22);
  }
  /* Bootstrap input groups are width:100% + flex-wrap:wrap, which dropped the label under the value. */
  .input-group.ej-rate{
    width:auto;
    flex:0 0 auto;
    flex-wrap:nowrap;
  }
  .ej-rate .input-group-text{
    font-weight:600;
    color:#343a40;
    background:#f1f3f5;
  }
  .input-group.ej-rate > .form-control{
    width:84px;
    flex:0 0 auto;
    text-align:right;
    font-variant-numeric:tabular-nums;
  }
  /* Karat rates dropdown (partials/metal-rates) */
  .ej-rate-karat-menu > .nav-link{
    display:flex;
    align-items:center;
    gap:6px;
    height:31px;
    padding:0 .6rem;
    border:1px solid rgba(0,0,0,.15);
    border-radius:.2rem;
    background:#f1f3f5;
    color:#343a40;
    font-size:.875rem;
    font-weight:600;
    white-space:nowrap;
  }
  .ej-rate-karat-menu > .nav-link:hover{
    background:#e9ecef;
    color:#121416;
  }
  .ej-karat-dropdown{
    max-height:70vh;
    overflow-y:auto;
  }
  .ej-karat-dropdown .input-group-text{
    font-weight:600;
    color:#343a40;
    background:#f1f3f5;
    justify-content:center;
  }
  .ej-karat-dropdown .ej-karat-rate{
    font-variant-numeric:tabular-nums;
  }
  /* Rate (Ounce) / Rate (g) while the document type is Unfix: it prices no gold */
  .ej-rate-locked{
    background:#e9ecef !important;
    cursor:not-allowed;
  }
  .main-header .ej-tools .nav-link{
    position:relative;
    display:flex;
    align-items:center;
    height:40px;
    padding:0 .65rem;
  }
  .main-header .ej-tools .nav-link:focus-visible,
  .nearest-reminder-btn:focus-visible{
    outline:2px solid #fff;
    outline-offset:2px;
  }
  .navbar-badge.ej-dot{
    display:inline-block; /* Bootstrap hides empty badges (.badge:empty) */
    width:9px;
    height:9px;
    padding:0;
    border-radius:50%;
  }
  .ej-tools .user-image{
    width:30px;
    height:30px;
    margin:0;
  }
  .ej-tools .ej-user-name{
    margin-left:8px;
    color:#fff;
  }

  /* REMINDERS: chips on wide screens, a bell with a count below 1880px (3 chips need ~525px) */
  .nearest-reminder-buttons{
    display:flex;
    align-items:center;
    gap:6px;
  }
  .nearest-reminder-btn{
    display:inline-flex;
    align-items:center;
    gap:6px;
    max-width:175px;
    white-space:nowrap;
  }
  .nearest-reminder-btn .reminder-days{
    font-weight:700;
  }
  .nearest-reminder-btn .reminder-memo{
    overflow:hidden;
    text-overflow:ellipsis;
    font-weight:400;
  }
  .ej-reminders-compact{
    display:none;
  }
  .ej-reminder-item{
    white-space:normal;
  }
  .ej-reminder-soon{
    color:#8a5a00; /* amber dark enough to read on white (Bootstrap's warning yellow is ~1.6:1) */
  }
  @media (max-width:1879.98px){
    .nearest-reminder-buttons{
      display:none;
    }
    .ej-reminders-compact{
      display:block;
    }
  }
  /* phones: no dividers, the tools get their own full-width row */
  @media (max-width:575.98px){
    .ej-nav-divider{
      display:none;
    }
    .main-header .ej-tools.ml-auto{
      margin-left:0 !important;
      width:100%;
      justify-content:space-between;
    }
    .main-header .ej-tools .nav-link{
      padding:0 .4rem;
    }
  }
  /* the sidebar already shows the user's name; keep it in the bar only when there is room */
  @media (max-width:2049.98px){
    .ej-tools .ej-user-name{
      display:none;
    }
  }
  a[disabled]{
     pointer-events:none;
     opacity:0.6;
  }
  #loader {
    display: none;
    position: fixed;
    top: 0;
    left: 0;
    right: 0;
    bottom: 0;
    width: 100%;
    background: rgba(0,0,0,0.75) url({{ asset('assets/loading.gif') }}) no-repeat center center;
    z-index: 10000;
  }
  </style>
  @stack('head')
</head>
<body class="hold-transition sidebar-mini layout-footer-fixed layout-fixed">

<!-- Site wrapper -->
<div class="wrapper">

@include('partials.preloader')

  <!-- Navbar -->
  <nav class="main-header navbar navbar-expand navbar-white navbar-light">

    <!-- Sidebar toggle -->
    <ul class="navbar-nav">
      <li class="nav-item">
        <a class="nav-link" data-widget="pushmenu" role="button" title="Show / hide the menu" aria-label="Show or hide the menu"><i class="fas fa-bars"></i></a>
      </li>
    </ul>

    <!-- "+ New": create anything from any page (App\Support\QuickActions) -->
    @include('partials.quick-new')

    <!-- RATES: the live rates (saved for everyone) | your own karat rates (remembered in this browser) -->
    <ul class="ej-nav-group ml-2">
      <li class="input-group input-group-sm ej-rate" title="Gold spot rate (USD per ounce)">
        <div class="input-group-prepend"><span class="input-group-text">Spot $</span></div>
        <input type="text" class="form-control autonumericexchangeratemetal_rate" name="actual_metal_rate" id="actual_metal_rate" placeholder="Rate" aria-label="Gold spot rate in USD per ounce" autocomplete="off" value="{{ fetchactualgoldrate() }}" required>
      </li>
      <li class="input-group input-group-sm ej-rate" title="22K rate (AED per gram)">
        <div class="input-group-prepend"><span class="input-group-text">22K g/AED</span></div>
        <input type="text" class="form-control autonumericexchangeratemetal_rate" name="metal_rate" id="metal_rate" placeholder="Rate" aria-label="22K rate in AED per gram" autocomplete="off" value="{{ (fetchgoldrate() / 31.1035) * 3.674 * 0.92 }}" required>
      </li>
    </ul>

    <span class="ej-nav-divider" aria-hidden="true"></span>

    <!-- Gold rate of every karat in use: shared by everyone, applied to the open form live -->
    <ul class="ej-nav-group navbar-nav">
      @include('partials.metal-rates')
    </ul>

    <!-- Right side: reminders, then the tools -->
    <ul class="navbar-nav ml-auto align-items-center ej-tools">

      <!-- NEAREST 3 REMINDERS (wide screens) -->
      <li class="nearest-reminder-buttons">
        @forelse ($reminderItems as $reminder)
          <a @if ($remindersUrl) href="{{ $remindersUrl }}" @endif role="button" class="btn btn-sm {{ $reminder->urgent ? 'btn-danger' : 'btn-warning' }} nearest-reminder-btn" title="{{ $reminder->days.' - Due: '.$reminder->date.' - '.$reminder->memo }}">
            <span class="reminder-days">{{ $reminder->days }}</span>
            <span class="reminder-memo">{{ $reminder->memo }}</span>
          </a>
        @empty
          <span class="btn btn-sm btn-secondary disabled nearest-reminder-btn" aria-disabled="true">No upcoming reminders</span>
        @endforelse
      </li>

      <!-- Reminders folded into a bell (narrower screens) -->
      <li class="nav-item dropdown ej-reminders-compact">
        <a class="nav-link" data-toggle="dropdown" href="#" title="Upcoming reminders" aria-label="Upcoming reminders">
          <i class="far fa-bell fa-lg"></i>
          @if (count($reminderItems))
            <span class="badge {{ $reminderItems[0]->urgent ? 'badge-danger' : 'badge-warning' }} navbar-badge">{{ count($reminderItems) }}</span>
          @endif
        </a>
        <div class="dropdown-menu dropdown-menu-lg dropdown-menu-right">
          <span class="dropdown-item dropdown-header">Upcoming reminders</span>
          @forelse ($reminderItems as $reminder)
            <div class="dropdown-divider"></div>
            <a @if ($remindersUrl) href="{{ $remindersUrl }}" @endif class="dropdown-item ej-reminder-item">
              <span class="float-right text-muted text-sm">{{ $reminder->date }}</span>
              <b class="{{ $reminder->urgent ? 'text-danger' : 'ej-reminder-soon' }}">{{ $reminder->days }}</b>
              <div class="text-sm">{{ $reminder->memo }}</div>
            </a>
          @empty
            <div class="dropdown-divider"></div>
            <span class="dropdown-item text-muted">No upcoming reminders</span>
          @endforelse
        </div>
      </li>

      <li class="nav-item d-flex align-items-center" aria-hidden="true"><span class="ej-nav-divider"></span></li>

      <li class="nav-item">
        <a class="nav-link" href="{{ url('/admin') }}" title="Switch to the new UI" aria-label="Switch to the new UI"><i class="fas fa-rocket fa-lg"></i></a>
      </li>

      <li class="nav-item">
        <a class="nav-link" role="button" data-toggle="modal" data-target="#suggestpricemodal2" title="Suggest price" aria-label="Suggest price">
          <i class="fas fa-calculator fa-lg"></i>
          <span class="badge badge-warning navbar-badge">S</span>
        </a>
      </li>

      <li class="nav-item dropdown">
        <a class="nav-link" data-toggle="dropdown" href="#" title="Notes" aria-label="Notes"><i class="far fa-clipboard fa-lg"></i></a>
        <div class="dropdown-menu dropdown-menu-lg dropdown-menu-right">
          <span class="dropdown-item dropdown-header">Notes</span>
          <textarea class="usernotes">{{ $rowuser->notes }}</textarea>
        </div>
      </li>

      <li class="nav-item dropdown">
        <a class="nav-link" data-toggle="dropdown" href="#" title="Online users" aria-label="Online users">
          <i class="far fa-user fa-lg"></i>
          <span class="badge badge-success navbar-badge ej-dot"></span>
        </a>
        <div class="dropdown-menu dropdown-menu-lg dropdown-menu-right">
          <span class="dropdown-item dropdown-header">Online Users</span>
          <div class="onlineusersdiv"></div>
        </div>
      </li>

      {{-- Port-era (FTA plan F21): open system alerts, administrators only --}}
      @if (\App\Services\SystemAlerts::visible())
        {{-- a plain PHP tag: an inline @php(...) here would swallow the layout's later @php ... @endphp blocks --}}
        <?php $openAlerts = \App\Services\SystemAlerts::count(); ?>
        <li class="nav-item">
          <a class="nav-link" href="{{ url('/systemalerts') }}" title="System alerts" aria-label="System alerts">
            <i class="fas fa-exclamation-triangle fa-lg {{ $openAlerts ? 'text-warning' : '' }}"></i>
            @if ($openAlerts)
              <span class="badge badge-danger navbar-badge">{{ $openAlerts }}</span>
            @endif
          </a>
        </li>
      @endif

      {{-- Port-era (FTA plan F23): the manual's chapter about this page (App\Support\Manual::PAGES) --}}
      <li class="nav-item">
        <a class="nav-link" href="{{ \App\Support\Manual::linkFor(request()->path()) }}" title="Help: the manual's chapter about this page" aria-label="Help">
          <i class="far fa-question-circle fa-lg"></i>
        </a>
      </li>

      <li class="nav-item">
        {{-- the picker sits outside the link: its click must not bubble back into the link's handler --}}
        <input type="color" id="color-picker" style="display:none" value="{{ $rowuser->color }}">
        <a class="nav-link" role="button" href="#" title="Change the bar colour" aria-label="Change the bar colour" onclick="$('#color-picker').click(); return false;">
          <i class="fas fa-fill-drip fa-lg"></i>
        </a>
      </li>

      <li class="nav-item dropdown user-menu">
        <a class="nav-link dropdown-toggle" data-toggle="dropdown" href="#" aria-expanded="false" title="{{ $rowuser->username }}">
          <img src="{{ fetchdp($rowuser->userid) }}" class="user-image img-circle elevation-2" alt="">
          <span class="ej-user-name">{{ $rowuser->username }}</span>
        </a>
        <ul class="dropdown-menu dropdown-menu-lg dropdown-menu-right" style="left: inherit; right: 0px;">
          <!-- User image -->
          <li class="user-header">
            <img src="{{ fetchdp($rowuser->userid) }}" class="img-circle elevation-2" alt=""><br>
            <button type="button" class="btn btn-warning btn-sm" data-toggle="modal" data-target="#changedisplaypicturemodal" title="Change picture"><i style="color:#ffffff" class="fas fa-edit"></i></button>
            <p style="color:white">
            {{ $rowuser->username }}
            {{-- Port-era (FTA plan F1): software name and version, App\Support\SoftwareIdentity --}}
            <small>{{ \App\Support\SoftwareIdentity::productVersion() }}</small>
            </p>
          </li>
          <!-- Menu Footer-->
          <li class="user-footer">
            <a data-toggle="modal" data-target="#changepasswordmodal" class="btn btn-default btn-flat">Change Password</a>
            {{-- Port-era: two-factor authentication is set up on the panel profile page (App\Support\TwoFactor) --}}
            <a href="{{ url('/admin/profile') }}" class="btn btn-default btn-flat" title="Two-factor security"><i class="fas fa-shield-alt"></i> 2FA</a>
            <a href="{{ url('/signout') }}" class="btn btn-default btn-flat float-right">Sign out</a>
          </li>
        </ul>
      </li>

    </ul>
  </nav>
  <!-- /.navbar -->

  <!-- Main Sidebar Container -->
  {{-- #ej-sidebar: the Quickbook look of public/assets/css/ej-classic-sidebar.css; main-sidebar-custom
       makes room for the user card (.sidebar-custom) at the foot --}}
  <aside id="ej-sidebar" class="main-sidebar main-sidebar-custom sidebar-dark-primary elevation-4">
    <!-- Brand Logo -->
    <a href="{{ url('/home') }}" class="brand-link" title="{{ $company_name }}">
      <span class="ej-brand-logo"><img src="{{ asset('assets/logo/'.$logopicid.'.png') }}" alt=""></span>
      <span class="brand-text ej-brand-text">
        <span class="ej-brand-name">{{ $company_name }}</span>
        <span class="ej-brand-sub">{{ \App\Support\SoftwareIdentity::name() }}</span>
      </span>
    </a>

    <!-- Sidebar -->
    <div class="sidebar">
      <!-- SidebarSearch Form -->
      <div class="form-inline ej-sidebar-search">
        <div class="input-group" data-widget="sidebar-search" >
          <input class="form-control form-control-sidebar" type="search" placeholder="Search the menu" aria-label="Search the menu">
          <div class="input-group-append">
            <button class="btn btn-sidebar" type="button" aria-label="Search">
              <i class="fas fa-search fa-fw"></i>
            </button>
          </div>
        </div>
        {{-- Collapse all: folds every open center and group (script at the foot of the sidebar) --}}
        <button type="button" id="ej-collapse-all" class="ej-collapse-all" title="Collapse all" aria-label="Collapse all menu groups" aria-controls="ej-sidebar-menu">
          <i class="fas fa-angle-double-up" aria-hidden="true"></i>
        </button>
      </div>

      <!-- Sidebar Menu -->
      <nav class="mt-2">
        {{-- data-accordion: opening a group closes the one that was open, so only one is ever unfolded --}}
        <ul class="nav nav-pills nav-sidebar flex-column nav-child-indent" id="ej-sidebar-menu" data-widget="treeview" role="menu" data-accordion="true">

        @php
            // The sidebar's information architecture: the centers of AdminPanelProvider::CENTERS
            // (Customer Center, Supplier Center, ... QuickBooks style), with the same names, icons and
            // order as the panel sidebar. Every group is one flag in $nav, and the groups are laid out
            // under the header of their center in task flow: documents, then lists, then reports.
            // $section is the OR of a center's groups, so a role that may not open a single page of a
            // center never sees its heading standing on its own.
            $centers = \App\Providers\Filament\AdminPanelProvider::CENTERS;
            $salesReports = ['salesreportbybranch', 'salesreportbyitem', 'salesreportbyparty', 'salesreportbysalesman'];
            $purchaseReports = ['purchasereportbybranch', 'purchasereportbyitem', 'purchasereportbyparty', 'purchasereportbypurchaser'];
            $priceChangePages = ['shopifypricechange', 'shopifypricechange1', 'shopifypricechange2', 'shopifypricechange3', 'shopifypricechange4'];
            $allBranches = (int) $rowuser->branch == 0;

            $nav = [
                // above the centers
                'dailyreport'          => $page('dailyreport'),
                'auditlog'             => $isAdmin,
                'branches'             => $page('branch'),
                // Customer Center
                'sales'                => $page(['createinvoice', 'createinvoicewholesale', 'viewinvoices']),
                'creditnotes'          => $page(['entersalesreturn', 'viewsalesreturns']),
                'orders'               => $page(['enterorder', 'vieworders']),
                'layaway'              => $can('layaway.create') || $page('viewlayaways'),
                'scheme'               => $page(['createscheme', 'viewschemes']),
                'loan'                 => $page(['dashboardloan', 'enterloan', 'viewloans', 'closedloans']),
                'parties'              => $can('party.create') || $page('viewparties') || $can('party_type.create') || $page('viewpartytypes'),
                'reminders'            => $can('reminder.create') || $page('viewreminders'),
                // Supplier Center
                'purchases'            => $page(['enterbill', 'enterbillwholesale', 'viewbills']),
                'debitnotes'           => $page(['enterpurchasereturn', 'viewpurchasereturns']),
                // Inventory Center (Barcode Search, added after the port, is allowed by viewbarcodes.php)
                'transfers'            => $can('transfer_metal.create') || $page('viewtransfersmt') || $isAdmin,
                'stocktakings'         => $page(['newstocktaking', 'viewstocktakings']),
                'locations'            => $can(['location.edit', 'location.create']) || $page('viewlocations') || $isAdmin,
                'items'                => $can('item.create') || $page('viewitems') || $can('item_category.create') || $page('viewitemcategories'),
                'barcodes'             => $page('viewbarcodes'),
                // Metal Center
                'metaltransactions'    => $page(['entertransactionm', 'viewtransactionsm']),
                // Sales Fixing switched off 2026-12-05 (user request) — un-comment to bring it back
                // 'fixings'              => $page(['fixmetal', 'viewfixings', 'salesfixings', 'salesfixings3']),
                'fixings'              => $page(['fixmetal', 'viewfixings', 'purchasefixing', 'viewpurchasefixings']),
                'exchanges'            => $page(['exchangemetal', 'viewexchangesem']),
                'revaluations'         => $page(['metalrevaluation', 'metalrevaluationnonbarcode', 'viewmetalrevaluations']),
                'trading'              => $can('position.create') || $page(['viewpositions', 'closedpositions']),
                // Account Center
                'currencytransactions' => $page(['entertransactionc', 'viewtransactionsc']),
                'cheques'              => $page(['enterexpense', 'viewexpenses']),
                'incomes'              => $page(['enterincome', 'viewincomes']), // Income Debit / Credit (App\Support\IncomeDocument)
                'banktransfers'        => $page(['entertransferbt', 'viewtransfersbt']),
                'journals'             => $page(['enterjournal', 'viewjournals']),
                'accounts'             => $can('account.create') || $page(['chartofaccounts', 'viewaccounts']),
                'openings'             => $page(['partyopenings', 'accountopenings', 'openmetal', 'viewopeningsm']),
                // Report Center (Transaction Search, added after the port, is allowed by viewparties.php)
                'reportsfinancial'     => $page(['profitandlosssheet', 'companybalancesheet']) || ($allBranches && $page(['assetsandliabilities', 'balancesheet1'])),
                'reportssales'         => $page([...$salesReports, ...$purchaseReports]),
                'reportsstock'         => $page(['viewitems', 'stockaging', 'fixingreport', 'nonbarcodestockbypurity']),
                'reportsaccountant'    => $page(['partybalances', 'accountbalances', 'profitandlosssheet', 'viewparties']) || $isAdmin,
                // Report Center > Opening Balances (added after the port: the opening balance reports, EnsureAllowedUrl::ANY_OF)
                'reportsopenings'      => $page(['partyopenings', 'accountopenings', 'openmetal', 'viewopeningsm']),
                // VAT Center (added after the port): the return, the codes, the VAT Report and the page of each of its lines
                'vatfiling'            => $page('vatreport'),
                'vatcodes'             => $can('vat_code.create') || $page('viewvatcodes'),
                'vatregisters'         => $page('vatreport'),
                // Admin Center (the AI Assistant and its cost page: added after the port)
                'users'                => $can('user.create') || $page('viewusers') || $can('salesman.create') || $page('viewsalesmen') || $isAdmin,
                'settings'             => $page(['generalset', 'generalbac', 'ipblocking', 'invoicetemplate', 'viewbranches', 'viewmetaltypes', 'viewcurrencies']) || $can(['branch.create', 'metal_type.create', 'currency.create']),
                'shopify'              => $page(['shopifytobeadded', 'shopifyactive', 'shopifyinvalid', ...$priceChangePages, 'shopifypricecheck', 'shopifysyncinventory', 'viewfields']),
                'ai'                   => $page(['aiassistant', 'aiusage', 'aiaudit']),
            ];

            // --- Making Cost report (feature/making-cost-report): also opens the Stock & Metal group
            $nav['reportsstock'] = $nav['reportsstock'] || $page('makingcostreport');
            // --- end Making Cost report

            $section = [
                'customers' => $nav['sales'] || $nav['creditnotes'] || $nav['orders'] || $nav['layaway'] || $nav['scheme'] || $nav['loan'] || $nav['parties'] || $nav['reminders'],
                'suppliers' => $nav['purchases'] || $nav['debitnotes'],
                'inventory' => $nav['transfers'] || $nav['stocktakings'] || $nav['locations'] || $nav['items'] || $nav['barcodes'],
                'metal'     => $nav['metaltransactions'] || $nav['fixings'] || $nav['exchanges'] || $nav['revaluations'] || $nav['trading'],
                'accounts'  => $nav['currencytransactions'] || $nav['cheques'] || $nav['incomes'] || $nav['banktransfers'] || $nav['journals'] || $nav['accounts'] || $nav['openings'],
                'reports'   => $nav['reportsfinancial'] || $nav['reportssales'] || $nav['reportsstock'] || $nav['reportsaccountant'] || $nav['reportsopenings'],
                'vat'       => $nav['vatfiling'] || $nav['vatcodes'] || $nav['vatregisters'],
                'admin'     => $nav['users'] || $nav['settings'] || $nav['shopify'] || $nav['ai'],
            ];
        @endphp

        {{--
          Every link shows when the role may open its page ($page, tbl_role.allowedurls) and every modal
          button when the role has the permission its form needs ($can, Permissions::MODALS); a group
          shows when one of its items does. Role 1 (admin) sees everything, the audit logs stay admin only.
        --}}
              <li class="nav-item">
                <a  class="nav-link" href="{{ url('/home') }}">
                  <i class="nav-icon fas fa-home"></i>
                  <p>Home</p>
                </a>
              </li>

        @if ($nav['dailyreport'])
              <li class="nav-item">
                <a  class="nav-link" href="{{ url('/dailyreport') }}">
                  <i class="nav-icon fas fa-tachometer-alt"></i>
                  <p>Daily Report</p>
                </a>
              </li>
        @endif

        @if ($nav['auditlog'])
              <li class="nav-item">
                <a  class="nav-link" href="{{ url('/auditlog') }}">
                  <i class="nav-icon fas fa-history"></i>
                  <p>Audit Log</p>
                </a>
              </li>
              {{-- Port-era (FTA plan F17): settings, parties, users, ... changed, logins --}}
              <li class="nav-item">
                <a  class="nav-link" href="{{ url('/systemauditlog') }}">
                  <i class="nav-icon fas fa-user-shield"></i>
                  <p>System Audit Log</p>
                </a>
              </li>
              {{-- Port-era (FTA plan F21): open system alerts, as at the top of the panel sidebar --}}
              <li class="nav-item">
                <a  class="nav-link" href="{{ url('/systemalerts') }}">
                  <i class="nav-icon fas fa-exclamation-triangle"></i>
                  <p>System Alerts</p>
                </a>
              </li>
        @endif

        @if ($nav['branches'] && count($visibleBranches) > 0)
              {{-- the branches in one fold-out item, like the panel's Branches group: closed it is one line,
                   opened it lists every branch (open by itself on a branch's own page) --}}
              <?php $onBranch = request()->is('branch') ? (int) request()->query('branch') : 0; ?>
              <li class="nav-item ej-branches {{ $onBranch ? 'menu-open' : '' }}">
                <a class="nav-link {{ $onBranch ? 'active' : '' }}">
                  <i class="nav-icon fas fa-building"></i>
                  <p>Branches<i class="right fas fa-angle-left"></i></p>
                </a>
                <ul class="nav nav-treeview">
              @foreach ($visibleBranches as $i => $branchRow)
                  <li class="nav-item">
                    <a href="{{ url('/branch?branch='.$branchRow->id) }}" class="nav-link {{ $onBranch === (int) $branchRow->id ? 'active' : '' }}">
                      <span class="nav-icon badge bg-danger ms-2">{{ $i + 1 }}</span>
                      <p>{{ $branchRow->name }}</p>
                    </a>
                  </li>
              @endforeach
                </ul>
              </li>
        @endif

        @if ($section['customers'])
              <li class="nav-header ej-sidebar-section" data-section="customers" role="button" tabindex="0" aria-expanded="true"><span class="ej-center-title"><i class="fas {{ $centers['customers']['fa'] }} ej-center-icon" aria-hidden="true"></i>{{ $centers['customers']['label'] }}</span><i class="right fas fa-angle-down"></i></li>
        @endif

        @if ($nav['sales'])
          <li class="nav-item">
            <a  class="nav-link">
              <i class="nav-icon fas fa-cash-register"></i>
              <p>Metal Sales<i class="right fas fa-angle-left"></i></p>
            </a>
            <ul class="nav nav-treeview">
              @if ($page('createinvoice'))
              <li class="nav-item">
                <a href="{{ url('/createinvoice'.$branchgetid) }}" class="nav-link">
                  <i class="far fa-circle nav-icon"></i>
                  <p>Create Invoice</p>
                </a>
              </li>
              @endif
              @if ($page('createinvoicewholesale'))
              <li class="nav-item">
                <a href="{{ url('/createinvoicewholesale'.$branchgetid) }}" class="nav-link">
                  <i class="far fa-circle nav-icon"></i>
                  <p><font size="-1">Create Invoice Wholesale</font></p>
                </a>
              </li>
              @endif
              @if ($page('viewinvoices'))
              <li class="nav-item">
                <a href="{{ url('/viewinvoices') }}" class="nav-link">
                  <i class="far fa-circle nav-icon"></i>
                  <p>View Invoices</p>
                </a>
              </li>
              @endif
              @if ($isAdmin)
              <li class="nav-item">
                <a href="{{ url('/invoiceaudit') }}" class="nav-link">
                  <i class="far fa-circle nav-icon"></i>
                  <p>Invoice Audit Log</p>
                </a>
              </li>
              @endif
            </ul>
          </li>
        @endif

        @if ($nav['creditnotes'])
          <li class="nav-item">
            <a  class="nav-link">
              <i class="nav-icon fas fa-arrow-left"></i>
              <p>Sales Return Credit Notes<i class="right fas fa-angle-left"></i></p>
            </a>
            <ul class="nav nav-treeview">
              @if ($page('entersalesreturn'))
              <li class="nav-item">
                <a href="{{ url('/entersalesreturn'.$branchgetid) }}" class="nav-link">
                  <i class="far fa-circle nav-icon"></i>
                  <p>Enter Credit Note</p>
                </a>
              </li>
              @endif
              @if ($page('viewsalesreturns'))
              <li class="nav-item">
                <a href="{{ url('/viewsalesreturns') }}" class="nav-link">
                  <i class="far fa-circle nav-icon"></i>
                  <p>View Credit Notes</p>
                </a>
              </li>
              @endif
              @if ($isAdmin)
              <li class="nav-item">
                <a href="{{ url('/salesreturnaudit') }}" class="nav-link">
                  <i class="far fa-circle nav-icon"></i>
                  <p>Credit Note Audit Log</p>
                </a>
              </li>
              @endif
            </ul>
          </li>
        @endif

        @if ($nav['orders'])
              <li class="nav-item" >
                <a  class="nav-link">
                  <i class="nav-icon fas fa-clipboard-list"></i>
                  <p>Orders<i class="right fas fa-angle-left"></i></p>
                </a>
                <ul class="nav nav-treeview">
                  @if ($page('enterorder'))
                  <li class="nav-item">
                    <a href="{{ url('/enterorder'.$branchgetid) }}" class="nav-link">
                      <i class="far fa-circle nav-icon"></i>
                      <p>Enter Orders</p>
                    </a>
                  </li>
                  @endif
                  @if ($page('vieworders'))
                  <li class="nav-item">
                    <a href="{{ url('/vieworders') }}" class="nav-link">
                      <i class="far fa-circle nav-icon"></i>
                      <p>View Orders</p>
                    </a>
                  </li>
                  @endif
                </ul>
              </li>
        @endif

        @if ($nav['layaway'])
              <li class="nav-item" >
                <a  class="nav-link">
                  <i class="nav-icon fas fa-bookmark"></i>
                  <p>Metal Layaway<i class="right fas fa-angle-left"></i></p>
                </a>
                <ul class="nav nav-treeview">
                  @if ($can('layaway.create'))
                  <li class="nav-item">
                    <a data-toggle="modal" data-target="#enterlayawaymodal" data-backdrop="static" data-keyboard="false"  class="nav-link">
                      <i class="far fa-circle nav-icon"></i>
                      <p>Enter Layaway </p>
                    </a>
                  </li>
                  @endif
                  @if ($page('viewlayaways'))
                  <li class="nav-item">
                    <a href="{{ url('/viewlayaways') }}" class="nav-link">
                      <i class="far fa-circle nav-icon"></i>
                      <p>View Layaways</p>
                    </a>
                  </li>
                  @endif
                </ul>
              </li>
        @endif

        @if ($nav['scheme'])
              <li class="nav-item">
                <a  class="nav-link">
                  <i class="nav-icon fas fa-money-check"></i>
                  <p>Scheme<i class="right fas fa-angle-left"></i></p>
                </a>
                <ul class="nav nav-treeview">
                  @if ($page('createscheme'))
                  <li class="nav-item">
                    <a href="{{ url('/createscheme'.$branchgetid) }}" class="nav-link">
                      <i class="far fa-circle nav-icon"></i>
                      <p>Create Scheme</p>
                    </a>
                  </li>
                  @endif
                  @if ($page('viewschemes'))
                  <li class="nav-item">
                    <a href="{{ url('/viewschemes') }}" class="nav-link">
                      <i class="far fa-circle nav-icon"></i>
                      <p>View Schemes</p>
                    </a>
                  </li>
                  @endif
                </ul>
              </li>
        @endif

        @if ($nav['loan'])
              <li class="nav-item"  >
                <a  class="nav-link">
                  <i class="nav-icon fas fa-file-invoice-dollar"></i>
                  <p>Loan<i class="right fas fa-angle-left"></i></p>
                </a>
                <ul class="nav nav-treeview">
                  @if ($page('enterloan'))
                  <li class="nav-item">
                    <a href="{{ url('/enterloan') }}" class="nav-link">
                      <i class="far fa-circle nav-icon"></i>
                      <p>Enter Loan </p>
                    </a>
                  </li>
                  @endif
                  @if ($page('viewloans'))
                  <li class="nav-item">
                    <a href="{{ url('/viewloans') }}" class="nav-link">
                      <i class="far fa-circle nav-icon"></i>
                      <p>View Loans</p>
                    </a>
                  </li>
                  @endif
                  @if ($page('dashboardloan'))
                  <li class="nav-item">
                    <a href="{{ url('/dashboardloan') }}" class="nav-link">
                      <i class="far fa-circle nav-icon"></i>
                      <p>Dashboard</p>
                    </a>
                  </li>
                  @endif
                  @if ($page('closedloans'))
                  <li class="nav-item">
                    <a  class="nav-link">
                      <i class="nav-icon fas fa-clipboard-check"></i>
                      <p>Reports<i class="right fas fa-angle-left"></i></p>
                    </a>
                    <ul class="nav nav-treeview">
                      <li class="nav-item">
                        <a  href="{{ url('/closedloans') }}"  class="nav-link">
                          <i class="far fa-circle nav-icon"></i>
                          <p>Closed Loans</p>
                        </a>
                      </li>
                    </ul>
                  </li>
                  @endif
                </ul>
              </li>
        @endif

        @if ($nav['parties'])
          <li class="nav-item">
            <a  class="nav-link">
              <i class="nav-icon fas fa-people-arrows"></i>
              <p>Parties<i class="right fas fa-angle-left"></i></p>
            </a>
            <ul class="nav nav-treeview">
              @if ($can('party.create'))
              <li class="nav-item">
                <a  data-toggle="modal" data-target="#addpartymodal" data-backdrop="static" data-keyboard="false"  class="nav-link">
                  <i class="far fa-circle nav-icon"></i>
                  <p>Add Party </p>
                </a>
              </li>
              @endif
              @if ($page('viewparties'))
              <li class="nav-item">
                <a  href="{{ url('/viewparties') }}"class="nav-link">
                  <i class="far fa-circle nav-icon"></i>
                  <p>View Parties</p>
                </a>
              </li>
              @endif
              @if ($can('party_type.create'))
              <li class="nav-item">
                <a data-toggle="modal" data-target="#addpartytypemodal" data-backdrop="static" data-keyboard="false"  class="nav-link">
                  <i class="far fa-circle nav-icon"></i>
                  <p>Add Party Type</p>
                </a>
              </li>
              @endif
              @if ($page('viewpartytypes'))
              <li class="nav-item">
                <a href="{{ url('/viewpartytypes') }}" class="nav-link">
                  <i class="far fa-circle nav-icon"></i>
                  <p>View Party Types</p>
                </a>
              </li>
              @endif
            </ul>
          </li>
        @endif

        @if ($nav['reminders'])
              <li class="nav-item" >
                <a  class="nav-link">
                  <i class="nav-icon fas fa-clock"></i>
                  <p>Reminders<i class="right fas fa-angle-left"></i></p>
                </a>
                <ul class="nav nav-treeview">
                  @if ($can('reminder.create'))
                  <li class="nav-item">
                    <a data-toggle="modal" data-target="#addremindermodal" data-backdrop="static" data-keyboard="false"  class="nav-link">
                      <i class="far fa-circle nav-icon"></i>
                      <p>Add Reminder</p>
                    </a>
                  </li>
                  @endif
                  @if ($page('viewreminders'))
                  <li class="nav-item">
                    <a href="{{ url('/viewreminders') }}" class="nav-link">
                      <i class="far fa-circle nav-icon"></i>
                      <p>View Reminders</p>
                    </a>
                  </li>
                  @endif
                </ul>
              </li>
        @endif

        @if ($section['suppliers'])
              <li class="nav-header ej-sidebar-section" data-section="suppliers" role="button" tabindex="0" aria-expanded="true"><span class="ej-center-title"><i class="fas {{ $centers['suppliers']['fa'] }} ej-center-icon" aria-hidden="true"></i>{{ $centers['suppliers']['label'] }}</span><i class="right fas fa-angle-down"></i></li>
        @endif

        @if ($nav['purchases'])
          <li class="nav-item">
            <a  class="nav-link">
              <i class="nav-icon fas fa-shopping-basket"></i>
              <p>Metal Purchases<i class="right fas fa-angle-left"></i></p>
            </a>
            <ul class="nav nav-treeview">
              @if ($page('enterbill'))
              <li class="nav-item">
                <a href="{{ url('/enterbill'.$branchgetid) }}" class="nav-link">
                  <i class="far fa-circle nav-icon"></i>
                  <p>Enter Bill</p>
                </a>
              </li>
              @endif
              @if ($page('enterbillwholesale'))
              <li class="nav-item">
                <a href="{{ url('/enterbillwholesale'.$branchgetid) }}" class="nav-link">
                  <i class="far fa-circle nav-icon"></i>
                  <p>Enter Bill Wholesale</p>
                </a>
              </li>
              @endif
              @if ($page('viewbills'))
              <li class="nav-item">
                <a href="{{ url('/viewbills') }}" class="nav-link">
                  <i class="far fa-circle nav-icon"></i>
                  <p>View Bills</p>
                </a>
              </li>
              @endif
              @if ($isAdmin)
              <li class="nav-item">
                <a href="{{ url('/billaudit') }}" class="nav-link">
                  <i class="far fa-circle nav-icon"></i>
                  <p>Bill Audit Log</p>
                </a>
              </li>
              @endif
            </ul>
          </li>
        @endif

        @if ($nav['debitnotes'])
              <li class="nav-item">
                <a  class="nav-link">
                  <i class="nav-icon fas fa-arrow-left"></i>
                  <p>Purchase Return Debit Notes<i class="right fas fa-angle-left"></i></p>
                </a>
                <ul class="nav nav-treeview">
                  @if ($page('enterpurchasereturn'))
                  <li class="nav-item">
                    <a href="{{ url('/enterpurchasereturn'.$branchgetid) }}" class="nav-link">
                      <i class="far fa-circle nav-icon"></i>
                      <p>Enter Debit Note</p>
                    </a>
                  </li>
                  @endif
                  @if ($page('viewpurchasereturns'))
                  <li class="nav-item">
                    <a href="{{ url('/viewpurchasereturns') }}" class="nav-link">
                      <i class="far fa-circle nav-icon"></i>
                      <p>View Debit Notes</p>
                    </a>
                  </li>
                  @endif
                  @if ($isAdmin)
                  <li class="nav-item">
                    <a href="{{ url('/purchasereturnaudit') }}" class="nav-link">
                      <i class="far fa-circle nav-icon"></i>
                      <p>Debit Note Audit Log</p>
                    </a>
                  </li>
                  @endif
                </ul>
              </li>
        @endif

        @if ($section['inventory'])
              <li class="nav-header ej-sidebar-section" data-section="inventory" role="button" tabindex="0" aria-expanded="true"><span class="ej-center-title"><i class="fas {{ $centers['inventory']['fa'] }} ej-center-icon" aria-hidden="true"></i>{{ $centers['inventory']['label'] }}</span><i class="right fas fa-angle-down"></i></li>
        @endif

        @if ($nav['transfers'])
              <li class="nav-item" >
                <a  class="nav-link">
                  <i class="nav-icon fas fa-exchange-alt"></i>
                  <p>Contra<i class="right fas fa-angle-left"></i></p>
                </a>
                <ul class="nav nav-treeview">
                  @if ($can('transfer_metal.create'))
                  <li class="nav-item">
                    <a data-toggle="modal" data-target="#transfermetlamodal" data-backdrop="static" data-keyboard="false"  class="nav-link">
                      <i class="far fa-circle nav-icon"></i>
                      <p>Contra</p>
                    </a>
                  </li>
                  <li class="nav-item">
                    <a data-toggle="modal" data-target="#transfermetalmultiplemodal" data-backdrop="static" data-keyboard="false"  class="nav-link">
                      <i class="far fa-circle nav-icon"></i>
                      <p>Multiple Contra</p>
                    </a>
                  </li>
                  @endif
                  @if ($page('viewtransfersmt'))
                  <li class="nav-item">
                    <a href="{{ url('/viewtransfersmt') }}" class="nav-link">
                      <i class="far fa-circle nav-icon"></i>
                      <p>View Contra</p>
                    </a>
                  </li>
                  @endif
                  @if ($isAdmin)
                  <li class="nav-item">
                    <a href="{{ url('/transfermetalaudit') }}" class="nav-link">
                      <i class="far fa-circle nav-icon"></i>
                      <p>Contra Audit Log</p>
                    </a>
                  </li>
                  @endif
                </ul>
              </li>
        @endif

        @if ($nav['stocktakings'])
              <li class="nav-item">
                <a  class="nav-link">
                  <i class="nav-icon fas fa-clipboard-check"></i>
                  <p>Metal Stocktakings<i class="right fas fa-angle-left"></i></p>
                </a>
                <ul class="nav nav-treeview">
                  @if ($page('newstocktaking'))
                  <li class="nav-item">
                    <a href="{{ url('/newstocktaking'.$branchgetid) }}"  class="nav-link">
                      <i class="far fa-circle nav-icon"></i>
                      <p>New Stocktaking</p>
                    </a>
                  </li>
                  @endif
                  @if ($page('viewstocktakings'))
                  <li class="nav-item">
                    <a href="{{ url('/viewstocktakings') }}" class="nav-link">
                      <i class="far fa-circle nav-icon"></i>
                      <p>View Stocktakings</p>
                    </a>
                  </li>
                  @endif
                </ul>
              </li>
        @endif

        @if ($nav['locations'])
              <li class="nav-item">
                <a  class="nav-link">
                  <i class="nav-icon fas fa-map-pin"></i>
                  <p>Inventory Locations<i class="right fas fa-angle-left"></i></p>
                </a>
                <ul class="nav nav-treeview">
                  @if ($can('location.edit'))
                  <li class="nav-item">
                    <a data-toggle="modal" data-target="#changelocationmodal" data-backdrop="static" data-keyboard="false"  class="nav-link">
                      <i class="far fa-circle nav-icon"></i>
                      <p>Change Location</p>
                    </a>
                  </li>
                  @endif
                  @if ($can('location.create'))
                  <li class="nav-item">
                    <a data-toggle="modal" data-target="#addlocationmodal" data-backdrop="static" data-keyboard="false"  class="nav-link">
                      <i class="far fa-circle nav-icon"></i>
                      <p>Add Location</p>
                    </a>
                  </li>
                  @endif
                  @if ($page('viewlocations'))
                  <li class="nav-item">
                    <a href="{{ url('/viewlocations') }}" class="nav-link">
                      <i class="far fa-circle nav-icon"></i>
                      <p>View Locations</p>
                    </a>
                  </li>
                  @endif
                  @if ($isAdmin)
                  <li class="nav-item">
                    <a href="{{ url('/locationchangeaudit') }}" class="nav-link">
                      <i class="far fa-circle nav-icon"></i>
                      <p>Location Change Audit Log</p>
                    </a>
                  </li>
                  @endif
                </ul>
              </li>
        @endif

        @if ($nav['items'])
              <li class="nav-item">
                <a  class="nav-link">
                  <i class="nav-icon fas fa-gem"></i>
                  <p>Metal Items<i class="right fas fa-angle-left"></i></p>
                </a>
                <ul class="nav nav-treeview">
                  @if ($can('item.create'))
                  <li class="nav-item">
                    <a data-toggle="modal" data-target="#additemmodal" data-backdrop="static" data-keyboard="false"  class="nav-link">
                      <i class="far fa-circle nav-icon"></i>
                      <p>Add Item</p>
                    </a>
                  </li>
                  @endif
                  @if ($page('viewitems'))
                  <li class="nav-item">
                    <a href="{{ url('/viewitems') }}" class="nav-link">
                      <i class="far fa-circle nav-icon"></i>
                      <p>View Items</p>
                    </a>
                  </li>
                  @endif
                  @if ($can('item_category.create'))
                  <li class="nav-item">
                    <a data-toggle="modal" data-target="#additemcategorymodal" data-backdrop="static" data-keyboard="false"  class="nav-link">
                      <i class="far fa-circle nav-icon"></i>
                      <p>Add Category</p>
                    </a>
                  </li>
                  @endif
                  @if ($page('viewitemcategories'))
                  <li class="nav-item">
                    <a href="{{ url('/viewitemcategories') }}" class="nav-link">
                      <i class="far fa-circle nav-icon"></i>
                      <p>View Categories</p>
                    </a>
                  </li>
                  @endif
                  @if ($isAdmin)
                  <li class="nav-item">
                    <a href="{{ url('/itemaudit') }}" class="nav-link">
                      <i class="far fa-circle nav-icon"></i>
                      <p>Item Audit Log</p>
                    </a>
                  </li>
                  @endif
                </ul>
              </li>
        @endif

        @if ($nav['barcodes'])
              <li class="nav-item">
                <a  class="nav-link">
                  <i class="nav-icon fas fa-barcode"></i>
                  <p>Metal Barcodes<i class="right fas fa-angle-left"></i></p>
                </a>
                {{-- two separate pages: each loads only its own barcodes --}}
                <ul class="nav nav-treeview">
                  <li class="nav-item">
                    <a href="{{ url('/viewbarcodes') }}" class="nav-link">
                      <i class="far fa-circle nav-icon"></i>
                      <p>Available Barcodes</p>
                    </a>
                  </li>
                  <li class="nav-item">
                    <a href="{{ url('/viewbarcodes?type=1') }}" class="nav-link">
                      <i class="far fa-circle nav-icon"></i>
                      <p>Unavailable Barcodes</p>
                    </a>
                  </li>
                  {{-- added after the port: a barcode's history (was the Search group) --}}
                  <li class="nav-item">
                    <a href="{{ url('/barcodehistory') }}" class="nav-link">
                      <i class="far fa-circle nav-icon"></i>
                      <p>Barcode Search</p>
                    </a>
                  </li>
                </ul>
              </li>
        @endif

        @if ($section['metal'])
              <li class="nav-header ej-sidebar-section" data-section="metal" role="button" tabindex="0" aria-expanded="true"><span class="ej-center-title"><i class="fas {{ $centers['metal']['fa'] }} ej-center-icon" aria-hidden="true"></i>{{ $centers['metal']['label'] }}</span><i class="right fas fa-angle-down"></i></li>
        @endif

        @if ($nav['metaltransactions'])
          <li class="nav-item" >
            <a  class="nav-link">
              <i class="nav-icon fas fa-coins"></i>
              <p>Metal Transactions<i class="right fas fa-angle-left"></i></p>
            </a>
            <ul class="nav nav-treeview">
              @if ($page('entertransactionm'))
              <li class="nav-item">
                <a href="{{ url('/entertransactionm'.$branchgetid) }}" class="nav-link">
                  <i class="far fa-circle nav-icon"></i>
                  <p>Enter Transaction</p>
                </a>
              </li>
              <li class="nav-item">
                <a href="{{ url('/entertransactionm'.$branchgetid.'&kind='.\App\Support\MetalTransactionKind::P2P) }}" class="nav-link">
                  <i class="far fa-circle nav-icon"></i>
                  <p>Enter P2P Transaction</p>
                </a>
              </li>
              @endif
              @if ($page('viewtransactionsm'))
              <li class="nav-item">
                <a href="{{ url('/viewtransactionsm') }}" class="nav-link">
                  <i class="far fa-circle nav-icon"></i>
                  <p>View Transactions</p>
                </a>
              </li>
              @endif
              @if ($isAdmin)
              <li class="nav-item">
                <a href="{{ url('/transactionmetalaudit') }}" class="nav-link">
                  <i class="far fa-circle nav-icon"></i>
                  <p>Metal Transaction Audit Log</p>
                </a>
              </li>
              @endif
            </ul>
          </li>
        @endif

        @if ($nav['fixings'])
              <li class="nav-item">
                <a  class="nav-link">
                  <i class="nav-icon fas fa-toolbox"></i>
                  <p>Metal Fixings<i class="right fas fa-angle-left"></i></p>
                </a>
                <ul class="nav nav-treeview">
                  @if ($page('fixmetal'))
                  <li class="nav-item">
                    <a href="{{ url('/fixmetal'.$branchgetid) }}"  class="nav-link">
                      <i class="far fa-circle nav-icon"></i>
                      <p>Fix Metal</p>
                    </a>
                  </li>
                  @endif
                  @if ($page('viewfixings'))
                  <li class="nav-item">
                    <a href="{{ url('/viewfixings') }}" class="nav-link">
                      <i class="far fa-circle nav-icon"></i>
                      <p>View Fixings</p>
                    </a>
                  </li>
                  @endif
                  {{-- Purchase Fixing voucher (new, WinGold Next inspired; no legacy file) --}}
                  @if ($page('purchasefixing'))
                  <li class="nav-item">
                    <a href="{{ url('/purchasefixing'.$branchgetid) }}"  class="nav-link">
                      <i class="far fa-circle nav-icon"></i>
                      <p>Fixing &amp; Premium</p>
                    </a>
                  </li>
                  @endif
                  @if ($page('viewpurchasefixings'))
                  <li class="nav-item">
                    <a href="{{ url('/viewpurchasefixings') }}" class="nav-link">
                      <i class="far fa-circle nav-icon"></i>
                      <p>View Fixings &amp; Premium</p>
                    </a>
                  </li>
                  @endif
                  {{-- Sales Fixing switched off 2026-12-05 (user request) — un-comment to bring it back
                  @if ($page('salesfixings'))
                  <li class="nav-item">
                    <a href="{{ url('/salesfixings') }}" class="nav-link">
                      <i class="far fa-circle nav-icon"></i>
                      <p>Sales Fixings</p>
                    </a>
                  </li>
                  @endif
                  @if ($page('salesfixings3'))
                  <li class="nav-item">
                    <a href="{{ url('/salesfixings3') }}" class="nav-link">
                      <i class="far fa-circle nav-icon"></i>
                      <p>Sales Fixings by Branch</p>
                    </a>
                  </li>
                  @endif
                  --}}
                  @if ($isAdmin)
                  <li class="nav-item">
                    <a href="{{ url('/fixmetalaudit') }}" class="nav-link">
                      <i class="far fa-circle nav-icon"></i>
                      <p>Fixing Audit Log</p>
                    </a>
                  </li>
                  @endif
                </ul>
              </li>
        @endif

        @if ($nav['exchanges'])
              <li class="nav-item">
                <a  class="nav-link">
                  <i class="nav-icon fas fa-random"></i>
                  <p>Metal Exchanges<i class="right fas fa-angle-left"></i></p>
                </a>
                <ul class="nav nav-treeview">
                  @if ($page('exchangemetal'))
                  <li class="nav-item">
                    <a href="{{ url('/exchangemetal'.$branchgetid) }}" class="nav-link">
                      <i class="far fa-circle nav-icon"></i>
                      <p>Exchange Metal</p>
                    </a>
                  </li>
                  @endif
                  @if ($page('viewexchangesem'))
                  <li class="nav-item">
                    <a href="{{ url('/viewexchangesem') }}" class="nav-link">
                      <i class="far fa-circle nav-icon"></i>
                      <p>View Exchanges</p>
                    </a>
                  </li>
                  @endif
                  @if ($isAdmin)
                  <li class="nav-item">
                    <a href="{{ url('/exchangemetalaudit') }}" class="nav-link">
                      <i class="far fa-circle nav-icon"></i>
                      <p>Exchange Audit Log</p>
                    </a>
                  </li>
                  @endif
                </ul>
              </li>
        @endif

        {{-- PORT-ERA ADDITION (Metal Revaluation: no legacy file) - keep on re-port --}}
        @if ($nav['revaluations'])
              <li class="nav-item">
                <a  class="nav-link">
                  <i class="nav-icon fas fa-balance-scale"></i>
                  <p>Metal Revaluations<i class="right fas fa-angle-left"></i></p>
                </a>
                <ul class="nav nav-treeview">
                  @if ($page('metalrevaluation'))
                  <li class="nav-item">
                    <a href="{{ url('/metalrevaluation'.$branchgetid) }}" class="nav-link">
                      <i class="far fa-circle nav-icon"></i>
                      <p>Revalue Metal</p>
                    </a>
                  </li>
                  @endif
                  @if ($page('metalrevaluationnonbarcode'))
                  <li class="nav-item">
                    <a href="{{ url('/metalrevaluationnonbarcode'.$branchgetid) }}" class="nav-link">
                      <i class="far fa-circle nav-icon"></i>
                      <p>Revalue Non-Barcoded Metal</p>
                    </a>
                  </li>
                  @endif
                  @if ($page('viewmetalrevaluations'))
                  <li class="nav-item">
                    <a href="{{ url('/viewmetalrevaluations') }}" class="nav-link">
                      <i class="far fa-circle nav-icon"></i>
                      <p>View Revaluations</p>
                    </a>
                  </li>
                  @endif
                  @if ($isAdmin)
                  <li class="nav-item">
                    <a href="{{ url('/metalrevaluationaudit') }}" class="nav-link">
                      <i class="far fa-circle nav-icon"></i>
                      <p>Revaluation Audit Log</p>
                    </a>
                  </li>
                  @endif
                </ul>
              </li>
        @endif

        @if ($nav['trading'])
              <li class="nav-item">
                <a  class="nav-link">
                  <i class="nav-icon fas fa-chart-line"></i>
                  <p>Trading<i class="right fas fa-angle-left"></i></p>
                </a>
                <ul class="nav nav-treeview">
                  @if ($can('position.create'))
                  <li class="nav-item">
                    <a data-toggle="modal" data-target="#openpositionmodal" data-backdrop="static" data-keyboard="false"  class="nav-link">
                      <i class="far fa-circle nav-icon"></i>
                      <p>Open Position</p>
                    </a>
                  </li>
                  @endif
                  @if ($page('viewpositions'))
                  <li class="nav-item">
                    <a href="{{ url('/viewpositions') }}" class="nav-link">
                      <i class="far fa-circle nav-icon"></i>
                      <p>View Positions</p>
                    </a>
                  </li>
                  @endif
                  @if ($page('closedpositions'))
                  <li class="nav-item">
                    <a  class="nav-link">
                      <i class="nav-icon fas fa-clipboard-check"></i>
                      <p>Reports<i class="right fas fa-angle-left"></i></p>
                    </a>
                    <ul class="nav nav-treeview">
                      <li class="nav-item">
                        <a  href="{{ url('/closedpositions') }}"  class="nav-link">
                          <i class="far fa-circle nav-icon"></i>
                          <p>Closed Positions</p>
                        </a>
                      </li>
                    </ul>
                  </li>
                  @endif
                </ul>
              </li>
        @endif

        @if ($section['accounts'])
              <li class="nav-header ej-sidebar-section" data-section="accounts" role="button" tabindex="0" aria-expanded="true"><span class="ej-center-title"><i class="fas {{ $centers['accounts']['fa'] }} ej-center-icon" aria-hidden="true"></i>{{ $centers['accounts']['label'] }}</span><i class="right fas fa-angle-down"></i></li>
        @endif

        @if ($nav['currencytransactions'])
          <li class="nav-item" >
            <a  class="nav-link">
              <i class="nav-icon fas fa-money-bill-wave"></i>
              <p>Currency Transactions<i class="right fas fa-angle-left"></i></p>
            </a>
            <ul class="nav nav-treeview">
              @if ($page('entertransactionc'))
              <li class="nav-item">
                <a href="{{ url('/entertransactionc'.$branchgetid) }}" class="nav-link">
                  <i class="far fa-circle nav-icon"></i>
                  <p>Enter Transaction</p>
                </a>
              </li>
              <li class="nav-item">
                <a href="{{ url('/entertransactionc'.$branchgetid.'&kind='.\App\Support\CurrencyTransactionKind::P2P) }}" class="nav-link">
                  <i class="far fa-circle nav-icon"></i>
                  <p>P2P Currency Transaction</p>
                </a>
              </li>
              @endif
              @if ($page('viewtransactionsc'))
              <li class="nav-item">
                <a href="{{ url('/viewtransactionsc') }}" class="nav-link">
                  <i class="far fa-circle nav-icon"></i>
                  <p>View Transactions</p>
                </a>
              </li>
              @endif
              @if ($isAdmin)
              <li class="nav-item">
                <a href="{{ url('/transactioncurrencyaudit') }}" class="nav-link">
                  <i class="far fa-circle nav-icon"></i>
                  <p>Currency Transaction Audit Log</p>
                </a>
              </li>
              @endif
            </ul>
          </li>
        @endif

        @if ($nav['cheques'])
              <li class="nav-item">
                <a  class="nav-link">
                  <i class="nav-icon fas fa-receipt"></i>
                  <p>Cheques<i class="right fas fa-angle-left"></i></p>
                </a>
                <ul class="nav nav-treeview">
                  @if ($page('enterexpense'))
                  <li class="nav-item">
                    <a  href="{{ url('/enterexpense'.$branchgetid) }}"  class="nav-link">
                      <i class="far fa-circle nav-icon"></i>
                      <p>Enter Cheque</p>
                    </a>
                  </li>
                  @endif
                  @if ($page('viewexpenses'))
                  <li class="nav-item">
                    <a  href="{{ url('/viewexpenses') }}"class="nav-link">
                      <i class="far fa-circle nav-icon"></i>
                      <p>View Cheques</p>
                    </a>
                  </li>
                  @endif
                  @if ($isAdmin)
                  <li class="nav-item">
                    <a href="{{ url('/chequeaudit') }}" class="nav-link">
                      <i class="far fa-circle nav-icon"></i>
                      <p>Cheque Audit Log</p>
                    </a>
                  </li>
                  @endif
                </ul>
              </li>
        @endif

        {{-- Income Debit / Credit (port-era, App\Support\IncomeDocument) --}}
        @if ($nav['incomes'])
              <li class="nav-item">
                <a  class="nav-link">
                  <i class="nav-icon fas fa-file-invoice-dollar"></i>
                  <p>Income Debit / Credit<i class="right fas fa-angle-left"></i></p>
                </a>
                <ul class="nav nav-treeview">
                  @if ($page('enterincome'))
                  <li class="nav-item">
                    <a  href="{{ url('/enterincome'.$branchgetid) }}"  class="nav-link">
                      <i class="far fa-circle nav-icon"></i>
                      <p>Enter Income</p>
                    </a>
                  </li>
                  @endif
                  @if ($page('viewincomes'))
                  <li class="nav-item">
                    <a  href="{{ url('/viewincomes') }}" class="nav-link">
                      <i class="far fa-circle nav-icon"></i>
                      <p>View Income</p>
                    </a>
                  </li>
                  @endif
                  @if ($isAdmin)
                  <li class="nav-item">
                    <a href="{{ url('/incomeaudit') }}" class="nav-link">
                      <i class="far fa-circle nav-icon"></i>
                      <p>Income Audit Log</p>
                    </a>
                  </li>
                  @endif
                </ul>
              </li>
        @endif

        @if ($nav['banktransfers'])
              <li class="nav-item">
                <a  class="nav-link">
                  <i class="nav-icon fas fa-exchange-alt"></i>
                  <p>Bank Transfers<i class="right fas fa-angle-left"></i></p>
                </a>
                <ul class="nav nav-treeview">
                  @if ($page('entertransferbt'))
                  <li class="nav-item">
                    <a href="{{ url('/entertransferbt'.$branchgetid) }}"  class="nav-link">
                      <i class="far fa-circle nav-icon"></i>
                      <p>Enter Transfer</p>
                    </a>
                  </li>
                  @endif
                  @if ($page('viewtransfersbt'))
                  <li class="nav-item">
                    <a href="{{ url('/viewtransfersbt') }}" class="nav-link">
                      <i class="far fa-circle nav-icon"></i>
                      <p>View Transfers</p>
                    </a>
                  </li>
                  @endif
                  @if ($isAdmin)
                  <li class="nav-item">
                    <a href="{{ url('/banktransferaudit') }}" class="nav-link">
                      <i class="far fa-circle nav-icon"></i>
                      <p>Bank Transfer Audit Log</p>
                    </a>
                  </li>
                  @endif
                </ul>
              </li>
        @endif

        @if ($nav['journals'])
              <li class="nav-item">
                <a  class="nav-link">
                  <i class="nav-icon fas fa-book"></i>
                  <p>Journals<i class="right fas fa-angle-left"></i></p>
                </a>
                <ul class="nav nav-treeview">
                  @if ($page('enterjournal'))
                  <li class="nav-item">
                    <a  href="{{ url('/enterjournal'.$branchgetid) }}"  class="nav-link">
                      <i class="far fa-circle nav-icon"></i>
                      <p>Enter Journal</p>
                    </a>
                  </li>
                  @endif
                  @if ($page('viewjournals'))
                  <li class="nav-item">
                    <a  href="{{ url('/viewjournals') }}"class="nav-link">
                      <i class="far fa-circle nav-icon"></i>
                      <p>View Journals</p>
                    </a>
                  </li>
                  @endif
                  @if ($isAdmin)
                  <li class="nav-item">
                    <a href="{{ url('/journalaudit') }}" class="nav-link">
                      <i class="far fa-circle nav-icon"></i>
                      <p>Journal Audit Log</p>
                    </a>
                  </li>
                  @endif
                </ul>
              </li>
        @endif

        @if ($nav['accounts'])
              <li class="nav-item">
                <a  class="nav-link">
                  <i class="nav-icon fas fa-university"></i>
                  <p>Accounts<i class="right fas fa-angle-left"></i></p>
                </a>
                <ul class="nav nav-treeview">
                  @if ($page('chartofaccounts'))
                  <li class="nav-item">
                    <a href="{{ url('/chartofaccounts') }}" class="nav-link">
                      <i class="far fa-circle nav-icon"></i>
                      <p>Chart of Accounts</p>
                    </a>
                  </li>
                  @endif
                  @if ($can('account.create'))
                  <li class="nav-item">
                    <a data-toggle="modal" data-target="#addaccountmodal" data-backdrop="static" data-keyboard="false"  class="nav-link">
                      <i class="far fa-circle nav-icon"></i>
                      <p>Add Account</p>
                    </a>
                  </li>
                  @endif
                  @if ($page('viewaccounts'))
                  <li class="nav-item">
                    <a href="{{ url('/viewaccounts') }}" class="nav-link">
                      <i class="far fa-circle nav-icon"></i>
                      <p>View Accounts</p>
                    </a>
                  </li>
                  {{-- Port-era (FTA plan R1.4): QuickBooks account numbers --}}
                  <li class="nav-item">
                    <a href="{{ url('/accountcodes') }}" class="nav-link">
                      <i class="far fa-circle nav-icon"></i>
                      <p>Account Numbers</p>
                    </a>
                  </li>
                  @endif
                </ul>
              </li>
        @endif

        @if ($nav['openings'])
              <li class="nav-item">
                <a  class="nav-link">
                  <i class="nav-icon fas fa-folder-open"></i>
                  <p>Openings<i class="right fas fa-angle-left"></i></p>
                </a>
                <ul class="nav nav-treeview">
                  {{-- Added after the port: the QuickBooks Opening Balances screen (OpeningbalancesController) --}}
                  @if ($page(['partyopenings', 'accountopenings']))
                  <li class="nav-item">
                    <a href="{{ url('/openingbalances') }}" class="nav-link">
                      <i class="fas fa-balance-scale nav-icon"></i>
                      <p>Opening Balances</p>
                    </a>
                  </li>
                  @endif
                  @if ($page('partyopenings'))
                  <li class="nav-item">
                    <a href="{{ url('/partyopenings') }}" class="nav-link">
                      <i class="fas fa-people-arrows nav-icon"></i>
                      <p>Party Openings</p>
                    </a>
                  </li>
                  @endif
                  @if ($page('accountopenings'))
                  <li class="nav-item">
                    <a href="{{ url('/accountopenings') }}" class="nav-link">
                      <i class="fas fa-university nav-icon"></i>
                      <p>Account Openings</p>
                    </a>
                  </li>
                  @endif
                  @if ($isAdmin)
                  <li class="nav-item">
                    <a href="{{ url('/partyopeningaudit') }}" class="nav-link">
                      <i class="far fa-circle nav-icon"></i>
                      <p>Party Opening Audit Log</p>
                    </a>
                  </li>
                  <li class="nav-item">
                    <a href="{{ url('/accountopeningaudit') }}" class="nav-link">
                      <i class="far fa-circle nav-icon"></i>
                      <p>Account Opening Audit Log</p>
                    </a>
                  </li>
                  @endif
                  @if ($page(['openmetal', 'viewopeningsm']))
                  <li class="nav-item">
                    <a  class="nav-link">
                      <i class="nav-icon fas fa-toolbox"></i>
                      <p>Metal Openings<i class="right fas fa-angle-left"></i></p>
                    </a>
                    <ul class="nav nav-treeview">
                      @if ($page('openmetal'))
                      <li class="nav-item">
                        <a href="{{ url('/openmetal'.$branchgetid) }}" class="nav-link">
                          <i class="far fa-circle nav-icon"></i>
                          <p>Open Metal</p>
                        </a>
                      </li>
                      @endif
                      @if ($page('viewopeningsm'))
                      <li class="nav-item">
                        <a href="{{ url('/viewopeningsm') }}" class="nav-link">
                          <i class="far fa-circle nav-icon"></i>
                          <p>View Openings</p>
                        </a>
                      </li>
                      @endif
                      @if ($isAdmin)
                      <li class="nav-item">
                        <a href="{{ url('/metalopeningaudit') }}" class="nav-link">
                          <i class="far fa-circle nav-icon"></i>
                          <p>Metal Opening Audit Log</p>
                        </a>
                      </li>
                      @endif
                    </ul>
                  </li>
                  @endif
                </ul>
              </li>
        @endif

        @if ($section['reports'])
              <li class="nav-header ej-sidebar-section" data-section="reports" role="button" tabindex="0" aria-expanded="true"><span class="ej-center-title"><i class="fas {{ $centers['reports']['fa'] }} ej-center-icon" aria-hidden="true"></i>{{ $centers['reports']['label'] }}</span><i class="right fas fa-angle-down"></i></li>
        @endif

        {{-- Report Center, after the QuickBooks Report Center categories (Daily Report stays at the top of the menu) --}}
        @if ($nav['reportsfinancial'])
              <li class="nav-item">
                <a  class="nav-link">
                  <i class="nav-icon fas fa-chart-bar"></i>
                  <p>Company &amp; Financial<i class="right fas fa-angle-left"></i></p>
                </a>
                <ul class="nav nav-treeview">
                  {{-- Added after the port: the period trading result (TradingProfitService) --}}
                  @if ($page('profitandlosssheet'))
                  <li class="nav-item">
                    <a href="{{ url('/tradingprofitandloss') }}" class="nav-link">
                      <i class="far fa-circle nav-icon"></i>
                      <p>Profit &amp; Loss Statement</p>
                    </a>
                  </li>
                  @endif
                  @if ($allBranches && $page('balancesheet1'))
                  <li class="nav-item">
                    <a href="{{ url('/balancesheet1') }}" class="nav-link">
                      <i class="far fa-circle nav-icon"></i>
                      <p>Balance Sheet</p>
                    </a>
                  </li>
                  @endif
                  @if ($page('companybalancesheet'))
                  <li class="nav-item">
                    <a href="{{ url('/companybalancesheet') }}" class="nav-link">
                      <i class="far fa-circle nav-icon"></i>
                      <p>Company Balance Sheet</p>
                    </a>
                  </li>
                  @endif
                  @if ($allBranches && $page('assetsandliabilities'))
                  <li class="nav-item">
                    <a href="{{ url('/assetsandliabilities') }}" class="nav-link">
                      <i class="far fa-circle nav-icon"></i>
                      <p>Assets &amp; Liabilities</p>
                    </a>
                  </li>
                  @endif
                  {{-- Commented out in the legacy header.php; restored on request. --}}
                  @if ($page('profitandlosssheet'))
                  <li class="nav-item">
                    <a href="{{ url('/profitandlosssheet') }}" class="nav-link">
                      <i class="far fa-circle nav-icon"></i>
                      <p>Position &amp; Non-Barcoded Profit</p>
                    </a>
                  </li>
                  @endif
                  {{-- Added after the port: the year's final figures on one printable report (YearEndStatementService) --}}
                  @if ($page('profitandlosssheet'))
                  <li class="nav-item">
                    <a href="{{ url('/yearendstatement') }}" class="nav-link">
                      <i class="far fa-circle nav-icon"></i>
                      <p>Year-End Statement</p>
                    </a>
                  </li>
                  @endif
                  {{-- Added after the port: the QuickBooks statement pack for any period (FinancialStatementsService) --}}
                  @if ($page('profitandlosssheet'))
                  <li class="nav-item">
                    <a href="{{ url('/financialstatements') }}" class="nav-link">
                      <i class="far fa-circle nav-icon"></i>
                      <p>Financial Statements</p>
                    </a>
                  </li>
                  @endif
                </ul>
              </li>
        @endif

        @if ($nav['reportssales'])
              <li class="nav-item">
                <a  class="nav-link">
                  <i class="nav-icon fas fa-file-invoice"></i>
                  <p>Sales &amp; Purchases<i class="right fas fa-angle-left"></i></p>
                </a>
                <ul class="nav nav-treeview">
                  @if ($page($salesReports))
                  <li class="nav-item">
                    <a data-toggle="modal" data-target="#choosesalesreportmodal" data-backdrop="static" data-keyboard="false" class="nav-link">
                      <i class="far fa-circle nav-icon"></i>
                      <p>Sales Report</p>
                    </a>
                  </li>
                  @endif
                  @if ($page($purchaseReports))
                  <li class="nav-item">
                    <a data-toggle="modal" data-target="#choosepurchasereportmodal" data-backdrop="static" data-keyboard="false" class="nav-link">
                      <i class="far fa-circle nav-icon"></i>
                      <p>Purchase Report</p>
                    </a>
                  </li>
                  @endif
                  {{-- Added after the port: purchases bought at another purity than the item's standard one (PurityDifferenceReport) --}}
                  @if ($page('purchasereportbyitem'))
                  <li class="nav-item">
                    <a href="{{ url('/puritydifference') }}" class="nav-link">
                      <i class="far fa-circle nav-icon"></i>
                      <p>Purity Difference</p>
                    </a>
                  </li>
                  @endif
                </ul>
              </li>
        @endif

        @if ($nav['reportsstock'])
              <li class="nav-item">
                <a  class="nav-link">
                  <i class="nav-icon fas fa-cubes"></i>
                  <p>Stock &amp; Metal<i class="right fas fa-angle-left"></i></p>
                </a>
                <ul class="nav nav-treeview">
                  {{-- Added after the port: opening, in, out and closing stock with value (StockLedgerService) --}}
                  @if ($page('viewitems'))
                  <li class="nav-item">
                    <a href="{{ url('/stockledger') }}" class="nav-link">
                      <i class="far fa-circle nav-icon"></i>
                      <p>Stock Ledger</p>
                    </a>
                  </li>
                  {{-- Added after the port: gross, stone, net and pure grams per karat / category / item (StockMovementReport) --}}
                  <li class="nav-item">
                    <a href="{{ url('/stockmovement') }}" class="nav-link">
                      <i class="far fa-circle nav-icon"></i>
                      <p>Stock Movement</p>
                    </a>
                  </li>
                  @endif
                  @if ($page('stockaging'))
                  <li class="nav-item">
                    <a href="{{ url('/stockaging') }}" class="nav-link">
                      <i class="far fa-circle nav-icon"></i>
                      <p>Stock Aging</p>
                    </a>
                  </li>
                  @endif
                  {{-- Non-barcode Stock by Purity (added after the port, App\Services\NonBarcodeStockByPurityService) --}}
                  @if ($page('nonbarcodestockbypurity'))
                  <li class="nav-item">
                    <a href="{{ url('/nonbarcodestockbypurity') }}" class="nav-link">
                      <i class="far fa-circle nav-icon"></i>
                      <p>Non-barcode Stock by Purity</p>
                    </a>
                  </li>
                  @endif
                  {{-- end Non-barcode Stock by Purity --}}
                  {{-- Making Cost report (feature/making-cost-report): making of the stock on hand + making purchased --}}
                  @if ($page('makingcostreport'))
                  <li class="nav-item">
                    <a href="{{ url('/makingcostreport') }}" class="nav-link">
                      <i class="far fa-circle nav-icon"></i>
                      <p>Making Cost</p>
                    </a>
                  </li>
                  @endif
                  @if ($page('fixingreport'))
                  <li class="nav-item">
                    <a href="{{ url('/fixingreport') }}" class="nav-link">
                      <i class="far fa-circle nav-icon"></i>
                      <p>Fixing Report</p>
                    </a>
                  </li>
                  @endif
                </ul>
              </li>
        @endif

        @if ($nav['reportsaccountant'])
              <li class="nav-item">
                <a  class="nav-link">
                  <i class="nav-icon fas fa-calculator"></i>
                  <p>Accountant<i class="right fas fa-angle-left"></i></p>
                </a>
                <ul class="nav nav-treeview">
                  @if ($page('partybalances'))
                  <li class="nav-item">
                    <a href="{{ url('/partybalances') }}" class="nav-link">
                      <i class="far fa-circle nav-icon"></i>
                      <p>Party Balances</p>
                    </a>
                  </li>
                  {{-- Added after the port: the same balances split by the user who created each movement --}}
                  <li class="nav-item">
                    <a href="{{ url('/partybalancesbysalesman') }}" class="nav-link">
                      <i class="far fa-circle nav-icon"></i>
                      <p>Party Balances by Salesman</p>
                    </a>
                  </li>
                  @endif
                  @if ($page('accountbalances'))
                  <li class="nav-item">
                    <a href="{{ url('/accountbalances') }}" class="nav-link">
                      <i class="far fa-circle nav-icon"></i>
                      <p>Account Balances</p>
                    </a>
                  </li>
                  @endif
                  {{-- Added after the port: every balance on one date, Debit against Credit (TrialBalanceService) --}}
                  @if ($page('profitandlosssheet'))
                  <li class="nav-item">
                    <a href="{{ url('/trialbalance') }}" class="nav-link">
                      <i class="far fa-circle nav-icon"></i>
                      <p>Trial Balance</p>
                    </a>
                  </li>
                  @endif
                  {{-- Port-era (FTA plan F14): the General Ledger --}}
                  @if ($page('profitandlosssheet'))
                  <li class="nav-item">
                    <a href="{{ url('/generalledger') }}" class="nav-link">
                      <i class="far fa-circle nav-icon"></i>
                      <p>General Ledger</p>
                    </a>
                  </li>
                  @endif
                  {{-- added after the port: Transaction Search (was the Search group) --}}
                  @if ($page('viewparties'))
                  <li class="nav-item">
                    <a href="{{ url('/transactionsearch') }}" class="nav-link">
                      <i class="far fa-circle nav-icon"></i>
                      <p>Transaction Search</p>
                    </a>
                  </li>
                  @endif
                  {{-- Port-era (FTA plan F22): scheduled and downloaded reports --}}
                  @if ($isAdmin)
                  <li class="nav-item">
                    <a href="{{ url('/reportschedules') }}" class="nav-link">
                      <i class="far fa-circle nav-icon"></i>
                      <p>Report Schedules</p>
                    </a>
                  </li>
                  @endif
                </ul>
              </li>
        @endif

        {{-- Added after the port: QuickBooks Report Center > Opening Balances (App\Services\OpeningBalanceReports) --}}
        @if ($nav['reportsopenings'])
              <li class="nav-item">
                <a  class="nav-link">
                  <i class="nav-icon fas fa-flag"></i>
                  <p>Opening Balances<i class="right fas fa-angle-left"></i></p>
                </a>
                <ul class="nav nav-treeview">
                  @if ($page(['partyopenings', 'accountopenings']))
                  <li class="nav-item">
                    <a href="{{ url('/openingbalancesummary') }}" class="nav-link">
                      <i class="far fa-circle nav-icon"></i>
                      <p>Opening Balance Summary</p>
                    </a>
                  </li>
                  @endif
                  @if ($page(['partyopenings', 'accountopenings']))
                  <li class="nav-item">
                    <a href="{{ url('/openingbalancesbyaccount') }}" class="nav-link">
                      <i class="far fa-circle nav-icon"></i>
                      <p>Opening Balances by Account</p>
                    </a>
                  </li>
                  @endif
                  @if ($page(['partyopenings', 'accountopenings']))
                  <li class="nav-item">
                    <a href="{{ url('/partiesopeningbalances') }}" class="nav-link">
                      <i class="far fa-circle nav-icon"></i>
                      <p>Parties Opening Balances</p>
                    </a>
                  </li>
                  @endif
                  @if ($page(['openmetal', 'viewopeningsm']))
                  <li class="nav-item">
                    <a href="{{ url('/openingstock') }}" class="nav-link">
                      <i class="far fa-circle nav-icon"></i>
                      <p>Opening Stock</p>
                    </a>
                  </li>
                  @endif
                  @if ($page(['partyopenings', 'accountopenings']))
                  <li class="nav-item">
                    <a href="{{ url('/openingbalanceregister') }}" class="nav-link">
                      <i class="far fa-circle nav-icon"></i>
                      <p>Opening Balance Register</p>
                    </a>
                  </li>
                  @endif
                </ul>
              </li>
        @endif

        @if ($section['vat'])
              <li class="nav-header ej-sidebar-section" data-section="vat" role="button" tabindex="0" aria-expanded="true"><span class="ej-center-title"><i class="fas {{ $centers['vat']['fa'] }} ej-center-icon" aria-hidden="true"></i>{{ $centers['vat']['label'] }}</span><i class="right fas fa-angle-down"></i></li>
        @endif

        {{-- VAT Center (added after the port): the return, the codes, then the VAT Report and one page per VAT line (VatRegisterService) --}}
        @if ($nav['vatfiling'])
              <li class="nav-item">
                <a  class="nav-link">
                  <i class="nav-icon fas fa-file-signature"></i>
                  <p>VAT Filing<i class="right fas fa-angle-left"></i></p>
                </a>
                <ul class="nav nav-treeview">
                  {{-- Port-era (FTA plan F12): the VAT 201 return --}}
                  <li class="nav-item">
                    <a href="{{ url('/vatreturn') }}" class="nav-link">
                      <i class="far fa-circle nav-icon"></i>
                      <p>VAT Return</p>
                    </a>
                  </li>
                  {{-- Port-era: UAE Corporate Tax (App\Services\CorporateTaxService) --}}
                  <li class="nav-item">
                    <a href="{{ url('/corporatetax') }}" class="nav-link">
                      <i class="far fa-circle nav-icon"></i>
                      <p>Corporate Tax</p>
                    </a>
                  </li>
                  {{-- Port-era (FTA plan F15): the FTA Audit File --}}
                  <li class="nav-item">
                    <a href="{{ url('/ftaauditfile') }}" class="nav-link">
                      <i class="far fa-circle nav-icon"></i>
                      <p>FTA Audit File</p>
                    </a>
                  </li>
                  {{-- Port-era (FTA plan F16): voided invoices, returns and bills --}}
                  <li class="nav-item">
                    <a href="{{ url('/voideddocuments') }}" class="nav-link">
                      <i class="far fa-circle nav-icon"></i>
                      <p>Voided / Deleted Transactions</p>
                    </a>
                  </li>
                  {{-- E-invoicing register (B2): drafts to post within 13 days, posted documents (Pages\EinvoicingController) --}}
                  <li class="nav-item">
                    <a href="{{ url('/einvoicing') }}" class="nav-link">
                      <i class="far fa-circle nav-icon"></i>
                      <p>E-Invoicing</p>
                    </a>
                  </li>
                  {{-- E-invoicing W3: received supplier e-invoices, For review / Matched / Ignored (Pages\EinvoicereceivedController) --}}
                  <li class="nav-item">
                    <a href="{{ url('/einvoicereceived') }}" class="nav-link">
                      <i class="far fa-circle nav-icon"></i>
                      <p>Received E-Invoices</p>
                    </a>
                  </li>
                </ul>
              </li>
        @endif

        @if ($nav['vatcodes'])
              <li class="nav-item">
                <a  class="nav-link">
                  <i class="nav-icon fas fa-tags"></i>
                  <p>VAT Codes<i class="right fas fa-angle-left"></i></p>
                </a>
                <ul class="nav nav-treeview">
                  {{-- Added after the port: the VAT code of an item (App\Models\VatCode) --}}
                  @if ($can('vat_code.create'))
                  <li class="nav-item">
                    <a data-toggle="modal" data-target="#addvatcodemodal" data-backdrop="static" data-keyboard="false"  class="nav-link">
                      <i class="far fa-circle nav-icon"></i>
                      <p>Add VAT Code</p>
                    </a>
                  </li>
                  @endif
                  @if ($page('viewvatcodes'))
                  <li class="nav-item">
                    <a href="{{ url('/viewvatcodes') }}" class="nav-link">
                      <i class="far fa-circle nav-icon"></i>
                      <p>View VAT Codes</p>
                    </a>
                  </li>
                  @endif
                </ul>
              </li>
        @endif

        @if ($nav['vatregisters'])
              <li class="nav-item">
                <a  class="nav-link">
                  <i class="nav-icon fas fa-table"></i>
                  <p>VAT Registers<i class="right fas fa-angle-left"></i></p>
                </a>
                <ul class="nav nav-treeview">
                  <li class="nav-item">
                    <a  href="{{ url('/vatreport') }}"  class="nav-link">
                      <i class="far fa-circle nav-icon"></i>
                      <p>VAT Report</p>
                    </a>
                  </li>
                  @foreach (\App\Services\VatRegisterService::REGISTERS as $vatRegister => $vatMeta)
                  <li class="nav-item">
                    <a  href="{{ url('/vatreport'.$vatRegister) }}"  class="nav-link">
                      <i class="far fa-circle nav-icon"></i>
                      <p>{{ $vatMeta['title'] }}</p>
                    </a>
                  </li>
                  @endforeach
                </ul>
              </li>
        @endif

        @if ($section['admin'])
              <li class="nav-header ej-sidebar-section" data-section="admin" role="button" tabindex="0" aria-expanded="true"><span class="ej-center-title"><i class="fas {{ $centers['admin']['fa'] }} ej-center-icon" aria-hidden="true"></i>{{ $centers['admin']['label'] }}</span><i class="right fas fa-angle-down"></i></li>
        @endif

        @if ($nav['users'])
              <li class="nav-item">
                <a  class="nav-link">
                  <i class="nav-icon fas fa-users"></i>
                  <p>Users<i class="right fas fa-angle-left"></i></p>
                </a>
                <ul class="nav nav-treeview">
                  @if ($can('user.create'))
                  <li class="nav-item">
                    <a data-toggle="modal" data-target="#addusermodal"  data-backdrop="static" data-keyboard="false"  class="nav-link">
                      <i class="far fa-circle nav-icon"></i>
                      <p>Add User </p>
                    </a>
                  </li>
                  @endif
                  @if ($page('viewusers'))
                  <li class="nav-item">
                    <a href="{{ url('/viewusers') }}" class="nav-link">
                      <i class="far fa-circle nav-icon"></i>
                      <p>View Users</p>
                    </a>
                  </li>
                  @endif
                  @if ($can('salesman.create'))
                  <li class="nav-item">
                    <a data-toggle="modal" data-target="#addsalesmanmodal"  data-backdrop="static" data-keyboard="false"  class="nav-link">
                      <i class="far fa-circle nav-icon"></i>
                      <p>Add Salesman</p>
                    </a>
                  </li>
                  @endif
                  @if ($page('viewsalesmen'))
                  <li class="nav-item">
                    <a href="{{ url('/viewsalesmen') }}" class="nav-link">
                      <i class="far fa-circle nav-icon"></i>
                      <p>View Salesmen</p>
                    </a>
                  </li>
                  @endif
                  @if ($isAdmin)
                  <li class="nav-item">
                    <a href="{{ url('/viewroles') }}" class="nav-link">
                      <i class="far fa-circle nav-icon"></i>
                      <p>Roles</p>
                    </a>
                  </li>
                  @endif
                </ul>
              </li>
        @endif

        @if ($nav['settings'])
              <li class="nav-item">
                <a  class="nav-link">
                  <i class="nav-icon fas fa-cogs"></i>
                  <p>Settings<i class="right fas fa-angle-left"></i></p>
                </a>
                <ul class="nav nav-treeview">
                  @if ($page('generalset'))
                  <li class="nav-item">
                    <a href="{{ url('/generalset') }}" class="nav-link">
                      <i class="far fa-circle nav-icon"></i>
                      <p>General </p>
                    </a>
                  </li>
                  @endif
                  @if ($page('generalbac'))
                  <li class="nav-item">
                    <a href="{{ url('/generalbac') }}" class="nav-link">
                      <i class="far fa-circle nav-icon"></i>
                      <p>Backup</p>
                    </a>
                  </li>
                  @endif
                  @if ($page('ipblocking'))
                  <li class="nav-item">
                    <a href="{{ url('/ipblocking') }}" class="nav-link">
                      <i class="far fa-circle nav-icon"></i>
                      <p>IP Blocking</p>
                    </a>
                  </li>
                  @endif
                  @if ($page('invoicetemplate'))
                  <li class="nav-item">
                    <a href="{{ url('/invoicetemplate') }}" class="nav-link">
                      <i class="far fa-circle nav-icon"></i>
                      <p>Invoice Templates</p>
                    </a>
                  </li>
                  @endif
                  @if ($can('branch.create') || $page('viewbranches'))
                  <li class="nav-item">
                    <a  class="nav-link">
                      <i class="nav-icon fas fa-store"></i>
                      <p>Branches<i class="right fas fa-angle-left"></i></p>
                    </a>
                    <ul class="nav nav-treeview">
                      @if ($can('branch.create'))
                      <li class="nav-item">
                        <a data-toggle="modal" data-target="#addbranchmodal" data-backdrop="static" data-keyboard="false"  class="nav-link">
                          <i class="far fa-circle nav-icon"></i>
                          <p>Add Branch</p>
                        </a>
                      </li>
                      @endif
                      @if ($page('viewbranches'))
                      <li class="nav-item">
                        <a href="{{ url('/viewbranches') }}" class="nav-link">
                          <i class="far fa-circle nav-icon"></i>
                          <p>View Branches</p>
                        </a>
                      </li>
                      @endif
                    </ul>
                  </li>
                  @endif
                  @if ($can('metal_type.create') || $page('viewmetaltypes'))
                  <li class="nav-item">
                    <a  class="nav-link">
                      <i class="nav-icon fas fa-coins"></i>
                      <p>Metal Types<i class="right fas fa-angle-left"></i></p>
                    </a>
                    <ul class="nav nav-treeview">
                      @if ($can('metal_type.create'))
                      <li class="nav-item">
                        <a data-toggle="modal" data-target="#addmetaltypemodal" data-backdrop="static" data-keyboard="false"  class="nav-link">
                          <i class="far fa-circle nav-icon"></i>
                          <p>Add Metal Type</p>
                        </a>
                      </li>
                      @endif
                      @if ($page('viewmetaltypes'))
                      <li class="nav-item">
                        <a href="{{ url('/viewmetaltypes') }}" class="nav-link">
                          <i class="far fa-circle nav-icon"></i>
                          <p>View Metal Types</p>
                        </a>
                      </li>
                      @endif
                    </ul>
                  </li>
                  @endif
                  @if ($can('currency.create') || $page('viewcurrencies'))
                  <li class="nav-item">
                    <a  class="nav-link">
                      <i class="nav-icon fas fa-money-check-alt"></i>
                      <p>Currencies<i class="right fas fa-angle-left"></i></p>
                    </a>
                    <ul class="nav nav-treeview">
                      @if ($can('currency.create'))
                      <li class="nav-item">
                        <a  data-toggle="modal" data-target="#addcurrencymodal" data-backdrop="static" data-keyboard="false"  class="nav-link">
                          <i class="far fa-circle nav-icon"></i>
                          <p>Add Currency </p>
                        </a>
                      </li>
                      @endif
                      @if ($page('viewcurrencies'))
                      <li class="nav-item">
                        <a href="{{ url('/viewcurrencies') }}" class="nav-link">
                          <i class="far fa-circle nav-icon"></i>
                          <p>View Currencies</p>
                        </a>
                      </li>
                      @endif
                    </ul>
                  </li>
                  @endif
                </ul>
              </li>
        @endif

        @if ($nav['shopify'])
          <li class="nav-item">
            <a  class="nav-link">
              <i class="nav-icon fas  fa-store"></i>
              <p>Shopify<i class="right fas fa-angle-left"></i></p>
            </a>
            <ul class="nav nav-treeview">
              @if ($page('shopifytobeadded'))
              <li class="nav-item">
                <a href="{{ url('/shopifytobeadded') }}" class="nav-link">
                  <i class="far fa-circle nav-icon"></i>
                  <p>To Be Added</p>
                </a>
              </li>
              @endif
              @if ($page('shopifyactive'))
              <li class="nav-item">
                <a href="{{ url('/shopifyactive') }}" class="nav-link">
                  <i class="far fa-circle nav-icon"></i>
                  <p>Active</p>
                </a>
              </li>
              @endif
              @if ($page('shopifyinvalid'))
              <li class="nav-item">
                <a href="{{ url('/shopifyinvalid') }}" class="nav-link">
                  <i class="far fa-circle nav-icon"></i>
                  <p>Invalid</p>
                </a>
              </li>
              @endif
              @if ($page($priceChangePages))
              <li class="nav-item">
                <a  data-toggle="modal" data-target="#shopifypricechangemodal" data-backdrop="static" data-keyboard="false"  class="nav-link">
                  <i class="far fa-circle nav-icon"></i>
                  <p>Price Change</p>
                </a>
              </li>
              @endif
              @if ($page('shopifypricecheck'))
              <li class="nav-item">
                <a  data-toggle="modal" data-target="#shopifypricecheckmodal" data-backdrop="static" data-keyboard="false"  class="nav-link">
                  <i class="far fa-circle nav-icon"></i>
                  <p>Price Check</p>
                </a>
              </li>
              @endif
              @if ($page('shopifysyncinventory'))
              <li class="nav-item">
                <a href="{{ url('/shopifysyncinventory') }}" class="nav-link">
                  <i class="far fa-circle nav-icon"></i>
                  <p>Sync Inventory</p>
                </a>
              </li>
              @endif
              @if ($page('viewfields'))
              <li class="nav-item">
                <a href="{{ url('/viewfields') }}" class="nav-link">
                  <i class="far fa-circle nav-icon"></i>
                  <p>Fields</p>
                </a>
              </li>
              @endif
            </ul>
          </li>
        @endif

        {{-- PORT-ERA ADDITION (no legacy counterpart): AI Assistant + AI Usage. Keep on re-port of header.php. --}}
        @if ($nav['ai'])
              <li class="nav-item">
                <a  class="nav-link">
                  <i class="nav-icon fas fa-robot"></i>
                  <p>AI Assistant<i class="right fas fa-angle-left"></i></p>
                </a>
                <ul class="nav nav-treeview">
                  @if ($page('aiassistant'))
                  <li class="nav-item">
                    <a href="{{ url('/aiassistant') }}" class="nav-link">
                      <i class="far fa-circle nav-icon"></i>
                      <p>Ask the Assistant</p>
                    </a>
                  </li>
                  @endif
                  @if ($page('aiusage'))
                  <li class="nav-item">
                    <a href="{{ url('/aiusage') }}" class="nav-link">
                      <i class="far fa-circle nav-icon"></i>
                      <p>Usage &amp; Cost</p>
                    </a>
                  </li>
                  @endif
                  @if ($page('aiaudit'))
                  <li class="nav-item">
                    <a href="{{ url('/aiaudit') }}" class="nav-link">
                      <i class="far fa-circle nav-icon"></i>
                      <p>Audit Log</p>
                    </a>
                  </li>
                  @endif
                </ul>
              </li>
        @endif

        </ul>
      </nav>
      <!-- /.sidebar-menu -->

      {{-- jQuery and AdminLTE are loaded in <head>, so this runs on the finished menu without
           waiting for ready: no flash of a section that was folded away on the last page. --}}
      <script>
      (function () {

        // "You are here": highlight the link of the page being shown and unfold the group it sits
        // in. A <li> carrying .menu-open is opened by AdminLTE's CSS alone, so this does not
        // depend on when the treeview widget initialises; the accordion folds that group away
        // again as soon as another one is opened.
        var path = window.location.pathname.replace(/\/+$/, '').toLowerCase();
        var full = path + window.location.search.toLowerCase();
        var exact = null;
        var loose = null;

        $('.main-sidebar .nav-sidebar a.nav-link[href]').each(function () {
          var href = new URL(this.href, window.location.origin);
          var linkPath = href.pathname.replace(/\/+$/, '').toLowerCase();

          // a page reached with a query of its own (?branch=2) wins over the bare path
          if (!exact && linkPath + href.search.toLowerCase() === full) { exact = $(this); }
          if (!loose && linkPath === path) { loose = $(this); }
        });

        var current = exact || loose;
        var openSection = $();

        // "Collapse all" (the button beside the search) keeps everything folded, page after page,
        // until a center or a group is opened again: the page being shown is still highlighted but
        // its center and group stay shut. The same key as the panel sidebar
        // (public/assets/js/ej-sidebar-sections.js), so both UIs agree.
        var FOLDED = 'ej-sidebar-all-folded';

        function allFolded() {
          try {
            return localStorage.getItem(FOLDED) === '1';
          } catch (e) {
            return false;   // storage switched off
          }
        }

        function setAllFolded(on) {
          try {
            if (on) {
              localStorage.setItem(FOLDED, '1');
            } else {
              localStorage.removeItem(FOLDED);
            }
          } catch (e) {
            // storage switched off: the button still folds this page
          }
        }

        var folded = allFolded();
        var $nav = $('.main-sidebar .nav-sidebar');

        if (current) {
          var group = current.addClass('active').parents('li.nav-item');

          group.children('a.nav-link').addClass('active');

          if (!folded) {
            group.addClass('menu-open');
            openSection = group.last().prevAll('.ej-sidebar-section').first();
          }
        }

        if (folded) {
          $nav.find('li.nav-item.menu-open').removeClass('menu-open');   // e.g. Branches on a branch page
        }

        // One group open at a time.
        //
        // AdminLTE's own treeview is deliberately bypassed here (stopImmediatePropagation stops
        // the event before its document-level handler sees it). It adds .menu-open to a group only
        // in the slide-down COMPLETION callback, and both its accordion and its "click again to
        // close" read that class, so either can be wrong for the first 300ms after a click --
        // long enough to leave several groups unfolded at once. Owning the toggle outright is the
        // only way it is deterministic.
        $('.main-sidebar .nav-sidebar').on('click', 'li.nav-item > a.nav-link', function (event) {
          var $group = $(this).parent();
          var $menu = $group.children('ul.nav-treeview');

          if (!$menu.length) {
            return;   // an ordinary page link, not a group that opens
          }

          event.preventDefault();
          event.stopImmediatePropagation();

          var opening = !$group.hasClass('menu-open');

          if (opening) {
            setAllFolded(false);
          }

          // every other group at this level folds away, whatever it was in the middle of
          $group.siblings('li.nav-item').children('ul.nav-treeview').each(function () {
            $(this).stop(true, true).parent().removeClass('menu-open menu-is-opening');
            $(this).slideUp(200);
          });

          $group.toggleClass('menu-open menu-is-opening', opening);
          $menu.stop(true, true);
          $menu[opening ? 'slideDown' : 'slideUp'](200);
        });

        // The centers are an accordion as well: opening one folds away the one that was open, so a
        // single part of the business is on screen at a time. The center holding the page being
        // shown wins on load; otherwise the one left open last time comes back (the same key as the
        // panel sidebar, public/assets/js/ej-sidebar-sections.js, so both UIs agree).
        var STORE = 'ej-sidebar-center';

        try {
          localStorage.removeItem('ej-sidebar-section');   // the sections before the centers
        } catch (e) {
          // storage switched off
        }
        var $headers = $('.main-sidebar .nav-sidebar > .ej-sidebar-section');

        function showSection($open) {
          $headers.each(function () {
            var isOpen = $(this).is($open);

            var $items = $(this).nextUntil('.ej-sidebar-section');

            $(this).toggleClass('ej-collapsed', !isOpen).attr('aria-expanded', isOpen ? 'true' : 'false');
            // the open center's items are drawn as one rounded panel (ej-classic-sidebar.css)
            $items.toggleClass('ej-section-hidden', !isOpen)
              .toggleClass('ej-in-panel', isOpen)
              .removeClass('ej-panel-first ej-panel-last');

            if (isOpen) {
              $items.first().addClass('ej-panel-first');
              $items.last().addClass('ej-panel-last');
            }
          });

          try {
            localStorage.setItem(STORE, $open.length ? String($open.data('section')) : '');
          } catch (e) {
            // a browser with storage switched off simply forgets between pages
          }
        }

        var remembered = null;

        try {
          remembered = localStorage.getItem(STORE);
        } catch (e) {
          remembered = null;
        }

        var $start;

        if (folded) {
          $start = $();                                                     // "Collapse all"
        } else if (openSection.length) {
          $start = openSection;                                             // the page being shown
        } else if (remembered === '') {
          $start = $();                                                     // all folded on purpose
        } else if (remembered) {
          $start = $headers.filter('[data-section="' + remembered + '"]');
        } else {
          $start = $headers.first();                                        // first visit
        }

        // a remembered section this role cannot see falls back to the first one it can
        if (!$start.length && remembered !== '') {
          $start = $headers.first();
        }

        showSection($start);

        $headers.on('click keydown', function (event) {
          if (event.type === 'keydown' && event.key !== 'Enter' && event.key !== ' ') {
            return;
          }

          event.preventDefault();

          if ($(this).hasClass('ej-collapsed')) {
            setAllFolded(false);
          }

          // clicking the open one folds it too, leaving nothing open
          showSection($(this).hasClass('ej-collapsed') ? $(this) : $());
        });

        // Collapse all: every open group slides shut, then the open center folds away, and nothing
        // is remembered as open (FOLDED above). A group opened on load is open through AdminLTE's
        // CSS (.menu-open) alone, so its list is given an inline display first, or removing the
        // class would hide it at once instead of sliding.
        $('#ej-collapse-all').on('click', function () {
          $nav.find('li.nav-item').each(function () {
            var $group = $(this);
            var $menu = $group.children('ul.nav-treeview');

            if (!$menu.length || (!$group.hasClass('menu-open') && !$menu.is(':visible'))) {
              return;
            }

            $menu.stop(true, true).show();
            $group.removeClass('menu-open menu-is-opening');
            $menu.slideUp(200);
          });

          var $items = $headers.not('.ej-collapsed').nextUntil('.ej-sidebar-section').filter(':visible');

          setAllFolded(true);

          $items.stop(true, true).slideUp(200).promise().done(function () {
            $items.css('display', '');   // .ej-section-hidden hides them from here on
            showSection($());
          });
        });

      })();
      </script>
    </div>
    <!-- /.sidebar -->

    {{-- the signed-in user, kept at the foot of the sidebar (the sign-out link is the user menu's) --}}
    <?php $sidebarUserMeta = collect([fetchrolename($rowuser->role), $rowuser->useremail])->filter()->implode(' · '); ?>
    <div class="sidebar-custom ej-user-foot">
      <div class="ej-user-card">
        <img src="{{ fetchdp($rowuser->userid) }}" class="ej-user-avatar" alt="">
        <span class="ej-user-text">
          <span class="ej-user-card-name">{{ $rowuser->username }}</span>
          @if ($sidebarUserMeta !== '')
            <span class="ej-user-card-meta" title="{{ $sidebarUserMeta }}">{{ $sidebarUserMeta }}</span>
          @endif
        </span>
        <a href="{{ url('/signout') }}" class="ej-user-signout" title="Sign out" aria-label="Sign out"><i class="fas fa-sign-out-alt"></i></a>
      </div>
    </div>
  </aside>

  <!-- Control Sidebar -->
  <aside class="control-sidebar control-sidebar-dark">
  </aside>
  <!-- /.control-sidebar -->

  <div id="loader"></div>

  {{-- Global modals (includes/header.php required all of these on every page) --}}
  @include('partials.global-modals')
  @stack('modals')

  @yield('content')

  {{-- includes/footer.php was an empty (commented out) footer --}}

</div>
<!-- ./wrapper -->

@include('partials.swal')

<script>
$(document).ready(function(){

  var exchange_rate_accuracy = {{ (int) $exchange_rate_accuracy }};

  const autonumericexchangeratemetal_rate = {
       modifyValueOnWheel: false,
      unformatOnSubmit : true,
      minimumValue: 0,
      decimalPlaces : exchange_rate_accuracy,
     };

  AutoNumeric.multiple(".autonumericexchangeratemetal_rate",null, autonumericexchangeratemetal_rate);

  // ---------------------------------------------------------------------------
  // Karat rates of the navbar (App\Services\MetalRates), shared by every user.
  //
  // window.ejMetalRates maps a karat to the price of one GROSS gram at that karat.
  // ejKaratValue() is what the entry pages ask for a line's metal value: it uses the
  // line's own karat rate when one is set, and otherwise hands back the value the page
  // worked out itself, so a karat left at 0 keeps that page's original behaviour.
  // ---------------------------------------------------------------------------
  window.ejMetalRates = {!! json_encode($metalRates ?? [], JSON_UNESCAPED_UNICODE) !!};

  window.ejNum = function (value) {
    var n = parseFloat(String(value === undefined || value === null ? '' : value).replace(/,/g, ''));
    return isFinite(n) ? n : 0;
  };

  window.ejKaratRate = function (karat) {
    var rate = window.ejMetalRates[String(karat === undefined || karat === null ? '' : karat).trim()];
    return rate > 0 ? Number(rate) : 0;
  };

  // A karat rate is a base-currency (AED) price per gross gram. Some entry pages want the line
  // value in the party's currency at that point and others in the base currency, so the page
  // passes its own exchange rate when — and only when — its own formula divides by one.
  window.ejKaratValue = function ($row, fallback, exchangerate) {
    // a purchase bill / sales invoice of one non-gold metal prices it at its own rate box (#billmetalrate /
    // #invoicemetalrate, App\Support\DocumentMetalRate), whatever its hidden gold Rate (Ounce) holds
    if (window.ejDocumentMetalRateBox().length && ! window.ejIsGoldRow($row)) {
      return window.ejMetalValue($row, fallback, arguments.length > 2 ? exchangerate : undefined);
    }

    // Rate (Ounce) = 0 means this document is not pricing gold at all — an Unfix bill or
    // invoice, where only the making is charged and the metal stays an open position with the
    // party. The document says so explicitly, so the karat rate must not price it anyway.
    var $ounce = $('#metalozrate');
    if ($ounce.length && ! (window.ejNum($ounce.val()) > 0)) {
      return window.ejNum(fallback);
    }

    // only a Gold line takes a karat rate (App\Support\Metal); see ejMetalValue()
    if (! window.ejIsGoldRow($row)) {
      return window.ejMetalValue($row, fallback, arguments.length > 2 ? exchangerate : undefined);
    }

    // the page's "Karat Rates" button disconnected them: this document prices from its own Rate (Ounce)
    if (! window.ejKaratRatesLinked) {
      return window.ejNum(fallback);
    }

    var rate = window.ejKaratRate($row.find('.pkarat').val());

    if (!(rate > 0)) {
      return window.ejNum(fallback);
    }

    // a karat rate prices the gold's own grams: the gross weight less the line's stones (App\Support\Stones;
    // a page without a .pstoneweight input reads 0, as before)
    var grams = Math.max(0, window.ejNum($row.find('.pgweight').val()) - window.ejNum($row.find('.pstoneweight').val()));
    var value = grams * rate;
    var ex = arguments.length > 2 ? window.ejNum(exchangerate) : 0;

    return ex > 0 ? value / ex : value;
  };

  // ---------------------------------------------------------------------------
  // Metal types (App\Support\Metal, added after the port). window.ejMetalTypeRates maps a
  // non-gold metal type to the base-currency price of one PURE gram. A line carries its item's
  // metal in a hidden .pmetaltype (filled wherever .pkarat is); a line without one is Gold.
  // ejMetalValue() is what a page asks for a line's metal value when it has no karat rate to
  // offer: a Gold line keeps the page's own value, any other metal is pure weight × its own
  // rate — 0 while that metal has no rate, never the gold ounce rate.
  // ---------------------------------------------------------------------------
  window.ejGoldMetal = {{ \App\Support\Metal::GOLD }};
  window.ejMetalTypeRates = {!! json_encode(collect(\App\Support\Metal::all())->except(\App\Support\Metal::GOLD)->map(fn ($metal) => $metal->rate)->all(), JSON_FORCE_OBJECT) !!};

  window.ejIsGoldRow = function ($row) {
    var metal = $row.find('.pmetaltype').val();
    return metal === undefined || metal === null || metal === '' || Number(metal) === window.ejGoldMetal;
  };

  // A purchase bill / sales invoice of one metal other than Gold (App\Support\DocumentMetalRate) has its own
  // rate box, .ej-document-metal-rate (#billmetalrate / #invoicemetalrate, partials/document-metal-rate): the
  // price of one pure gram of its metal in the base currency, pre-filled from Metal Types and editable per
  // document. Its lines are priced at it (0 = not priced: an Unfix document W/O Hedge, see ejApplyFixType())
  // instead of the Metal Types rate.
  window.ejDocumentMetalRateBox = function () {
    return $('.ej-document-metal-rate').first();
  };
  window.ejBillMetalRateBox = window.ejDocumentMetalRateBox;

  window.ejMetalValue = function ($row, fallback, exchangerate) {
    if (window.ejIsGoldRow($row)) {
      return window.ejNum(fallback);
    }

    var $billRate = window.ejDocumentMetalRateBox();
    var rate;

    if ($billRate.length) {
      rate = window.ejNum($billRate.val());
    } else {
      var $ounce = $('#metalozrate');
      if ($ounce.length && ! (window.ejNum($ounce.val()) > 0)) {
        return window.ejNum(fallback); // Unfix: no metal is valued
      }

      rate = Number(window.ejMetalTypeRates[String($row.find('.pmetaltype').val())] || 0);
    }

    var value = window.ejNum($row.find('.ppweight').val()) * rate;
    var ex = exchangerate === undefined ? 0 : window.ejNum(exchangerate);

    return ex > 0 ? value / ex : value;
  };

  // re-price every line of the page the way that page's own handler does
  window.ejRepriceRows = function () {
    $('.pgweight').first().trigger('change');
    $('#metalozrate').trigger('change');
  };

  // ---------------------------------------------------------------------------
  // Connect / disconnect the navbar karat rates for the document being entered
  // (a .ej-karat-link button next to Rate (Ounce)). Disconnected, every line prices
  // at the page's own pure-weight formula from a manually typed Rate (Ounce); the
  // navbar rates themselves are not touched. Only this page load is affected: the
  // next document starts connected again.
  // ---------------------------------------------------------------------------
  window.ejKaratRatesLinked = true;

  window.ejShowKaratLink = function () {
    var linked = window.ejKaratRatesLinked;

    $('.ej-karat-link')
      .toggleClass('btn-success', linked)
      .toggleClass('btn-warning', ! linked)
      .attr('title', linked
        ? 'Lines are priced at the Karat Rates. Click to disconnect and price from a manual Rate (Ounce).'
        : 'Lines are priced from this document\'s Rate (Ounce). Click to connect the Karat Rates again.')
      .html(linked ? '<i class="fas fa-link"></i> Karat Rates' : '<i class="fas fa-unlink"></i> Manual Rate');

    // the invoice pages post the choice (partials/karat-link): the server prices the lines again with it
    $('.ej-karat-link-state').val(linked ? 1 : 0);
  };

  $(document).on('click', '.ej-karat-link', function (e) {
    e.preventDefault();
    window.ejKaratRatesLinked = ! window.ejKaratRatesLinked;
    window.ejShowKaratLink();
    window.ejRepriceRows();

    if (! window.ejKaratRatesLinked) {
      $('#metalozrate').trigger('focus').trigger('select');
    }
  });

  window.ejShowKaratLink();

  // ---------------------------------------------------------------------------
  // Fix / Unfix (tbl_*.invoicetype / billtype / salesreturntype / purchasereturntype:
  // 1 = Unfix, 2 = Fix).
  //
  // An Unfix document prices no gold: only the making is charged in currency and the
  // metal stays an open position with the party until a Metal Fixing puts a price on
  // it — which is exactly what the party ledger does with it (fetchpartbals()). So
  // choosing Unfix zeroes the document's Rate (Ounce) and locks both rate boxes, which
  // makes the line's metal value 0 and leaves the making equal to what was typed.
  // Choosing Fix again puts the rate back.
  //
  // Hedge (tbl_invoice.invoicehedgetype / tbl_bill.billhedgetype: 1 = Hedge, 2 = W/O Hedge) fixes
  // the price of that Unfix gold at the document's own rate (App\Support\HedgeFixing): the grams
  // become money owed. So an Unfix + Hedge document keeps its Rate (Ounce) like a Fix one. On a Fix
  // document Hedge books the metal back (legacy, restored 2026-11-29): see ejApplyHedgeRule().
  // ---------------------------------------------------------------------------
  window.ejDefaultOunceRate = {{ (float) fetchgoldrate() }};

  window.ejIsUnfix = function () {
    var $type = $('#invoicetype, #billtype, #salesreturntype, #purchasereturntype').first();

    return $type.length > 0 && String($type.val()) === '1';
  };

  window.ejIsHedged = function () {
    var $hedge = $('#invoicehedgetype, #billhedgetype').first();

    return $hedge.length > 0 && String($hedge.val()) === '1';
  };

  // Hedge, Unfix or Fix (App\Support\HedgeFixing::vatOnMaking()): the VAT is on the making only, as on any
  // Unfix document (decisions 2026-11-28 / 2026-11-29) — the hedge's fixing carries the metal value VAT-free.
  // The retail bill / invoice pages work a line's VAT out of its subtotal (metal value + making), so their
  // totalcalc() loop calls this first: on a hedged document each line's VAT = its making x the VAT rate
  // (none on a tax-free document or a line without VAT), its total = subtotal + that VAT — what the server
  // stores (ClassicDocumentInput / InvoiceMath). A total being typed keeps its figure: the subtotal is solved
  // from it (subtotal = (total + rate x metal value) / (1 + rate)), the making follows.
  window.ejHedgeMakingVat = function (taxField, vatRate, accuracy) {
    var hedged = window.ejIsHedged();
    // switched away from Hedge: the lines go back to the page's own VAT (subtotal x rate) once
    var restore = ! hedged && window.ejHedgeMakingVatOn === true;
    window.ejHedgeMakingVatOn = hedged;
    if (! hedged && ! restore) {
      return;
    }
    var factor = Math.pow(10, accuracy);
    var round = function (v) { return Math.round((Number(v) + Number.EPSILON) * factor) / factor; };
    var put = function ($input, value) {
      if (! $input.length || Math.abs(window.ejNum($input.val()) - value) < 0.5 / factor) {
        return;
      }
      var element = AutoNumeric.getAutoNumericElement($input[0]);
      element ? element.set(value) : $input.val(value);
    };

    $('.pvat').each(function () {
      var $row = $(this).closest('tr');
      var $subtotal = $row.find('.psubtotal');
      var $making = $row.find('.ptotalmaking');
      var $total = $row.find('.ptotal');
      if (! $subtotal.length || ! $making.length) {
        return;
      }
      var rate = (String($('#' + taxField).val()) === '2' || String($row.find('.ptaxable').val()) === '2') ? 0 : Number(vatRate) / 100;
      var subtotal = window.ejNum($subtotal.val());
      var making = window.ejNum($making.val());

      if (restore) {
        // never VAT on the stones (App\Support\Stones; 0 on a page without a .pstonevalue input)
        var standard = round((subtotal - window.ejNum($row.find('.pstonevalue').val())) * rate);
        put($(this), standard);
        put($total, round(subtotal + standard));
        return;
      }

      // a total being typed on the line, or in its Item Details pop-up (partials/item-details-modal)
      if (($total.is(':focus') || $total.hasClass('ej-item-details-typing')) && ! $total.prop('readonly')) {
        var total = window.ejNum($total.val());
        var metal = subtotal - making;
        subtotal = round((total + rate * metal) / (1 + rate));
        making = round(subtotal - metal);
        put($subtotal, subtotal);
        put($making, making);
        // the making per GROSS gram, stones included (App\Support\Stones)
        var grams = window.ejNum($row.find('.pgweight').val());
        if (grams) {
          put($row.find('.punitmaking'), making / grams);
        }
        put($(this), round(total - subtotal));
        return;
      }

      var vat = round(making * rate);
      put($(this), vat);
      put($total, round(subtotal + vat));
    });
  };

  // Hedge turns the document to the other side at its rate (App\Support\HedgeFixing::type()): on an Unfix
  // document it fixes the gold (a bill Buys, an invoice Sells), on a Fix one it books the metal back as
  // the legacy pages did (a bill Sells: the supplier is owed the grams; an invoice Buys: the customer owes
  // the grams). Both are offered; the note under the select says which. initial = the page has just opened.
  window.ejApplyHedgeRule = function (initial) {
    var $type = $('#invoicetype, #billtype').first();
    var $hedge = $('#invoicehedgetype, #billhedgetype').first();

    if (! $type.length || ! $hedge.length) {
      return;
    }

    var fix = String($type.val()) === '2';
    var bill = $type.attr('id') === 'billtype';
    $hedge.find('option[value="1"]').prop('disabled', false);

    var $note = $hedge.siblings('.ej-hedge-note');
    if (! $note.length) {
      $note = $('<small class="ej-hedge-note d-block text-muted"></small>').insertAfter($hedge);
    }
    // a bill / invoice of a metal other than Gold hedges at its own metal rate (.ej-document-metal-rate data-metal="Silver")
    var metal = window.ejDocumentMetalRateBox().data('metal');
    var rateName = metal ? 'the ' + metal + ' rate' : 'the Rate (Ounce)';
    $note.removeClass('text-danger').addClass('text-muted')
      .text(fix
        ? (bill ? 'Hedge sells the metal back at ' + rateName + ': the supplier is owed the grams'
          : 'Hedge buys the metal back at ' + rateName + ': the customer owes the grams')
        : 'Hedge fixes the ' + (metal ? String(metal).toLowerCase() : 'gold') + ' at ' + rateName);
  };

  // "Don't use gold value" of the wholesale invoice / bill pages (partials/no-gold-value, App\Support\NoGoldValue):
  // only on Unfix W/O Hedge; ticked, the lines carry the making only and Rate (Ounce) stays as typed
  window.ejNoGoldValueApplies = function () {
    return window.ejIsUnfix() && ! window.ejIsHedged();
  };

  window.ejNoGoldValue = function () {
    var $box = $('#no_gold_value');

    return $box.length > 0 && $box.is(':checked') && window.ejNoGoldValueApplies();
  };

  // shows the switch on Unfix W/O Hedge only; $follow (Type / Hedge changed, or an entry page opening): on there
  window.ejShowNoGoldValue = function (follow) {
    var $box = $('#no_gold_value');

    if (! $box.length) {
      return;
    }
    var applies = window.ejNoGoldValueApplies();
    $('.ej-no-gold-value').toggle(applies);
    if (! $box.data('readonly')) {
      $box.prop('disabled', ! applies);   // a disabled box is not posted: the server reads "with gold value"
      if (follow) {
        $box.prop('checked', applies);
      }
    }
  };

  $(document).on('change', '#no_gold_value', function () {
    $('#metalozrate').trigger('change');   // every line is priced again by the page's own handler
  });

  // the normal edit page of a document saved without its gold value (partials/no-gold-value, $noGoldValueReadonly)
  // changed to Fix / Hedge, or back: each line keeps its making and its subtotal takes the gold value in (or out)
  window.ejNoGoldValueWas = null;
  setTimeout(function () { window.ejNoGoldValueWas = window.ejNoGoldValue(); }, 0);

  window.ejKeepMaking = function (reprice) {
    var now = window.ejNoGoldValue();
    var flips = $('#no_gold_value').data('readonly') && window.ejNoGoldValueWas !== null && window.ejNoGoldValueWas !== now;
    var rows = flips ? $('.tablemain tbody').filter(function () { return $(this).find('.psubtotal').length; }) : $();
    var makings = rows.map(function () { return window.ejNum($(this).find('.ptotalmaking').val()); }).get();

    window.ejNoGoldValueWas = now;
    reprice();

    rows.each(function (i) {
      var $subtotal = $(this).find('.psubtotal');
      var value = makings[i] + window.ejNum($subtotal.val()) - window.ejNum($(this).find('.ptotalmaking').val());
      var element = AutoNumeric.getAutoNumericElement($subtotal[0]);
      element ? element.set(value) : $subtotal.val(value);
      $subtotal.trigger('change');   // the page's own handlers: VAT, total, making
    });
  };

  window.ejApplyFixType = function () {
    window.ejKeepMaking(window.ejRepriceFixType);
  };

  window.ejRepriceFixType = function () {
    window.ejApplyHedgeRule();

    var $oz = $('#metalozrate');

    if (! $oz.length) {
      return;
    }

    // an Unfix document prices no gold, unless it is hedged: then the rate fixes it. A wholesale page with
    // the "Don't use gold value" switch keeps its rate (printed for information); the switch drops the gold value
    window.ejShowNoGoldValue(true);
    var unpriced = window.ejIsUnfix() && ! window.ejIsHedged() && ! $('#no_gold_value').length;
    var element = AutoNumeric.getAutoNumericElement('#metalozrate');
    var set = function (value) { element ? element.set(value) : $oz.val(value); };

    if (unpriced) {
      if (window.ejNum($oz.val()) > 0) {
        $oz.data('ej-fix-rate', window.ejNum($oz.val()));   // remember it for Fix / Hedge
      }
      set(0);
    } else if (! (window.ejNum($oz.val()) > 0)) {
      set(window.ejNum($oz.data('ej-fix-rate')) || window.ejDefaultOunceRate);
    }

    $('#metalozrate, #metalgrate').prop('readonly', unpriced).toggleClass('ej-rate-locked', unpriced);
    $('.ej-karat-link').prop('disabled', unpriced);   // an unpriced Unfix document prices no gold either way

    // a non-gold bill's / invoice's own metal rate follows the same rule as Rate (Ounce): 0 and locked on an
    // Unfix document W/O Hedge, back to the rate it had (else its Metal Types rate) on Fix / Hedge
    var $metalRate = window.ejDocumentMetalRateBox();
    if ($metalRate.length) {
      var metalElement = AutoNumeric.getAutoNumericElement($metalRate[0]);
      var setMetal = function (value) { metalElement ? metalElement.set(value) : $metalRate.val(value); };

      if (unpriced) {
        if (window.ejNum($metalRate.val()) > 0) {
          $metalRate.data('ej-fix-rate', window.ejNum($metalRate.val()));
        }
        setMetal(0);
      } else if (! (window.ejNum($metalRate.val()) > 0)) {
        setMetal(window.ejNum($metalRate.data('ej-fix-rate')) || window.ejNum($metalRate.data('default')));
      }
      $metalRate.prop('readonly', unpriced).toggleClass('ej-rate-locked', unpriced);
    }

    $oz.trigger('change');   // recomputes Rate (g) and every line of the document
  };

  $(document).on('change', '#invoicetype, #billtype, #salesreturntype, #purchasereturntype, #invoicehedgetype, #billhedgetype', window.ejApplyFixType);

  // a non-gold bill's / invoice's metal rate typed: every line is priced again by the page's own handler (it listens to #metalozrate)
  $(document).on('change keyup', '.ej-document-metal-rate', function () {
    $('#metalozrate').trigger('change');
  });

  // every page with a Hedge select (entry and edit) opens with the rule shown, after its own ready
  // handlers have filled the selects
  setTimeout(function () { window.ejApplyHedgeRule(true); }, 0);
  // and the wholesale "Don't use gold value" switch shown on Unfix W/O Hedge only (its stored state kept)
  setTimeout(function () { window.ejShowNoGoldValue(false); }, 0);

  @if (in_array(request()->path(), ['createinvoice', 'createinvoice1', 'createinvoice2', 'createinvoicewholesale', 'enterbill', 'enterbill1', 'enterbillwholesale', 'entersalesreturn', 'entersalesreturn1', 'entersalesreturn2', 'enterpurchasereturn'], true))
    // Entry pages start in the state their Fix / Unfix select already shows. Edit and view
    // pages are left alone so a saved document keeps the rate it was written with.
    //
    // Deferred on purpose: every entry page's own ready handler (stacked after this one) fills
    // Rate (Ounce) with today's gold rate, fetchgoldrate(). Applied straight away, the rule
    // zeroed the box and locked it, and the page then wrote the rate back into the locked box,
    // so a page that OPENS on Unfix (enterbillwholesale, entersalesreturn, entersalesreturn2,
    // enterpurchasereturn) priced the gold of every line at its karat rate. A timeout queued
    // here runs once all the ready handlers have, so today's rate is remembered for Fix and the
    // box shows 0 on Unfix.
    setTimeout(window.ejApplyFixType, 0);
  @endif

  $('.ej-karat-rate').on('change keyup', function () {
    var karat = $(this).attr('data-karat');
    var val = $(this).val().replace(/,/g, '');

    window.ejMetalRates[karat] = window.ejNum(val);

    // the navbar's own 22K box is the same price
    if (karat === '{{ \App\Services\MetalRates::PRIMARY_KARAT }}' && AutoNumeric.getAutoNumericElement('#metal_rate')) {
      AutoNumeric.getAutoNumericElement('#metal_rate').set(window.ejNum(val));
    }

    window.ejRepriceRows();

    $.ajax({
      url: "{{ url('/ajax/ajaxupdatekaratrate') }}",
      method: "POST",
      data: { karat: karat, qval: val }
    });
  });

  // Writes a rate into the dropdown's box for one karat, through AutoNumeric when it owns the
  // input so the box keeps its formatting. Deliberately does not fire "change": the rate came
  // from the server already stored, so re-POSTing it per karat would be pointless traffic.
  window.ejSetKaratInput = function (karat, rate) {
    $('.ej-karat-rate[data-karat="' + karat + '"]').each(function () {
      var auto = window.AutoNumeric ? AutoNumeric.getAutoNumericElement(this) : null;

      if (auto) { auto.set(rate); } else { $(this).val(rate); }
    });
  };

  // A message that does not have to be dismissed, for the sync the invoice pages run by
  // themselves: a modal on every page load would be one click of furniture before every sale.
  // AdminLTE's toast is used when it is there, and a self-closing swal when it is not. The
  // button's own result stays a modal — it was asked for, so it is read.
  window.ejToast = function (title, body, variant, sticky) {
    if ($.fn.Toasts || ($.fn.toasts)) {
      $(document).Toasts('create', {
        title: title,
        body: body,
        class: variant === 'warning' ? 'bg-warning' : 'bg-success',
        autohide: !sticky,
        delay: 7000,
        position: 'topRight'
      });

      return;
    }

    swal({ title: title, text: body, icon: variant, timer: sticky ? null : 4000, buttons: !!sticky });
  };

  /**
   * "Sync Dubai rate" (partials/metal-rates): fills every karat from the retail rate the Dubai
   * Jewellery Group publishes. They support nothing about that feed, so an unavailable one is a
   * normal answer: no rate is touched and the user is told to enter them by hand.
   *
   * auto = true is the run the invoice entry pages make on load. It is served from the reading
   * the server remembers for a few minutes (App\Services\GoldRateFeed) rather than asking DJG
   * again, and it reports through a toast instead of a modal.
   */
  window.ejSyncKaratRates = function (options) {
    options = options || {};

    var auto = !!options.auto;
    var $button = $('.ej-karat-sync');
    var $label = $button.find('.ej-karat-sync-label');
    var idle = $label.text();

    if ($button.prop('disabled')) { return; }

    var report = function (title, body, variant, sticky) {
      if (auto) { window.ejToast(title, body, variant, sticky); } else {
        swal({ title: title, text: body, icon: variant });
      }
    };

    var unavailable = function (text) {
      report(
        'Rate feed unavailable',
        text || 'The Dubai City of Gold rate feed is not available right now, so no rate was changed. Please enter the karat rates manually.',
        'warning',
        true   // the user has to act on this one, so it stays until dismissed
      );
    };

    $button.prop('disabled', true);
    $label.text('Syncing…');

    $.ajax({
      url: "{{ url('/ajax/ajaxsynckaratrates') }}",
      method: 'POST',
      dataType: 'json',
      data: auto ? { auto: 1 } : {}
    }).done(function (res) {
      if (!res || !res.ok) {
        unavailable(res && res.message);
        return;
      }

      var primary = '{{ \App\Services\MetalRates::PRIMARY_KARAT }}';
      var money = function (value) { return window.ejNum(value).toFixed(2); };

      // the stored rates, the navbar's own 22K box and every line of the open document
      $.each(res.rates || {}, function (karat, rate) {
        window.ejMetalRates[karat] = window.ejNum(rate);
        window.ejSetKaratInput(karat, window.ejNum(rate));
      });

      if (res.rates && res.rates[primary] !== undefined && window.AutoNumeric && AutoNumeric.getAutoNumericElement('#metal_rate')) {
        AutoNumeric.getAutoNumericElement('#metal_rate').set(window.ejNum(res.rates[primary]));
      }

      if (typeof window.ejRepriceRows === 'function') { window.ejRepriceRows(); }

      var changed = res.changed || [];
      var skipped = res.skipped || [];
      var lines = [];

      changed.forEach(function (row) {
        lines.push(row.karat + ':  ' + money(row.from) + '  →  ' + money(row.to));
      });

      if (!changed.length) { lines.push('Every karat they quote already matched today’s rate.'); }

      if (res.updated) { lines.push('\n' + res.source + ' — ' + res.updated + '.'); }

      if (skipped.length) {
        lines.push('\nThey publish no rate for ' + skipped.join(', ') + ' — enter ' +
                   (skipped.length === 1 ? 'it' : 'those') + ' manually.');
      }

      report(
        changed.length ? 'Karat rates synced' : 'Karat rates already current',
        lines.join('\n'),
        skipped.length ? 'warning' : 'success',
        skipped.length > 0
      );
    }).fail(function () {
      unavailable();
    }).always(function () {
      $button.prop('disabled', false);
      $label.text(idle);
    });
  };

  $(document).on('click', '.ej-karat-sync', function (e) {
    e.preventDefault();
    e.stopPropagation();

    window.ejSyncKaratRates();
  });

  @if (in_array(request()->path(), ['createinvoice', 'createinvoice1', 'createinvoice2', 'createinvoicewholesale'], true))
    // The invoice is written at today's rate, so the invoice pages fetch it themselves rather
    // than relying on someone remembering to press the button. Only the entry pages: editing a
    // saved invoice must keep the rate it was written with, like window.ejApplyFixType above.
    window.ejSyncKaratRates({ auto: true });
  @endif

  // keep the dropdown open while a rate is being typed in it
  $(document).on('click', '.ej-karat-dropdown', function (e) { e.stopPropagation(); });

  $(window).keydown(function(event){
    if(event.keyCode == 13) {
      event.preventDefault();
      return false;
    }
  });

  function update_user_info()
  {
    var theuser='{{ $rowuser->userid }}';
    var tip = '{{ request()->ip() }}';
    $.ajax({
      url:"{{ url('/ajax/ajaxupdateuserinfo') }}",
      method:"POST",
      data:{
          quser:theuser, pip:tip
      }
    });
  }

  function get_online_users()
  {
   $.ajax({
    url:"{{ url('/ajax/ajaxgetonlineusers') }}",
    method:"POST",
    success:function(data)
    {
      $('.onlineusersdiv').html(data);
    }
   });
  }

  get_online_users();
  update_user_info();

  setInterval(function(){
    get_online_users();
    update_user_info();
  }, 6000);

  $(".main-sidebar,.navbar,.table-dark,.span1,.user-header,.modal-header").css("background-color","{{ $rowuser->color }}");

  $("#color-picker").change(function(){
          $(".main-sidebar,.navbar,.table-dark,.span1,.user-header,.modal-header").css("background-color",$("#color-picker").val());
          var color= $("#color-picker").val();
          var userid = '{{ $rowuser->userid }}';
          $.ajax({
           url:"{{ url('/ajax/ajaxthemecolor') }}",
           method:"POST",
           data:{
               colorr:color, useridd:userid
           }
          });
      });

  $('.usernotes').on('change keyup', function() {
            var id = '{{ $rowuser->userid }}';
            var val = $(this).val();
          $.ajax({
          url:"{{ url('/ajax/ajaxusernotes') }}",
          method:"POST",
          data:{
              qval:val, qid:id
          }
        });
      });

      $('#metal_rate').on('change keyup', function() {

        // the 22K box and the karat 22 rate are the same price (App\Services\MetalRates)
        window.ejMetalRates['{{ \App\Services\MetalRates::PRIMARY_KARAT }}'] = window.ejNum($(this).val());
        $('.ej-karat-rate[data-karat="{{ \App\Services\MetalRates::PRIMARY_KARAT }}"]').each(function () {
          if (AutoNumeric.getAutoNumericElement(this)) {
            AutoNumeric.getAutoNumericElement(this).set(window.ejMetalRates['{{ \App\Services\MetalRates::PRIMARY_KARAT }}']);
          }
        });

        // an Unfix document prices no gold, so the navbar rate must not put one back
        if(AutoNumeric.getAutoNumericElement('#metalozrate') && ! window.ejIsUnfix()){
          AutoNumeric.getAutoNumericElement('#metalozrate').set(($(this).val().replace(/,/g,'') / 0.92 * 31.1035) / 3.674);
          $('#metalozrate').change(); // recompute the hidden Rate (g) and the line amounts, as on page load
        }

        if(AutoNumeric.getAutoNumericElement('#metal_ratesuggestprice2')){
          AutoNumeric.getAutoNumericElement('#metal_ratesuggestprice2').set($(this).val().replace(/,/g,''));
        }

          var val = $(this).val().replace(/,/g,'');

        $.ajax({
        url:"{{ url('/ajax/ajaxupdatemetalrate') }}",
        method:"POST",
        data:{
            qval:val
        }
      });
    });

    $('#actual_metal_rate').on('change keyup', function() {
        var val = $(this).val().replace(/,/g,'');
            $.ajax({
            url:"{{ url('/ajax/ajaxupdateactualmetalrate') }}",
            method:"POST",
            data:{
                qval:val
            }
            });
    });

    $('form').submit(function(e) {
        $('#loader').show();
    });

    var role  = {{ $role }};

    if(role == 2){
    $("#date,#datereceivepayment").attr('readonly','readonly');
    $("#date,#datereceivepayment").attr("style", "pointer-events: none;")
    $("#date,#datereceivepayment").attr("tabindex", -1)
    }

});

$(document).on('click', '[class*="btndelete"]:has(i.far.fa-window-close)', function() {

var modalBody = $('#deleteconfirmationmodal .modal-body');
var tr = '<table class="table table-bordered"><tbody>'+$(this).parent().parent().html()+'</tbody></table>';

// Convert the string to a jQuery object for manipulation
  var $html = $(tr);

  // Find all <td> elements that contain a <button> and remove those <td> elements
  $html.find('td:has(button)').remove();
  $html.find('td:has(a)').remove();

  // Convert the manipulated jQuery object back to a string
  var updatedHTML = $html.prop('outerHTML');

modalBody.html(updatedHTML);

$('#deleteconfirmationmodal').modal({
              backdrop: 'static',
              keyboard: false
          });
});
</script>

@if ($classicRules)
<script>
// Role permissions on classic pages (LegacyAccess::classicRules): disable the record buttons of the
// actions the role lacks, links to pages it may not open and buttons of modal forms it may not
// submit. Runs before the page scripts, so every server-rendered row is handled before DataTables
// moves rows off-screen; rows drawn later are handled on draw.
(function () {
  var rules = @json($classicRules);
  var title = 'Not allowed for your role';

  function deny($el) {
    $el.attr('disabled', 'disabled').prop('disabled', true).attr('title', title);
  }

  function pageOf(href) {
    if (!href || href.charAt(0) === '#' || /^(javascript|mailto|tel):/i.test(href)) { return null; }
    var path;
    try { path = new URL(href, window.location.href).pathname; } catch (e) { return null; }
    var last = path.replace(/\/+$/, '').split('/').pop();
    return last ? last.replace(/\.php$/, '') : null;
  }

  function apply(root) {
    var $root = $(root);
    rules.actions.forEach(function (action) {
      deny($root.find('[class*="btn' + action + '"]'));
    });
    $root.find('a[href]').each(function () {
      var target = pageOf(this.getAttribute('href'));
      if (target && rules.pages[target]) { deny($(this)); }
    });
    rules.modals.forEach(function (id) {
      deny($root.find('[data-target="#' + id + '"]'));
    });
  }

  // The page content is already parsed above this script (and the page scripts are not), so apply now.
  $('.content-wrapper').each(function () { apply(this); });
  $(document).on('draw.dt', function (e) { apply(e.target); });
})();
</script>
@endif

@include('partials.closing-date')
@include('partials.edit-guard')
@include('partials.single-save')

{{-- PORT-ERA ADDITION (no legacy counterpart): the floating AI Assistant button. Keep on re-port of footer.php. --}}
@include('ai.partials.launcher')

@stack('scripts')

{{-- PORT-ERA ADDITION: a form opened from an AI Assistant draft ("Review & save") is filled in after the page's own scripts. --}}
@include('ai.partials.draft-fill')

</body>
</html>

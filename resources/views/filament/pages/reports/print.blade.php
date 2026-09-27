{{--
  Shared chrome of the Filament report pages (app/Filament/Pages/Reports):

  * .ej-rt  — the plain tables of the figure-block reports (Assets & Liabilities,
    Balance Sheet, Company Balance Sheet …). The legacy pages were <table class="table
    table-bordered"> without DataTables features, so a plain table is the faithful shape.
  * the @media print rules of the "Print" header action (see Support\PrintsReport):
    panel chrome, filter bar and row actions disappear, the tables print full width.
  * ?print=1 (the no-JavaScript fallback of the Print action) opens the print dialog.
--}}
<style>
    .ej-rt { width: 100%; border-collapse: collapse; font-size: .875rem; }
    .ej-rt th, .ej-rt td { padding: .45rem .6rem; border: 1px solid rgba(128, 128, 128, .25); vertical-align: middle; }
    .ej-rt thead th { text-align: left; font-weight: 600; background: rgba(128, 128, 128, .08); }
    .ej-rt tfoot th { font-weight: 700; background: rgba(128, 128, 128, .08); }
    .ej-rt td.num, .ej-rt th.num { text-align: right; white-space: nowrap; }
    .ej-rt tr.ej-rt-section td { font-size: 1.15rem; font-weight: 700; background: rgba(128, 128, 128, .12); }
    .ej-rt tr.ej-rt-total td { font-weight: 700; background: rgba(128, 128, 128, .06); }
    .ej-rt-pos { color: #15803d; }
    .ej-rt-neg { color: #b91c1c; }
    .ej-rt-zero { color: inherit; }
    .dark .ej-rt-pos { color: #86efac; }
    .dark .ej-rt-neg { color: #fca5a5; }

    @media print {
        .fi-sidebar, .fi-topbar, .fi-layout-sidebar-toggle-btn-ctn, .fi-sidebar-close-overlay,
        .fi-header-actions-ctn, .fi-ta-header-ctn, .fi-ta-actions, .fi-ta-actions-cell,
        .fi-ta-header-toolbar, .fi-ta-empty-state-actions, .fi-fo-actions, .ej-no-print {
            display: none !important;
        }

        .fi-main-ctn, .fi-main { margin: 0 !important; padding: 0 !important; max-width: none !important; }
        .fi-sc-section, .fi-ta-ctn { border: 0 !important; box-shadow: none !important; }
        body { background: #fff !important; }
        .ej-rt { font-size: 11px; }
    }
</style>

@if (request()->boolean('print'))
    <script>
        window.addEventListener('load', () => window.setTimeout(() => window.print(), 800));
    </script>
@endif
